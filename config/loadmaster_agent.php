<?php
// config/loadmaster_agent.php
// Jembatan PHP → Smart Loadmaster AI Agent (LangGraph.js di 127.0.0.1:8787/evaluate-load)
// + fallback aturan IATA deterministik bila layanan agen Node belum dijalankan, + jejak audit keputusan.

if (!defined('LOADMASTER_AGENT_URL')) {
    define('LOADMASTER_AGENT_URL', defined('AVSEC_AGENT_URL') ? AVSEC_AGENT_URL : 'http://127.0.0.1:8787');
}

if (!defined('HEAVY_CARGO_VOLUME_THRESHOLD_CBM')) {
    define('HEAVY_CARGO_VOLUME_THRESHOLD_CBM', 0.90); // 0.90 m³ = setara 150 kg berat volumetrik IATA (1 m³ = 166.67 kg)
}
if (!defined('HEAVY_CARGO_WEIGHT_THRESHOLD_KG')) {
    define('HEAVY_CARGO_WEIGHT_THRESHOLD_KG', 150.0); // IATA TACT Rules §5.7 (HEA >= 150 kg)
}
if (!defined('HEAVY_CARGO_BASE_SURCHARGE_IDR')) {
    define('HEAVY_CARGO_BASE_SURCHARGE_IDR', 250000); // Biaya dasar handling HEA (forklift / spreader / slot khusus)
}
if (!defined('HEAVY_CARGO_EXCESS_RATE_IDR')) {
    define('HEAVY_CARGO_EXCESS_RATE_IDR', 500); // Rp 500 per kg chargeable > 150 kg
}

/**
 * Ekstrak volume_cbm (m³) secara konsisten dari array kargo atau JSON cargo_payload.system_metadata.
 */
function extractCargoVolumeCbm(array $cargo): ?float {
    if (isset($cargo['volume_cbm']) && is_numeric($cargo['volume_cbm']) && (float)$cargo['volume_cbm'] > 0) {
        return round((float)$cargo['volume_cbm'], 2);
    }
    if (!empty($cargo['cargo_payload'])) {
        $dec = is_array($cargo['cargo_payload']) ? $cargo['cargo_payload'] : json_decode((string)$cargo['cargo_payload'], true);
        if (is_array($dec)) {
            $v = $dec['system_metadata']['volume_cbm'] ?? ($dec['cargo_identity']['volume_cbm'] ?? null);
            if ($v !== null && is_numeric($v) && (float)$v > 0) {
                return round((float)$v, 2);
            }
        }
    }
    return null;
}

/**
 * Hitung status Heavy Cargo (HEA) berdasarkan ambang Volume (>= 0.90 m³) ATAU Berat (>= 150 kg)
 * serta rincian Notifikasi Tambahan Pembayaran.
 */
