<?php
// api/cargo_input.php
// Single Entry Point API untuk menerima input data kargo & armada truk SATU KALI SAJA (Zero Re-entry).
// Data armada yang dibutuhkan TMS otomatis masuk ke truck_arrivals (status SCHEDULED),
// sedangkan master kargo terdaftar di cargo_shipments pada Tahap 1 (REGISTERED)
// untuk mengalir secara berurutan ke TMS -> CMS -> AVSEC -> Weight & Balance -> 3D Simulation.
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/cargo_payload.php';
require_once __DIR__ . '/../config/avsec_agent.php';

ob_start();
$method = $_SERVER['REQUEST_METHOD'] ?? '';
if ($method !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Only POST allowed'], 405);
}

$input = json_decode(file_get_contents('php://input'), true);
if (!$input) {
    jsonResponse(['success' => false, 'message' => 'Invalid JSON input'], 400);
}

$db = getDb();
ensureAvsecDecisionTable($db); // DDL harus sebelum transaksi dimulai
ensureCargoPayloadColumn($db);

function buildGs1Sscc(int $seqHint = 0): string {
    $serialNum = (((int)date('His') * 13) + ($seqHint * 7919) + random_int(1, 5000)) % 999999;
    $serial = str_pad((string)$serialNum, 6, '0', STR_PAD_LEFT);
    $ssccRaw = '389912345000' . $serial;
    $sum = 0;
    for ($i = 0; $i < 17; $i++) {
        $val = (int)$ssccRaw[$i];
        $sum += ($i % 2 === 0) ? ($val * 3) : $val;
    }
    return $ssccRaw . ((10 - ($sum % 10)) % 10);
}

/**
 * Helper terpadu untuk menyimpan 1 data Pre-Gate (Single Entry -> TMS SCHEDULED + CMS REGISTERED).
 */
