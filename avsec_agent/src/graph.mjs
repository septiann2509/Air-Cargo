// avsec_agent/src/graph.mjs
// Autonomous AVSEC Security Agent — LangGraph.js
//
//   START → perceive → think_rules ─┬─(LLM aktif)──→ think_llm ─┐
//                                   └─(tanpa LLM)───────────────┴→ act → END
//
// perceive    : membaca dokumen manifes + citra/fitur X-Ray dual-energy
// think_rules : mencocokkan terhadap basis aturan DGR / ICAO Annex 17 (deterministik, dapat diaudit)
// think_llm   : (opsional) Gemini memberi penalaran kedua. Prinsip keselamatan: LLM hanya boleh
//               MENAIKKAN kewaspadaan (CLEARED → SUSPECT), tidak pernah menurunkan temuan aturan.
// act         : menyusun perintah aktuator (diverter arm, sirine, kunci status CMS, notifikasi supervisor)

import { StateGraph, Annotation, START, END } from '@langchain/langgraph';
import { DG_RULES, BENIGN_HINTS, XRAY_SIGNATURES, evaluateManifestDataQuality } from './knowledge.mjs';

const SCANNER_NAME = 'Dual-View High-Energy X-Ray (180x180cm, 320kV)';

// ─── Utilitas ────────────────────────────────────────────────────────────────
function hashString(str) {
  let h = 1779033703 ^ str.length;
  for (let i = 0; i < str.length; i++) {
    h = Math.imul(h ^ str.charCodeAt(i), 3432918353);
    h = (h << 13) | (h >>> 19);
  }
  return h >>> 0;
}
function mulberry32(seed) {
  let a = seed >>> 0;
  return function () {
    a = (a + 0x6d2b79f5) >>> 0;
    let t = a;
    t = Math.imul(t ^ (t >>> 15), t | 1);
    t ^= t + Math.imul(t ^ (t >>> 7), t | 61);
    return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
  };
}
const round = (n, d = 2) => Math.round(n * 10 ** d) / 10 ** d;
const escapeRe = (s) => s.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');

function keywordMatch(text, keyword) {
  const kw = keyword.trim();
  if (!kw) return false;
  return new RegExp(`(?<![a-z0-9])${escapeRe(kw)}(?![a-z0-9])`, 'i').test(text);
}

export function matchManifestRules(text) {
  const t = String(text || '').toLowerCase();
  const hits = [];
  for (const rule of DG_RULES) {
    const matched = rule.keywords.filter((k) => keywordMatch(t, k));
    if (matched.length) hits.push({ rule, matched });
  }
  return hits;
}

function isBenignDescription(text) {
  const t = String(text || '').toLowerCase();
  return BENIGN_HINTS.some((k) => keywordMatch(t, k));
}

// ─── Pembangkit data X-Ray sintetis (menggantikan keluaran pemindai fisik) ────
function synthesizeXrayScan(cargo, scenario, manifestHits, rng, dataQuality = null) {
  const objects = [];
  const pickSignature = () => {
    if (manifestHits.length) return manifestHits[0].rule.xraySignature;
    const issueWithSig = dataQuality?.issues?.find((i) => i.xraySignature && XRAY_SIGNATURES[i.xraySignature]);
    if (issueWithSig) return issueWithSig.xraySignature;
    const pool = ['ARRAY_OF_DENSE_CELLS', 'PRESSURIZED_CYLINDER', 'LIQUID_CONTAINER_DENSE'];
    return pool[Math.floor(rng() * pool.length)];
  };

  // Objek dasar: kemasan/isi umum
  const baseSig = rng() > 0.6 ? 'NORMAL_MIXED_GOODS' : 'NORMAL_ORGANIC_TEXTILE';
  const base = XRAY_SIGNATURES[baseSig];
  objects.push({
    id: 'OBJ-01',
    signature: baseSig,
    type: base.objectType,
    z_eff: round(base.zEff + (rng() - 0.5) * 0.8),
    density_gcm3: round(base.densityGcm3 + (rng() - 0.5) * 0.08),
    color_class: base.colorClass,
    bbox_pct: { x: 4, y: 8, w: 92, h: 84 },
    confidence: round(0.9 + rng() * 0.08),
  });

  // Anomali tersembunyi / sesuai deklarasi / ketidaksesuaian kepadatan fisik
  const hasDeclaredDG = manifestHits.length > 0 || /DANGER/i.test(cargo.commodity_type || '');
  const hasPhysicalAnomaly = !!dataQuality?.issues?.some((i) => ['DENSITY_MISMATCH_CONCEALMENT', 'EXTREME_HIGH_DENSITY_PAYLOAD'].includes(i.code));
  if (scenario === 'SUSPECT' || hasDeclaredDG || hasPhysicalAnomaly) {
    const sig = pickSignature();
    const s = XRAY_SIGNATURES[sig];
    objects.push({
      id: 'OBJ-02',
      signature: sig,
      type: s.objectType,
      z_eff: round(s.zEff + (rng() - 0.5) * 1.2),
      density_gcm3: round(s.densityGcm3 + (rng() - 0.5) * 0.3),
      color_class: s.colorClass,
      bbox_pct: {
        x: Math.round(18 + rng() * 40),
        y: Math.round(20 + rng() * 35),
        w: Math.round(18 + rng() * 14),
        h: Math.round(16 + rng() * 14),
      },
      confidence: round(0.82 + rng() * 0.16),
    });
  }
  return objects;
}

