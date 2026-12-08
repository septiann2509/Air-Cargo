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
ensureDefaultAirportFlightNetwork($db);

function buildCargoInputIdempLogId(string $idempKey): string {
    return 'LOG-INP-' . substr(hash('sha256', $idempKey), 0, 20);
}

function findIdempotentCargoReplay(PDO $db, string $idempKey): ?array {
    if ($idempKey === '') return null;
    $idempLogId = buildCargoInputIdempLogId($idempKey);
    $st = $db->prepare("SELECT id, cargo_id, response_payload, timestamp FROM scan_logs WHERE id = ? LIMIT 1");
    $st->execute([$idempLogId]);
    $cached = $st->fetch();
    if (!$cached) return null;

    $decodedResp = json_decode((string)$cached['response_payload'], true);
    if (!is_array($decodedResp)) $decodedResp = [];

    $stRow = $db->prepare("
        SELECT c.*, t.truck_plate, t.dock_slot, t.driver_name, t.transporter_company, t.booking_code, t.status AS truck_status
        FROM cargo_shipments c
        LEFT JOIN truck_arrivals t ON c.truck_arrival_id = t.id
        WHERE c.id = ?
        LIMIT 1
    ");
    $stRow->execute([$cached['cargo_id']]);
    $row = $stRow->fetch() ?: [];

    $awb = $row['awb_number'] ?? ($decodedResp['awb_number'] ?? '-');
    $plate = $row['truck_plate'] ?? ($decodedResp['truck_plate'] ?? '-');

    return array_merge($decodedResp, [
        'success'            => true,
        'idempotent_replay'  => true,
        'duplicate_blocked'  => true,
        'idempotency_key'    => $idempKey,
        'log_id'             => $idempLogId,
        'cached_at'          => $cached['timestamp'],
        'cargo_id'           => $row['id'] ?? $cached['cargo_id'],
        'awb_number'         => $awb,
        'sscc'               => $row['sscc'] ?? ($decodedResp['sscc'] ?? '-'),
        'shipper'            => $row['shipper'] ?? ($decodedResp['shipper'] ?? ''),
        'consignee'          => $row['consignee'] ?? ($decodedResp['consignee'] ?? ''),
        'shipper_address'    => $decodedResp['shipper_address'] ?? null,
        'consignee_address'  => $decodedResp['consignee_address'] ?? null,
        'flight_number'      => $decodedResp['flight_number'] ?? null,
        'flight_origin'      => $decodedResp['flight_origin'] ?? null,
        'flight_destination' => $decodedResp['flight_destination'] ?? null,
        'description'        => $row['description'] ?? ($decodedResp['description'] ?? ''),
        'commodity_type'     => $row['commodity_type'] ?? ($decodedResp['commodity_type'] ?? 'GENERAL_CARGO'),
        'declared_weight_kg' => isset($row['declared_weight_kg']) ? (float)$row['declared_weight_kg'] : ($decodedResp['declared_weight_kg'] ?? 0),
        'truck_plate'        => $plate,
        'dock_slot'          => $row['dock_slot'] ?? ($decodedResp['dock_slot'] ?? '-'),
        'driver_name'        => $row['driver_name'] ?? ($decodedResp['driver_name'] ?? '-'),
        'transporter_company'=> $row['transporter_company'] ?? ($decodedResp['transporter_company'] ?? '-'),
        'booking_code'       => $row['booking_code'] ?? ($decodedResp['booking_code'] ?? '-'),
        'xray_result'        => $decodedResp['xray_result'] ?? 'CLEARED',
        'message'            => "ANTI-DUPLIKAT AKTIF: Data dengan Idempotency-Key ini sudah tersimpan pada {$cached['timestamp']} ({$awb} · {$plate}). Request ganda diabaikan — database tetap 1 data!",
    ]);
}

function normalizeCargoContentSignature(array $input): array {
    $validCommodities = ['GENERAL_CARGO', 'PERISHABLE', 'DANGEROUS_GOODS', 'VALUABLE', 'PHARMA'];
    $shipper = sanitizePlainText($input['shipper'] ?? '', 100);
    $consignee = sanitizePlainText($input['consignee'] ?? '', 100);
    $description = sanitizePlainText($input['description'] ?? '', 255);
    $commodityType = in_array($input['commodity_type'] ?? '', $validCommodities, true) ? $input['commodity_type'] : 'GENERAL_CARGO';
    $quantity = max(1, min(100000, (int)($input['quantity'] ?? 50)));
    $declaredWeight = round(max(1.0, min(100000.0, (float)($input['declared_weight_kg'] ?? 350.0))), 2);
    $truckPlate = strtoupper(sanitizePlainText($input['truck_plate'] ?? '', 20));
    $fingerprint = strtolower("{$truckPlate}|{$shipper}|{$consignee}|{$description}|{$commodityType}|{$quantity}|{$declaredWeight}");
    return [
        'shipper'         => $shipper,
        'consignee'       => $consignee,
        'description'     => $description,
        'commodity_type'  => $commodityType,
        'quantity'        => $quantity,
        'declared_weight' => $declaredWeight,
        'truck_plate'     => $truckPlate,
        'complete'        => ($shipper !== '' && $consignee !== '' && $description !== '' && $truckPlate !== ''),
        'hash'            => hash('sha256', $fingerprint),
    ];
}

function findDuplicateCargoByContent(PDO $db, array $input, string $idempKey = ''): ?array {
    $sig = normalizeCargoContentSignature($input);
    if (!$sig['complete']) {
        return null;
    }

    $st = $db->prepare("
        SELECT c.*, t.truck_plate, t.dock_slot, t.driver_name, t.transporter_company, t.booking_code, t.status AS truck_status
        FROM cargo_shipments c
        INNER JOIN truck_arrivals t ON c.truck_arrival_id = t.id
        WHERE LOWER(TRIM(t.truck_plate)) = LOWER(?)
          AND LOWER(TRIM(c.shipper)) = LOWER(?)
          AND LOWER(TRIM(c.consignee)) = LOWER(?)
          AND LOWER(TRIM(c.description)) = LOWER(?)
          AND c.commodity_type = ?
          AND c.quantity = ?
          AND ABS(c.declared_weight_kg - ?) < 0.05
          AND c.status <> 'RETURNED_TO_TRUCK'
        ORDER BY c.created_at DESC
        LIMIT 1
    ");
    $st->execute([
        $sig['truck_plate'],
        $sig['shipper'],
        $sig['consignee'],
        $sig['description'],
        $sig['commodity_type'],
        $sig['quantity'],
        $sig['declared_weight']
    ]);
    $existing = $st->fetch();
    if (!$existing) {
        return null;
    }

    // Catat ke scan_logs agar Matriks Risiko merekam blokir duplikat tanpa menambah baris cargo_shipments
    $logId = 'LOG-IDEMP-' . substr(strtoupper(md5($existing['id'] . microtime(true) . random_int(100, 999))), 0, 18);
    $dupReq = [
        'event_type'      => 'DUPLICATE_PAYLOAD_BLOCKED',
        'idempotency_key' => $idempKey !== '' ? $idempKey : null,
        'truck_plate'     => $sig['truck_plate'],
        'shipper'         => $sig['shipper'],
        'description'     => $sig['description'],
        'declared_weight' => $sig['declared_weight'],
    ];
    $dupResp = [
        'status'             => '409_DUPLICATE_CARGO_BLOCKED',
        'existing_cargo_id'  => $existing['id'],
        'existing_awb'       => $existing['awb_number'],
        'existing_created_at'=> $existing['created_at'],
    ];
    try {
        $stmtLog = $db->prepare("
            INSERT INTO scan_logs (
                id, cargo_id, stage, stage_name, hardware_device,
                software_system, action, json_payload, response_payload,
                http_status, timestamp
            ) VALUES (?, ?, 1, 'Blokir Input Kargo Duplikat (Anti-Double)', 'Single-Entry Form / API Guard', 'TMS & CMS Pre-Gate API', 'Duplicate Payload Blocked (Idempotent Guard)', ?, ?, 409, NOW())
        ");
        $stmtLog->execute([
            $logId,
            $existing['id'],
            json_encode($dupReq, JSON_UNESCAPED_UNICODE),
            json_encode($dupResp, JSON_UNESCAPED_UNICODE),
        ]);
    } catch (Throwable $e) {
        // Jangan gagalkan respons blokir bila logging sekunder gagal
    }

    return [
        'success'            => false,
        'duplicate_content'  => true,
        'duplicate_blocked'  => true,
        'idempotent_replay'  => false,
        'idempotency_key'    => $idempKey !== '' ? $idempKey : null,
        'log_id'             => $logId,
        'cargo_id'           => $existing['id'],
        'awb_number'         => $existing['awb_number'],
        'sscc'               => $existing['sscc'],
        'shipper'            => $existing['shipper'],
        'consignee'          => $existing['consignee'],
        'description'        => $existing['description'],
        'commodity_type'     => $existing['commodity_type'],
        'quantity'           => (int)$existing['quantity'],
        'declared_weight_kg' => (float)$existing['declared_weight_kg'],
        'truck_plate'        => $existing['truck_plate'],
        'dock_slot'          => $existing['dock_slot'],
        'driver_name'        => $existing['driver_name'],
        'transporter_company'=> $existing['transporter_company'],
        'booking_code'       => $existing['booking_code'],
        'status'             => $existing['status'],
        'current_stage'      => (int)($existing['current_stage'] ?? 1),
        'created_at'         => $existing['created_at'],
        'message'            => "DATA SUDAH PERNAH DIINPUT: Kargo identik untuk armada {$existing['truck_plate']} ({$existing['description']}) sudah tersimpan di database dengan AWB {$existing['awb_number']} pada {$existing['created_at']}. Penyimpanan diblokir agar database tetap 1 baris!",
    ];
}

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

    $shipper = sanitizePlainText($input['shipper'] ?? '', 100) ?: 'PT Logistik Nusantara';
    $consignee = sanitizePlainText($input['consignee'] ?? '', 100) ?: 'Bali Distribution Center';
    $shipperAddress = sanitizePlainText($input['shipper_address'] ?? '', 250);
    $consigneeAddress = sanitizePlainText($input['consignee_address'] ?? '', 250);
    $requestedFlightId = sanitizePlainText($input['flight_id'] ?? '', 50);
    $selectedFlight = null;
    if ($requestedFlightId !== '') {
        $flStmt = $db->prepare("SELECT id, flight_number, airline, aircraft_type, origin, destination FROM flight_manifests WHERE id = ? LIMIT 1");
        $flStmt->execute([$requestedFlightId]);
        $selectedFlight = $flStmt->fetch() ?: null;
    }
    if (!$selectedFlight) {
        $flFallback = $db->query("SELECT id, flight_number, airline, aircraft_type, origin, destination FROM flight_manifests WHERE status IN ('OPEN','LOADING') ORDER BY departure_time ASC LIMIT 1");
        $selectedFlight = $flFallback->fetch() ?: null;
    }
    $description = sanitizePlainText($input['description'] ?? '', 255) ?: 'Pakaian & Tekstil Premium Ekspor';
    $validCommodities = ['GENERAL_CARGO', 'PERISHABLE', 'DANGEROUS_GOODS', 'VALUABLE', 'PHARMA'];
    $commodityType = in_array($input['commodity_type'] ?? '', $validCommodities, true) ? $input['commodity_type'] : 'GENERAL_CARGO';
    $quantity = max(1, min(100000, (int)($input['quantity'] ?? 50)));
    $declaredWeight = max(1.0, min(100000.0, (float)($input['declared_weight_kg'] ?? 350.0)));

    $driverName = sanitizePlainText($input['driver_name'] ?? '', 100) ?: 'Suryadi Pratama';
    $truckPlate = strtoupper(sanitizePlainText($input['truck_plate'] ?? '', 20)) ?: ('B ' . random_int(1000, 9999) . ' ' . chr(random_int(65, 90)) . chr(random_int(65, 90)));
    $transporterCompany = sanitizePlainText($input['transporter_company'] ?? '', 100) ?: 'PT Intermodal Logistik Sejahtera';
    $validDocks = ['DOCK-01', 'DOCK-02', 'DOCK-03'];
    $rawDockReq = strtoupper(trim((string)($input['dock_slot'] ?? 'AUTO')));
    $dock = in_array($rawDockReq, $validDocks, true) ? $rawDockReq : 'PENDING_TMS';
    $bookingCode = 'TAS-SLOT-' . random_int(1000, 9999);

    $isBatchMode = !empty($opts['is_batch']);
    // Pada input tunggal, TIDAK ada pilihan manual SUSPECT/CLEARED dari tombol UI; AI menentukan otomatis.
    $batchXrayHint = $isBatchMode && ($input['xray_result'] ?? '') === 'SUSPECT' ? 'SUSPECT' : 'CLEARED';
    $preGateProfile = trim((string)($input['pre_gate_profile'] ?? 'NORMAL_PREGATE'));
    $anomalyLabel = $input['pre_gate_anomaly_label'] ?? null;
    $simScaleWt = isset($input['simulated_scale_weight_kg']) && is_numeric($input['simulated_scale_weight_kg'])
        ? round((float)$input['simulated_scale_weight_kg'], 1)
        : null;
    $volumeCbm = isset($input['volume_cbm']) && is_numeric($input['volume_cbm']) && (float)$input['volume_cbm'] > 0
        ? round((float)$input['volume_cbm'], 2)
        : null;
    $batchId = $opts['batch_id'] ?? null;

    $gtin = sanitizePlainText($input['gtin'] ?? '', 20) ?: ('0899' . random_int(1000000000, 9999999999));
    $batchNo = sanitizePlainText($input['batch_no'] ?? '', 50) ?: ('LOT-' . strtoupper(substr($commodityType, 0, 3)) . '-' . random_int(1000, 9999));
    $rawExp = trim((string)($input['expiry_date'] ?? ''));
    $expiryDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawExp) ? $rawExp : date('Y-m-d', strtotime('+1 year'));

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
        'cargo_id'           => $cargoId,
        'awb'                => $awbNumber,
        'description'        => $description,
        'commodity_type'     => $commodityType,
        'quantity'           => $quantity,
        'declared_weight_kg' => $declaredWeight,
        'volume_cbm'         => $volumeCbm,
        'shipper'            => $shipper,
        'consignee'          => $consignee,
    ];
    if ($useFastFallback) {
        $agent = function_exists('avsecFallbackInspect') ? avsecFallbackInspect($cargoArrForAgent, $batchXrayHint, false) : null;
    } else {
        $agent = function_exists('avsecAgentInspect') ? avsecAgentInspect($cargoArrForAgent, $batchXrayHint, true) : null;
    }
    if ($agent && function_exists('saveAvsecDecision')) {
        saveAvsecDecision($db, $cargoId, $agent);
    }

    // Status X-Ray & Pre-Alert sepenuhnya ditentukan oleh hasil analisis otonom AI Agent
    $xrayScenario = ($agent && ($agent['decision'] ?? 'CLEARED') === 'SUSPECT') ? 'SUSPECT' : $batchXrayHint;
    $badDataDetected = !empty($agent['bad_data_detected']) || !empty($agent['mismatch']);
    if ($preGateProfile === 'NORMAL_PREGATE' && $xrayScenario === 'SUSPECT') {
        $preGateProfile = $badDataDetected ? 'ANOMALY_BAD_DATA_MANIFEST' : 'ANOMALY_UNDECLARED_DG';
        if (!$anomalyLabel) {
            $anomalyLabel = $agent['headline'] ?? 'Data tidak sesuai / terindikasi barang berbahaya oleh AI Agent';
        }
        $db->prepare("UPDATE truck_arrivals SET notes = ? WHERE id = ?")
           ->execute(['Pre-Gate TAS Booking (' . $preGateProfile . ')', $truckId]);
    }

    $idempKey = trim((string)($opts['idempotency_key'] ?? ''));
    if ($idempKey !== '') {
        $idempLogId = buildCargoInputIdempLogId($idempKey);
        $bcpAuditReq = [
            'event_type'        => 'BCP_PREGATE_IDEMPOTENT_CREATE',
            'idempotency_key'   => $idempKey,
            'offline_buffered'  => !empty($input['offline_buffered']),
            'offline_queued_at' => $input['offline_queued_at'] ?? null,
            'cargo_id'          => $cargoId,
            'awb_number'        => $awbNumber,
            'truck_plate'       => $truckPlate,
        ];
        $bcpAuditResp = [
            'status'       => '200_OK_CREATED_ONCE',
            'cargo_id'     => $cargoId,
            'awb_number'   => $awbNumber,
            'sscc'         => $sscc,
            'truck_plate'  => $truckPlate,
            'dock_slot'    => $dock,
            'booking_code' => $bookingCode,
            'xray_result'  => $xrayScenario,
        ];
        $stmtIdempLog = $db->prepare("
            INSERT INTO scan_logs (
                id, cargo_id, stage, stage_name, hardware_device,
                software_system, action, json_payload, response_payload,
                http_status, timestamp
            ) VALUES (?, ?, 1, 'Input Kargo Pre-Gate (BCP Idempotent)', 'Single-Entry Form / Edge Buffer', 'TMS & CMS Pre-Gate API', 'Anti-Duplicate Idempotent Create', ?, ?, 200, NOW())
        ");
        $stmtIdempLog->execute([
            $idempLogId,
            $cargoId,
            json_encode($bcpAuditReq, JSON_UNESCAPED_UNICODE),
            json_encode($bcpAuditResp, JSON_UNESCAPED_UNICODE),
        ]);
    }

    $db->commit();

    $masterPayload = syncCargoPayload($db, $cargoId, $xrayScenario, [
        'pre_gate_profile'          => $preGateProfile,
        'pre_gate_anomaly_label'    => $anomalyLabel,
        'pre_gate_batch_id'         => $batchId,
        'simulated_scale_weight_kg' => $simScaleWt,
        'volume_cbm'                => $volumeCbm,
        'shipper_address'           => $shipperAddress,
        'consignee_address'         => $consigneeAddress,
        'selected_flight_id'        => $selectedFlight['id'] ?? null,
        'selected_flight_number'    => $selectedFlight['flight_number'] ?? null,
        'selected_airline'          => $selectedFlight['airline'] ?? null,
        'selected_aircraft_type'    => $selectedFlight['aircraft_type'] ?? null,
        'selected_flight_origin'    => $selectedFlight['origin'] ?? null,
        'selected_flight_destination' => $selectedFlight['destination'] ?? null,
    ]);

    return [
        'success' => true,
        'idempotency_key' => $idempKey !== '' ? $idempKey : null,
        'idempotent_replay' => false,
        'duplicate_blocked' => false,
        'cargo_id' => $cargoId,
        'cargo_payload_id' => 'CMP-' . $cargoId,
        'payload' => $masterPayload,
        'awb_number' => $awbNumber,
        'sscc' => $sscc,
        'shipper' => $shipper,
        'consignee' => $consignee,
        'shipper_address' => $shipperAddress !== '' ? $shipperAddress : null,
        'consignee_address' => $consigneeAddress !== '' ? $consigneeAddress : null,
        'flight_id' => $selectedFlight['id'] ?? null,
        'flight_number' => $selectedFlight['flight_number'] ?? 'GA-707',
        'flight_origin' => $masterPayload['cargo_identity']['origin'] ?? ($selectedFlight['origin'] ?? 'CGK (Jakarta)'),
        'flight_destination' => $masterPayload['cargo_identity']['destination'] ?? ($selectedFlight['destination'] ?? 'DPS (Denpasar/Bali)'),
        'description' => $description,
        'commodity_type' => $commodityType,
        'declared_weight_kg' => $declaredWeight,
        'volume_cbm' => $masterPayload['cargo_identity']['volume_cbm'] ?? $volumeCbm,
        'is_heavy_cargo' => $masterPayload['cargo_identity']['is_heavy_cargo'] ?? false,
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
        'bad_data_detected' => $badDataDetected,
        'current_stage' => 1,
        'final_status' => 'REGISTERED',
        'pre_gate_status' => 'PRE_GATE_SCHEDULED',
        'pre_gate_profile' => $preGateProfile,
        'pre_gate_anomaly_label' => $anomalyLabel,
        'is_anomaly' => ($preGateProfile !== 'NORMAL_PREGATE' || $xrayScenario === 'SUSPECT'),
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
            'shipper_address' => 'Jl. Soekarno-Hatta No. 412, Bandung',
            'consignee' => 'Bali Resort Apparel Hub',
            'consignee_address' => 'Jl. Bypass Ngurah Rai No. 88, Denpasar',
            'flight_id' => 'FL-GA707-2026',
            'description' => 'Pakaian Jadi & Kain Katun Ekspor',
            'commodity_type' => 'GENERAL_CARGO',
            'quantity' => 40,
            'declared_weight_kg' => 320.0,
            'volume_cbm' => 1.35,
            'xray_result' => 'CLEARED',
            'pre_gate_profile' => 'NORMAL_PREGATE',
            'pre_gate_anomaly_label' => null,
            'simulated_scale_weight_kg' => 325.5
        ],
        [
            'shipper' => 'PT BioFarma Medika Jaya',
            'shipper_address' => 'Kawasan Industri Pulogadung Blok K-12, Jakarta Timur',
            'consignee' => 'RSUD Dr. Soetomo Cold Hub SUB',
            'consignee_address' => 'Jl. Mayjen Prof. Dr. Moestopo No. 6-8, Surabaya',
            'flight_id' => 'FL-GA712-2026',
            'description' => 'Vaksin & Reagen Klinis Cold-Chain (2-8C)',
            'commodity_type' => 'PHARMA',
            'quantity' => 18,
            'declared_weight_kg' => 125.0,
            'volume_cbm' => 1.05,
            'xray_result' => 'CLEARED',
            'pre_gate_profile' => 'NORMAL_PREGATE',
            'pre_gate_anomaly_label' => null,
            'simulated_scale_weight_kg' => 128.0
        ],
        [
            'shipper' => 'CV Agro Segar Nusantara',
            'shipper_address' => 'Jl. Muara Baru Ujung No. 27, Jakarta Utara',
            'consignee' => 'Singapore Fresh Market Pte Ltd',
            'consignee_address' => '18 Changi South Street 3, Singapore 486132',
            'flight_id' => 'FL-SQ801-2026',
            'description' => 'Fillet Ikan Tuna & Udang Segar Pendingin',
            'commodity_type' => 'PERISHABLE',
            'quantity' => 24,
            'declared_weight_kg' => 280.0,
            'volume_cbm' => 0.85,
            'xray_result' => 'CLEARED',
            'pre_gate_profile' => 'NORMAL_PREGATE',
            'pre_gate_anomaly_label' => null,
            'simulated_scale_weight_kg' => 274.8
        ],
        [
            'shipper' => 'PT Semikonduktor Cikarang',
            'shipper_address' => 'Kawasan Jababeka II Kav. C-9, Bekasi',
            'consignee' => 'Tokyo Avionics & Precision Hub',
            'consignee_address' => '2-14-1 Narita Cargo Terminal, Chiba, Japan',
            'flight_id' => 'FL-NH836-2026',
            'description' => 'Modul PCB Kontrol Presisi & Sensor Optik',
            'commodity_type' => 'VALUABLE',
            'quantity' => 12,
            'declared_weight_kg' => 110.0,
            'volume_cbm' => 0.45,
            'xray_result' => 'CLEARED',
            'pre_gate_profile' => 'NORMAL_PREGATE',
            'pre_gate_anomaly_label' => null,
            'simulated_scale_weight_kg' => 112.0
        ]
    ];

    $anomalyPool = [
        [
            'shipper' => 'CV Aneka Niaga Ekspres',
            'shipper_address' => 'Jl. Mangga Dua Raya No. 19, Jakarta Barat',
            'consignee' => 'Toko Jaya Abadi Makassar',
            'consignee_address' => 'Jl. Somba Opu No. 154, Makassar, Sulsel',
            'flight_id' => 'FL-JT890-2026',
            'description' => 'Kaos Katun & Kain Tekstil Ringan (Kepadatan Janggal)',
            'commodity_type' => 'GENERAL_CARGO',
            'quantity' => 15,
            'declared_weight_kg' => 780.0,
            'volume_cbm' => 0.35,
            'xray_result' => 'CLEARED',
            'pre_gate_profile' => 'ANOMALY_BAD_DATA_DENSITY',
            'pre_gate_anomaly_label' => 'Anomali Data Input: Kepadatan Ekstrem 2.228 kg/m³ vs Kain Ringan (Tahap 4 AVSEC)',
            'simulated_scale_weight_kg' => 785.0
        ],
        [
            'shipper' => 'PT Kimia Teknik Pratama',
            'shipper_address' => 'Jl. Raya Bekasi Km 21, Cakung, Jakarta',
            'consignee' => 'Gudang Distribusi Medan Kualanamu',
            'consignee_address' => 'Jl. Medan-Binjai Km 12, Deli Serdang, Sumut',
            'flight_id' => 'FL-ID751-2026',
            'description' => 'Aerosol Spray Pembersih & Baterai Lithium-Ion 18650 (Non-DGR)',
            'commodity_type' => 'GENERAL_CARGO',
            'quantity' => 25,
            'declared_weight_kg' => 240.0,
            'volume_cbm' => 0.65,
            'xray_result' => 'CLEARED',
            'pre_gate_profile' => 'ANOMALY_UNDECLARED_DG',
            'pre_gate_anomaly_label' => 'Dangerous Goods Tak Terdeklarasi di Manifes (Tahap 4 AVSEC)',
            'simulated_scale_weight_kg' => 244.0
        ],
        [
            'shipper' => 'PT Logistik Elektronik Barat',
            'shipper_address' => 'Jl. Daan Mogot Km 14, Tangerang',
            'consignee' => 'Kuala Lumpur Audio Distribution Sdn Bhd',
            'consignee_address' => 'Free Commercial Zone KLIA, Sepang, Malaysia',
            'flight_id' => 'FL-MH720-2026',
            'description' => 'Perangkat Audio & Amplifier Komersial',
            'commodity_type' => 'GENERAL_CARGO',
            'quantity' => 20,
            'declared_weight_kg' => 300.0,
            'volume_cbm' => 0.85,
            'xray_result' => 'CLEARED',
            'pre_gate_profile' => 'ANOMALY_WEIGHT_DISCREPANCY',
            'pre_gate_anomaly_label' => 'Deviasi Berat Timbangan +18.3% > IATA ±5% (Tahap 5 e-CCA)',
            'simulated_scale_weight_kg' => 355.0
        ],
        [
            'shipper' => 'PT Baja Industri Surabaya',
            'shipper_address' => 'Kawasan Industri Cikupa Mas, Tangerang',
            'consignee' => 'Proyek Infrastruktur Nusa Dua',
            'consignee_address' => 'Kawasan ITDC Lot N-4, Nusa Dua, Bali',
            'flight_id' => 'FL-GA707-2026',
            'description' => 'Komponen Turbin Heavy-Duty & Valve Tekanan',
            'commodity_type' => 'GENERAL_CARGO',
            'quantity' => 8,
            'declared_weight_kg' => 1640.0,
            'volume_cbm' => 2.80,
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
        $item['dock_slot'] = 'PENDING_TMS';
    }
    unset($item);

    return $combined;
}

try {
    $actionMode = (string)($input['action'] ?? 'single');

    if ($actionMode !== 'generate_batch' && !empty($input['simulate_server_error'])) {
        jsonResponse([
            'success'                => false,
            'simulated_error'        => true,
            'bcp_fallback_recommended'=> true,
            'error_code'             => 'HTTP_503_BCP_SIMULATION',
            'message'                => 'SIMULASI WEB ERROR (HTTP 503): Server CMS/TMS pusat tidak dapat dijangkau. Data dialihkan ke Antrean Offline Browser (RPO=0).'
        ], 503);
    }

    $idempKey = trim((string)($_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? ($input['idempotency_key'] ?? '')));
    if (strlen($idempKey) > 100) {
        $idempKey = substr($idempKey, 0, 100);
    }

    if ($actionMode === 'generate_batch') {
        $count = max(2, min(10, (int)($input['count'] ?? 5)));
        $batchId = 'BATCH-PG-' . date('YmdHis');
        $templates = buildPreGateBatchTemplates($count);

        $created = [];
        $normalCount = 0;
        $anomalyCount = 0;

        foreach ($templates as $idx => $tpl) {
            $itemRes = createSinglePreGateCargo($db, $tpl, [
                'seq_index' => $idx + 1,
                'batch_id' => $batchId,
                'is_batch' => true,
                'use_fast_fallback' => true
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

    $allowDuplicate = !empty($input['allow_duplicate']);
    $contentSig = normalizeCargoContentSignature($input);

    $lockName = '';
    $lockAcquired = false;
    if (!$allowDuplicate && $contentSig['complete']) {
        $lockName = 'ac_dup_' . substr($contentSig['hash'], 0, 32);
    } elseif ($idempKey !== '') {
        $lockName = 'ac_inp_' . substr(hash('sha256', $idempKey), 0, 32);
    }
    if ($lockName !== '') {
        try {
            $lockStmt = $db->prepare('SELECT GET_LOCK(?, 8)');
            $lockStmt->execute([$lockName]);
            $lockAcquired = ((int)$lockStmt->fetchColumn() === 1);
        } catch (Throwable $e) {
            $lockAcquired = false;
        }
    }

    $replayResponse = null;
    $duplicateContentResponse = null;
    $createdSingle = null;
    try {
        if ($idempKey !== '') {
            $replayResponse = findIdempotentCargoReplay($db, $idempKey);
        }

        if ($replayResponse === null && !$allowDuplicate) {
            $duplicateContentResponse = findDuplicateCargoByContent($db, $input, $idempKey);
        }

        if ($replayResponse === null && $duplicateContentResponse === null) {
            try {
                $createdSingle = createSinglePreGateCargo($db, $input, [
                    'seq_index' => 0,
                    'is_batch' => false,
                    'idempotency_key' => $idempKey
                ]);
            } catch (PDOException $pdoEx) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                if ($idempKey !== '' && ($pdoEx->getCode() === '23000' || strpos($pdoEx->getMessage(), 'Duplicate entry') !== false)) {
                    $replayResponse = findIdempotentCargoReplay($db, $idempKey);
                }
                if ($replayResponse === null) {
                    throw $pdoEx;
                }
            }
        }
    } finally {
        if ($lockAcquired && $lockName !== '') {
            try {
                $relStmt = $db->prepare('SELECT RELEASE_LOCK(?)');
                $relStmt->execute([$lockName]);
                $relStmt->fetchColumn();
            } catch (Throwable $e) {
                // Advisory lock auto-releases when DB connection closes
            }
        }
    }

    if ($replayResponse !== null) {
        jsonResponse($replayResponse, 200);
    }

    if ($duplicateContentResponse !== null) {
        jsonResponse($duplicateContentResponse, 409);
    }

    $createdSingle['message'] = ($createdSingle['xray_result'] === 'SUSPECT')
        ? 'PERINGATAN AI AGENT: Terindikasi data buruk / ketidaksesuaian / barang berbahaya (SUSPECT). Kargo ditandai untuk Ruang Karantina Zone 3B.'
        : 'Data kargo terverifikasi aman (CLEARED) oleh AI Agent Hybrid dan otomatis tersinkronisasi ke Dashboard TMS tanpa re-entry.';
    jsonResponse($createdSingle);

} catch (Exception $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    jsonResponse(['success' => false, 'message' => getSafeErrorMessage($e)], 500);
}