function createSinglePreGateCargo(PDO $db, array $input, array $opts = []): array {
    $seqIndex = (int)($opts['seq_index'] ?? 0);
    $useFastFallback = !empty($opts['use_fast_fallback']);
    $suffix3 = str_pad((string)(($seqIndex * 100 + random_int(10, 89)) % 900 + 100), 3, '0', STR_PAD_LEFT);
    $timeTag = date('His');
    $cargoId = 'CGO-' . date('Ymd') . '-' . $timeTag . '-' . $suffix3;
    $awbNumber = '126-' . random_int(10000000, 99999999);
    $sscc = buildGs1Sscc($seqIndex + random_int(1, 50));

    $shipper = trim((string)($input['shipper'] ?? '')) ?: 'PT Logistik Nusantara';
    $consignee = trim((string)($input['consignee'] ?? '')) ?: 'Bali Distribution Center';
    $description = trim((string)($input['description'] ?? '')) ?: 'Pakaian & Tekstil Premium Ekspor';
    $validCommodities = ['GENERAL_CARGO', 'PERISHABLE', 'DANGEROUS_GOODS', 'VALUABLE', 'PHARMA'];
    $commodityType = in_array($input['commodity_type'] ?? '', $validCommodities, true) ? $input['commodity_type'] : 'GENERAL_CARGO';
    $quantity = max(1, (int)($input['quantity'] ?? 50));
    $declaredWeight = max(1, (float)($input['declared_weight_kg'] ?? 350.0));

    $driverName = trim((string)($input['driver_name'] ?? '')) ?: 'Suryadi Pratama';
    $truckPlate = strtoupper(trim((string)($input['truck_plate'] ?? ''))) ?: ('B ' . random_int(1000, 9999) . ' ' . chr(random_int(65, 90)) . chr(random_int(65, 90)));
    $transporterCompany = trim((string)($input['transporter_company'] ?? '')) ?: 'PT Intermodal Logistik Sejahtera';
    $validDocks = ['DOCK-01', 'DOCK-02', 'DOCK-03'];
    $dock = in_array($input['dock_slot'] ?? '', $validDocks, true) ? $input['dock_slot'] : 'DOCK-02';
    $bookingCode = 'TAS-SLOT-' . random_int(1000, 9999);

    $xrayScenario = ($input['xray_result'] ?? 'CLEARED') === 'SUSPECT' ? 'SUSPECT' : 'CLEARED';
    $preGateProfile = trim((string)($input['pre_gate_profile'] ?? ($xrayScenario === 'SUSPECT' ? 'ANOMALY_XRAY_SMUGGLING' : 'NORMAL_PREGATE')));
    $anomalyLabel = $input['pre_gate_anomaly_label'] ?? null;
    $simScaleWt = isset($input['simulated_scale_weight_kg']) && is_numeric($input['simulated_scale_weight_kg'])
        ? round((float)$input['simulated_scale_weight_kg'], 1)
        : null;
    $batchId = $opts['batch_id'] ?? null;

    $gtin = $input['gtin'] ?? ('0899' . random_int(1000000000, 9999999999));
    $batchNo = $input['batch_no'] ?? ('LOT-' . strtoupper(substr($commodityType, 0, 3)) . '-' . random_int(1000, 9999));
    $expiryDate = $input['expiry_date'] ?? date('Y-m-d', strtotime('+1 year'));

    $db->beginTransaction();

    $truckId = 'TRK-' . date('Ymd') . '-' . $timeTag . '-' . str_pad((string)(($seqIndex * 7 + random_int(10, 89)) % 90 + 10), 2, '0', STR_PAD_LEFT);
    $stmtTruck = $db->prepare("
        INSERT INTO truck_arrivals (id, truck_plate, driver_name, transporter_company, dock_slot, booking_code, arrival_time, status, notes)
        VALUES (?, ?, ?, ?, ?, ?, NOW(), 'SCHEDULED', ?)
    ");
    $stmtTruck->execute([
        $truckId,
        $truckPlate,
        $driverName,
        $transporterCompany,
        $dock,
        $bookingCode,
        'Pre-Gate TAS Booking (' . $preGateProfile . ')'
    ]);

    $stmtCargo = $db->prepare("
        INSERT INTO cargo_shipments (
            id, awb_number, sscc, gtin, batch_no, expiry_date,
            shipper, consignee, description, commodity_type, quantity,
            declared_weight_kg, truck_arrival_id, current_stage, status
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, 'REGISTERED')
    ");
    $stmtCargo->execute([
        $cargoId, $awbNumber, $sscc, $gtin, $batchNo, $expiryDate,
        $shipper, $consignee, $description, $commodityType, $quantity,
        $declaredWeight, $truckId
    ]);

    $cargoArrForAgent = [
        'cargo_id' => $cargoId,
        'awb' => $awbNumber,
        'description' => $description,
        'commodity_type' => $commodityType,
        'quantity' => $quantity,
        'declared_weight_kg' => $declaredWeight,
        'shipper' => $shipper,
        'consignee' => $consignee,
    ];
    if ($useFastFallback) {
        $agent = function_exists('avsecFallbackInspect') ? avsecFallbackInspect($cargoArrForAgent, $xrayScenario) : null;
    } else {
        $agent = function_exists('avsecAgentInspect') ? avsecAgentInspect($cargoArrForAgent, $xrayScenario) : null;
    }
    if ($agent && function_exists('saveAvsecDecision')) {
        saveAvsecDecision($db, $cargoId, $agent);
    }

    $db->commit();

    $masterPayload = syncCargoPayload($db, $cargoId, $xrayScenario, [
        'pre_gate_profile' => $preGateProfile,
        'pre_gate_anomaly_label' => $anomalyLabel,
        'pre_gate_batch_id' => $batchId,
        'simulated_scale_weight_kg' => $simScaleWt
    ]);

    return [
        'success' => true,
        'cargo_id' => $cargoId,
        'cargo_payload_id' => 'CMP-' . $cargoId,
        'payload' => $masterPayload,
        'awb_number' => $awbNumber,
        'sscc' => $sscc,
        'description' => $description,
        'commodity_type' => $commodityType,
        'declared_weight_kg' => $declaredWeight,
        'simulated_scale_weight_kg' => $simScaleWt,
        'truck_id' => $truckId,
        'truck_plate' => $truckPlate,
        'driver_name' => $driverName,
        'transporter_company' => $transporterCompany,
        'dock_slot' => $dock,
        'booking_code' => $bookingCode,
        'tms_data' => [
            'truck_id' => $truckId,
            'truck_plate' => $truckPlate,
            'driver_name' => $driverName,
            'transporter_company' => $transporterCompany,
            'dock_slot' => $dock,
            'booking_code' => $bookingCode,
            'status' => 'SCHEDULED'
        ],
        'xray_result' => $xrayScenario,
        'current_stage' => 1,
        'final_status' => 'REGISTERED',
        'pre_gate_status' => 'PRE_GATE_SCHEDULED',
        'pre_gate_profile' => $preGateProfile,
        'pre_gate_anomaly_label' => $anomalyLabel,
        'is_anomaly' => ($preGateProfile !== 'NORMAL_PREGATE'),
        'scenario' => ($xrayScenario === 'SUSPECT') ? 'suspect' : 'normal',
        'xray_scenario' => $xrayScenario,
        'agent' => $agent
    ];
}

function buildPreGateBatchTemplates(int $count): array {
    $drivers = ['Agus Santoso', 'Budi Hartono', 'Dedi Kurniawan', 'Rizky Pratama', 'Hendra Wijaya', 'Slamet Riyadi', 'Eko Saputra', 'Fajar Nugroho'];
    $transporters = ['PT Intermodal Logistik Sejahtera', 'PT Nusantara Express Cargo', 'PT Armada Darat Terpadu', 'PT Jasa Angkut Primatama'];
    $docks = ['DOCK-01', 'DOCK-02', 'DOCK-03'];

    $normalPool = [
        [
            'shipper' => 'PT Tekstil Bandung Mandiri',
            'consignee' => 'Bali Resort Apparel Hub',
            'description' => 'Pakaian Jadi & Kain Katun Ekspor',
            'commodity_type' => 'GENERAL_CARGO',
            'quantity' => 40,
            'declared_weight_kg' => 320.0,
            'xray_result' => 'CLEARED',
            'pre_gate_profile' => 'NORMAL_PREGATE',
            'pre_gate_anomaly_label' => null,
            'simulated_scale_weight_kg' => 325.5
        ],
        [
            'shipper' => 'PT BioFarma Medika Jaya',
            'consignee' => 'RSUP Sanglah Cold Hub DPS',
            'description' => 'Vaksin & Reagen Klinis Cold-Chain (2-8C)',
            'commodity_type' => 'PHARMA',
            'quantity' => 18,
            'declared_weight_kg' => 195.0,
            'xray_result' => 'CLEARED',
            'pre_gate_profile' => 'NORMAL_PREGATE',
            'pre_gate_anomaly_label' => null,
            'simulated_scale_weight_kg' => 198.2
        ],
        [
            'shipper' => 'CV Agro Segar Nusantara',
            'consignee' => 'Singapore Fresh Market Pte Ltd',
            'description' => 'Fillet Ikan Tuna & Udang Segar Pendingin',
            'commodity_type' => 'PERISHABLE',
            'quantity' => 24,
            'declared_weight_kg' => 280.0,
            'xray_result' => 'CLEARED',
            'pre_gate_profile' => 'NORMAL_PREGATE',
            'pre_gate_anomaly_label' => null,
            'simulated_scale_weight_kg' => 274.8
        ],
        [
            'shipper' => 'PT Semikonduktor Cikarang',
            'consignee' => 'Denpasar Avionics Assembly',
            'description' => 'Modul PCB Kontrol Presisi & Sensor Optik',
            'commodity_type' => 'VALUABLE',
            'quantity' => 12,
            'declared_weight_kg' => 145.0,
            'xray_result' => 'CLEARED',
            'pre_gate_profile' => 'NORMAL_PREGATE',
            'pre_gate_anomaly_label' => null,
            'simulated_scale_weight_kg' => 147.0
        ]
    ];

    $anomalyPool = [
        [
            'shipper' => 'CV Aneka Niaga Ekspres',
            'consignee' => 'Toko Jaya Abadi Denpasar',
            'description' => 'Suku Cadang Mesin Jahit & Aksesori Kantor',
            'commodity_type' => 'GENERAL_CARGO',
            'quantity' => 30,
            'declared_weight_kg' => 290.0,
            'xray_result' => 'SUSPECT',
            'pre_gate_profile' => 'ANOMALY_XRAY_SMUGGLING',
            'pre_gate_anomaly_label' => 'Penyelundupan X-Ray Tersembunyi (Tahap 4 AVSEC)',
            'simulated_scale_weight_kg' => 294.0
        ],
        [
            'shipper' => 'PT Kimia Teknik Pratama',
            'consignee' => 'Gudang Distribusi Kuta Selatan',
            'description' => 'Aerosol Spray Pembersih & Baterai Lithium-Ion 18650 (Non-DGR)',
            'commodity_type' => 'GENERAL_CARGO',
            'quantity' => 25,
            'declared_weight_kg' => 240.0,
            'xray_result' => 'CLEARED',
            'pre_gate_profile' => 'ANOMALY_UNDECLARED_DG',
            'pre_gate_anomaly_label' => 'Dangerous Goods Tak Terdeklarasi di Manifes (Tahap 4 AVSEC)',
            'simulated_scale_weight_kg' => 244.0
        ],
        [
            'shipper' => 'PT Logistik Elektronik Barat',
            'consignee' => 'Distributor Elektronik Bali',
            'description' => 'Perangkat Audio & Amplifier Komersial',
            'commodity_type' => 'GENERAL_CARGO',
            'quantity' => 20,
            'declared_weight_kg' => 300.0,
            'xray_result' => 'CLEARED',
            'pre_gate_profile' => 'ANOMALY_WEIGHT_DISCREPANCY',
            'pre_gate_anomaly_label' => 'Deviasi Berat Timbangan +18.3% > IATA ±5% (Tahap 5 e-CCA)',
            'simulated_scale_weight_kg' => 355.0
        ],
        [
            'shipper' => 'PT Baja Industri Surabaya',
            'consignee' => 'Proyek Infrastruktur Nusa Dua',
            'description' => 'Komponen Turbin Heavy-Duty & Valve Tekanan',
            'commodity_type' => 'GENERAL_CARGO',
            'quantity' => 8,
            'declared_weight_kg' => 1640.0,
            'xray_result' => 'CLEARED',
            'pre_gate_profile' => 'ANOMALY_ULD_OVERLOAD',
            'pre_gate_anomaly_label' => 'Overload Kontainer ULD AKE > 1.588 kg (Tahap 6 Loadmaster)',
            'simulated_scale_weight_kg' => 1655.0
        ]
    ];

    $anomalyCount = ($count >= 8) ? 4 : (($count >= 5) ? 2 : 1);
    $normalCount = max(1, $count - $anomalyCount);

    $pickedAnomalies = $anomalyPool;
    shuffle($pickedAnomalies);
    $pickedAnomalies = array_slice($pickedAnomalies, 0, $anomalyCount);

    $pickedNormals = [];
    for ($i = 0; $i < $normalCount; $i++) {
        $pickedNormals[] = $normalPool[$i % count($normalPool)];
    }

    $combined = array_merge($pickedNormals, $pickedAnomalies);
    shuffle($combined);

    foreach ($combined as $idx => &$item) {
        $item['driver_name'] = $drivers[($idx + random_int(0, 7)) % count($drivers)];
        $item['truck_plate'] = 'B ' . random_int(1100, 9899) . ' ' . chr(random_int(65, 90)) . chr(random_int(65, 90));
        $item['transporter_company'] = $transporters[$idx % count($transporters)];
        $item['dock_slot'] = $docks[$idx % count($docks)];
    }
    unset($item);

    return $combined;
}

try {
    $actionMode = (string)($input['action'] ?? 'single');

    if ($actionMode === 'generate_batch') {
        $count = max(2, min(10, (int)($input['count'] ?? 5)));
        $batchId = 'BATCH-PG-' . date('YmdHis');
        $templates = buildPreGateBatchTemplates($count);
        $health = function_exists('avsecAgentHealth') ? avsecAgentHealth() : ['online' => false];
        $useFastFallback = empty($health['online']);

        $created = [];
        $normalCount = 0;
        $anomalyCount = 0;

        foreach ($templates as $idx => $tpl) {
            $itemRes = createSinglePreGateCargo($db, $tpl, [
                'seq_index' => $idx + 1,
                'batch_id' => $batchId,
                'use_fast_fallback' => $useFastFallback
            ]);
            if (!empty($itemRes['is_anomaly'])) {
                $anomalyCount++;
            } else {
                $normalCount++;
            }
            unset($itemRes['payload'], $itemRes['agent']);
            $created[] = $itemRes;
        }

        jsonResponse([
            'success' => true,
            'mode' => 'batch_pregate',
            'batch_id' => $batchId,
            'total_created' => count($created),
            'normal_count' => $normalCount,
            'anomaly_count' => $anomalyCount,
            'message' => "Berhasil generate {$normalCount} kargo Pre-Gate Normal dan {$anomalyCount} kargo Anomali siap uji deteksi di simulasi.",
            'items' => $created
        ]);
    }

    $createdSingle = createSinglePreGateCargo($db, $input, ['seq_index' => 0]);
    $createdSingle['message'] = 'Data kargo berhasil diinput satu kali. Data armada & booking otomatis tersinkronisasi ke Dashboard TMS tanpa re-entry.';
    jsonResponse($createdSingle);

} catch (Exception $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    jsonResponse(['success' => false, 'message' => $e->getMessage()], 500);
}