function summarizeScan(objects) {
  const meanZ = objects.reduce((a, o) => a + o.z_eff, 0) / objects.length;
  const maxDensity = Math.max(...objects.map((o) => o.density_gcm3));
  const hist = {};
  for (const o of objects) hist[o.color_class] = (hist[o.color_class] || 0) + 1;
  return {
    scanner: SCANNER_NAME,
    views: 2,
    object_count: objects.length,
    mean_z_eff: round(meanZ, 1),
    max_density_gcm3: round(maxDensity),
    color_classes: hist,
  };
}

// ─── State graph ─────────────────────────────────────────────────────────────
const concat = (a, b) => (a || []).concat(b || []);
const State = Annotation.Root({
  input: Annotation(),
  options: Annotation(),
  perception: Annotation(),
  assessment: Annotation(),
  llm: Annotation(),
  result: Annotation(),
  trace: Annotation({ reducer: concat, default: () => [] }),
});

const step = (node, title, detail) => ({ node, title, detail, ts: new Date().toISOString() });

// ═══ NODE 1: PERCEIVE ═══
async function perceive(state) {
  const { cargo = {}, scenario = 'CLEARED', scan } = state.input;
  const text = `${cargo.description || ''} ${cargo.commodity_type || ''}`;
  const manifestHits = matchManifestRules(text);
  const dataQuality = evaluateManifestDataQuality(cargo);
  const seed = hashString(`${cargo.awb || ''}|${cargo.description || ''}|${cargo.volume_cbm || ''}|${scenario}`);
  const rng = mulberry32(seed);

  const objects = Array.isArray(scan?.detected_objects) && scan.detected_objects.length
    ? scan.detected_objects
    : synthesizeXrayScan(cargo, scenario, manifestHits, rng, dataQuality);
  const scanSummary = summarizeScan(objects);

  const perception = {
    manifest: {
      awb: cargo.awb || '-',
      description: cargo.description || '-',
      commodity_type: cargo.commodity_type || 'GENERAL_CARGO',
      quantity: cargo.quantity ?? null,
      declared_weight_kg: cargo.declared_weight_kg ?? null,
      volume_cbm: dataQuality.volume_cbm,
      density_kg_m3: dataQuality.density_kg_m3,
      avg_piece_kg: dataQuality.avg_piece_kg,
      shipper: cargo.shipper || null,
      consignee: cargo.consignee || null,
      benign_description: isBenignDescription(cargo.description),
      keyword_hits: manifestHits.map((h) => ({ rule_id: h.rule.id, matched: h.matched })),
      data_quality: dataQuality,
    },
    xray: { summary: scanSummary, detected_objects: objects },
  };

  return {
    perception,
    trace: [
      step(
        'perceive',
        'PERCEIVE — Membaca manifes, densitas & citra X-Ray',
        `Manifes: "${perception.manifest.description}" (${perception.manifest.commodity_type})` +
          (dataQuality.density_kg_m3 !== null ? ` · Kepadatan ${dataQuality.density_kg_m3} kg/m³ (${dataQuality.volume_cbm} m³). ` : '. ') +
          `X-Ray dual-view: ${scanSummary.object_count} objek, Z-eff ${scanSummary.mean_z_eff}. Indikator DG: ${manifestHits.length}, Anomali data: ${dataQuality.issues.length}.`,
      ),
    ],
  };
}