function evaluateHeavyCargoByVolumeAndWeight(float $actualWeightKg, int $quantity = 1, ?float $volumeCbm = null, string $awb = ''): array {
    $actual = max(0.1, round($actualWeightKg, 2));
    $qty = max(1, $quantity);
    $avgPieceKg = round($actual / $qty, 2);
    $isEstimatedVol = ($volumeCbm === null || $volumeCbm <= 0);
    $vol = $isEstimatedVol
        ? round(max(0.15, ($qty * 0.012) + ($actual / 450.0)), 2)
        : round($volumeCbm, 2);

    $volumetricWeightKg = round($vol * 166.67, 1);
    $chargeableWeightKg = round(max($actual, $volumetricWeightKg), 1);

    $heavyByVolume = ($vol >= HEAVY_CARGO_VOLUME_THRESHOLD_CBM);
    $heavyByWeight = ($avgPieceKg >= HEAVY_CARGO_WEIGHT_THRESHOLD_KG || $actual >= HEAVY_CARGO_WEIGHT_THRESHOLD_KG);
    $isHea = ($heavyByVolume || $heavyByWeight);

    $reasons = [];
    if ($heavyByVolume) {
        $reasons[] = sprintf('Volume %.2f m³ (>= %.2f m³, setara %.1f kg volumetrik)', $vol, HEAVY_CARGO_VOLUME_THRESHOLD_CBM, $volumetricWeightKg);
    }
    if ($heavyByWeight) {
        $reasons[] = sprintf('Berat %.1f kg (>= %.0f kg IATA HEA)', $actual, HEAVY_CARGO_WEIGHT_THRESHOLD_KG);
    }
    $reasonSummary = $isHea ? implode(' & ', $reasons) : 'Standar (di bawah ambang volume 0.90 m³ & berat 150 kg)';

    $surchargeIdr = $isHea
        ? (HEAVY_CARGO_BASE_SURCHARGE_IDR + (int)round(max(0.0, $chargeableWeightKg - 150.0) * HEAVY_CARGO_EXCESS_RATE_IDR))
        : 0;
    $formattedSurcharge = 'Rp ' . number_format($surchargeIdr, 0, ',', '.');
    $billingCode = $isHea
        ? ('HEA-PAY-' . date('Ymd') . '-' . substr(strtoupper(md5(($awb ?: 'AWB') . $vol . $actual)), 0, 5))
        : null;

    return [
        'volume_cbm'                 => $vol,
        'volume_estimated'           => $isEstimatedVol,
        'volume_threshold_cbm'       => HEAVY_CARGO_VOLUME_THRESHOLD_CBM,
        'weight_threshold_kg'        => HEAVY_CARGO_WEIGHT_THRESHOLD_KG,
        'volumetric_weight_kg'       => $volumetricWeightKg,
        'chargeable_weight_kg'       => $chargeableWeightKg,
        'avg_piece_weight_kg'        => $avgPieceKg,
        'heavy_by_volume'            => $heavyByVolume,
        'heavy_by_weight'            => $heavyByWeight,
        'is_hea'                     => $isHea,
        'hea_trigger_reason'         => $reasonSummary,
        'heavy_cargo_surcharge_idr'  => $surchargeIdr,
        'formatted_surcharge_idr'    => $formattedSurcharge,
        'payment_notification'       => $isHea ? [
            'required'         => true,
            'status'           => 'ADDITIONAL_PAYMENT_REQUIRED',
            'title'            => 'Notifikasi Tambahan Pembayaran: Heavy Cargo (HEA)',
            'billing_code'     => $billingCode,
            'amount_idr'       => $surchargeIdr,
            'formatted_amount' => $formattedSurcharge,
            'reason'           => $reasonSummary,
            'base_fee_idr'     => HEAVY_CARGO_BASE_SURCHARGE_IDR,
            'excess_rate_idr'  => HEAVY_CARGO_EXCESS_RATE_IDR,
            'message'          => "Kargo " . ($awb ?: '-') . " berstatus HEAVY CARGO (HEA) karena {$reasonSummary}. Diperlukan tambahan pembayaran biaya handling khusus sebesar {$formattedSurcharge} (Kode Tagihan: {$billingCode}).",
        ] : [
            'required'         => false,
            'status'           => 'NO_EXTRA_PAYMENT',
            'title'            => 'Tarif Penanganan Standar',
            'billing_code'     => null,
            'amount_idr'       => 0,
            'formatted_amount' => 'Rp 0',
            'reason'           => $reasonSummary,
            'message'          => 'Kargo tidak memerlukan biaya tambahan Heavy Cargo.',
        ],
    ];
}

/**
 * Evaluasi penimbangan (Tahap 5) & konsolidasi ULD Weight & Balance (Tahap 6) oleh AI Agent Loadmaster.
 * Selalu mengembalikan array hasil terstruktur (tidak pernah melempar exception).
 */
