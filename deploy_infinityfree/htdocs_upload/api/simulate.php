<?php
// api/simulate.php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/cargo_payload.php';
require_once __DIR__ . '/../config/avsec_agent.php';
require_once __DIR__ . '/../config/loadmaster_agent.php';

$method = $_SERVER['REQUEST_METHOD'];
if ($method !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Only POST allowed'], 405);
}

$input = json_decode(file_get_contents('php://input'), true) ?: [];
$cargoId = $input['cargo_id'] ?? '';
$targetStage = (int)($input['stage'] ?? 0);
$actionType = $input['action'] ?? 'advance'; // 'advance' | 'auto_run' | 'force_suspect' | 'simulate_exception' | 'load_aircraft_slot' | 'aircraft_depart' | 'aircraft_new_flight'
$idempKey = trim((string)($_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? ($input['idempotency_key'] ?? '')));

$db = getDb();

if ($actionType === 'load_aircraft_slot') {
    ensureAircraftHoldSchema($db);
    $slotRes = assignCargoToAircraftHoldSlot($db, [
        'cargo_id'       => $cargoId ?: null,
        'uld_code'       => $input['uld_code'] ?? '',
        'awb_number'     => $input['awb_number'] ?? ('126-' . random_int(10000000, 99999999)),
        'description'    => $input['description'] ?? 'Kargo Kontainer ULD Boeing 777F',
        'weight_kg'      => (float)($input['weight_kg'] ?? 450.0),
        'is_demo'        => !empty($input['is_demo']),
        'reject_if_full' => !empty($input['reject_if_full']),
    ]);
    jsonResponse([
        'success'        => empty($slotRes['full']),
        'full'           => !empty($slotRes['full']),
        'already_stowed' => !empty($slotRes['already_stowed']),
        'slot_no'        => $slotRes['slot_no'] ?? null,
        'slot_code'      => $slotRes['slot_code'] ?? null,
        'aircraft_hold'  => $slotRes['aircraft_hold'] ?? getActiveAircraftHoldState($db),
        'message'        => !empty($slotRes['full']) ? 'Palka pesawat aktif sudah penuh (6/6 ULD).' : 'ULD tersimpan ke slot palka pesawat aktif.',
    ]);
}

if ($actionType === 'aircraft_depart' || $actionType === 'aircraft_new_flight') {
    $holdState = departActiveAircraftFlight($db, true);
    jsonResponse([
        'success'       => true,
        'aircraft_hold' => $holdState,
        'message'       => ($actionType === 'aircraft_depart')
            ? 'Penerbangan telah berangkat (DEPARTED). Pesawat Boeing 777F kosong baru siap di Stand 12R (0/6 ULD).'
            : 'Pesawat Boeing 777F baru dibuka di Stand 12R (0/6 ULD).',
    ]);
}

if (!$cargoId) {
    jsonResponse(['success' => false, 'message' => 'Cargo ID is required'], 400);
}

