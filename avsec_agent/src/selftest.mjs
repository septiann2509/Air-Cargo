// avsec_agent/src/selftest.mjs — uji cepat agen tanpa HTTP & tanpa LLM
import { buildAvsecGraph, runAvsecAgent } from './graph.mjs';

const graph = buildAvsecGraph();
const opts = { llm: { apiKey: '', model: '', timeoutMs: 1000 } };

const cases = [
  { name: 'Garmen aman', cargo: { awb: '126-1', description: 'Garmen & Tekstil Ekspor Premium', commodity_type: 'GENERAL_CARGO', quantity: 20, declared_weight_kg: 160, volume_cbm: 0.85 }, scenario: 'CLEARED', expect: 'CLEARED' },
  { name: 'Vaksin farmasi', cargo: { awb: '126-2', description: 'Vaksin & Peralatan Medis Biofarma', commodity_type: 'PHARMA', quantity: 10, declared_weight_kg: 90, volume_cbm: 0.55 }, scenario: 'CLEARED', expect: 'CLEARED' },
  { name: 'Garmen + anomali tersembunyi (mismatch)', cargo: { awb: '126-3', description: 'Garmen & Tekstil Ekspor Premium', commodity_type: 'GENERAL_CARGO' }, scenario: 'SUSPECT', expect: 'SUSPECT', mismatch: true },
  { name: 'Manifes menyebut baterai lithium (otomatis SUSPECT)', cargo: { awb: '126-4', description: 'Baterai Lithium & Aerosol Kimia DG', commodity_type: 'GENERAL_CARGO' }, scenario: 'CLEARED', expect: 'SUSPECT', mismatch: true },
  { name: 'Suku cadang berat wajar', cargo: { awb: '126-5', description: 'Suku Cadang Kompresor Turbin Berat', commodity_type: 'GENERAL_CARGO' }, scenario: 'CLEARED', expect: 'CLEARED' },
  { name: 'Kata "gasket" tidak boleh match "gas"', cargo: { awb: '126-6', description: 'Gasket karet mesin', commodity_type: 'GENERAL_CARGO' }, scenario: 'CLEARED', expect: 'CLEARED' },
  { name: 'Data buruk: deskripsi terlalu samar ("barang")', cargo: { awb: '126-7', description: 'barang', commodity_type: 'GENERAL_CARGO', quantity: 5, declared_weight_kg: 50 }, scenario: 'CLEARED', expect: 'SUSPECT', mismatch: true },
  { name: 'Data tidak sesuai: Kaos katun densitas 1.950 kg/m³', cargo: { awb: '126-8', description: 'Kaos Katun & Tekstil Ringan', commodity_type: 'GENERAL_CARGO', quantity: 15, declared_weight_kg: 780, volume_cbm: 0.40 }, scenario: 'CLEARED', expect: 'SUSPECT', mismatch: true },
  { name: 'Data terselubung: Pod vape & spiritus', cargo: { awb: '126-9', description: 'Aksesori elektronik vape & cairan spiritus', commodity_type: 'GENERAL_CARGO', quantity: 10, declared_weight_kg: 45, volume_cbm: 0.30 }, scenario: 'CLEARED', expect: 'SUSPECT', mismatch: true },
];

let failed = 0;
for (const c of cases) {
  const r = await runAvsecAgent(graph, { cargo: c.cargo, scenario: c.scenario }, opts);
  const ok = r.decision === c.expect && (c.mismatch === undefined || r.mismatch === c.mismatch);
  if (!ok) failed++;
  console.log(`${ok ? 'PASS' : 'FAIL'}  ${c.name} → ${r.decision} (risiko ${r.risk_score}, mismatch=${r.mismatch}) | ${r.headline}`);
}
if (failed) { console.error(`\n${failed} uji gagal`); process.exit(1); }
console.log('\nSemua uji lulus ✔');