// ═══ NODE 2: THINK (aturan deterministik + kualitas data buruk) ═══
async function thinkRules(state) {
  const { manifest, xray } = state.perception;
  const dq = manifest.data_quality || { bad_data_detected: false, has_mismatch: false, issues: [] };
  const findings = [];

  // a) Temuan kata kunci DG dari manifes
  for (const h of manifest.keyword_hits) {
    const rule = DG_RULES.find((r) => r.id === h.rule_id);
    findings.push({
      source: 'MANIFEST',
      rule_id: rule.id,
      label: rule.label,
      un: rule.un,
      dg_class: rule.dgClass,
      severity: rule.severity,
      regulation: rule.regulation,
      detail: `Manifes menyebut "${h.matched.join('", "')}" → terindikasi ${rule.label} (${rule.un}, Kelas ${rule.dgClass}).`,
    });
  }
  if (/DANGER/i.test(manifest.commodity_type) && !findings.length) {
    findings.push({
      source: 'MANIFEST',
      rule_id: 'DECLARED_DG_GENERIC',
      label: 'Dangerous Goods (dideklarasikan)',
      un: '-',
      dg_class: '-',
      severity: 0.7,
      regulation: 'IATA DGR Sec. 8 (Shipper’s Declaration) · ICAO Annex 18',
      detail: 'Jenis komoditas dideklarasikan sebagai Dangerous Goods; wajib melalui DG acceptance check, tidak boleh lewat jalur kargo umum.',
    });
  }

  // b) Temuan data buruk & ketidaksesuaian fisik (berat/volume/kepadatan/komoditas)
  for (const qi of (dq.issues || [])) {
    findings.push({
      source: 'DATA_QUALITY',
      rule_id: qi.code,
      label: qi.label,
      un: '-',
      dg_class: '-',
      severity: qi.severity,
      regulation: qi.regulation,
      detail: qi.detail,
    });
  }

  // c) Temuan dari citra X-Ray
  const anomalies = xray.detected_objects.filter((o) => !String(o.signature).startsWith('NORMAL_'));
  for (const o of anomalies) {
    const sig = XRAY_SIGNATURES[o.signature];
    const candidateIds = sig?.dgClassHint || [];
    const candidate = DG_RULES.find((r) => candidateIds.includes(r.id)) || null;
    findings.push({
      source: 'XRAY',
      rule_id: candidate ? candidate.id : 'UNKNOWN_ANOMALY',
      label: candidate ? candidate.label : 'Anomali tak teridentifikasi',
      un: candidate ? candidate.un : '-',
      dg_class: candidate ? candidate.dgClass : '-',
      severity: candidate ? candidate.severity * (o.confidence ?? 0.85) : 0.6,
      regulation: candidate ? candidate.regulation : 'ICAO Annex 17 §4.5 (screening anomaly)',
      object_id: o.id,
      bbox_pct: o.bbox_pct,
      detail:
        `${o.id}: ${o.type} — Z-eff ${o.z_eff}, densitas ${o.density_gcm3} g/cm³, warna ${o.color_class}, ` +
        `keyakinan ${(Number(o.confidence) * 100).toFixed(0)}%` +
        (candidate ? ` → pola konsisten dengan ${candidate.label} (${candidate.un}).` : '.'),
    });
  }

  const declaredDG = manifest.keyword_hits.length > 0 || /DANGER/i.test(manifest.commodity_type);
  const undeclaredManifestDg = manifest.keyword_hits.length > 0 && !/DANGER/i.test(manifest.commodity_type);
  const undeclaredAnomaly = anomalies.length > 0 && !declaredDG;
  const mismatch = (undeclaredAnomaly && manifest.benign_description) || !!dq.has_mismatch || undeclaredManifestDg;
  const badDataDetected = !!dq.bad_data_detected || undeclaredManifestDg;

  // d) Skor risiko yang dapat dijelaskan
  const xrayScore = findings.filter((f) => f.source === 'XRAY').reduce((m, f) => Math.max(m, f.severity), 0);
  const manifestScore = findings.filter((f) => f.source === 'MANIFEST').reduce((m, f) => Math.max(m, f.severity * 0.88), 0);
  const dqScore = findings.filter((f) => f.source === 'DATA_QUALITY').reduce((m, f) => Math.max(m, f.severity), 0);
  const mismatchBonus = (undeclaredAnomaly || dq.has_mismatch) ? (mismatch ? 0.2 : 0.12) : 0;
  const risk = Math.min(1, Math.max(xrayScore, manifestScore, dqScore) + mismatchBonus);

  const suspect = findings.length > 0;
  const decision = suspect ? 'SUSPECT' : 'CLEARED';
  const confidence = suspect ? Math.min(0.99, 0.65 + 0.34 * risk) : Math.min(0.97, 0.88 + 0.09 * (1 - risk));

  const reasoning = [];
  if (!findings.length) {
    reasoning.push('Tidak ada kata kunci Dangerous Goods maupun anomali data input pada manifes.');
    if (manifest.density_kg_m3 !== null) {
      reasoning.push(`Kepadatan fisik ${manifest.density_kg_m3} kg/m³ (${manifest.volume_cbm} m³) wajar dan konsisten dengan deskripsi.`);
    }
    reasoning.push(`Seluruh ${xray.detected_objects.length} objek X-Ray berpola normal (Z-eff rata-rata ${xray.summary.mean_z_eff}) → layak dirilis.`);
  } else {
    if (mismatch) {
      reasoning.push('⚠ KETIDAKSESUAIAN DATA / DEKLARASI: Manifes tidak konsisten atau terdapat indikasi barang berbahaya tersembunyi / data input buruk.');
    } else if (undeclaredAnomaly) {
      reasoning.push('⚠ Anomali pada citra X-Ray tidak tercantum pada manifes (undeclared DG).');
    }
    findings.forEach((f) => reasoning.push(f.detail));
    reasoning.push(`Skor risiko ${(risk * 100).toFixed(0)}% ≥ ambang karantina → kargo ditahan untuk pemeriksaan sekunder (ETD & hand search) sesuai ICAO Annex 17.`);
  }

  const assessment = {
    decision,
    risk_score: round(risk),
    confidence: round(confidence),
    mismatch,
    bad_data_detected: badDataDetected,
    declared_dg: declaredDG,
    findings,
    reasoning,
  };

  return {
    assessment,
    trace: [
      step(
        'think_rules',
        'THINK — Aturan DGR, Kepadatan & Validasi Data Buruk',
        `${findings.length} temuan, risiko ${(risk * 100).toFixed(0)}%, ` +
          `${mismatch ? 'TERDETEKSI ketidaksesuaian data/deklarasi. ' : ''}Keputusan sementara: ${decision}.`,
      ),
    ],
  };
}