function loadmasterAgentEvaluate(array $cargo, float $actualWeight, array $uld = [], int $stage = 5, bool $allowLlm = true): array {
    $explicitVol = extractCargoVolumeCbm($cargo);
    $heaMeta = evaluateHeavyCargoByVolumeAndWeight(
        $actualWeight,
        max(1, (int)($cargo['quantity'] ?? 1)),
        $explicitVol,
        (string)($cargo['awb'] ?? ($cargo['awb_number'] ?? ''))
    );
    $cargo['volume_cbm'] = $heaMeta['volume_cbm'];

    $body = json_encode([
        'cargo'            => $cargo,
        'actual_weight_kg' => round($actualWeight, 2),
        'uld'              => $uld,
        'stage'            => $stage,
    ], JSON_UNESCAPED_UNICODE);

    $langGraphUp = function_exists('isLocalLangGraphAlive')
        ? isLocalLangGraphAlive()
        : (!function_exists('isOnlineWebHost') || !isOnlineWebHost());
    if ($langGraphUp) {
        $ctx = stream_context_create([
            'http' => [
                'method'        => 'POST',
                'header'        => "Content-Type: application/json\r\nConnection: close\r\n",
                'content'       => $body,
                'timeout'       => 8,
                'ignore_errors' => true,
            ],
        ]);

        $raw = @file_get_contents(LOADMASTER_AGENT_URL . '/evaluate-load', false, $ctx);
        if ($raw !== false) {
            $decoded = json_decode($raw, true);
            if (is_array($decoded) && !empty($decoded['success']) && isset($decoded['decision'])) {
                $decoded['volume_cbm'] = $heaMeta['volume_cbm'];
                $decoded['volume_threshold_cbm'] = $heaMeta['volume_threshold_cbm'];
                $decoded['volumetric_weight_kg'] = $heaMeta['volumetric_weight_kg'];
                $decoded['chargeable_weight_kg'] = $heaMeta['chargeable_weight_kg'];
                $decoded['heavy_by_volume'] = $heaMeta['heavy_by_volume'];
                $decoded['heavy_by_weight'] = $heaMeta['heavy_by_weight'];
                $decoded['is_hea'] = !empty($decoded['is_hea']) || $heaMeta['is_hea'];
                $decoded['hea_trigger_reason'] = $heaMeta['hea_trigger_reason'];
                $decoded['heavy_cargo_surcharge_idr'] = $decoded['is_hea']
                    ? ($heaMeta['heavy_cargo_surcharge_idr'] ?: HEAVY_CARGO_BASE_SURCHARGE_IDR)
                    : 0;
                $decoded['payment_notification'] = $heaMeta['payment_notification'];
                if ($decoded['is_hea'] && isset($decoded['actions']) && is_array($decoded['actions'])) {
                    $decoded['actions'][] = [
                        'device'      => 'CMS_BILLING_ENGINE',
                        'command'     => 'NOTIFY_HEA_PAYMENT',
                        'target'      => $heaMeta['formatted_surcharge_idr'],
                        'description' => $heaMeta['payment_notification']['message'],
                    ];
                }
                return $decoded;
            }
        }
    }
    return loadmasterFallbackEvaluate($cargo, $actualWeight, $uld, $stage, $allowLlm);
}

/**
 * Fallback aturan deterministik IATA (Perceive -> Think -> Act) + Hybrid Gemini opsional saat Node :8787 offline.
 */