// Real Idempotency-Key Guard (Mencegah duplicate write / double weight calculation)
if ($idempKey !== '' && in_array($actionType, ['advance', 'force_suspect'], true)) {
    $idempLogId = 'LOG-IDEMP-' . substr(hash('sha256', $idempKey), 0, 20);
    $stmtIdemp = $db->prepare("SELECT id, cargo_id, stage, response_payload, http_status, timestamp FROM scan_logs WHERE id = ? LIMIT 1");
    $stmtIdemp->execute([$idempLogId]);
    $cachedLog = $stmtIdemp->fetch();
    if ($cachedLog) {
        $stmtNow = $db->prepare("
            SELECT c.*, u.uld_code, u.uld_type, u.compartment, f.flight_number
            FROM cargo_shipments c
            LEFT JOIN uld_containers u ON c.uld_id = u.id
            LEFT JOIN flight_manifests f ON u.flight_id = f.id
            WHERE c.id = ?
        ");
        $stmtNow->execute([$cargoId]);
        $cargoSnapshot = $stmtNow->fetch();
        jsonResponse([
            'success' => true,
            'idempotent_replay' => true,
            'idempotency_key' => $idempKey,
            'log_id' => $cachedLog['id'],
            'cached_at' => $cachedLog['timestamp'],
            'stage' => (int)$cachedLog['stage'],
            'cargo' => $cargoSnapshot,
            'cached_response' => json_decode($cachedLog['response_payload'], true),
            'message' => 'IDEMPOTENT REPLAY DETECTED: Permintaan dengan Idempotency-Key ini sudah dieksekusi sebelumnya pada ' . $cachedLog['timestamp'] . '. DB write & penambahan berat dilewati (Zero Duplicate Weight)!'
        ]);
    }
    $input['_idemp_log_id'] = $idempLogId;
    $input['_idemp_key'] = $idempKey;
}

try {
    // Ambil data kargo saat ini
    $stmt = $db->prepare("
        SELECT c.*, t.truck_plate, t.driver_name, t.dock_slot
        FROM cargo_shipments c
        LEFT JOIN truck_arrivals t ON c.truck_arrival_id = t.id
        WHERE c.id = ?
    ");
    $stmt->execute([$cargoId]);
    $cargo = $stmt->fetch();

    if (!$cargo) {
        jsonResponse(['success' => false, 'message' => 'Cargo not found'], 404);
    }

    if ($actionType === 'simulate_exception') {
        $scenario = (string)($input['scenario'] ?? 'barcode_noread');
        $resExc = executeResilienceScenario($db, $cargo, $scenario);
        jsonResponse($resExc);
    } elseif ($actionType === 'auto_run') {
        if ($cargo['status'] === 'RETURNED_TO_TRUCK') {
            $rejStage = max(4, (int)($cargo['current_stage'] ?? 4));
            jsonResponse([
                'success' => false,
                'already_returned' => true,
                'rejected_at_stage' => $rejStage,
                'message' => "Kargo ini telah ditolak di Tahap {$rejStage} dan dikembalikan ke armada truk semula (" . ($cargo['truck_plate'] ?? 'Truk Pengangkut') . "). Alur kargo ini sudah selesai; silakan lanjut verifikasi truk lain.",
                'cargo' => $cargo
            ]);
        }
        if ($cargo['status'] === 'SUSPECT') {
            jsonResponse([
                'success' => false,
                'message' => 'Kargo ini berstatus SUSPECT dan terkunci di Ruang Karantina AVSEC (Tahap 4). Selesaikan pemeriksaan sekunder (Rilis atau Kembalikan ke Truk) di Tahap 4.',
                'cargo' => $cargo
            ]);
        }
        // Jalankan dari stage aktif sampai stage 7 secara berurutan
        $results = [];
        $startStage = ($cargo['status'] === 'LOADED') ? 1 : max(1, (int)$cargo['current_stage']);
        $failedMessage = null;
        $failedResult = null;
        for ($s = $startStage; $s <= 7; $s++) {
            $stepOpts = $input;
            if ($s === 3) {
                $stepOpts['skip_auto_avsec'] = true;
            }
            $res = executeStage($db, $cargoId, $s, 'AUTO', $stepOpts);
            $results[] = $res;
            if (!$res['success']) {
                $failedMessage = $res['message'] ?? 'Simulasi terhenti pada tahap ' . $s;
                $failedResult = $res;
                break;
            }
            $stAfter = $res['cargo']['status'] ?? '';
            if (in_array($stAfter, ['SUSPECT', 'RETURNED_TO_TRUCK'], true)) {
                break;
            }
        }
        $stmtFetch = $db->prepare("
            SELECT c.*, t.truck_plate, t.dock_slot, t.driver_name, t.transporter_company, t.booking_code, t.arrival_time, t.status as truck_status
            FROM cargo_shipments c
            LEFT JOIN truck_arrivals t ON c.truck_arrival_id = t.id
            WHERE c.id = ?
        ");
        $stmtFetch->execute([$cargoId]);
        $finalCargo = $stmtFetch->fetch();
        $finalPayload = syncCargoPayload($db, $cargoId);
        $latestLoadmaster = getLatestLoadmasterDecision($db, $cargoId);
        $uldsList = $db->query("
            SELECT u.*, f.flight_number
            FROM uld_containers u
            LEFT JOIN flight_manifests f ON u.flight_id = f.id
            ORDER BY u.id ASC
        ")->fetchAll();

        if ($failedMessage !== null) {
            jsonResponse([
                'success'               => false,
                'message'               => $failedMessage,
                'overload'              => !empty($failedResult['overload']),
                'allow_return_to_truck' => !empty($failedResult['allow_return_to_truck']) || !empty($failedResult['overload']),
                'failed_stage'          => $failedResult['stage'] ?? ($finalCargo['current_stage'] ?? null),
                'cargo'                 => $finalCargo,
                'payload'               => $finalPayload,
                'loadmaster_agent'      => $latestLoadmaster,
                'ulds'                  => $uldsList,
                'history'               => $results
            ]);
        }

        $autoDoneMsg = 'SELESAI & TERKIRIM: Auto-run simulasi selesai hingga Tahap 7 (LOADED). Kargo dimuat & Electronic Loadsheet resmi telah terkirim ke kokpit & Flight Ops!';
        if (($finalCargo['status'] ?? '') === 'SUSPECT') {
            $autoDoneMsg = 'Auto-run dihentikan di Tahap 4 (AVSEC): AI Agent mendeteksi potensi Dangerous Goods dan mengunci kargo di Ruang Karantina.';
        } elseif (($finalCargo['status'] ?? '') === 'RETURNED_TO_TRUCK') {
            $autoDoneMsg = 'Auto-run berhenti di Tahap ' . max(4, (int)($finalCargo['current_stage'] ?? 4)) . ': Kargo ditolak dan dikembalikan ke armada truk semula.';
        }

        jsonResponse([
            'success'          => true,
            'message'          => $autoDoneMsg,
            'cargo'            => $finalCargo,
            'payload'          => $finalPayload,
            'loadmaster_agent' => $latestLoadmaster,
            'ulds'             => $uldsList,
            'history'          => $results
        ]);
    } else {
        // Jalankan single stage tertentu — dukung keputusan Stage 4/5/6 ('AUTO', 'RELEASE', 'RETURN_TO_TRUCK')
        $rawDecision = strtoupper(trim((string)($input['avsec_decision'] ?? ($input['load_decision'] ?? 'AUTO'))));
        $suspectParam = in_array($rawDecision, ['RELEASE', 'RETURN_TO_TRUCK'], true) ? $rawDecision : 'AUTO';
        $stageToRun = ($targetStage > 0) ? $targetStage : ($cargo['current_stage'] + 1);

        $res = executeStage($db, $cargoId, $stageToRun, $suspectParam, $input);
        jsonResponse($res);
    }

} catch (Exception $e) {
    jsonResponse(['success' => false, 'message' => getSafeErrorMessage($e)], 500);
}

/**
 * Pastikan kolom ENUM status & xray_result mencakup 'RETURNED_TO_TRUCK' dan 'ARRIVED'
 * agar DB lama yang dibuat sebelum pembaruan skema tidak memotong status menjadi string kosong.
 */
function ensureReturnedToTruckEnumSchema(PDO $db): void {
    static $checked = false;
    if ($checked) return;
    $checked = true;
    if (php_sapi_name() !== 'cli' && session_status() === PHP_SESSION_ACTIVE && !empty($_SESSION['_ac_schema_cache']['retur_enum'])) {
        return;
    }
    try {
        $colCargo = $db->query("SHOW COLUMNS FROM cargo_shipments LIKE 'status'")->fetch();
        $typeCargo = $colCargo['Type'] ?? '';
        if ($typeCargo !== '' && stripos($typeCargo, 'RETURNED_TO_TRUCK') === false) {
            $db->exec("ALTER TABLE cargo_shipments MODIFY COLUMN status ENUM('REGISTERED','ARRIVED','SCANNED','SECURITY_CHECK','CLEARED','SUSPECT','RETURNED_TO_TRUCK','WEIGHED','ALLOCATED','LOADED') NOT NULL DEFAULT 'REGISTERED'");
        }
        $colSec = $db->query("SHOW COLUMNS FROM security_checks LIKE 'xray_result'")->fetch();
        $typeSec = $colSec['Type'] ?? '';
        if ($typeSec !== '' && stripos($typeSec, 'RETURNED_TO_TRUCK') === false) {
            $db->exec("ALTER TABLE security_checks MODIFY COLUMN xray_result ENUM('CLEARED','SUSPECT','RETURNED_TO_TRUCK') NOT NULL DEFAULT 'CLEARED'");
        }
        if (php_sapi_name() !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION['_ac_schema_cache']['retur_enum'] = true;
        }
    } catch (Throwable $e) {
        // Biarkan lanjut bila hak DDL dibatasi; schema.sql sudah mendukung nilai lengkap.
    }
}

/**
 * Finalisasi penolakan & pengembalian kargo ke armada truk asal di Tahap 4, 5, atau 6.
 * Menjaga current_stage tepat pada titik penolakan, melepas slot dock truk, dan menghasilkan metadata retur.
 */
function finalizeCargoReturnToTruck(PDO $db, array $cargo, int $rejectStage, array $input, array $opts = []): array {
    $cargoId = (string)$cargo['id'];
    $defaultReasons = [
        4 => 'Kargo dinilai tidak layak dimuat ke pesawat (hasil pemeriksaan sekunder AVSEC)',
        5 => 'Berat aktual kargo di Smart Floor Scale melebihi batas aman ULD / tidak memenuhi kriteria muat pesawat',
        6 => 'Kargo ditolak saat ULD Build-Up karena beban melebihi batas struktural kontainer (Overload)'
    ];
    $rejectReason = trim((string)($input['reject_reason'] ?? ''));
    if ($rejectReason === '') {
        $rejectReason = $defaultReasons[$rejectStage] ?? 'Kargo tidak layak muat dan dikembalikan ke truk pengangkut';
    }
    $rejectNote = trim((string)($input['reject_note'] ?? ''));
    $prefix = ($rejectStage === 4) ? 'REJ-AVSEC-' : 'REJ-LM-';
    $rejectionReceiptNo = $prefix . date('Ymd') . '-' . substr(strtoupper(md5($cargoId . '-' . $rejectStage)), 0, 5);
    $rejectedAtIso = date('c');

    if (array_key_exists('actual_weight_kg', $opts) && $opts['actual_weight_kg'] !== null) {
        $updCargo = $db->prepare("
            UPDATE cargo_shipments
            SET current_stage = ?, status = 'RETURNED_TO_TRUCK', uld_id = NULL, actual_weight_kg = ?
            WHERE id = ?
        ");
        $updCargo->execute([$rejectStage, (float)$opts['actual_weight_kg'], $cargoId]);
    } else {
        $updCargo = $db->prepare("
            UPDATE cargo_shipments
            SET current_stage = ?, status = 'RETURNED_TO_TRUCK', uld_id = NULL
            WHERE id = ?
        ");
        $updCargo->execute([$rejectStage, $cargoId]);
    }

    if (!empty($cargo['truck_arrival_id'])) {
        $existingNotes = trim((string)($cargo['truck_notes'] ?? ''));
        $tagNote = "[RETUR TAHAP {$rejectStage}] {$rejectionReceiptNo}: {$rejectReason}";
        $newTruckNotes = $existingNotes !== ''
            ? (strpos($existingNotes, $rejectionReceiptNo) === false ? ($existingNotes . "\n" . $tagNote) : $existingNotes)
            : $tagNote;
        $updTruck = $db->prepare("
            UPDATE truck_arrivals
            SET status = 'COMPLETED', notes = ?
            WHERE id = ?
        ");
        $updTruck->execute([$newTruckNotes, $cargo['truck_arrival_id']]);
    }

    return [
        'rejected_at_stage'    => $rejectStage,
        'rejection_reason'     => $rejectReason,
        'rejection_receipt_no' => $rejectionReceiptNo,
        'rejection_note'       => $rejectNote !== '' ? $rejectNote : null,
        'rejected_at_time'     => $rejectedAtIso
    ];
}

/**
 * Eksekutor Tiap Tahapan Simulasi (Zero Re-entry Architecture)
 */
function executeStage($db, $cargoId, $stage, $avsecDecision = 'CLEARED', $options = []) {
    $input = $options;
    $GLOBALS['active_idemp_log_id'] = ($input['_idemp_log_id'] ?? null);
    $stmt = $db->prepare("
        SELECT c.*,
               t.truck_plate, t.driver_name, t.transporter_company, t.dock_slot, t.booking_code, t.arrival_time, t.status AS truck_status, t.notes AS truck_notes,
               u.uld_code, u.uld_type, u.compartment,
               f.flight_number, f.aircraft_type, f.destination AS flight_destination
        FROM cargo_shipments c
        LEFT JOIN truck_arrivals t ON c.truck_arrival_id = t.id
        LEFT JOIN uld_containers u ON c.uld_id = u.id
        LEFT JOIN flight_manifests f ON u.flight_id = f.id
        WHERE c.id = ?
    ");
    $stmt->execute([$cargoId]);
    $cargo = $stmt->fetch();

    if (!$cargo) {
        return ['success' => false, 'message' => 'Cargo not found'];
    }

    // Cek jika sudah ditolak & dikembalikan ke truk pada tahap 4, 5, atau 6 (berhenti permanen)
    $currStageNow = max(1, (int)$cargo['current_stage']);
    if ($cargo['status'] === 'RETURNED_TO_TRUCK') {
        $stageOriginLabel = $currStageNow >= 6
            ? 'Tahap 6 (Build-Up ULD / Loadmaster)'
            : ($currStageNow === 5 ? 'Tahap 5 (Penimbangan Smart Scale)' : 'Tahap 4 (AVSEC X-Ray)');
        return [
            'success' => false,
            'already_returned' => true,
            'rejected_at_stage' => $currStageNow,
            'message' => "Kargo ini telah ditolak pada {$stageOriginLabel} dan dikembalikan ke armada truk semula (" . ($cargo['truck_plate'] ?? 'Truk Pengangkut') . "). Alur kargo ini sudah selesai; silakan lanjut ke truk berikutnya.",
            'cargo' => $cargo
        ];
    }
    if ($cargo['status'] === 'SUSPECT') {
        if ($stage > 4) {
            return [
                'success' => false,
                'message' => 'Kargo ini berstatus SUSPECT di AVSEC (Tahap 4). Kargo dikunci di Ruang Khusus Karantina dan memerlukan pemeriksaan fisik sekunder sebelum dapat dilanjutkan.'
            ];
        }
        if ($stage < 4) {
            return [
                'success' => false,
                'message' => 'Kargo ini sedang terkunci di Ruang Karantina AVSEC (Tahap 4). Selesaikan pemeriksaan sekunder (Rilis atau Tolak & Kembalikan ke Truk) di Tahap 4.'
            ];
        }
    }
    if ($cargo['status'] === 'LOADED' && $avsecDecision === 'RETURN_TO_TRUCK') {
        return [
            'success' => false,
            'message' => 'Kargo sudah dimuat ke pesawat (LOADED) dan tidak dapat dikembalikan ke truk di jalur terminal.'
        ];
    }

    ensureCargoPayloadColumn($db); // Pastikan kolom ada sebelum transaksi dimulai
    if ((int)$stage >= 4) {
        ensureReturnedToTruckEnumSchema($db); // DDL sebelum transaksi dimulai
    }
    if ((int)$stage === 4) {
        ensureAvsecDecisionTable($db); // DDL sebelum transaksi dimulai
    }
    if ((int)$stage === 5 || (int)$stage === 6) {
        ensureLoadmasterDecisionTable($db); // DDL sebelum transaksi dimulai
    }
    if ((int)$stage === 7) {
        ensureAircraftHoldSchema($db); // DDL sebelum transaksi dimulai
    }

    // Validasi urutan tahapan agar tetap linear (tidak melompati tahap yang belum selesai)
    $currentStageInt = max(1, (int)$cargo['current_stage']);
    if ($stage > $currentStageInt && $cargo['status'] !== 'LOADED') {
        return [
            'success' => false,
            'message' => "Tahap {$stage} belum dapat diproses. Silakan selesaikan Tahap {$currentStageInt} terlebih dahulu."
        ];
    }

    $pendingPayloadMeta = [];
    $stageResponseExtras = [];

    $db->beginTransaction();

    try {
        switch ($stage) {
            case 1: // TAHAP 1: Verifikasi Kedatangan Truk, Scan Gate (ANPR/TAS) & Auto-Alokasi Dock TMS
                $truckId = $cargo['truck_arrival_id'];
                $commodityType1 = (string)($cargo['commodity_type'] ?? 'GENERAL_CARGO');

                if ($truckId) {
                    $truckPlate = $cargo['truck_plate'] ?: 'B 9482 KXT';
                    $driverName = $cargo['driver_name'] ?: 'Bambang Supriyanto';
                    $transporter = $cargo['transporter_company'] ?: 'PT Intermodal Logistik Sejahtera';
                    $bookingCode = $cargo['booking_code'] ?: ('TAS-SLOT-' . rand(1000, 9999));

                    $allocInfo = allocateTmsGateDock($db, (string)$truckId, $commodityType1, $cargo['dock_slot'] ?? null);
                    $dockSlot = $allocInfo['assigned_dock'];

                    $stmtUpdateTruck = $db->prepare("
                        UPDATE truck_arrivals
                        SET dock_slot = ?,
                            status = CASE WHEN status = 'SCHEDULED' THEN 'ARRIVED' ELSE status END,
                            arrival_time = CASE WHEN status = 'SCHEDULED' THEN NOW() ELSE arrival_time END
                        WHERE id = ?
                    ");
                    $stmtUpdateTruck->execute([$dockSlot, $truckId]);
                } else {
                    // Fallback aman jika ada kargo lama tanpa truck_arrival_id (tanpa menimpa data kargo)
                    $truckId = 'TRK-' . date('Ymd-His') . '-' . rand(10, 99);
                    $truckPlate = 'B 9482 KXT';
                    $driverName = 'Bambang Supriyanto';
                    $transporter = 'PT Indotruck Multimoda Logistik';
                    $allocInfo = allocateTmsGateDock($db, $truckId, $commodityType1, null);
                    $dockSlot = $allocInfo['assigned_dock'];
                    $bookingCode = 'TAS-SLOT-' . rand(1000, 9999);

                    $db->prepare("
                        INSERT INTO truck_arrivals (id, truck_plate, driver_name, transporter_company, dock_slot, booking_code, arrival_time, status)
                        VALUES (?, ?, ?, ?, ?, ?, NOW(), 'ARRIVED')
                    ")->execute([$truckId, $truckPlate, $driverName, $transporter, $dockSlot, $bookingCode]);

                    $db->prepare("UPDATE cargo_shipments SET truck_arrival_id = ? WHERE id = ?")->execute([$truckId, $cargoId]);
                }

                // Majukan tahap ke 2 (status ARRIVED) TANPA mengubah/menimpa data master kargo
                $updateCargo = $db->prepare("
                    UPDATE cargo_shipments
                    SET current_stage = CASE WHEN current_stage < 2 THEN 2 ELSE current_stage END,
                        status = CASE WHEN current_stage <= 1 OR status = 'REGISTERED' THEN 'ARRIVED' ELSE status END
                    WHERE id = ?
                ");
                $updateCargo->execute([$cargoId]);

                $stmtTruckRow = $db->prepare("SELECT id, truck_plate, driver_name, transporter_company, dock_slot, booking_code, arrival_time, status FROM truck_arrivals WHERE id = ?");
                $stmtTruckRow->execute([$truckId]);
                $verifiedTruck = $stmtTruckRow->fetch();

                $newTruckRecord = $verifiedTruck ?: [
                    'id' => $truckId,
                    'truck_plate' => $truckPlate,
                    'driver_name' => $driverName,
                    'transporter_company' => $transporter,
                    'dock_slot' => $dockSlot,
                    'booking_code' => $bookingCode,
                    'arrival_time' => date('Y-m-d H:i:s'),
                    'status' => 'ARRIVED'
                ];

                $driverDispatchInstruction = [
                    'vms_gate_board' => $newTruckRecord['truck_plate'] . ' -> ' . $newTruckRecord['dock_slot'],
                    'booking_code' => $newTruckRecord['booking_code'],
                    'assigned_dock' => $newTruckRecord['dock_slot'],
                    'allocation_mode' => $allocInfo['mode'] ?? 'AUTO_TMS_FREE_DOCK',
                    'occupied_docks' => $allocInfo['occupied_docks'] ?? [],
                    'free_docks_before_checkin' => $allocInfo['free_docks'] ?? [],
                    'driver_notification' => 'Gerbang terbuka (ANPR + TAS). Silakan masuk ke ' . $newTruckRecord['dock_slot'] . '.'
                ];

                // Payload Stage 1 HANYA berisi data yang dibutuhkan oleh TMS (Zero Re-entry & Data Minimization)
                $jsonPayload = [
                    "cargo_payload_id" => "CMP-" . $cargoId,
                    "event_type" => "TMS_TRUCK_GATE_CHECKIN",
                    "data_source" => "SINGLE_ENTRY_PREGATE_TAS (ZERO_REENTRY)",
                    "filtered_domain" => "TMS_TRANSPORT_AND_DOCK_ONLY",
                    "truck_id" => $truckId,
                    "truck_plate" => $newTruckRecord['truck_plate'],
                    "driver_name" => $newTruckRecord['driver_name'],
                    "transporter_company" => $newTruckRecord['transporter_company'],
                    "assigned_dock" => $newTruckRecord['dock_slot'],
                    "dock_allocation_mode" => $allocInfo['mode'] ?? 'AUTO_TMS_FREE_DOCK',
                    "booking_code" => $newTruckRecord['booking_code'],
                    "arrival_time" => $newTruckRecord['arrival_time'],
                    "tas_booking_status" => "CONFIRMED_VALID_TIMESLOT",
                    "gate_barrier_status" => "BARRIER_OPENED",
                    "driver_dispatch_instruction" => $driverDispatchInstruction,
                    "hardware_specs" => [
                        "rfid_anpr_gate_reader" => "TMS UHF Long-Range RFID + ANPR Camera Gate",
                        "vms_driver_led_board" => "Overhead Gate VMS LED Board (" . $newTruckRecord['truck_plate'] . " -> " . $newTruckRecord['dock_slot'] . ")",
                        "barrier_gate" => "High-Speed Boom Barrier (1.2s opening speed)",
                        "dock_leveler" => "Hydraulic Pit Leveler 10-Ton Capacity"
                    ],
                    "timestamp" => date('c')
                ];

                $responsePayload = [
                    "status" => "200_OK",
                    "message" => "Truk " . $newTruckRecord['truck_plate'] . " (" . $newTruckRecord['driver_name'] . ") terverifikasi di Gerbang TMS (" . ($allocInfo['mode'] ?? 'AUTO_TMS_FREE_DOCK') . ") & diarahkan via VMS LED ke " . $newTruckRecord['dock_slot'],
                    "assigned_dock" => $newTruckRecord['dock_slot'],
                    "vms_gate_board" => $driverDispatchInstruction['vms_gate_board'],
                    "driver_dispatch_instruction" => $driverDispatchInstruction,
                    "tms_pass_token" => "TAS-TOKEN-" . strtoupper(bin2hex(random_bytes(4))),
                    "next_stage" => "CMS_AIDC_JSON_INGEST"
                ];

                logTransaction($db, $cargoId, 1, "Kedatangan Truk & Alokasi Dock TMS (ANPR/VMS)", "TMS ANPR/RFID Gate & LED VMS Display", "Intermodal TMS / Truck Appointment System (TAS)", "Verifikasi Gate Otomatis & Instruksi LED Dock untuk Supir", $jsonPayload, $responsePayload, 200, $input['_idemp_log_id'] ?? null);
                break;

            case 2: // TAHAP 2: Pemindaian Data Inbound (JSON Ingestion)
                $scanTime = date('Y-m-d H:i:s');
                if (!empty($cargo['truck_arrival_id'])) {
                    $db->prepare("UPDATE truck_arrivals SET status = 'UNLOADING' WHERE id = ? AND status IN ('SCHEDULED', 'ARRIVED')")
                       ->execute([$cargo['truck_arrival_id']]);
                }

                $update = $db->prepare("
                    UPDATE cargo_shipments 
                    SET current_stage = CASE WHEN current_stage < 3 THEN 3 ELSE current_stage END,
                        status = CASE WHEN current_stage <= 2 OR status IN ('REGISTERED', 'ARRIVED') THEN 'SCANNED' ELSE status END,
                        scan_time = ? 
                    WHERE id = ?
                ");
                $update->execute([$scanTime, $cargoId]);

                $jsonPayload = [
                    "cargo_payload_id" => "CMP-" . $cargoId,
                    "master_sscc" => $cargo['sscc'],
                    "event_type" => "AIDC_INBOUND_JSON_INGEST",
                    "device_id" => "EDGE-AIDC-SCANNER-01",
                    "stream_protocol" => "GS1_DIGITAL_LINK_JSON / REST_MQTT",
                    "edge_telemetry" => [
                        "conveyor_speed" => "2.5 m/s",
                        "carrier_freq" => "865.7 MHz (EPC Gen2 TDS 2.0)",
                        "rssi_dbm" => -41.5,
                        "confidence" => "99.98%"
                    ],
                    "gs1_data" => [
                        "ai_00_sscc" => $cargo['sscc'],
                        "ai_01_gtin" => $cargo['gtin'],
                        "ai_10_batch_no" => $cargo['batch_no'],
                        "ai_17_expiry_date" => $cargo['expiry_date'],
                        "quantity_koli" => (int)$cargo['quantity'],
                        "declared_weight_kg" => (float)$cargo['declared_weight_kg']
                    ],
                    "ingested_at" => date('c')
                ];

                $responsePayload = [
                    "status" => "200_OK",
                    "message" => "Payload JSON AIDC (SSCC-18) berhasil diidentifikasi dan dikirim ke CMS",
                    "cms_ingest_token" => "CMS-TOKEN-" . strtoupper(bin2hex(random_bytes(4))),
                    "next_action" => "CMS_REGISTRATION"
                ];

                logTransaction($db, $cargoId, 2, "Pemindaian Data Inbound (JSON Ingestion)", "AIDC Inbound Edge Gateway (JSON Ingest)", "Cargo Management Software (CMS)", "Ingest Data Pemindaian JSON (SSCC/GTIN) ke CMS", $jsonPayload, $responsePayload);
                break;

            case 3: // TAHAP 3: Registrasi Data & e-AWB Matching di CMS
                $update = $db->prepare("
                    UPDATE cargo_shipments 
                    SET current_stage = CASE WHEN current_stage < 4 THEN 4 ELSE current_stage END,
                        status = CASE WHEN current_stage <= 3 OR status IN ('REGISTERED', 'ARRIVED', 'SCANNED') THEN 'SECURITY_CHECK' ELSE status END
                    WHERE id = ?
                ");
                $update->execute([$cargoId]);

                if (!empty($cargo['truck_arrival_id'])) {
                    $pendingStmt = $db->prepare("SELECT COUNT(*) FROM cargo_shipments WHERE truck_arrival_id = ? AND current_stage < 3");
                    $pendingStmt->execute([$cargo['truck_arrival_id']]);
                    if ((int)$pendingStmt->fetchColumn() === 0) {
                        $db->prepare("UPDATE truck_arrivals SET status = 'COMPLETED' WHERE id = ? AND status IN ('SCHEDULED', 'ARRIVED', 'UNLOADING')")
                           ->execute([$cargo['truck_arrival_id']]);
                    }
                }

                $jsonPayload = [
                    "cargo_payload_id" => "CMP-" . $cargoId,
                    "master_sscc" => $cargo['sscc'],
                    "event_type" => "CMS_AWB_MATCHING",
                    "action" => "VALIDATE_ELECTRONIC_AIR_WAYBILL",
                    "e_awb_number" => $cargo['awb_number'],
                    "matched_sscc" => $cargo['sscc'],
                    "shipment_details" => [
                        "shipper" => $cargo['shipper'],
                        "consignee" => $cargo['consignee'],
                        "commodity" => $cargo['description'],
                        "commodity_class" => $cargo['commodity_type'],
                        "declared_pieces" => (int)$cargo['quantity'],
                        "declared_weight_kg" => (float)$cargo['declared_weight_kg'],
                        "origin" => "CGK",
                        "destination" => "DPS"
                    ],
                    "timestamp" => date('c')
                ];

                $responsePayload = [
                    "status" => "200_OK",
                    "cms_status" => "AWB_VERIFIED",
                    "routing_instruction" => "MOVE_TO_AVSEC_XRAY_LANE_02",
                    "priority_level" => ($cargo['commodity_type'] === 'PHARMA' ? "URGENT_COLD_CHAIN" : "STANDARD")
                ];

                logTransaction($db, $cargoId, 3, "Registrasi Data di CMS", "CMS Core Server", "Cargo Management Software (CMS)", "Pencocokan e-AWB & Alokasi Alur Pemeriksaan Keamanan", $jsonPayload, $responsePayload);
                break;

            case 4: // TAHAP 4: Pemeriksaan Keamanan X-Ray (AVSEC System + AI Agent LangGraph)
                $isRelease = ($avsecDecision === 'RELEASE');
                $isReturn = ($avsecDecision === 'RETURN_TO_TRUCK');
                $agentResult = null;
                $densityReading = null;

                $rejectionMeta4 = null;
                if ($isReturn) {
                    $isSuspect = false;
                    $statusResult = 'RETURNED_TO_TRUCK';
                    $rejectionMeta4 = finalizeCargoReturnToTruck($db, $cargo, 4, $input);
                    $rejectReason = $rejectionMeta4['rejection_reason'];
                    $rejectNote = (string)($rejectionMeta4['rejection_note'] ?? '');
                    $rejectionReceiptNo = $rejectionMeta4['rejection_receipt_no'];
                    $pendingPayloadMeta = array_merge($pendingPayloadMeta, $rejectionMeta4);
                    $notes = 'Kargo Ditolak di AVSEC & Dikembalikan ke Truk (' . ($cargo['truck_plate'] ?? 'Truk Pengangkut') . ') | Alasan: ' . $rejectReason
                        . ($rejectNote !== '' ? (' | Catatan: ' . $rejectNote) : '')
                        . ' | No. BA Retur: ' . $rejectionReceiptNo . '. Dibatalkan dari manifes penerbangan.';
                    $densityReading = 'Threat Confirmed / Rejected';
                    $csdNum = null;
                } else if ($isRelease) {
                    $isSuspect = false;
                    $statusResult = 'CLEARED';
                    $notes = 'Pemeriksaan fisik sekunder (Hand Search & ETD) selesai di Ruang Khusus Karantina AVSEC (Human-in-the-Loop). Dinyatakan AMAN dan dirilis.';
                    $densityReading = 'Standard Organic (Z=7-8) / ETD Cleared';
                    $csdNum = 'CSD-ID-' . date('Ymd') . '-SEC-' . rand(1000, 9999);
                } else {
                    $preAlertXray = 'CLEARED';
                    $volCbm4 = function_exists('extractCargoVolumeCbm') ? extractCargoVolumeCbm($cargo) : null;
                    if (!empty($cargo['cargo_payload'])) {
                        $decodedCargoPayload = json_decode($cargo['cargo_payload'], true);
                        if (is_array($decodedCargoPayload) && !empty($decodedCargoPayload['system_metadata']['pre_alert_xray_scenario'])) {
                            $preAlertXray = (string)$decodedCargoPayload['system_metadata']['pre_alert_xray_scenario'];
                        }
                        if ($volCbm4 === null && is_array($decodedCargoPayload) && isset($decodedCargoPayload['system_metadata']['volume_cbm'])) {
                            $volCbm4 = (float)$decodedCargoPayload['system_metadata']['volume_cbm'];
                        }
                    }
                    $scenarioParam = ($preAlertXray === 'SUSPECT') ? 'SUSPECT' : 'CLEARED';
                    $agentResult = avsecAgentInspect([
                        'cargo_id' => $cargoId,
                        'awb' => $cargo['awb_number'] ?? '',
                        'description' => $cargo['description'] ?? '',
                        'commodity_type' => $cargo['commodity_type'] ?? 'GENERAL_CARGO',
                        'quantity' => (int)($cargo['quantity'] ?? 1),
                        'declared_weight_kg' => (float)($cargo['declared_weight_kg'] ?? 0),
                        'volume_cbm' => $volCbm4,
                        'shipper' => $cargo['shipper'] ?? '',
                        'consignee' => $cargo['consignee'] ?? '',
                    ], $scenarioParam);
                    $statusResult = ($agentResult['decision'] === 'SUSPECT') ? 'SUSPECT' : 'CLEARED';
                    $isSuspect = ($statusResult === 'SUSPECT');
                    $agentScan = $agentResult['perception']['xray']['summary'] ?? [];
                    $densityReading = isset($agentScan['mean_z_eff'])
                        ? ('Z-eff ' . $agentScan['mean_z_eff'] . ' / ' . ($agentScan['max_density_gcm3'] ?? '-') . ' g/cm3')
                        : ($isSuspect ? 'High Density Atomic Number Z-effective > 20' : 'Standard Organic (Z=7-8) / Light Metal');
                    $notes = '[AI AGENT ' . ($agentResult['engine'] ?? 'langgraph-js') . '] ' . ($agentResult['headline'] ?? $statusResult);
                    $csdNum = $isSuspect ? null : ('CSD-ID-' . date('Ymd') . '-' . rand(1000, 9999));
                    saveAvsecDecision($db, $cargoId, $agentResult);
                }

                $inspectorId = $agentResult ? 'AI-AGENT-AVSEC' : 'AVSEC-OPR-07';

                // Hapus check sebelumnya jika ada
                $del = $db->prepare("DELETE FROM security_checks WHERE cargo_id = ?");
                $del->execute([$cargoId]);

                $stmtSec = $db->prepare("
                    INSERT INTO security_checks (
                        id, cargo_id, scanner_type, xray_result, inspector_id,
                        csd_number, check_time, density_reading, notes
                    ) VALUES (?, ?, 'Dual-View High-Energy X-Ray (180x180cm, 320kV)', ?, ?, ?, NOW(), ?, ?)
                ");
                $stmtSec->execute([
                    'SEC-' . uniqid(),
                    $cargoId,
                    $statusResult,
                    $inspectorId,
                    $csdNum,
                    $densityReading,
                    $notes
                ]);

                if (!$isReturn) {
                    $nextStageAvsec = $isSuspect ? 4 : 5;
                    $update = $db->prepare("
                        UPDATE cargo_shipments 
                        SET current_stage = ?, status = ? 
                        WHERE id = ?
                    ");
                    $update->execute([$nextStageAvsec, $statusResult, $cargoId]);
                }

                $jsonPayload = [
                    "cargo_payload_id" => "CMP-" . $cargoId,
                    "master_sscc" => $cargo['sscc'],
                    "event_type" => "SECURITY_SCREENING_EVALUATION",
                    "cargo_id" => $cargoId,
                    "awb_number" => $cargo['awb_number'],
                    "truck_source" => [
                        "truck_plate" => $cargo['truck_plate'] ?? 'B 8888 KGO',
                        "driver" => $cargo['driver_name'] ?? 'Bambang Pamungkas'
                    ],
                    "scanner_id" => "XRAY-DUALVIEW-01",
                    "tunnel_dimensions" => "180 cm x 180 cm (320kV)",
                    "penetration_steel" => "80 mm",
                    "inspection_result" => $statusResult,
                    "inspector_badge" => $inspectorId,
                    "csd_certificate" => $csdNum,
                    "quarantine_room_status" => $isSuspect ? "LOCKED_IN_VAULT" : ($isReturn ? "EXPELLED_TO_TRUCK" : "CLEAR_PASS"),
                    "rejection_details" => $isReturn ? [
                        "rejection_receipt_no" => $rejectionReceiptNo ?? ('REJ-AVSEC-' . date('Ymd')),
                        "reject_reason" => $rejectReason ?? 'Tidak layak muat pesawat',
                        "reject_note" => ($rejectNote ?? '') !== '' ? $rejectNote : null,
                        "returned_to_truck_plate" => $cargo['truck_plate'] ?? 'Truk Pengangkut',
                        "manifest_cancelled" => true
                    ] : null,
                    "ai_agent" => $agentResult ? [
                        "engine" => $agentResult['engine'] ?? null,
                        "confidence" => $agentResult['confidence'] ?? null,
                        "risk_score" => $agentResult['risk_score'] ?? null,
                        "mismatch" => $agentResult['mismatch'] ?? false,
                        "headline" => $agentResult['headline'] ?? null,
                        "actions" => $agentResult['actions'] ?? []
                    ] : null,
                    "timestamp" => date('c')
                ];

                $httpCode = $isSuspect ? 403 : 200;
                $responsePayload = [
                    "status" => $isSuspect ? "403_FORBIDDEN" : "200_OK",
                    "security_clearance" => $statusResult,
                    "action_required" => $isSuspect ? "HOLD_IN_QUARANTINE_VAULT" : ($isReturn ? "RETURN_CARGO_TO_TRUCK" : "PROCEED_TO_WEIGHING_STATION"),
                    "reject_reason" => $isReturn ? ($rejectReason ?? null) : null,
                    "rejection_receipt_no" => $isReturn ? ($rejectionReceiptNo ?? null) : null,
                    "alert_triggered" => $isSuspect
                ];

                $stageLabel = $isReturn
                    ? "Pengembalian Karantina 3B ke Truk"
                    : ($isRelease ? "Rilis Pemeriksaan Sekunder Karantina 3B" : "Pemeriksaan Keamanan X-Ray");
                $actionLabel = $isReturn
                    ? "RETURN_CARGO_TO_TRUCK"
                    : ($isRelease ? "RELEASE_SECONDARY_CLEARED" : "Screening Sinar-X & Status CSD");
                logTransaction($db, $cargoId, 4, $stageLabel, "Dual-View X-Ray Scanner (AVSEC)", "Aviation Security Management System", $actionLabel, $jsonPayload, $responsePayload, $httpCode);
                break;

            case 5: // TAHAP 5: Penimbangan Kargo (Smart ULD Weighing Station + AI Agent Loadmaster)
                $declared = (float)$cargo['declared_weight_kg'];
                $isReturn5 = ($avsecDecision === 'RETURN_TO_TRUCK');

                $payloadMeta5 = [];
                if (!empty($cargo['cargo_payload'])) {
                    $dec5 = json_decode($cargo['cargo_payload'], true);
                    if (is_array($dec5) && !empty($dec5['system_metadata'])) {
                        $payloadMeta5 = $dec5['system_metadata'];
                    }
                }

                // Telemetri IoT Smart Floor Scale (mendukung input eksplisit, berat tercatat, profil Pre-Gate, atau otomatis realistis)
                if (isset($input['actual_weight']) && is_numeric($input['actual_weight'])) {
                    $actual = round((float)$input['actual_weight'], 1);
                } elseif ($isReturn5 && isset($cargo['actual_weight_kg']) && is_numeric($cargo['actual_weight_kg']) && (float)$cargo['actual_weight_kg'] > 0) {
                    $actual = round((float)$cargo['actual_weight_kg'], 1);
                } elseif (!empty($input['simulate_exceeded_tolerance'])) {
                    $actual = round($declared * 1.075, 1);
                } elseif (!empty($input['simulate_within_tolerance'])) {
                    $actual = round($declared * 1.035, 1);
                } elseif (isset($payloadMeta5['simulated_scale_weight_kg']) && is_numeric($payloadMeta5['simulated_scale_weight_kg']) && (float)$payloadMeta5['simulated_scale_weight_kg'] > 0) {
                    $actual = round((float)$payloadMeta5['simulated_scale_weight_kg'], 1);
                } else {
                    if ($declared >= 100) {
                        $pct = rand(15, 38) / 10.0; // 1.5% s/d 3.8%
                        $sign = (rand(1, 10) > 3) ? 1 : -1;
                        $actual = round($declared + ($sign * ($declared * ($pct / 100.0))), 1);
                    } elseif ($declared >= 20) {
                        $actual = round($declared + (rand(-15, 30) / 10.0), 1);
                    } else {
                        $actual = max(0.5, round($declared + (rand(-3, 5) / 10.0), 1));
                    }
                }

                // Evaluasi Otonom AI Agent Loadmaster (LangGraph.js / Fallback IATA + Volume Heavy Cargo)
                $cargoVolCbm = extractCargoVolumeCbm($cargo)
                    ?? (isset($input['volume_cbm']) && is_numeric($input['volume_cbm']) ? round((float)$input['volume_cbm'], 2) : null);
                $loadmasterResult = loadmasterAgentEvaluate([
                    'cargo_id'           => $cargoId,
                    'awb'                => $cargo['awb_number'] ?? '',
                    'description'        => $cargo['description'] ?? '',
                    'commodity_type'     => $cargo['commodity_type'] ?? 'GENERAL_CARGO',
                    'quantity'           => (int)($cargo['quantity'] ?? 1),
                    'declared_weight_kg' => $declared,
                    'volume_cbm'         => $cargoVolCbm,
                ], $actual, [
                    'uld_code'       => $cargo['uld_code'] ?? 'AKE-12345-GA',
                    'uld_type'       => $cargo['uld_type'] ?? 'AKE',
                    'tare_weight_kg' => 75.0,
                    'max_weight_kg'  => 1588.0,
                    'compartment'    => $cargo['compartment'] ?? 'AFT-LOWER-1',
                ], 5);

                $discrepancy = round((float)($loadmasterResult['discrepancy_kg'] ?? ($actual - $declared)), 2);
                $diffPercent = (float)($loadmasterResult['discrepancy_percent'] ?? ($declared > 0 ? round(($discrepancy / $declared) * 100, 2) : 0.0));
                $maxToleranceAllowedKg = (float)($loadmasterResult['max_tolerance_kg'] ?? round($declared * 0.05, 2));
                $isWithinTolerance = (bool)($loadmasterResult['is_within_tolerance'] ?? (abs($diffPercent) <= 5.0));
                $tolerance = $loadmasterResult['tolerance_status'] ?? ($isWithinTolerance ? 'WITHIN_TOLERANCE' : 'DISCREPANCY_WARNING');
                $isHea = (bool)($loadmasterResult['is_hea'] ?? false);
                $heavyCargoSummary = evaluateHeavyCargoByVolumeAndWeight($actual, max(1, (int)($cargo['quantity'] ?? 1)), $cargoVolCbm, (string)($cargo['awb_number'] ?? ''));
                $paymentNotification = $loadmasterResult['payment_notification'] ?? $heavyCargoSummary['payment_notification'];

                $maxUldCapacity = 1588.0;
                $maxAircraftCapacity = 18500.0;
                $isApprovedForFlight = ($actual <= ($maxUldCapacity - 75.0));
                $isOverload5 = !empty($loadmasterResult['uld_overload']) || !$isApprovedForFlight;
                $weightTableTolerance = $isOverload5 ? 'OVERWEIGHT' : $tolerance;

                $del = $db->prepare("DELETE FROM weight_records WHERE cargo_id = ?");
                $del->execute([$cargoId]);

                $stmtWeight = $db->prepare("
                    INSERT INTO weight_records (
                        id, cargo_id, declared_weight_kg, actual_weight_kg, weight_discrepancy_kg,
                        scale_device_id, weigh_time, tolerance_status
                    ) VALUES (?, ?, ?, ?, ?, 'SCALE-FLOOR-ULD-01', NOW(), ?)
                ");
                $stmtWeight->execute([
                    'WGT-' . uniqid(),
                    $cargoId,
                    $declared,
                    $actual,
                    $discrepancy,
                    $weightTableTolerance
                ]);

                if ($isReturn5) {
                    $ret5Meta = finalizeCargoReturnToTruck($db, $cargo, 5, $input, ['actual_weight_kg' => $actual]);
                    $pendingPayloadMeta = array_merge($pendingPayloadMeta, $ret5Meta);
                    $stageResponseExtras['rejected_at_stage'] = 5;

                    $loadmasterResult['decision'] = 'OVERLOAD_REJECTED';
                    $loadmasterResult['uld_overload'] = true;
                    $loadmasterResult['headline'] = 'DITOLAK TAHAP 5 (SMART SCALE) — ' . $ret5Meta['rejection_reason'] . ' · No. BA Retur: ' . $ret5Meta['rejection_receipt_no'];
                    saveLoadmasterDecision($db, $cargoId, 5, $loadmasterResult);

                    $jsonPayload = [
                        "cargo_payload_id" => "CMP-" . $cargoId,
                        "master_sscc" => $cargo['sscc'],
                        "event_type" => "SMART_SCALE_REJECTION_RETURN_TO_TRUCK",
                        "device_id" => "SCALE-FLOOR-ULD-01",
                        "weight_data" => [
                            "cargo_id" => $cargoId,
                            "awb_number" => $cargo['awb_number'],
                            "truck_plate" => $cargo['truck_plate'] ?? 'B 8888 KGO',
                            "declared_gross_weight_kg" => $declared,
                            "actual_scale_weight_kg" => $actual,
                            "max_ake_net_payload_kg" => 1513.0,
                            "tolerance_status" => $weightTableTolerance
                        ],
                        "rejection_details" => [
                            "rejection_receipt_no" => $ret5Meta['rejection_receipt_no'],
                            "reject_reason" => $ret5Meta['rejection_reason'],
                            "reject_note" => $ret5Meta['rejection_note'],
                            "returned_to_truck_plate" => $cargo['truck_plate'] ?? 'Truk Pengangkut',
                            "rejected_at_stage" => 5,
                            "manifest_cancelled" => true
                        ],
                        "weighed_at" => date('c')
                    ];
                    $responsePayload = [
                        "status" => "200_OK",
                        "action_required" => "RETURN_CARGO_TO_TRUCK",
                        "allow_uld_buildup" => false,
                        "rejected_at_stage" => 5,
                        "reject_reason" => $ret5Meta['rejection_reason'],
                        "rejection_receipt_no" => $ret5Meta['rejection_receipt_no'],
                        "message" => $loadmasterResult['headline']
                    ];

                    logTransaction($db, $cargoId, 5, "Penolakan Smart Scale & Pengembalian ke Truk", "Smart ULD Floor Weighing Station", "CMS & AI Loadmaster Agent (" . ($loadmasterResult['engine'] ?? 'langgraph-js') . ")", "RETURN_CARGO_TO_TRUCK", $jsonPayload, $responsePayload, 200);
                    break;
                }

                $update = $db->prepare("
                    UPDATE cargo_shipments 
                    SET current_stage = 6, status = 'WEIGHED', actual_weight_kg = ? 
                    WHERE id = ?
                ");
                $update->execute([$actual, $cargoId]);

                saveLoadmasterDecision($db, $cargoId, 5, $loadmasterResult);
                // Penolakan overload ULD dipusatkan di Tahap 6 (Build-Up ULD & Loadmaster) agar tidak muncul alert ganda di Tahap 5.
                if ($isOverload5) {
                    $stageResponseExtras['scale_heavy_notice'] = 'Berat aktual (' . $actual . ' kg + tare 75 kg = ' . ($actual + 75) . ' kg) melebihi kapasitas kontainer AKE (1.588 kg) dan akan dievaluasi/ditolak pada Tahap 6 (Build-Up ULD).';
                }

                $jsonPayload = [
                    "cargo_payload_id" => "CMP-" . $cargoId,
                    "master_sscc" => $cargo['sscc'],
                    "event_type" => "CARGO_WEIGHT_ACQUISITION",
                    "device_id" => "SCALE-FLOOR-ULD-01",
                    "device_specs" => [
                        "platform" => "3.5m x 2.5m Steel Floor Scale",
                        "max_capacity_ton" => 15,
                        "accuracy_kg" => 1.0,
                        "oiml_class" => "OIML R76 Class III",
                        "sensor_protection" => "IP68 Hermetic Stainless Load Cells"
                    ],
                    "weight_data" => [
                        "cargo_id" => $cargoId,
                        "awb_number" => $cargo['awb_number'],
                        "truck_plate" => $cargo['truck_plate'] ?? 'B 8888 KGO',
                        "declared_gross_weight_kg" => $declared,
                        "actual_scale_weight_kg" => $actual,
                        "volume_cbm" => $heavyCargoSummary['volume_cbm'],
                        "volumetric_weight_kg" => $heavyCargoSummary['volumetric_weight_kg'],
                        "chargeable_weight_kg" => $heavyCargoSummary['chargeable_weight_kg'],
                        "discrepancy_kg" => $discrepancy,
                        "discrepancy_percent" => $diffPercent . "%",
                        "iata_tolerance_limit" => "±5.00% (Maks ±" . $maxToleranceAllowedKg . " kg)",
                        "tolerance_range_kg" => [round($declared - $maxToleranceAllowedKg, 2), round($declared + $maxToleranceAllowedKg, 2)],
                        "tolerance_status" => $weightTableTolerance,
                        "iata_special_handling" => $isHea ? "HEA (Heavy Cargo: {$heavyCargoSummary['hea_trigger_reason']})" : "GEN (General Cargo)",
                        "handling_instruction" => $isHea ? "HEAVY_CARGO_FORKLIFT_ONLY" : "STANDARD_MANUAL",
                        "heavy_cargo_surcharge_idr" => $heavyCargoSummary['heavy_cargo_surcharge_idr'],
                        "payment_notification" => $paymentNotification,
                        "billing_reconciliation" => $isWithinTolerance ? "STANDARD_INVOICE_CLEARED" : "ISSUE_CCA_CHARGE_CORRECTION"
                    ],
                    "flight_loading_criteria" => [
                        "max_ake_net_payload_kg" => 1513.0,
                        "max_uld_gross_weight_kg" => $maxUldCapacity,
                        "max_aircraft_payload_kg" => $maxAircraftCapacity,
                        "aircraft_type" => "Boeing 737-800F (GA-707)",
                        "criteria_status" => $isApprovedForFlight ? "APPROVED_FOR_AKE_LOADING" : "OVERLOAD_REJECTED_OR_PMC"
                    ],
                    "ai_agent" => [
                        "engine" => $loadmasterResult['engine'] ?? null,
                        "decision" => $loadmasterResult['decision'] ?? null,
                        "confidence" => $loadmasterResult['confidence'] ?? null,
                        "risk_score" => $loadmasterResult['risk_score'] ?? null,
                        "cca_required" => $loadmasterResult['cca_required'] ?? false,
                        "is_hea" => $isHea,
                        "volume_cbm" => $heavyCargoSummary['volume_cbm'],
                        "heavy_cargo_surcharge_idr" => $heavyCargoSummary['heavy_cargo_surcharge_idr'],
                        "headline" => $loadmasterResult['headline'] ?? null,
                        "actions" => $loadmasterResult['actions'] ?? []
                    ],
                    "weighed_at" => date('c')
                ];

                $responsePayload = [
                    "status" => "200_OK",
                    "message" => $loadmasterResult['headline'],
                    "allow_uld_buildup" => true,
                    "allow_return_to_truck" => false,
                    "criteria_result" => $isOverload5 ? "HEAVY_FLAGGED_EVALUATE_AT_STAGE_6" : ($isWithinTolerance ? "PASSED_WITHIN_TOLERANCE" : "DISCREPANCY_FLAGGED_PASSED_PHYSICAL"),
                    "document_amendment_required" => !$isWithinTolerance,
                    "is_heavy_cargo" => $isHea,
                    "volume_cbm" => $heavyCargoSummary['volume_cbm'],
                    "heavy_cargo_surcharge_idr" => $heavyCargoSummary['heavy_cargo_surcharge_idr'],
                    "payment_notification" => $paymentNotification
                ];

                logTransaction($db, $cargoId, 5, "Penimbangan Kargo", "Smart ULD Floor Weighing Station", "CMS & AI Loadmaster Agent (" . ($loadmasterResult['engine'] ?? 'langgraph-js') . ")", "Pembacaan Sensor Load Cell & Evaluasi Otonom Toleransi IATA ±5%", $jsonPayload, $responsePayload);
                break;

            case 6: // TAHAP 6: Build-Up ULD & Kalkulasi Weight/Balance + AI Agent Loadmaster
                $requestedUldType = !empty($input['override_pmc']) ? 'PMC' : ($input['target_uld_type'] ?? 'AKE');
                $payloadMeta6 = [];
                if (!empty($cargo['cargo_payload'])) {
                    $dec6 = json_decode($cargo['cargo_payload'], true);
                    if (is_array($dec6) && !empty($dec6['system_metadata'])) {
                        $payloadMeta6 = $dec6['system_metadata'];
                    }
                }
                $isUldOverloadAnomaly6 = (($payloadMeta6['pre_gate_profile'] ?? '') === 'ANOMALY_ULD_OVERLOAD');
                if ($isUldOverloadAnomaly6 && empty($input['override_pmc']) && empty($input['target_uld_type'])) {
                    $requestedUldType = 'AKE';
                }
                $selectedFlightId6 = trim((string)($payloadMeta6['selected_flight_id'] ?? ''));
                $preferFlight6 = ($selectedFlightId6 !== '' && !$isUldOverloadAnomaly6 && empty($input['override_pmc']) && empty($input['target_uld_type']));
                $targetUld = null;

                if (!empty($cargo['uld_id']) && empty($input['override_pmc']) && empty($input['target_uld_type']) && !$isUldOverloadAnomaly6) {
                    $stmtAssignedUld = $db->prepare("
                        SELECT u.*, f.flight_number, f.aircraft_type, f.destination 
                        FROM uld_containers u
                        JOIN flight_manifests f ON u.flight_id = f.id
                        WHERE u.id = ?
                        LIMIT 1
                    ");
                    $stmtAssignedUld->execute([$cargo['uld_id']]);
                    $targetUld = $stmtAssignedUld->fetch() ?: null;
                }

                if (!$targetUld) {
                    if ($preferFlight6) {
                        $stmtUld = $db->prepare("
                            SELECT u.*, f.flight_number, f.aircraft_type, f.destination 
                            FROM uld_containers u
                            JOIN flight_manifests f ON u.flight_id = f.id
                            WHERE u.status IN ('EMPTY', 'LOADING')
                            ORDER BY (CASE WHEN u.flight_id = ? THEN 0 ELSE 1 END) ASC, (CASE WHEN u.uld_type = ? THEN 0 ELSE 1 END) ASC, u.current_weight_kg ASC
                            LIMIT 1
                        ");
                        $stmtUld->execute([$selectedFlightId6, $requestedUldType]);
                    } else {
                        $stmtUld = $db->prepare("
                            SELECT u.*, f.flight_number, f.aircraft_type, f.destination 
                            FROM uld_containers u
                            JOIN flight_manifests f ON u.flight_id = f.id
                            WHERE u.status IN ('EMPTY', 'LOADING')
                            ORDER BY (CASE WHEN u.uld_type = ? THEN 0 ELSE 1 END) ASC, u.current_weight_kg ASC
                            LIMIT 1
                        ");
                        $stmtUld->execute([$requestedUldType]);
                    }
                    $targetUld = $stmtUld->fetch() ?: null;
                }

                if (!$targetUld) {
                    if ($preferFlight6) {
                        $stmtUldAny = $db->prepare("
                            SELECT u.*, f.flight_number, f.aircraft_type, f.destination 
                            FROM uld_containers u
                            JOIN flight_manifests f ON u.flight_id = f.id
                            ORDER BY (CASE WHEN u.flight_id = ? THEN 0 ELSE 1 END) ASC, (CASE WHEN u.uld_type = ? THEN 0 ELSE 1 END) ASC, u.current_weight_kg ASC
                            LIMIT 1
                        ");
                        $stmtUldAny->execute([$selectedFlightId6, $requestedUldType]);
                    } else {
                        $stmtUldAny = $db->prepare("
                            SELECT u.*, f.flight_number, f.aircraft_type, f.destination 
                            FROM uld_containers u
                            JOIN flight_manifests f ON u.flight_id = f.id
                            ORDER BY (CASE WHEN u.uld_type = ? THEN 0 ELSE 1 END) ASC, u.current_weight_kg ASC
                            LIMIT 1
                        ");
                        $stmtUldAny->execute([$requestedUldType]);
                    }
                    $targetUld = $stmtUldAny->fetch() ?: null;
                }

                if (!$targetUld) {
                    $targetUld = [
                        'id' => 'ULD-AKE-12345',
                        'uld_code' => 'AKE-12345-GA',
                        'uld_type' => 'AKE',
                        'tare_weight_kg' => 75.00,
                        'max_weight_kg' => 1588.00,
                        'current_weight_kg' => 75.00,
                        'flight_number' => 'GA-707',
                        'compartment' => 'AFT-LOWER-1'
                    ];
                }

                $tareWeight = (float)($targetUld['tare_weight_kg'] ?? 75.0);
                $cargoWeight = (float)($cargo['actual_weight_kg'] ?? $cargo['declared_weight_kg']);
                $newUldWeight = round($tareWeight + $cargoWeight, 2);
                $maxCapacity = (float)$targetUld['max_weight_kg'];

                // Evaluasi Otonom AI Agent Loadmaster untuk Build-Up ULD & Center of Gravity (CoG)
                $cargoVolCbm6 = extractCargoVolumeCbm($cargo)
                    ?? (isset($input['volume_cbm']) && is_numeric($input['volume_cbm']) ? round((float)$input['volume_cbm'], 2) : null);
                $loadmasterResult = loadmasterAgentEvaluate([
                    'cargo_id'           => $cargoId,
                    'awb'                => $cargo['awb_number'] ?? '',
                    'description'        => $cargo['description'] ?? '',
                    'commodity_type'     => $cargo['commodity_type'] ?? 'GENERAL_CARGO',
                    'quantity'           => (int)($cargo['quantity'] ?? 1),
                    'declared_weight_kg' => (float)$cargo['declared_weight_kg'],
                    'volume_cbm'         => $cargoVolCbm6,
                ], $cargoWeight, [
                    'uld_code'       => $targetUld['uld_code'],
                    'uld_type'       => $targetUld['uld_type'],
                    'tare_weight_kg' => $tareWeight,
                    'max_weight_kg'  => $maxCapacity,
                    'compartment'    => $targetUld['compartment'] ?? 'AFT-LOWER-1',
                ], 6);

                $isReturn6 = ($avsecDecision === 'RETURN_TO_TRUCK');
                $isOverload = !empty($loadmasterResult['uld_overload']) || ($newUldWeight > $maxCapacity);
                $cgMac = (float)($loadmasterResult['cg_mac'] ?? 28.4);
                $heavyCargoSummary = evaluateHeavyCargoByVolumeAndWeight($cargoWeight, max(1, (int)($cargo['quantity'] ?? 1)), $cargoVolCbm6, (string)($cargo['awb_number'] ?? ''));
                $paymentNotification = $loadmasterResult['payment_notification'] ?? $heavyCargoSummary['payment_notification'];

                if ($isReturn6) {
                    $ret6Meta = finalizeCargoReturnToTruck($db, $cargo, 6, $input);
                    $pendingPayloadMeta = array_merge($pendingPayloadMeta, $ret6Meta);
                    $stageResponseExtras['rejected_at_stage'] = 6;

                    if (!empty($cargo['status']) && $cargo['status'] === 'ALLOCATED' && !empty($cargo['uld_id'])) {
                        $undoUld = $db->prepare("
                            UPDATE uld_containers
                            SET current_weight_kg = GREATEST(tare_weight_kg, current_weight_kg - ?),
                                status = CASE WHEN GREATEST(tare_weight_kg, current_weight_kg - ?) <= tare_weight_kg THEN 'EMPTY' ELSE 'LOADING' END
                            WHERE id = ?
                        ");
                        $undoUld->execute([$cargoWeight, $cargoWeight, $cargo['uld_id']]);
                    }

                    $loadmasterResult['decision'] = 'OVERLOAD_REJECTED';
                    $loadmasterResult['uld_overload'] = true;
                    $loadmasterResult['headline'] = 'DITOLAK TAHAP 6 (ULD BUILD-UP) — ' . $ret6Meta['rejection_reason'] . ' · No. BA Retur: ' . $ret6Meta['rejection_receipt_no'];
                    saveLoadmasterDecision($db, $cargoId, 6, $loadmasterResult);

                    $jsonPayload = [
                        "cargo_payload_id" => "CMP-" . $cargoId,
                        "master_sscc" => $cargo['sscc'],
                        "event_type" => "ULD_CONSOLIDATION_REJECTION_RETURN_TO_TRUCK",
                        "cargo_id" => $cargoId,
                        "target_uld" => [
                            "uld_code" => $targetUld['uld_code'],
                            "uld_type" => $targetUld['uld_type'],
                            "tare_weight_kg" => $tareWeight,
                            "cargo_weight_attempted_kg" => $cargoWeight,
                            "attempted_gross_weight_kg" => $newUldWeight,
                            "max_capacity_kg" => $maxCapacity,
                            "structural_safety" => "REJECTED_RETURNED_TO_TRUCK"
                        ],
                        "rejection_details" => [
                            "rejection_receipt_no" => $ret6Meta['rejection_receipt_no'],
                            "reject_reason" => $ret6Meta['rejection_reason'],
                            "reject_note" => $ret6Meta['rejection_note'],
                            "returned_to_truck_plate" => $cargo['truck_plate'] ?? 'Truk Pengangkut',
                            "rejected_at_stage" => 6,
                            "manifest_cancelled" => true
                        ],
                        "timestamp" => date('c')
                    ];
                    $responsePayload = [
                        "status" => "200_OK",
                        "action_required" => "RETURN_CARGO_TO_TRUCK",
                        "allow_flight_loading" => false,
                        "rejected_at_stage" => 6,
                        "reject_reason" => $ret6Meta['rejection_reason'],
                        "rejection_receipt_no" => $ret6Meta['rejection_receipt_no'],
                        "message" => $loadmasterResult['headline']
                    ];

                    logTransaction($db, $cargoId, 6, "Penolakan Build-Up ULD & Pengembalian ke Truk", "Automated Cargo Handling & ULD Dock", "Weight & Balance / AI Loadmaster Agent (" . ($loadmasterResult['engine'] ?? 'langgraph-js') . ")", "RETURN_CARGO_TO_TRUCK", $jsonPayload, $responsePayload, 200);
                    break;
                }

                saveLoadmasterDecision($db, $cargoId, 6, $loadmasterResult);

                if ($isOverload && empty($input['override_pmc'])) {
                    $jsonPayload = [
                        "cargo_payload_id" => "CMP-" . $cargoId,
                        "master_sscc" => $cargo['sscc'],
                        "event_type" => "ULD_CONSOLIDATION_OVERLOAD_PREVENTION",
                        "cargo_id" => $cargoId,
                        "target_uld" => [
                            "uld_code" => $targetUld['uld_code'],
                            "uld_type" => $targetUld['uld_type'],
                            "tare_weight_kg" => $tareWeight,
                            "cargo_weight_added_kg" => $cargoWeight,
                            "attempted_gross_weight_kg" => $newUldWeight,
                            "max_capacity_kg" => $maxCapacity,
                            "overload_margin_kg" => round($newUldWeight - $maxCapacity, 2),
                            "structural_safety" => "REJECTED_EXCEEDS_AKE_RATING"
                        ],
                        "ai_agent" => [
                            "engine" => $loadmasterResult['engine'] ?? null,
                            "decision" => $loadmasterResult['decision'] ?? 'OVERLOAD_REJECTED',
                            "confidence" => $loadmasterResult['confidence'] ?? null,
                            "risk_score" => $loadmasterResult['risk_score'] ?? null,
                            "headline" => $loadmasterResult['headline'] ?? null,
                            "actions" => $loadmasterResult['actions'] ?? []
                        ],
                        "recommended_action" => "RETURN_TO_TRUCK_OR_TRANSFER_TO_PMC_PALLET",
                        "timestamp" => date('c')
                    ];

                    $overloadMsg = "OVERLOAD PREVENTED: Total berat gross ULD ({$newUldWeight} kg = kargo {$cargoWeight} kg + tare {$tareWeight} kg) melebihi batas struktural kontainer {$targetUld['uld_type']} ({$maxCapacity} kg). Kargo tidak layak dimuat ke {$targetUld['uld_type']}: tolak & kembalikan barang ke truk semula, atau alihkan ke Palet PMC (Maks 6.804 kg).";
                    $responsePayload = [
                        "status" => "422_OVERLOAD_WARNING",
                        "message" => $overloadMsg,
                        "allow_flight_loading" => false,
                        "allow_return_to_truck" => true
                    ];

                    logTransaction($db, $cargoId, 6, "Build-Up ULD & Kalkulasi Weight & Balance", "Automated Cargo Handling & ULD Dock", "Weight & Balance / AI Loadmaster Agent (" . ($loadmasterResult['engine'] ?? 'langgraph-js') . ")", "Penolakan Konsolidasi ULD: Beban Melebihi Batas Sertifikasi " . $targetUld['uld_type'], $jsonPayload, $responsePayload, 422);
                    $db->commit();

                    return [
                        'success'               => false,
                        'overload'              => true,
                        'allow_return_to_truck' => true,
                        'stage'                 => 6,
                        'message'               => $overloadMsg,
                        'cargo'                 => $cargo,
                        'uld_gross_weight'      => $newUldWeight,
                        'max_capacity'          => $maxCapacity,
                        'loadmaster_agent'      => $loadmasterResult
                    ];
                }

                $uldStatus = ($newUldWeight >= ($maxCapacity * 0.85)) ? 'FULL' : 'LOADING';

                $updateUld = $db->prepare("
                    UPDATE uld_containers 
                    SET current_weight_kg = ?, status = ? 
                    WHERE id = ?
                ");
                $updateUld->execute([$newUldWeight, $uldStatus, $targetUld['id']]);

                $updateCargo = $db->prepare("
                    UPDATE cargo_shipments 
                    SET current_stage = 7, status = 'ALLOCATED', uld_id = ? 
                    WHERE id = ?
                ");
                $updateCargo->execute([$targetUld['id'], $cargoId]);

                $jsonPayload = [
                    "cargo_payload_id" => "CMP-" . $cargoId,
                    "master_sscc" => $cargo['sscc'],
                    "event_type" => "ULD_CONSOLIDATION_AND_LOAD_PLANNING",
                    "cargo_id" => $cargoId,
                    "target_uld" => [
                        "uld_code" => $targetUld['uld_code'],
                        "uld_type" => $targetUld['uld_type'],
                        "tare_weight_kg" => $tareWeight,
                        "net_cargo_weight_kg" => $cargoWeight,
                        "new_gross_uld_weight_kg" => $newUldWeight,
                        "max_capacity_kg" => $maxCapacity,
                        "utilization_percent" => round(($newUldWeight / $maxCapacity) * 100, 1),
                        "structural_compliance" => "COMPLIANT_WITHIN_AKE_LIMIT"
                    ],
                    "weight_and_balance_engine" => [
                        "aircraft" => $targetUld['aircraft_type'] ?? 'Boeing 737-800F',
                        "assigned_compartment" => $targetUld['compartment'],
                        "center_of_gravity_index" => $cgMac,
                        "cg_safety_envelope" => "18.0% - 34.0% MAC",
                        "within_safety_envelope" => true,
                        "floor_load_limit_status" => "WITHIN_STRUCTURAL_LIMIT"
                    ],
                    "wcs_mhe_execution" => [
                        "wcs_controller" => "WCS-PLC-ASRS-01",
                        "actuator" => "ETV (Elevating Transfer Vehicle) & AS-RS ULD Rack",
                        "thermal_zone" => ($cargo['commodity_type'] === 'PHARMA') ? "COLD_STORAGE_PHARMA_2_8C" : (($cargo['commodity_type'] === 'PERISHABLE') ? "CHILLER_BAY_4_10C" : "AMBIENT_HIGHBAY"),
                        "rack_cell_assigned" => "ASRS-" . strtoupper(substr($targetUld['uld_type'] ?? 'AKE', 0, 3)) . "-" . (substr($cargo['id'], -2) ?: '01'),
                        "plc_command" => "PUTAWAY_ULD_TO_AIRSIDE_STAGING",
                        "conveyor_transfer_status" => "STORED_IN_ASRS_AWAITING_DEPARTURE"
                    ],
                    "ai_agent" => [
                        "engine" => $loadmasterResult['engine'] ?? null,
                        "decision" => $loadmasterResult['decision'] ?? null,
                        "confidence" => $loadmasterResult['confidence'] ?? null,
                        "risk_score" => $loadmasterResult['risk_score'] ?? null,
                        "is_hea" => $loadmasterResult['is_hea'] ?? false,
                        "volume_cbm" => $heavyCargoSummary['volume_cbm'],
                        "heavy_cargo_surcharge_idr" => $heavyCargoSummary['heavy_cargo_surcharge_idr'],
                        "headline" => $loadmasterResult['headline'] ?? null,
                        "actions" => $loadmasterResult['actions'] ?? []
                    ],
                    "timestamp" => date('c')
                ];

                $responsePayload = [
                    "status" => "200_OK",
                    "message" => "Kargo berhasil dikonsolidasikan ke dalam kontainer ULD " . $targetUld['uld_code'] . " (Gross: " . $newUldWeight . " kg). Titik CoG terkunci {$cgMac}% MAC.",
                    "load_position_locked" => true,
                    "is_heavy_cargo" => $heavyCargoSummary['is_hea'],
                    "volume_cbm" => $heavyCargoSummary['volume_cbm'],
                    "heavy_cargo_surcharge_idr" => $heavyCargoSummary['heavy_cargo_surcharge_idr'],
                    "payment_notification" => $paymentNotification
                ];

                logTransaction($db, $cargoId, 6, "Build-Up ULD & Kalkulasi Weight & Balance", "Automated Cargo Handling & ULD Dock", "Weight & Balance / AI Loadmaster Agent (" . ($loadmasterResult['engine'] ?? 'langgraph-js') . ")", "Konsolidasi Kargo ke ULD & Optimasi Titik Keseimbangan Pesawat", $jsonPayload, $responsePayload);
                break;

            case 7: // TAHAP 7: Update Manifes Penerbangan & Pemuatan ke Pesawat
                // Ambil ULD dan Flight
                $stmtFlight = $db->prepare("
                    SELECT f.*, u.uld_code, u.current_weight_kg as uld_final_weight 
                    FROM cargo_shipments c
                    JOIN uld_containers u ON c.uld_id = u.id
                    JOIN flight_manifests f ON u.flight_id = f.id
                    WHERE c.id = ?
                ");
                $stmtFlight->execute([$cargoId]);
                $flightInfo = $stmtFlight->fetch();

                if ($flightInfo) {
                    if (($cargo['status'] ?? '') !== 'LOADED') {
                        $newFlightWeight = (float)$flightInfo['current_total_weight_kg'] + (float)($cargo['actual_weight_kg'] ?? $cargo['declared_weight_kg']);
                        $db->prepare("
                            UPDATE flight_manifests 
                            SET current_total_weight_kg = ?,
                                status = CASE WHEN status = 'OPEN' THEN 'LOADING' ELSE status END
                            WHERE id = ?
                        ")->execute([$newFlightWeight, $flightInfo['id']]);
                    }

                    $db->prepare("
                        UPDATE uld_containers 
                        SET status = 'LOADED' 
                        WHERE id = ?
                    ")->execute([$cargo['uld_id']]);
                }

                $updateCargo = $db->prepare("
                    UPDATE cargo_shipments 
                    SET current_stage = 7, status = 'LOADED' 
                    WHERE id = ?
                ");
                $updateCargo->execute([$cargoId]);

                $billedWeightKg = (float)($cargo['actual_weight_kg'] ?? $cargo['declared_weight_kg']);
                $holdAssign = assignCargoToAircraftHoldSlot($db, [
                    'cargo_id'    => $cargoId,
                    'uld_id'      => $cargo['uld_id'] ?? null,
                    'uld_code'    => $flightInfo['uld_code'] ?? ($cargo['uld_code'] ?? ''),
                    'awb_number'  => $cargo['awb_number'] ?? '',
                    'description' => $cargo['description'] ?? '',
                    'weight_kg'   => $billedWeightKg,
                    'is_demo'     => 0,
                ]);
                $aircraftHoldState = $holdAssign['aircraft_hold'] ?? null;

                $loadsheetId = 'LS-' . ($flightInfo['flight_number'] ?? 'GA707') . '-' . date('YmdHi');
                $declaredWtKg = (float)$cargo['declared_weight_kg'];
                $heaInfo7 = evaluateHeavyCargoByVolumeAndWeight($billedWeightKg, max(1, (int)($cargo['quantity'] ?? 1)), extractCargoVolumeCbm($cargo), (string)($cargo['awb_number'] ?? ''));
                $devRatio = $declaredWtKg > 0 ? abs($billedWeightKg - $declaredWtKg) / $declaredWtKg : 0.0;
                $needsCca = ($devRatio > 0.05) || $heaInfo7['is_hea'];
                $tariffPerKgIdr = 1850;
                $coldChainFeeIdr = ($cargo['commodity_type'] === 'PHARMA') ? 350000 : 0;
                $heavyCargoFeeIdr = (int)$heaInfo7['heavy_cargo_surcharge_idr'];
                $chargeableWeight7 = (float)$heaInfo7['chargeable_weight_kg'];
                $handlingFeeIdr = (int)round(($chargeableWeight7 * $tariffPerKgIdr) + $coldChainFeeIdr + $heavyCargoFeeIdr);
                $heavyCargoSummary = $heaInfo7;
                $paymentNotification = $heaInfo7['payment_notification'];
                $destStr = (string)($flightInfo['destination'] ?? 'DPS');
                $isInternational = isInternationalCargoRoute($destStr, (string)($flightInfo['flight_number'] ?? ''));
                $ceisaDocNo = ($isInternational ? 'NPE-CEISA4-' : 'REL-DOM-') . date('Ymd') . '-' . substr(strtoupper(md5($cargoId)), 0, 5);
                $erpInvoiceNo = 'INV-ERP-' . date('Ymd') . '-' . substr(strtoupper(md5($cargoId)), 0, 5);

                $jsonPayload = [
                    "cargo_payload_id" => "CMP-" . $cargoId,
                    "master_sscc" => $cargo['sscc'],
                    "event_type" => "FLIGHT_MANIFEST_FINALIZATION",
                    "flight_manifest_id" => $flightInfo['id'] ?? 'FL-GA707-2026',
                    "flight_number" => $flightInfo['flight_number'] ?? 'GA-707',
                    "loadsheet_number" => $loadsheetId,
                    "aircraft_type" => $flightInfo['aircraft_type'] ?? 'Boeing 737-800F',
                    "route" => ($flightInfo['origin'] ?? "CGK") . " -> " . $destStr,
                    "loaded_uld_list" => [
                        [
                            "uld_code" => $flightInfo['uld_code'] ?? 'AKE-12345-GA',
                            "final_weight_kg" => (float)($flightInfo['uld_final_weight'] ?? 850.0),
                            "contains_cargo_awb" => $cargo['awb_number'],
                            "ramp_loading_status" => "TRANSFERRED_TO_AIRCRAFT_BELLY"
                        ]
                    ],
                    "total_cargo_payload_kg" => (float)($newFlightWeight ?? 1250.0),
                    "departure_clearance" => "APPROVED",
                    "customs_ceisa_40" => [
                        "gateway" => "CEISA 4.0 Bea Cukai EDI/REST Hub",
                        "regime" => $isInternational ? "EXPORT_INTERNATIONAL_SPPB" : "DOMESTIC_AIRWAY_EXEMPT",
                        "document_number" => $ceisaDocNo,
                        "verified_weight_kg" => $billedWeightKg,
                        "clearance_status" => $isInternational ? "NPE_SPPB_APPROVED" : "DOMESTIC_CLEARED"
                    ],
                    "erp_finance_settlement" => [
                        "erp_system" => "Enterprise ERP AR Billing Webhook",
                        "invoice_number" => $erpInvoiceNo,
                        "chargeable_weight_kg" => $chargeableWeight7,
                        "volume_cbm" => $heaInfo7['volume_cbm'],
                        "base_tariff_idr_per_kg" => $tariffPerKgIdr,
                        "cold_chain_surcharge_idr" => $coldChainFeeIdr,
                        "heavy_cargo_surcharge_idr" => $heavyCargoFeeIdr,
                        "is_heavy_cargo" => $heaInfo7['is_hea'],
                        "total_amount_idr" => $handlingFeeIdr,
                        "e_cca_adjustment_required" => $needsCca,
                        "posting_status" => $needsCca ? "AUTO_POSTED_WITH_CCA_AMENDMENT" : "AUTO_POSTED_NO_REENTRY"
                    ],
                    "timestamp" => date('c')
                ];

                $responsePayload = [
                    "status" => "200_OK",
                    "message" => "SELESAI & TERKIRIM: Manifes penerbangan final, SPPB CEISA (" . $ceisaDocNo . "), & Auto-Invoice ERP (" . $erpInvoiceNo . ") telah diterbitkan.",
                    "delivery_status" => "SENT_TO_COCKPIT_AND_LOADED",
                    "electronic_loadsheet_status" => "SENT_TO_COCKPIT_EFB",
                    "ceisa_customs_ref" => $ceisaDocNo,
                    "erp_invoice_ref" => $erpInvoiceNo,
                    "erp_total_idr" => $handlingFeeIdr,
                    "aircraft_ramp_status" => "LOADED_AND_READY_FOR_PUSHBACK",
                    "workflow_completed" => true
                ];

                logTransaction($db, $cargoId, 7, "Update Manifes, CEISA 4.0 & ERP Settlement", "Airport Ramp Dolly, High-Loader & EFB", "CMS, Airline DCS, CEISA 4.0 & ERP Finance", "Penerbitan Loadsheet Final, Sinkronisasi CEISA & Auto-Invoice ERP (Zero Re-entry)", $jsonPayload, $responsePayload);
                break;

            default:
                return ['success' => false, 'message' => 'Tahapan ' . $stage . ' tidak valid'];
        }

        // Selalu ambil data kargo paling mutakhir beserta info truk, ULD, flight, dan AVSEC
        $stmtCargoAfter = $db->prepare("
            SELECT c.*, 
                   t.truck_plate, t.dock_slot, t.driver_name, t.transporter_company, t.booking_code, t.arrival_time, t.status as truck_status,
                   u.uld_code, u.uld_type, u.compartment, u.current_weight_kg as uld_weight, u.max_weight_kg as uld_max_weight,
                   f.flight_number, f.destination as flight_destination, f.aircraft_type, f.departure_time, f.max_cargo_weight_kg as flight_max_weight,
                   s.xray_result, s.inspector_id, s.csd_number, s.check_time, s.notes as avsec_notes
            FROM cargo_shipments c
            LEFT JOIN truck_arrivals t ON c.truck_arrival_id = t.id
            LEFT JOIN uld_containers u ON c.uld_id = u.id
            LEFT JOIN flight_manifests f ON u.flight_id = f.id
            LEFT JOIN security_checks s ON s.cargo_id = c.id
            WHERE c.id = ?
        ");
        $stmtCargoAfter->execute([$cargoId]);
        $updatedCargo = $stmtCargoAfter->fetch();

        $tmsData = [
            'truck_id' => $updatedCargo['truck_arrival_id'],
            'truck_plate' => $updatedCargo['truck_plate'],
            'driver_name' => $updatedCargo['driver_name'],
            'transporter_company' => $updatedCargo['transporter_company'],
            'dock_slot' => $updatedCargo['dock_slot'],
            'booking_code' => $updatedCargo['booking_code'],
            'arrival_time' => $updatedCargo['arrival_time'],
            'truck_status' => $updatedCargo['truck_status'] ?? 'ARRIVED',
            'gate_verified' => ((int)$updatedCargo['current_stage'] >= 2 || $updatedCargo['status'] !== 'REGISTERED'),
            'source_system' => 'Single Entry (Input Kargo)',
            'zero_reentry' => true
        ];

        $tmsTrucks = $db->query("
            SELECT id, truck_plate, driver_name, transporter_company, dock_slot, booking_code, arrival_time, status
            FROM truck_arrivals
            ORDER BY arrival_time DESC, created_at DESC
            LIMIT 15
        ")->fetchAll();
        $tmsTotalTrucks = (int)$db->query("SELECT COUNT(*) FROM truck_arrivals")->fetchColumn();
        $tmsActiveDocks = $db->query("
            SELECT id, truck_plate, driver_name, transporter_company, dock_slot, booking_code, arrival_time, status
            FROM truck_arrivals
            WHERE status IN ('ARRIVED', 'UNLOADING')
            ORDER BY arrival_time DESC, created_at DESC
        ")->fetchAll();
        $tmsStatusCounts = ['ALL' => $tmsTotalTrucks, 'SCHEDULED' => 0, 'ARRIVED' => 0, 'UNLOADING' => 0, 'COMPLETED' => 0];
        foreach ($db->query("SELECT status, COUNT(*) as cnt FROM truck_arrivals GROUP BY status")->fetchAll() as $scRow) {
            $tmsStatusCounts[strtoupper((string)$scRow['status'])] = (int)$scRow['cnt'];
        }

        // Sinkronkan Master JSON Payload terbaru ke database
        $masterPayload = syncCargoPayload($db, $cargoId, null, $pendingPayloadMeta);
        $updatedCargo['volume_cbm'] = $masterPayload['cargo_identity']['volume_cbm'] ?? extractCargoVolumeCbm($updatedCargo);
        $updatedCargo['volumetric_weight_kg'] = $masterPayload['cargo_identity']['volumetric_weight_kg'] ?? null;
        $updatedCargo['is_heavy_cargo'] = $masterPayload['cargo_identity']['is_heavy_cargo'] ?? false;
        $updatedCargo['heavy_cargo_surcharge_idr'] = $masterPayload['cargo_identity']['heavy_cargo_surcharge_idr'] ?? 0;
        $updatedCargo['rejected_at_stage'] = $masterPayload['system_metadata']['rejected_at_stage'] ?? null;
        $updatedCargo['rejection_reason'] = $masterPayload['system_metadata']['rejection_reason'] ?? null;
        $updatedCargo['rejection_receipt_no'] = $masterPayload['system_metadata']['rejection_receipt_no'] ?? null;
        $updatedCargo['rejection_note'] = $masterPayload['system_metadata']['rejection_note'] ?? null;
        $updatedCargo['rejected_at_time'] = $masterPayload['system_metadata']['rejected_at_time'] ?? null;
        $uldsList = $db->query("
            SELECT u.*, f.flight_number
            FROM uld_containers u
            LEFT JOIN flight_manifests f ON u.flight_id = f.id
            ORDER BY u.id ASC
        ")->fetchAll();

        $db->commit();
        $msg = 'Tahap ' . $stage . ' berhasil diproses';
        if (($updatedCargo['status'] ?? '') === 'RETURNED_TO_TRUCK') {
            $plateTxt = $updatedCargo['truck_plate'] ?? 'Truk Pengangkut';
            $baTxt = $updatedCargo['rejection_receipt_no'] ?? '';
            $stageTxt = ((int)$stage === 4)
                ? 'Tahap 4 (AVSEC)'
                : (((int)$stage === 5) ? 'Tahap 5 (Smart Scale)' : 'Tahap 6 (Build-Up ULD)');
            $msg = "DITOLAK & DIKEMBALIKAN KE TRUK ({$stageTxt}): Kargo dihentikan permanen & dimobilisasi kembali ke truk {$plateTxt}" . ($baTxt ? " · BA Retur {$baTxt}" : '') . '. Silakan lanjut verifikasi truk berikutnya.';
        } elseif ((int)$stage === 1 && isset($driverDispatchInstruction)) {
            $msg = 'Tahap 1 (TMS Gate Check-In): ' . $driverDispatchInstruction['driver_notification'] . ' [VMS LED: ' . $driverDispatchInstruction['vms_gate_board'] . ']';
        } elseif (isset($agentResult)) {
            $msg = 'Tahap 4 (AI Agent AVSEC): ' . ($agentResult['headline'] ?? 'Diproses');
        } elseif (isset($loadmasterResult)) {
            $msg = 'Tahap ' . $stage . ' (AI Agent Loadmaster): ' . ($loadmasterResult['headline'] ?? 'Diproses');
        } elseif ((int)$stage === 7) {
            $holdSlotText = isset($holdAssign['slot_no']) && isset($aircraftHoldState['max_slots'])
                ? (' · Slot Palka S' . $holdAssign['slot_no'] . '/' . $aircraftHoldState['max_slots'] . ' (' . ($aircraftHoldState['flight_number'] ?? 'GA-777F') . ')')
                : '';
            $msg = 'SELESAI & TERKIRIM (Tahap 7): Kargo sudah dimuat ke pesawat ' . ($updatedCargo['flight_number'] ?? ($aircraftHoldState['flight_number'] ?? 'GA-777F')) . $holdSlotText . ' & Electronic Loadsheet resmi terkirim ke kokpit EFB!';
        }

        // Otonom Penuh: Setelah Tahap 3 (CMS Verified) selesai, langsung jalankan AI Agent AVSEC Tahap 4 secara otomatis tanpa klik manual
        if (
            (int)$stage === 3 &&
            empty($options['skip_auto_avsec']) &&
            (int)($updatedCargo['current_stage'] ?? 0) === 4 &&
            ($updatedCargo['status'] ?? '') === 'SECURITY_CHECK'
        ) {
            $autoStage4 = executeStage($db, $cargoId, 4, 'AUTO', ['auto_chained_from_stage3' => true]);
            if (!empty($autoStage4['success'])) {
                $autoStage4['stage3_cms_message'] = $msg;
                $autoStage4['auto_screened_stage4'] = true;
                $agentHead = $autoStage4['agent']['headline'] ?? ($autoStage4['cargo']['status'] ?? 'CLEARED');
                if (($autoStage4['cargo']['status'] ?? '') === 'SUSPECT') {
                    $autoStage4['message'] = 'Tahap 3 (CMS) Selesai & AI Agent AVSEC Otomatis Berjalan: ' . $agentHead . ' Kargo dikunci di Ruang Karantina Zone 3B.';
                } else {
                    $autoStage4['message'] = 'Tahap 3 (CMS) Selesai & AI Agent AVSEC Otomatis Berjalan: ' . $agentHead . ' Sertifikat CSD otomatis diterbitkan.';
                }
                return $autoStage4;
            }
        }
        $res = [
            'success' => true,
            'message' => $msg,
            'stage' => $stage,
            'cargo_id' => $cargoId,
            'cargo' => $updatedCargo,
            'tms_data' => $tmsData,
            'tms_trucks' => $tmsTrucks,
            'tms_total_trucks' => $tmsTotalTrucks,
            'tms_active_docks' => $tmsActiveDocks,
            'tms_status_counts' => $tmsStatusCounts,
            'ulds' => $uldsList,
            'payload' => $masterPayload
        ];
        if (!empty($stageResponseExtras)) {
            $res = array_merge($res, $stageResponseExtras);
        }
        if (isset($driverDispatchInstruction)) {
            $res['driver_dispatch_instruction'] = $driverDispatchInstruction;
        }
        if (isset($aircraftHoldState)) {
            $res['aircraft_hold'] = $aircraftHoldState;
        }
        if (isset($holdAssign)) {
            $res['hold_slot'] = $holdAssign;
        }
        if (isset($agentResult)) {
            $res['agent'] = $agentResult;
        }
        if (isset($loadmasterResult)) {
            $res['loadmaster_agent'] = $loadmasterResult;
        }
        if (isset($heavyCargoSummary)) {
            $res['heavy_cargo'] = $heavyCargoSummary;
        }
        if (isset($paymentNotification)) {
            $res['payment_notification'] = $paymentNotification;
        }
        if (isset($newTruckRecord)) {
            $res['truck'] = $newTruckRecord;
        }
        return $res;

    } catch (Exception $e) {
        $db->rollBack();
        return ['success' => false, 'message' => $e->getMessage()];
    }
}

function executeResilienceScenario($db, $cargo, $scenario) {
    $cargoId = $cargo['id'];
    $awb = $cargo['awb_number'];
    $sscc = $cargo['sscc'];

    if ($scenario === 'barcode_noread') {
        $req = [
            'event_type' => 'WCS_CONVEYOR_NO_READ_EXCEPTION',
            'cargo_id' => $cargoId,
            'awb_number' => $awb,
            'sscc_attempted' => $sscc,
            'scanner_device' => 'EDGE-AIDC-TUNNEL-02 (2.5 m/s)',
            'error_code' => 'GS1_MOD10_DECODE_FAILURE',
            'wcs_plc_action' => 'ACTUATE_PNEUMATIC_DIVERTER_TO_REJECT_SPUR_01',
            'main_conveyor_status' => 'RUNNING_2.5_MPS_UNINTERRUPTED',
            'handheld_pda_alert' => 'DISPATCHED_TO_LANE_SUPERVISOR',
            'timestamp' => date('c')
        ];
        $resp = [
            'status' => '422_NO_READ_DIVERTED',
            'message' => 'Exception MHE: Label SSCC gagal terbaca pada belt 2,5 m/s. WCS PLC membelokkan fisik kargo ke Reject Spur 01 & mengirim alert ke PDA operator. Konveyor utama tetap berjalan normal.',
            'wcs_plc_action' => 'ACTUATE_PNEUMATIC_DIVERTER_TO_REJECT_SPUR_01',
            'physical_lane' => 'REJECT_SPUR_01',
            'main_conveyor_status' => 'RUNNING_2.5_MPS_UNINTERRUPTED',
            'recovery_action' => 'OPERATOR_PDA_RESCAN_REQUIRED'
        ];
        logTransaction($db, $cargoId, max(2, (int)$cargo['current_stage']), 'Exception Handling: Barcode No-Read (WCS Diverter)', 'Tunnel Scanner & WCS Pneumatic Diverter', 'Warehouse Control System (WCS) & PDA Alert', 'Isolasi Fisik ke Reject Spur Lane tanpa Hentikan Belt Utama', $req, $resp, 422);
        return ['success' => true, 'scenario' => $scenario, 'http_status' => 422, 'request' => $req, 'response' => $resp, 'message' => $resp['message']];
    }

    if ($scenario === 'barcode_noread_recover') {
        $req = [
            'event_type' => 'PDA_MANUAL_RESCAN_RECOVERY',
            'cargo_id' => $cargoId,
            'awb_number' => $awb,
            'verified_sscc_18' => $sscc,
            'pda_operator_id' => 'OPR-WH-SPUR-02',
            'new_label_printed' => true,
            'wcs_plc_action' => 'MERGE_CARGO_BACK_TO_MAIN_BELT',
            'timestamp' => date('c')
        ];
        $resp = [
            'status' => '200_OK_RECOVERED',
            'message' => "Recovery Berhasil: Label SSCC ($sscc) berhasil dipindai ulang via PDA Handheld & dicetak ulang. Kargo kembali ke jalur utama konveyor (RTO < 90 detik).",
            'physical_lane' => 'MAIN_LINE_REJOINED'
        ];
        logTransaction($db, $cargoId, max(2, (int)$cargo['current_stage']), 'Recovery MHE: PDA Re-Scan Reject Spur', 'Zebra PDA Handheld & Thermal Printer', 'WCS & CMS SSoT', 'Pemulihan Kargo dari Reject Spur Kembali ke Konveyor Utama', $req, $resp, 200);
        return ['success' => true, 'scenario' => $scenario, 'http_status' => 200, 'request' => $req, 'response' => $resp, 'message' => $resp['message']];
    }

    if ($scenario === 'network_dlq_backoff') {
        $backoffSchedule = [
            ['attempt' => 1, 'formula' => '1s * 2^0 + 0.14s jitter', 'wait_sec' => 1.14, 'result' => 'HTTP 503 Timeout'],
            ['attempt' => 2, 'formula' => '1s * 2^1 + 0.31s jitter', 'wait_sec' => 2.31, 'result' => 'HTTP 503 Timeout'],
            ['attempt' => 3, 'formula' => '1s * 2^2 + 0.22s jitter', 'wait_sec' => 4.22, 'result' => 'HTTP 503 Timeout'],
            ['attempt' => 4, 'formula' => '1s * 2^3 + 0.41s jitter', 'wait_sec' => 8.41, 'result' => 'MAX_RETRIES_MOVED_TO_DLQ']
        ];
        $req = [
            'event_type' => 'EXTERNAL_API_TIMEOUT_BCP_TEST',
            'target_endpoints' => ['https://dcs.airline-ops.id/cargo-xml/fwb', 'https://ceisa40.beacukai.go.id/api/npe'],
            'cargo_id' => $cargoId,
            'awb_number' => $awb,
            'idempotency_key' => 'IDEMP-' . substr(hash('sha256', $cargoId . $sscc . date('YmdH')), 0, 12),
            'exponential_backoff_trace' => $backoffSchedule,
            'dead_letter_queue' => 'DLQ_EXTERNAL_SYNC_01',
            'bcp_edge_mode' => 'EDGE_LOCAL_CACHING_ACTIVE_RPO_ZERO',
            'timestamp' => date('c')
        ];
        $resp = [
            'status' => '503_ISOLATED_IN_DLQ_AND_EDGE_BCP',
            'message' => 'BCP & Resilient Recovery Aktif: Server DCS/CEISA timeout (503). Setelah 4x Exponential Backoff + Jitter, pesan diisolasi aman ke Dead Letter Queue (DLQ) & Edge Server Lokal mengambil alih (RPO = 0). Kargo lain tetap diproses lancar.',
            'dlq_queue' => 'DLQ_EXTERNAL_SYNC_01',
            'dlq_message_id' => 'DLQ-MSG-' . strtoupper(substr(md5($cargoId . microtime()), 0, 8)),
            'edge_bcp_mode' => 'EDGE_LOCAL_CACHING_ACTIVE_RPO_ZERO',
            'data_loss_pct' => 0.0,
            'retry_backoff_trace' => $backoffSchedule
        ];
        logTransaction($db, $cargoId, max(3, (int)$cargo['current_stage']), 'BCP & Resilience: Exponential Backoff -> DLQ', 'Edge API Gateway & UPS Local Server', 'Message Broker (DLQ) & Edge BCP Continuity', 'Isolasi Timeout HTTP 503 via Exponential Backoff & Edge Offline RPO=0', $req, $resp, 503);
        return ['success' => true, 'scenario' => $scenario, 'http_status' => 503, 'request' => $req, 'response' => $resp, 'message' => $resp['message']];
    }

    if ($scenario === 'dlq_reconcile') {
        $req = [
            'event_type' => 'DLQ_REPLAY_RECONCILIATION',
            'cargo_id' => $cargoId,
            'awb_number' => $awb,
            'source_queue' => 'DLQ_EXTERNAL_SYNC_01',
            'idempotent_replay_safe' => true,
            'reconciled_systems' => ['Airline DCS Cargo-XML', 'Bea Cukai CEISA 4.0', 'ERP Billing'],
            'timestamp' => date('c')
        ];
        $resp = [
            'status' => '200_OK_RECONCILED',
            'message' => 'Rekonsiliasi DLQ Selesai: Seluruh payload tertunda berhasil dikirim ulang (replay aman idempoten) ke Airline DCS, CEISA 4.0 & ERP tanpa duplikasi data.'
        ];
        logTransaction($db, $cargoId, max(3, (int)$cargo['current_stage']), 'BCP Recovery: DLQ Auto-Reconciliation', 'Edge Broker Reconciler', 'Airline DCS, CEISA 4.0 & ERP Sync', 'Sinkronisasi Ulang Pesan DLQ Setelah Jaringan Pulih (RPO=0)', $req, $resp, 200);
        return ['success' => true, 'scenario' => $scenario, 'http_status' => 200, 'request' => $req, 'response' => $resp, 'message' => $resp['message']];
    }

    return ['success' => false, 'message' => 'Skenario exception tidak dikenal'];
}

function logTransaction($db, $cargoId, $stage, $stageName, $hardware, $software, $action, $payload, $response, $httpStatus = 200, $customId = null) {
    $logId = $customId ?: ($GLOBALS['active_idemp_log_id'] ?? null);
    if (!$logId) {
        $logId = 'LOG-' . uniqid();
    } else {
        $GLOBALS['active_idemp_log_id'] = null;
    }
    $stmt = $db->prepare("
        INSERT INTO scan_logs (
            id, cargo_id, stage, stage_name, hardware_device,
            software_system, action, json_payload, response_payload,
            http_status, timestamp
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
    ");
    $stmt->execute([
        $logId,
        $cargoId,
        $stage,
        $stageName,
        $hardware,
        $software,
        $action,
        json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
        json_encode($response, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
        $httpStatus
    ]);
}