// ═══ NODE 3 (opsional): THINK — Penalaran kedua oleh Google AI Studio (Gemini) ═══
async function thinkLlm(state) {
  const { apiKey, model, timeoutMs } = state.options.llm;
  const { perception, assessment } = state;

  const prompt = [
    'Anda adalah Petugas Keamanan Penerbangan (AVSEC) senior & Analis Kualitas Data Kargo Udara (IATA DGR & ICAO Annex 17).',
    'Evaluasi data manifes input, kepadatan fisik (kg/m3), serta fitur X-Ray dual-energy di bawah ini.',
    'Fokus deteksi: (1) Barang berbahaya baik eksplisit maupun tersamar/sinonim/salah eja, (2) Data buruk/manipulatif (deskripsi ngawur/samar, mismatch kategori, rasio berat/volume tidak masuk akal).',
    'Jawab HANYA JSON valid dengan skema:',
    '{"verdict":"CLEARED"|"SUSPECT","confidence":0.0-1.0,"bad_data_detected":true|false,"anomaly_type":"NONE"|"UNDECLARED_DG"|"POOR_DATA"|"DENSITY_MISMATCH"|"CONCEALMENT","explanation":"2-3 kalimat Bahasa Indonesia","extra_concerns":["..."]}',
    '',
    'DATA:',
    JSON.stringify({ manifest: perception.manifest, xray: perception.xray, rule_assessment: { decision: assessment.decision, risk: assessment.risk_score, findings: assessment.findings.map((f) => f.detail) } }),
  ].join('\n');

  let llm = { used: false };
  try {
    const url = `https://generativelanguage.googleapis.com/v1beta/models/${encodeURIComponent(model)}:generateContent`;
    const res = await fetch(url, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'x-goog-api-key': apiKey },
      body: JSON.stringify({
        contents: [{ role: 'user', parts: [{ text: prompt }] }],
        generationConfig: { temperature: 0.1, responseMimeType: 'application/json' },
      }),
      signal: AbortSignal.timeout(timeoutMs),
    });
    if (!res.ok) throw new Error(`Gemini HTTP ${res.status}`);
    const data = await res.json();
    const text = data?.candidates?.[0]?.content?.parts?.map((p) => p.text).join('') || '';
    const parsed = JSON.parse(text.replace(/^```json\s*|\s*```$/g, ''));
    llm = {
      used: true,
      model,
      verdict: parsed.verdict === 'SUSPECT' ? 'SUSPECT' : 'CLEARED',
      confidence: Math.max(0, Math.min(1, Number(parsed.confidence) || 0)),
      bad_data_detected: !!parsed.bad_data_detected,
      anomaly_type: String(parsed.anomaly_type || 'NONE'),
      explanation: String(parsed.explanation || '').slice(0, 600),
      extra_concerns: Array.isArray(parsed.extra_concerns) ? parsed.extra_concerns.slice(0, 5).map(String) : [],
    };
  } catch (err) {
    llm = { used: false, error: String(err?.message || err).slice(0, 160) };
  }

  const updated = {
    ...assessment,
    reasoning: [...assessment.reasoning],
    findings: [...assessment.findings],
  };
  let note;
  if (llm.used) {
    const shouldEscalate = llm.verdict === 'SUSPECT' && updated.decision === 'CLEARED' && (llm.confidence >= 0.75 || (llm.bad_data_detected && llm.confidence >= 0.7));
    if (shouldEscalate) {
      updated.decision = 'SUSPECT';
      updated.mismatch = true;
      updated.bad_data_detected = updated.bad_data_detected || llm.bad_data_detected;
      updated.risk_score = round(Math.max(updated.risk_score, llm.confidence));
      updated.confidence = round(Math.max(updated.confidence, llm.confidence));
      updated.findings.push({
        source: 'GEMINI_LLM',
        rule_id: llm.anomaly_type !== 'NONE' ? llm.anomaly_type : 'LLM_SEMANTIC_ANOMALY',
        label: 'Analisis Semantik Gemini AI: Indikasi Data Tidak Sesuai / Berbahaya',
        un: '-',
        dg_class: '-',
        severity: llm.confidence,
        regulation: 'ICAO Annex 17 §4.5 · Hybrid AI Semantic Screening',
        detail: llm.explanation,
      });
      updated.reasoning.push(`🤖 Gemini (${llm.model}) menaikkan status ke SUSPECT: ${llm.explanation}`);
      note = `Gemini mengeskalasi ke SUSPECT (keyakinan ${(llm.confidence * 100).toFixed(0)}%).`;
    } else {
      updated.reasoning.push(`🤖 Penalaran LLM (${llm.model}): ${llm.explanation}`);
      note = `Gemini mengonfirmasi/tidak mengubah status aturan (${llm.verdict}, ${(llm.confidence * 100).toFixed(0)}%).`;
    }
    llm.extra_concerns.forEach((c) => updated.reasoning.push(`Catatan tambahan LLM: ${c}`));
  } else {
    note = `LLM tidak tersedia (${llm.error || 'dinonaktifkan'}); memakai keputusan aturan saja.`;
  }

  return { llm, assessment: updated, trace: [step('think_llm', 'THINK — Penalaran kedua (Google AI Studio Gemini)', note)] };
}