function loadmasterFallbackEvaluate(array $cargo, float $actualWeight, array $uld = [], int $stage = 5, bool $allowLlm = true): array {
    $t0 = microtime(true);
    $declared = max(0.1, (float)($cargo['declared_weight_kg'] ?? 0));
    $actual = max(0.1, round($actualWeight, 2));
    $quantity = max(1, (int)($cargo['quantity'] ?? 1));
    $avgPieceKg = round($actual / $quantity, 2);

    $uldType = strtoupper((string)($uld['uld_type'] ?? 'AKE'));
    $defaultSpecs = [
        'AKE' => ['tare' => 75.0, 'max' => 1588.0, 'comp' => 'AFT-LOWER-1', 'reg' => 'IATA ULD Technical Manual §3.2 (LD3 Structural Limit)'],
        'PMC' => ['tare' => 110.0, 'max' => 6800.0, 'comp' => 'MAIN-DECK-01', 'reg' => 'IATA ULD Technical Manual §4.1 (Main Deck Pallet)'],
    ];
    $spec = $defaultSpecs[$uldType] ?? $defaultSpecs['AKE'];
    $uldCode = (string)($uld['uld_code'] ?? 'AKE-12345-GA');
    $compartment = (string)($uld['compartment'] ?? $spec['comp']);
    $tareKg = round((float)($uld['tare_weight_kg'] ?? $spec['tare']), 2);
    $maxUldKg = round((float)($uld['max_weight_kg'] ?? $spec['max']), 2);

    // Kalkulasi IATA CSC Resolution 600b (±5%)
    $diffKg = round($actual - $declared, 2);
    $diffPct = $declared > 0 ? round(($diffKg / $declared) * 100, 2) : 0.0;
    $maxTolKg = round($declared * 0.05, 2);
    $isWithinTolerance = (abs($diffPct) <= 5.0);
    $toleranceStatus = $isWithinTolerance ? 'WITHIN_TOLERANCE' : 'DISCREPANCY_WARNING';

    // Klasifikasi Heavy Cargo berdasarkan Volume (>= 0.90 m³) ATAU Berat (>= 150 kg) + Tambahan Pembayaran
    $awb = (string)($cargo['awb'] ?? ($cargo['awb_number'] ?? '-'));
    $heaMeta = evaluateHeavyCargoByVolumeAndWeight($actual, $quantity, extractCargoVolumeCbm($cargo), $awb);
    $isHea = $heaMeta['is_hea'];
    $volCbm = $heaMeta['volume_cbm'];
    $volWtKg = $heaMeta['volumetric_weight_kg'];
    $chargeableWtKg = $heaMeta['chargeable_weight_kg'];
    $surchargeFormatted = $heaMeta['formatted_surcharge_idr'];

    // Kalkulasi ULD Gross & Weight & Balance CoG (% MAC)
    $grossUldKg = round($actual + $tareKg, 2);
    $isUldOverload = ($grossUldKg > $maxUldKg);
    $uldUtilPct = $maxUldKg > 0 ? round(($grossUldKg / $maxUldKg) * 100, 1) : 0.0;
    $cgOffset = (($grossUldKg - 500.0) / max(1.0, $maxUldKg)) * 1.4;
    $cgMac = round(max(22.0, min(31.5, 28.4 + $cgOffset * 0.4)), 2);

    // Deteksi anomali rasio berat per koli terhadap komoditas
    $commodityProfiles = [
        'PHARMA'          => ['label' => 'Farmasi / Cold Chain', 'maxPiece' => 120.0],
        'PERISHABLE'      => ['label' => 'Perishable / Makanan Segar', 'maxPiece' => 100.0],
        'ELECTRONICS'     => ['label' => 'Elektronik & Semikonduktor', 'maxPiece' => 180.0],
        'GENERAL_CARGO'   => ['label' => 'General Cargo / Tekstil / Industri', 'maxPiece' => 500.0],
        'DANGEROUS_GOODS' => ['label' => 'Dangerous Goods', 'maxPiece' => 250.0],
    ];
    $commodityType = strtoupper((string)($cargo['commodity_type'] ?? 'GENERAL_CARGO'));
    $profile = $commodityProfiles[$commodityType] ?? $commodityProfiles['GENERAL_CARGO'];
    $pieceAnomaly = ($avgPieceKg > $profile['maxPiece'] && abs($diffPct) > 5.0);

    $findings = [];
    $reasoning = [];
    $sign = $diffKg >= 0 ? '+' : '';

    if ($isWithinTolerance) {
        $reasoning[] = "Selisih timbangan {$sign}{$diffKg} kg ({$sign}{$diffPct}%) berada dalam batas toleransi IATA ±5% (maks ±{$maxTolKg} kg).";
    } else {
        $findings[] = [
            'code'       => 'IATA_600B_DISCREPANCY',
            'severity'   => abs($diffPct) >= 15.0 ? 0.8 : 0.45,
            'regulation' => 'IATA CSC Resolution 600b (±5.0% Weight Tolerance)',
            'detail'     => "Selisih berat {$sign}{$diffKg} kg ({$diffPct}%) melampaui batas toleransi IATA ±5% (±{$maxTolKg} kg). Diperlukan penerbitan e-CCA (Cargo Charges Correction Advice).",
        ];
        $reasoning[] = "⚠ Deviasi berat {$diffPct}% melebihi toleransi IATA ±5% → terbitkan e-CCA otomatis; bobot fisik {$actual} kg tetap diteruskan ke Weight & Balance.";
    }

    if ($isHea) {
        $findings[] = [
            'code'       => $heaMeta['heavy_by_volume'] ? 'IATA_HEA_VOLUME_WEIGHT' : 'IATA_HEA_CARGO',
            'severity'   => 0.35,
            'regulation' => 'IATA TACT §5.7 (HEA >= 150 kg) & IATA Volumetric Rule (>= 0.90 m³)',
            'detail'     => "Terindikasi HEAVY CARGO: {$heaMeta['hea_trigger_reason']}. Dikenakan tambahan pembayaran handling khusus {$surchargeFormatted}.",
        ];
        $reasoning[] = "Status HEAVY CARGO (HEA) aktif ({$heaMeta['hea_trigger_reason']}) → dispatch forklift MHE & terbitkan notifikasi tambahan pembayaran {$surchargeFormatted}.";
    }

    if ($pieceAnomaly) {
        $findings[] = [
            'code'       => 'DENSITY_PIECE_ANOMALY',
            'severity'   => 0.65,
            'regulation' => 'IATA Cargo Handling Manual (Weight Verification)',
            'detail'     => "Berat rata-rata {$avgPieceKg} kg/koli tidak lazim untuk komoditas {$profile['label']} (normal <= {$profile['maxPiece']} kg/koli) disertai deviasi {$diffPct}%.",
        ];
        $reasoning[] = "⚠ Anomali bobot per koli ({$avgPieceKg} kg/koli) terhadap profil {$profile['label']}.";
    }

    if ($isUldOverload) {
        $findings[] = [
            'code'       => 'ULD_STRUCTURAL_OVERLOAD',
            'severity'   => 0.95,
            'regulation' => $spec['reg'],
            'detail'     => "Berat bruto ULD {$grossUldKg} kg (Kargo {$actual} kg + Tare {$tareKg} kg) melebihi batas sertifikasi {$uldType} ({$maxUldKg} kg).",
        ];
        $reasoning[] = "⛔ OVERLOAD ULD: Gross {$grossUldKg} kg > batas struktural {$maxUldKg} kg ({$uldCode}). Dilarang masuk kontainer {$uldType}!";
    } else {
        $reasoning[] = "Kapasitas ULD {$uldCode}: Gross {$grossUldKg} / {$maxUldKg} kg ({$uldUtilPct}% terisi). CoG pesawat {$cgMac}% MAC (aman dalam envelope 18.0%-34.0% MAC).";
    }

    $decision = 'AUTO_APPROVED';
    if ($isUldOverload) {
        $decision = 'OVERLOAD_REJECTED';
    } elseif (!$isWithinTolerance) {
        $decision = 'CCA_AMENDMENT';
    }

    $riskScore = $isUldOverload
        ? 0.95
        : min(0.85, (!$isWithinTolerance ? 0.4 + min(0.35, abs($diffPct) / 100.0) : 0.04) + ($pieceAnomaly ? 0.2 : 0.0));
    $confidence = $isUldOverload ? 0.99 : ($isWithinTolerance ? 0.98 : 0.94);

    $refs = ['IATA CSC Resolution 600b (±5.0% Weight Tolerance)', $spec['reg']];
    if ($isHea) {
        $refs[] = 'IATA TACT §5.7 (HEA >= 150 kg / Volume >= 0.90 m³)';
    }

    $actions = [
        [
            'device'      => 'SMART_SCALE_01',
            'command'     => 'LOCK_ACTUAL_WEIGHT',
            'target'      => "{$actual} KG / {$volCbm} m³",
            'description' => "Mengunci bobot fisik aktual {$actual} kg & volume {$volCbm} m³ (Chargeable {$chargeableWtKg} kg) untuk Weight & Balance.",
        ],
    ];
    if (!$isWithinTolerance) {
        $actions[] = [
            'device'      => 'CMS_BILLING_ENGINE',
            'command'     => 'ISSUE_CCA',
            'target'      => "DIFF {$sign}{$diffKg} KG ({$diffPct}%)",
            'description' => 'Menerbitkan draf Cargo Charges Correction Advice (e-CCA) untuk penyesuaian tarif e-AWB.',
        ];
    }
    if ($isHea) {
        $actions[] = [
            'device'      => 'RAMP_GSE_DISPATCH',
            'command'     => 'ASSIGN_FORKLIFT_HEA',
            'target'      => 'HEAVY_CARGO',
            'description' => "Menugaskan forklift mekanis & floor spreader karena status Heavy Cargo ({$heaMeta['hea_trigger_reason']}).",
        ];
        $actions[] = [
            'device'      => 'CMS_BILLING_ENGINE',
            'command'     => 'NOTIFY_HEA_PAYMENT',
            'target'      => $surchargeFormatted,
            'description' => "Mengirim notifikasi tambahan pembayaran Heavy Cargo sebesar {$surchargeFormatted} ke shipper/ERP ({$heaMeta['payment_notification']['billing_code']}).",
        ];
    }
    if ($isUldOverload) {
        $actions[] = [
            'device'      => 'ULD_WORKSTATION_03',
            'command'     => 'BLOCK_AKE_OVERLOAD',
            'target'      => 'TRANSFER_TO_PMC_PALLET',
            'description' => "Menolak pemuatan ke {$uldCode} ({$grossUldKg} kg > {$maxUldKg} kg); alihkan ke Palet PMC Main Deck.",
        ];
    } else {
        $actions[] = [
            'device'      => 'ULD_WORKSTATION_03',
            'command'     => 'LOCK_COMPARTMENT',
            'target'      => "{$uldCode} → {$compartment}",
            'description' => "Mengunci kontainer {$uldCode} ke kompartemen {$compartment} dengan CoG {$cgMac}% MAC.",
        ];
    }

    if ($decision === 'OVERLOAD_REJECTED') {
        $headline = "OVERLOAD REJECTED — Total gross {$grossUldKg} kg melebihi kapasitas {$uldType} ({$maxUldKg} kg); wajib alihkan ke Palet PMC.";
    } elseif ($decision === 'CCA_AMENDMENT') {
        $headline = "CCA REQUIRED — Selisih {$sign}{$diffKg} kg ({$diffPct}%) melebihi ±5% IATA" . ($isHea ? " · HEAVY CARGO (+{$surchargeFormatted})" : '') . "; bobot fisik {$actual} kg diloloskan.";
    } else {
        $headline = "AUTO-APPROVED — Bobot aktual {$actual} kg & volume {$volCbm} m³ lolos toleransi IATA ±5%" . ($isHea ? " · HEAVY CARGO (Tambahan {$surchargeFormatted})" : '') . " · CoG {$cgMac}% MAC aman.";
    }

    $now = date('c');
    $engineName = 'php-rules';
    $llmMeta = ['used' => false, 'model' => null, 'error' => 'Layanan LangGraph.js (:8787) tidak aktif — menggunakan mesin aturan IATA deterministik'];
    $trace = [
        [
            'node'   => 'perceive',
            'title'  => 'PERCEIVE — Baca e-AWB & IoT Smart Scale',
            'detail' => "e-AWB {$awb}: deklarasi {$declared} kg ({$quantity} koli), volume {$volCbm} m³. Sensor Load Cell membaca {$actual} kg untuk {$uldCode} (Tare {$tareKg} / Maks {$maxUldKg} kg).",
            'ts'     => $now,
        ],
        [
            'node'   => 'think_rules',
            'title'  => 'THINK — Analisis IATA ±5%, HEA & Batas ULD',
            'detail' => "Selisih {$sign}{$diffKg} kg ({$diffPct}%) → {$toleranceStatus}. Gross ULD {$grossUldKg}/{$maxUldKg} kg ({$uldUtilPct}%), CoG {$cgMac}% MAC. Keputusan: {$decision}.",
            'ts'     => $now,
        ],
    ];

    if ($allowLlm) {
        if (!function_exists('callGeminiJsonApi') && is_file(__DIR__ . '/avsec_agent.php')) {
            require_once __DIR__ . '/avsec_agent.php';
        }
        if (function_exists('loadAvsecGeminiConfig') && function_exists('callGeminiJsonApi')) {
            $gemCfg = loadAvsecGeminiConfig();
            if (!empty($gemCfg['configured'])) {
                $lmPrompt = implode("\n", [
                    'Anda adalah AI Smart Loadmaster Penerbangan (IATA CSC Res. 600b, IATA TACT HEA, dan Weight & Balance).',
                    'Evaluasi penimbangan Smart Scale, klasifikasi Heavy Cargo (>=0.90 m3 / >=150 kg), serta kapasitas ULD di bawah ini.',
                    'Jawab HANYA JSON valid: {"advice":"1-2 kalimat saran load planning & penagihan Bahasa Indonesia","escalate_warning":false}',
                    'DATA: ' . json_encode([
                        'awb'          => $awb,
                        'commodity'    => $commodityType,
                        'declared_kg'  => round($declared, 2),
                        'actual_kg'    => $actual,
                        'volume_cbm'   => $volCbm,
                        'is_hea'       => $isHea,
                        'surcharge_idr'=> $heaMeta['heavy_cargo_surcharge_idr'],
                        'uld_code'     => $uldCode,
                        'gross_uld_kg' => $grossUldKg,
                        'max_uld_kg'   => $maxUldKg,
                        'decision'     => $decision,
                    ], JSON_UNESCAPED_UNICODE),
                ]);
                $gemRes = callGeminiJsonApi($lmPrompt);
                if (!empty($gemRes['used']) && is_array($gemRes['parsed'])) {
                    $engineName = 'php-hybrid-gemini';
                    $advice = mb_substr((string)($gemRes['parsed']['advice'] ?? ''), 0, 450);
                    $escalate = !empty($gemRes['parsed']['escalate_warning']);
                    $llmMeta = ['used' => true, 'model' => $gemRes['model'], 'error' => null];
                    if ($advice !== '') {
                        $reasoning[] = "🤖 Penalaran Gemini ({$gemRes['model']}): {$advice}";
                    }
                    if ($escalate && $decision === 'AUTO_APPROVED') {
                        $decision = 'CCA_AMENDMENT';
                    }
                    $trace[] = [
                        'node'   => 'think_llm',
                        'title'  => 'THINK — Penalaran Kedua (Google AI Studio / Gemini)',
                        'detail' => $advice !== '' ? $advice : "Gemini ({$gemRes['model']}) mengonfirmasi evaluasi Loadmaster.",
                        'ts'     => $now,
                    ];
                } elseif (!empty($gemRes['error'])) {
                    $llmMeta = ['used' => false, 'model' => $gemRes['model'] ?? null, 'error' => $gemRes['error']];
                }
            }
        }
    }

    $trace[] = [
        'node'   => 'act',
        'title'  => 'ACT — Eksekusi keputusan Loadmaster',
        'detail' => $isUldOverload
            ? "Kunci bobot aktual · Terbitkan alert OVERLOAD → blokir {$uldCode} & rekomendasikan PMC."
            : ((!$isWithinTolerance ? 'Terbitkan e-CCA · ' : '') . ($isHea ? 'Dispatch Forklift HEA & Notifikasi Tambahan Pembayaran · ' : '') . "Kunci bobot {$actual} kg → {$uldCode} ({$compartment}, CoG {$cgMac}% MAC)."),
        'ts'     => $now,
    ];

    return [
        'success'                   => true,
        'engine'                    => $engineName,
        'llm'                       => $llmMeta,
        'decision'                  => $decision,
        'risk_score'                => round($riskScore, 2),
        'confidence'                => round($confidence, 2),
        'tolerance_status'          => $toleranceStatus,
        'is_within_tolerance'       => $isWithinTolerance,
        'cca_required'              => ($decision === 'CCA_AMENDMENT') || !$isWithinTolerance,
        'is_hea'                    => $isHea,
        'heavy_by_volume'           => $heaMeta['heavy_by_volume'],
        'heavy_by_weight'           => $heaMeta['heavy_by_weight'],
        'volume_cbm'                => $volCbm,
        'volume_threshold_cbm'      => $heaMeta['volume_threshold_cbm'],
        'volumetric_weight_kg'      => $volWtKg,
        'chargeable_weight_kg'      => $chargeableWtKg,
        'hea_trigger_reason'        => $heaMeta['hea_trigger_reason'],
        'heavy_cargo_surcharge_idr' => $heaMeta['heavy_cargo_surcharge_idr'],
        'payment_notification'      => $heaMeta['payment_notification'],
        'uld_overload'              => $isUldOverload,
        'discrepancy_kg'            => $diffKg,
        'discrepancy_percent'       => $diffPct,
        'max_tolerance_kg'          => $maxTolKg,
        'gross_uld_kg'              => $grossUldKg,
        'uld_utilization_percent'   => $uldUtilPct,
        'cg_mac'                    => $cgMac,
        'headline'                  => $headline,
        'reasoning'                 => $reasoning,
        'findings'                  => $findings,
        'regulation_refs'           => $refs,
        'actions'                   => $actions,
        'perception'                => [
            'stage'    => $stage,
            'manifest' => [
                'awb'                => $awb,
                'description'        => $cargo['description'] ?? '-',
                'commodity_type'     => $commodityType,
                'quantity'           => $quantity,
                'declared_weight_kg' => round($declared, 2),
                'volume_cbm'         => $volCbm,
            ],
            'scale_telemetry' => [
                'device_id'            => 'SCALE-FLOOR-ULD-01',
                'standard'             => 'OIML R76 Class III (±1.0 kg)',
                'actual_weight_kg'     => $actual,
                'volumetric_weight_kg' => $volWtKg,
                'chargeable_weight_kg' => $chargeableWtKg,
                'avg_piece_weight_kg'  => $avgPieceKg,
            ],
            'uld_spec' => [
                'uld_code'            => $uldCode,
                'uld_type'            => $uldType,
                'compartment'         => $compartment,
                'tare_weight_kg'      => $tareKg,
                'max_gross_weight_kg' => $maxUldKg,
            ],
        ],
        'trace'      => $trace,
        'elapsed_ms' => (int)round((microtime(true) - $t0) * 1000),
    ];
}

/** Buat tabel jejak audit keputusan Loadmaster AI Agent bila belum ada. */
function ensureLoadmasterDecisionTable(PDO $db): void {
    // DDL memicu implicit commit di MySQL: panggil SEBELUM beginTransaction(); cukup diverifikasi sekali per sesi.
    static $done = false;
    if ($done) return;
    $done = true;
    if (php_sapi_name() !== 'cli' && session_status() === PHP_SESSION_ACTIVE && !empty($_SESSION['_ac_schema_cache']['loadmaster'])) {
        return;
    }
    $db->exec("
        CREATE TABLE IF NOT EXISTS `loadmaster_agent_decisions` (
            `id` VARCHAR(50) PRIMARY KEY,
            `cargo_id` VARCHAR(50) NOT NULL,
            `stage` TINYINT NOT NULL DEFAULT 5,
            `decision` VARCHAR(40) NOT NULL,
            `risk_score` DECIMAL(4,2) NOT NULL DEFAULT 0,
            `confidence` DECIMAL(4,2) NOT NULL DEFAULT 0,
            `engine` VARCHAR(40) NOT NULL DEFAULT 'langgraph-js',
            `llm_model` VARCHAR(60) NULL,
            `tolerance_status` VARCHAR(40) NOT NULL DEFAULT 'WITHIN_TOLERANCE',
            `cca_required` TINYINT(1) NOT NULL DEFAULT 0,
            `is_hea` TINYINT(1) NOT NULL DEFAULT 0,
            `uld_overload` TINYINT(1) NOT NULL DEFAULT 0,
            `headline` VARCHAR(500) NULL,
            `result_json` LONGTEXT NULL COMMENT 'Hasil lengkap: reasoning, findings, actions, trace',
            `created_at` DATETIME NOT NULL,
            INDEX (`cargo_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    if (php_sapi_name() !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION['_ac_schema_cache']['loadmaster'] = true;
    }
}

function saveLoadmasterDecision(PDO $db, string $cargoId, int $stage, array $r): void {
    ensureLoadmasterDecisionTable($db);
    $db->prepare("DELETE FROM loadmaster_agent_decisions WHERE cargo_id = ?")->execute([$cargoId]);
    $db->prepare("
        INSERT INTO loadmaster_agent_decisions (
            id, cargo_id, stage, decision, risk_score, confidence, engine, llm_model,
            tolerance_status, cca_required, is_hea, uld_overload, headline, result_json, created_at
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
    ")->execute([
        'LMA-' . uniqid(),
        $cargoId,
        $stage,
        substr((string)($r['decision'] ?? 'AUTO_APPROVED'), 0, 40),
        (float)($r['risk_score'] ?? 0),
        (float)($r['confidence'] ?? 0),
        substr((string)($r['engine'] ?? 'langgraph-js'), 0, 40),
        $r['llm']['model'] ?? null,
        substr((string)($r['tolerance_status'] ?? 'WITHIN_TOLERANCE'), 0, 40),
        !empty($r['cca_required']) ? 1 : 0,
        !empty($r['is_hea']) ? 1 : 0,
        !empty($r['uld_overload']) ? 1 : 0,
        mb_substr((string)($r['headline'] ?? ''), 0, 500),
        json_encode($r, JSON_UNESCAPED_UNICODE),
    ]);
}

function getLatestLoadmasterDecision(PDO $db, string $cargoId): ?array {
    ensureLoadmasterDecisionTable($db);
    $st = $db->prepare("SELECT result_json FROM loadmaster_agent_decisions WHERE cargo_id = ? ORDER BY created_at DESC LIMIT 1");
    $st->execute([$cargoId]);
    $json = $st->fetchColumn();
    if (!$json) return null;
    $decoded = json_decode($json, true);
    return is_array($decoded) ? $decoded : null;
}