// ═══ NODE 4: ACT ═══
async function act(state) {
  const a = state.assessment;
  const suspect = a.decision === 'SUSPECT';
  const refs = [...new Set(a.findings.map((f) => f.regulation))];
  if (!refs.length) refs.push('ICAO Annex 17 §4.5 (cargo screening) · IATA DGR Sec. 8');

  const actions = suspect
    ? [
        { device: 'DIVERTER_ARM_01', command: 'EXTEND', target: 'QUARANTINE_ZONE_3B', description: 'Lengan pemilah pneumatik mendorong kargo ke konveyor isolasi Ruang Karantina (Zone 3B).' },
        { device: 'ALARM_SIREN_RED', command: 'ON', target: 'ZONE_3B', description: 'Menyalakan sirine merah & strobe di Ruang Karantina.' },
        { device: 'CMS_STATUS', command: 'LOCK', target: 'SUSPECT', description: 'Mengunci status kargo menjadi SUSPECT di CMS; dilarang masuk ULD / pesawat.' },
        { device: 'CSD_ISSUER', command: 'WITHHOLD', target: null, description: 'Sertifikat CSD (Consignment Security Declaration) tidak diterbitkan.' },
        { device: 'AVSEC_SUPERVISOR', command: 'NOTIFY', target: 'HUMAN_REVIEW', description: 'Notifikasi ke supervisor AVSEC untuk pemeriksaan sekunder (ETD & hand search) — human-in-the-loop.' },
      ]
    : [
        { device: 'DIVERTER_ARM_01', command: 'RETRACT', target: 'CENTRAL_STORAGE', description: 'Lengan pemilah tetap tertarik; kargo lurus ke Central Storage.' },
        { device: 'ALARM_SIREN_RED', command: 'OFF', target: 'ZONE_3B', description: 'Sirine tetap mati.' },
        { device: 'CMS_STATUS', command: 'SET', target: 'CLEARED', description: 'Status kargo ditetapkan CLEARED di CMS.' },
        { device: 'CSD_ISSUER', command: 'ISSUE', target: null, description: 'Menerbitkan sertifikat CSD.' },
      ];

  const top = a.findings.find((f) => f.source === 'DATA_QUALITY' || f.source === 'GEMINI_LLM')
    || a.findings.find((f) => f.source === 'XRAY')
    || a.findings[0];
  const headline = suspect
    ? a.mismatch
      ? `SUSPECT — ${top?.label || 'data input tidak sesuai'}: deklarasi "${state.perception.manifest.description}" perlu karantina.`
      : `SUSPECT — ${top?.label || 'anomali'} terdeteksi${top?.un && top.un !== '-' ? ` (${top.un})` : ''}.`
    : 'CLEARED — data manifes, densitas fisik, dan X-Ray konsisten aman.';

  const result = {
    decision: a.decision,
    risk_score: a.risk_score,
    confidence: a.confidence,
    mismatch: a.mismatch,
    bad_data_detected: !!a.bad_data_detected,
    headline,
    reasoning: a.reasoning,
    findings: a.findings,
    regulation_refs: refs,
    actions,
    human_review_required: suspect,
    perception: state.perception,
  };

  return {
    result,
    trace: [
      step(
        'act',
        'ACT — Mengeksekusi perintah aktuator',
        suspect
          ? 'Diverter arm EXTEND → Zone 3B · Sirine merah ON · Status dikunci SUSPECT · CSD ditahan · Supervisor dinotifikasi.'
          : 'Diverter arm RETRACT → Central Storage · Status CLEARED · CSD diterbitkan.',
      ),
    ],
  };
}

// ─── Rakit graf ──────────────────────────────────────────────────────────────
export function buildAvsecGraph() {
  return new StateGraph(State)
    .addNode('perceive', perceive)
    .addNode('think_rules', thinkRules)
    .addNode('think_llm', thinkLlm)
    .addNode('act', act)
    .addEdge(START, 'perceive')
    .addEdge('perceive', 'think_rules')
    .addConditionalEdges('think_rules', (s) => (s.options?.llm?.apiKey ? 'think_llm' : 'act'), {
      think_llm: 'think_llm',
      act: 'act',
    })
    .addEdge('think_llm', 'act')
    .addEdge('act', END)
    .compile();
}

export async function runAvsecAgent(graph, input, options) {
  const t0 = Date.now();
  const out = await graph.invoke({ input, options });
  return {
    success: true,
    engine: out.llm?.used ? 'langgraph+gemini' : 'langgraph-js',
    llm: out.llm ? { used: !!out.llm.used, model: out.llm.model || null, error: out.llm.error || null } : { used: false, model: null, error: null },
    ...out.result,
    trace: out.trace,
    elapsed_ms: Date.now() - t0,
  };
}
