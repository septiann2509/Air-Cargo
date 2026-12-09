<?php
// api/cargo.php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/cargo_payload.php';
require_once __DIR__ . '/../config/avsec_agent.php';
require_once __DIR__ . '/../config/loadmaster_agent.php';

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? 'list';
$db = getDb();

/**
 * Helper terpadu untuk paginasi, filter status, dan occupancy dock di TMS.
 */
function buildTmsQueueData(PDO $db, array $params = []): array {
    $page = max(1, (int)($params['page'] ?? 1));
    $limitRaw = (string)($params['limit'] ?? '15');
    $showAll = ($limitRaw === 'all');
    $limit = $showAll ? 200 : max(5, min(100, (int)$limitRaw));
    $statusFilter = strtoupper(trim((string)($params['status'] ?? 'ALL')));
    $search = trim((string)($params['search'] ?? ''));

    $validStatuses = ['SCHEDULED', 'ARRIVED', 'UNLOADING', 'COMPLETED'];
    $whereParts = [];
    $bind = [];

    if (in_array($statusFilter, $validStatuses, true)) {
        $whereParts[] = 'status = ?';
        $bind[] = $statusFilter;
    } else {
        $statusFilter = 'ALL';
    }

    if ($search !== '') {
        $whereParts[] = '(truck_plate LIKE ? OR driver_name LIKE ? OR transporter_company LIKE ? OR dock_slot LIKE ? OR booking_code LIKE ?)';
        $like = '%' . $search . '%';
        array_push($bind, $like, $like, $like, $like, $like);
    }

    $whereSql = !empty($whereParts) ? (' WHERE ' . implode(' AND ', $whereParts)) : '';

    $totalAll = (int)$db->query("SELECT COUNT(*) FROM truck_arrivals")->fetchColumn();

    $countStmt = $db->prepare("SELECT COUNT(*) FROM truck_arrivals" . $whereSql);
    $countStmt->execute($bind);
    $totalFiltered = (int)$countStmt->fetchColumn();

    $totalPages = $showAll ? 1 : max(1, (int)ceil($totalFiltered / $limit));
    if ($page > $totalPages) {
        $page = $totalPages;
    }
    $offset = ($page - 1) * $limit;

    $sql = "
        SELECT id, truck_plate, driver_name, transporter_company, dock_slot, booking_code, arrival_time, status
        FROM truck_arrivals
        {$whereSql}
        ORDER BY arrival_time DESC, created_at DESC
        LIMIT " . (int)$limit . " OFFSET " . (int)$offset;
    $listStmt = $db->prepare($sql);
    $listStmt->execute($bind);
    $trucks = $listStmt->fetchAll();

    $statusCounts = ['ALL' => $totalAll, 'SCHEDULED' => 0, 'ARRIVED' => 0, 'UNLOADING' => 0, 'COMPLETED' => 0];
    $cntRows = $db->query("SELECT status, COUNT(*) as cnt FROM truck_arrivals GROUP BY status")->fetchAll();
    foreach ($cntRows as $cr) {
        $stKey = strtoupper((string)$cr['status']);
        $statusCounts[$stKey] = (int)$cr['cnt'];
    }

    $activeDockTrucks = $db->query("
        SELECT id, truck_plate, driver_name, transporter_company, dock_slot, booking_code, arrival_time, status
        FROM truck_arrivals
        WHERE status IN ('ARRIVED', 'UNLOADING')
        ORDER BY arrival_time DESC, created_at DESC
    ")->fetchAll();

    return [
        'trucks' => $trucks,
        'total_all' => $totalAll,
        'total_filtered' => $totalFiltered,
        'page' => $page,
        'limit' => $showAll ? 'all' : $limit,
        'total_pages' => $totalPages,
        'status_filter' => $statusFilter,
        'search' => $search,
        'status_counts' => $statusCounts,
        'active_dock_trucks' => $activeDockTrucks
    ];
}

try {
    if ($action === 'list') {
        $stmt = $db->query("
            SELECT 
                c.*, 
                CONCAT('CMP-', c.id) as cargo_payload_id,
                t.truck_plate, t.dock_slot, t.driver_name, t.transporter_company, t.booking_code, t.status as truck_status,
                u.uld_code, u.compartment,
                f.flight_number, f.destination as flight_dest
            FROM cargo_shipments c
            LEFT JOIN truck_arrivals t ON c.truck_arrival_id = t.id
            LEFT JOIN uld_containers u ON c.uld_id = u.id
            LEFT JOIN flight_manifests f ON u.flight_id = f.id
            ORDER BY c.created_at DESC
        ");
        $cargos = $stmt->fetchAll();
        jsonResponse(['success' => true, 'data' => $cargos]);
    }

    if ($action === 'tms_queue') {
        $q = buildTmsQueueData($db, $_GET);
        jsonResponse([
            'success' => true,
            'tms_trucks' => $q['trucks'],
            'tms_total_trucks' => $q['total_all'],
            'tms_filtered_trucks' => $q['total_filtered'],
            'page' => $q['page'],
            'limit' => $q['limit'],
            'total_pages' => $q['total_pages'],
            'status_filter' => $q['status_filter'],
            'status_counts' => $q['status_counts'],
            'tms_active_docks' => $q['active_dock_trucks']
        ]);
    }

    if ($action === 'live_queue') {
        ensureAvsecDecisionTable($db);
        ensureLoadmasterDecisionTable($db);
        if (php_sapi_name() !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
            @session_write_close();
        }
        $priorityCargoId = trim((string)($_GET['cargo_id'] ?? ''));
        $rawTrackIds = trim((string)($_GET['track_ids'] ?? ''));

        $baseLiveSelectSql = "
            SELECT c.id, c.awb_number, c.sscc, c.gtin, c.batch_no, c.expiry_date,
                   c.shipper, c.consignee, c.description, c.commodity_type, c.quantity,
                   c.declared_weight_kg, c.actual_weight_kg, c.truck_arrival_id, c.uld_id,
                   c.current_stage, c.status, c.cargo_payload, c.created_at,
                   t.truck_plate, t.driver_name, t.transporter_company, t.dock_slot, t.booking_code, t.status as truck_status,
                   s.xray_result, s.csd_number,
                   w.actual_weight_kg as scale_weight_kg, w.tolerance_status,
                   u.uld_code, u.max_weight_kg as uld_max_weight_kg,
                   f.flight_number, f.destination as flight_destination
            FROM cargo_shipments c
            LEFT JOIN truck_arrivals t ON c.truck_arrival_id = t.id
            LEFT JOIN security_checks s ON s.cargo_id = c.id
            LEFT JOIN weight_records w ON w.cargo_id = c.id
            LEFT JOIN uld_containers u ON c.uld_id = u.id
            LEFT JOIN flight_manifests f ON u.flight_id = f.id
        ";

        $pendingRows = $db->query($baseLiveSelectSql . "
            WHERE ((c.current_stage < 7 OR c.status = 'ALLOCATED') AND c.status NOT IN ('SUSPECT', 'RETURNED_TO_TRUCK', 'LOADED'))
            ORDER BY CASE WHEN c.current_stage > 1 OR c.status != 'REGISTERED' THEN 0 ELSE 1 END ASC,
                     c.current_stage DESC,
                     c.created_at DESC,
                     c.id DESC
            LIMIT 30
        ")->fetchAll();

        $includePriority = null;
        if ($priorityCargoId !== '') {
            $foundInPending = false;
            foreach ($pendingRows as $idx => $pr) {
                if ($pr['id'] === $priorityCargoId) {
                    $foundInPending = true;
                    if ($idx > 0) {
                        array_splice($pendingRows, $idx, 1);
                        array_unshift($pendingRows, $pr);
                    }
                    break;
                }
            }
            if (!$foundInPending) {
                $pStmt = $db->prepare($baseLiveSelectSql . "
                    WHERE c.id = ?
                    LIMIT 1
                ");
                $pStmt->execute([$priorityCargoId]);
                $includePriority = $pStmt->fetch() ?: null;
            }
        }

        $formatLiveRow = function(array $row) use ($db): array {
            $preAlertXray = 'CLEARED';
            $preGateProfile = null;
            $simScaleWt = null;
            $volumeCbm = null;
            $selectedFlightNumber = null;
            $selectedFlightDest = null;
            $shipperAddress = null;
            $consigneeAddress = null;
            $rejectedAtStage = null;
            $rejectionReason = null;
            $rejectionReceiptNo = null;
            $rejectionNote = null;
            $rejectedAtTime = null;
            if (!empty($row['cargo_payload'])) {
                $dec = json_decode($row['cargo_payload'], true);
                if (is_array($dec)) {
                    $sm = $dec['system_metadata'] ?? [];
                    $ci = $dec['cargo_identity'] ?? [];
                    if (!empty($sm['pre_alert_xray_scenario'])) {
                        $preAlertXray = strtoupper((string)$sm['pre_alert_xray_scenario']);
                    }
                    $preGateProfile = $sm['pre_gate_profile'] ?? null;
                    if (isset($sm['simulated_scale_weight_kg']) && is_numeric($sm['simulated_scale_weight_kg'])) {
                        $simScaleWt = (float)$sm['simulated_scale_weight_kg'];
                    }
                    $v = $sm['volume_cbm'] ?? ($ci['volume_cbm'] ?? null);
                    if ($v !== null && is_numeric($v) && (float)$v > 0) {
                        $volumeCbm = round((float)$v, 2);
                    }
                    $selectedFlightNumber = $sm['selected_flight_number'] ?? ($dec['lifecycle']['assigned_flight'] ?? null);
                    $selectedFlightDest = $sm['selected_flight_destination'] ?? ($ci['destination'] ?? null);
                    $shipperAddress = $sm['shipper_address'] ?? ($ci['shipper_address'] ?? null);
                    $consigneeAddress = $sm['consignee_address'] ?? ($ci['consignee_address'] ?? null);
                    $rejectedAtStage = $sm['rejected_at_stage'] ?? null;
                    $rejectionReason = $sm['rejection_reason'] ?? null;
                    $rejectionReceiptNo = $sm['rejection_receipt_no'] ?? null;
                    $rejectionNote = $sm['rejection_note'] ?? null;
                    $rejectedAtTime = $sm['rejected_at_time'] ?? null;
                }
            }
            $evalWt = $row['actual_weight_kg'] !== null
                ? (float)$row['actual_weight_kg']
                : ($simScaleWt ?: (float)$row['declared_weight_kg']);
            $heaInfo = evaluateHeavyCargoByVolumeAndWeight($evalWt, max(1, (int)$row['quantity']), $volumeCbm, (string)$row['awb_number']);
            $agentStmt = $db->prepare("SELECT result_json FROM avsec_agent_decisions WHERE cargo_id = ? ORDER BY created_at DESC LIMIT 1");
            $agentStmt->execute([$row['id']]);
            $agentJson = $agentStmt->fetchColumn();
            $agentObj = $agentJson ? json_decode($agentJson, true) : null;

            $resolvedXray = $row['xray_result']
                ?: (($row['status'] === 'SUSPECT') ? 'SUSPECT' : (($agentObj['decision'] ?? null) ?: $preAlertXray));
            $loadmasterObj = ((int)$row['current_stage'] >= 6 || in_array((string)$row['status'], ['WEIGHED', 'ALLOCATED', 'LOADED'], true) || ($row['status'] === 'RETURNED_TO_TRUCK' && (int)$row['current_stage'] >= 5))
                ? getLatestLoadmasterDecision($db, (string)$row['id'])
                : null;

            return [
                'id' => $row['id'],
                'awb_number' => $row['awb_number'],
                'sscc' => $row['sscc'],
                'shipper' => $row['shipper'],
                'consignee' => $row['consignee'],
                'shipper_address' => $shipperAddress,
                'consignee_address' => $consigneeAddress,
                'description' => $row['description'],
                'commodity_type' => $row['commodity_type'],
                'quantity' => (int)$row['quantity'],
                'declared_weight_kg' => (float)$row['declared_weight_kg'],
                'actual_weight_kg' => $row['actual_weight_kg'] !== null ? (float)$row['actual_weight_kg'] : $simScaleWt,
                'simulated_scale_weight_kg' => $simScaleWt,
                'volume_cbm' => $heaInfo['volume_cbm'],
                'volumetric_weight_kg' => $heaInfo['volumetric_weight_kg'],
                'is_hea' => $heaInfo['is_hea'],
                'heavy_by_volume' => $heaInfo['heavy_by_volume'],
                'heavy_cargo_surcharge_idr' => $heaInfo['heavy_cargo_surcharge_idr'],
                'payment_notification' => $heaInfo['payment_notification'],
                'current_stage' => (int)$row['current_stage'],
                'status' => $row['status'],
                'rejected_at_stage' => $rejectedAtStage ?? (($row['status'] === 'RETURNED_TO_TRUCK') ? (int)$row['current_stage'] : null),
                'rejection_reason' => $rejectionReason,
                'rejection_receipt_no' => $rejectionReceiptNo,
                'rejection_note' => $rejectionNote,
                'rejected_at_time' => $rejectedAtTime,
                'truck_arrival_id' => $row['truck_arrival_id'],
                'truck_plate' => $row['truck_plate'] ?: 'B 9482 KXA',
                'driver_name' => $row['driver_name'] ?: 'Suryadi Pratama',
                'transporter_company' => $row['transporter_company'] ?: 'PT Intermodal Logistik Sejahtera',
                'dock_slot' => $row['dock_slot'] ?: 'PENDING_TMS',
                'booking_code' => $row['booking_code'] ?: '-',
                'truck_status' => $row['truck_status'] ?: 'SCHEDULED',
                'xray_result' => strtoupper((string)$resolvedXray),
                'pre_gate_profile' => $preGateProfile,
                'uld_code' => $row['uld_code'] ?: 'AKE-12345-GA',
                'uld_max_weight_kg' => (float)($row['uld_max_weight_kg'] ?? 1588.0),
                'flight_number' => $row['flight_number'] ?: ($selectedFlightNumber ?: 'GA-707'),
                'flight_destination' => $row['flight_destination'] ?: ($selectedFlightDest ?: 'DPS (Denpasar/Bali)'),
                'agent' => $agentObj,
                'loadmaster_agent' => $loadmasterObj
            ];
        };

        $quarantinedRows = $db->query($baseLiveSelectSql . "
            WHERE c.status = 'SUSPECT'
            ORDER BY c.created_at DESC, c.id DESC
            LIMIT 6
        ")->fetchAll();

        $trackedItems = [];
        if ($rawTrackIds !== '') {
            $trackIdList = array_values(array_unique(array_filter(array_map('trim', explode(',', $rawTrackIds)), fn($v) => $v !== '')));
            $trackIdList = array_slice($trackIdList, 0, 30);
            if (!empty($trackIdList)) {
                $placeholders = implode(',', array_fill(0, count($trackIdList), '?'));
                $tStmt = $db->prepare($baseLiveSelectSql . " WHERE c.id IN ({$placeholders})");
                $tStmt->execute($trackIdList);
                $trackedItems = array_map($formatLiveRow, $tStmt->fetchAll());
            }
        }

        $queueItems = array_map($formatLiveRow, $pendingRows);
        $quarantinedItems = array_map($formatLiveRow, $quarantinedRows);
        $priorityItem = $includePriority ? $formatLiveRow($includePriority) : null;

        $countsRow = $db->query("
            SELECT
                COUNT(*) AS total_count,
                SUM(CASE WHEN (current_stage < 7 OR status = 'ALLOCATED') AND status NOT IN ('SUSPECT', 'RETURNED_TO_TRUCK', 'LOADED') THEN 1 ELSE 0 END) AS pending_count,
                SUM(CASE WHEN status = 'LOADED' THEN 1 ELSE 0 END) AS loaded_count,
                SUM(CASE WHEN status = 'SUSPECT' THEN 1 ELSE 0 END) AS suspect_count
            FROM cargo_shipments
        ")->fetch();

        $aircraftHold = getActiveAircraftHoldState($db);

        jsonResponse([
            'success' => true,
            'queue' => $queueItems,
            'quarantined_holds' => $quarantinedItems,
            'tracked_updates' => $trackedItems,
            'priority_item' => $priorityItem,
            'aircraft_hold' => $aircraftHold,
            'counts' => [
                'total' => (int)($countsRow['total_count'] ?? 0),
                'pending' => (int)($countsRow['pending_count'] ?? 0),
                'loaded' => (int)($countsRow['loaded_count'] ?? 0),
                'suspect' => (int)($countsRow['suspect_count'] ?? 0)
            ]
        ]);
    }

    if ($action === 'tms') {
        $id = $_GET['id'] ?? $_GET['cargo_id'] ?? '';
        if ($id) {
            $stmt = $db->prepare("
                SELECT t.id as truck_id, t.truck_plate, t.driver_name, t.transporter_company,
                       t.dock_slot, t.booking_code, t.arrival_time, t.status as truck_status,
                       c.id as cargo_id, c.current_stage, c.status as cargo_status
                FROM cargo_shipments c
                LEFT JOIN truck_arrivals t ON c.truck_arrival_id = t.id
                WHERE c.id = ?
            ");
            $stmt->execute([$id]);
        } else {
            $stmt = $db->query("
                SELECT t.id as truck_id, t.truck_plate, t.driver_name, t.transporter_company,
                       t.dock_slot, t.booking_code, t.arrival_time, t.status as truck_status,
                       c.id as cargo_id, c.current_stage, c.status as cargo_status
                FROM cargo_shipments c
                LEFT JOIN truck_arrivals t ON c.truck_arrival_id = t.id
                ORDER BY c.created_at DESC
                LIMIT 1
            ");
        }
        $row = $stmt->fetch();
        if (!$row) {
            jsonResponse(['success' => false, 'message' => 'Data TMS tidak ditemukan'], 404);
        }

        $q = buildTmsQueueData($db, $_GET);

        jsonResponse([
            'success' => true,
            'tms_data' => [
                'truck_id' => $row['truck_id'],
                'truck_plate' => $row['truck_plate'],
                'driver_name' => $row['driver_name'],
                'transporter_company' => $row['transporter_company'],
                'dock_slot' => $row['dock_slot'],
                'booking_code' => $row['booking_code'],
                'arrival_time' => $row['arrival_time'],
                'truck_status' => $row['truck_status'],
                'current_stage' => (int)$row['current_stage'],
                'gate_verified' => ((int)$row['current_stage'] >= 2 || $row['cargo_status'] !== 'REGISTERED'),
                'source_system' => 'Single Entry (Input Kargo)',
                'zero_reentry' => true
            ],
            'tms_trucks' => $q['trucks'],
            'tms_total_trucks' => $q['total_all'],
            'tms_filtered_trucks' => $q['total_filtered'],
            'tms_page' => $q['page'],
            'tms_limit' => $q['limit'],
            'tms_total_pages' => $q['total_pages'],
            'tms_status_counts' => $q['status_counts'],
            'tms_active_docks' => $q['active_dock_trucks']
        ]);
    }

    if ($action === 'master_payload') {
        $id = $_GET['id'] ?? '';
        if (!$id) {
            jsonResponse(['success' => false, 'message' => 'Cargo ID required'], 400);
        }
        $payload = syncCargoPayload($db, $id);
        if (!$payload) {
            jsonResponse(['success' => false, 'message' => 'Cargo not found'], 404);
        }
        jsonResponse([
            'success' => true,
            'cargo_id' => $id,
            'cargo_payload_id' => 'CMP-' . $id,
            'payload' => $payload
        ]);
    }

    if ($action === 'detail') {
        $id = $_GET['id'] ?? '';
        if (!$id) {
            jsonResponse(['success' => false, 'message' => 'Cargo ID required'], 400);
        }
        $stmt = $db->prepare("
            SELECT 
                c.*, 
                t.truck_plate, t.dock_slot, t.driver_name, t.transporter_company,
                t.booking_code, t.arrival_time, t.status as truck_status,
                u.uld_code, u.uld_type, u.compartment, u.current_weight_kg as uld_weight, u.max_weight_kg as uld_max_weight,
                f.flight_number, f.destination as flight_destination, f.aircraft_type, f.departure_time, f.max_cargo_weight_kg as flight_max_weight,
                s.xray_result, s.inspector_id, s.csd_number, s.check_time, s.notes as avsec_notes,
                w.actual_weight_kg as weighed_kg, w.weight_discrepancy_kg, w.tolerance_status
            FROM cargo_shipments c
            LEFT JOIN truck_arrivals t ON c.truck_arrival_id = t.id
            LEFT JOIN uld_containers u ON c.uld_id = u.id
            LEFT JOIN flight_manifests f ON u.flight_id = f.id
            LEFT JOIN security_checks s ON s.cargo_id = c.id
            LEFT JOIN weight_records w ON w.cargo_id = c.id
            WHERE c.id = ?
        ");
        $stmt->execute([$id]);
        $cargo = $stmt->fetch();

        if (!$cargo) {
            jsonResponse(['success' => false, 'message' => 'Cargo not found'], 404);
        }

        // Ambil scan logs
        $logStmt = $db->prepare("SELECT * FROM scan_logs WHERE cargo_id = ? ORDER BY stage ASC, timestamp ASC");
        $logStmt->execute([$id]);
        $logs = $logStmt->fetchAll();

        // Data khusus TMS (hanya kolom yang dibutuhkan TMS, bebas data kargo internal)
        $tmsData = [
            'truck_id' => $cargo['truck_arrival_id'],
            'truck_plate' => $cargo['truck_plate'],
            'driver_name' => $cargo['driver_name'],
            'transporter_company' => $cargo['transporter_company'],
            'dock_slot' => $cargo['dock_slot'],
            'booking_code' => $cargo['booking_code'],
            'arrival_time' => $cargo['arrival_time'],
            'truck_status' => $cargo['truck_status'] ?? 'SCHEDULED',
            'gate_verified' => ((int)$cargo['current_stage'] >= 2 || $cargo['status'] !== 'REGISTERED'),
            'source_system' => 'Single Entry (Input Kargo)',
            'zero_reentry' => true
        ];

        $q = buildTmsQueueData($db, $_GET);
        $tmsTrucks = $q['trucks'];
        $tmsTotalTrucks = $q['total_all'];

        // Sinkronkan dan ambil Master JSON Payload Terpadu
        $masterPayload = syncCargoPayload($db, $id);
        if (empty($cargo['flight_number']) && !empty($masterPayload['system_metadata']['selected_flight_number'])) {
            $cargo['flight_number'] = $masterPayload['system_metadata']['selected_flight_number'];
        }
        if (empty($cargo['flight_destination']) && !empty($masterPayload['cargo_identity']['destination'])) {
            $cargo['flight_destination'] = $masterPayload['cargo_identity']['destination'];
        }
        if (empty($cargo['aircraft_type']) && !empty($masterPayload['system_metadata']['selected_aircraft_type'])) {
            $cargo['aircraft_type'] = $masterPayload['system_metadata']['selected_aircraft_type'];
        }
        $cargo['shipper_address'] = $masterPayload['cargo_identity']['shipper_address'] ?? null;
        $cargo['consignee_address'] = $masterPayload['cargo_identity']['consignee_address'] ?? null;
        $cargo['rejected_at_stage'] = $masterPayload['system_metadata']['rejected_at_stage'] ?? (($cargo['status'] === 'RETURNED_TO_TRUCK') ? (int)$cargo['current_stage'] : null);
        $cargo['rejection_reason'] = $masterPayload['system_metadata']['rejection_reason'] ?? null;
        $cargo['rejection_receipt_no'] = $masterPayload['system_metadata']['rejection_receipt_no'] ?? null;
        $cargo['rejection_note'] = $masterPayload['system_metadata']['rejection_note'] ?? null;
        $cargo['rejected_at_time'] = $masterPayload['system_metadata']['rejected_at_time'] ?? null;
        $cargoVolCbm = extractCargoVolumeCbm($cargo) ?? ($masterPayload['cargo_identity']['volume_cbm'] ?? null);
        $evalWtDetail = isset($cargo['actual_weight_kg']) && $cargo['actual_weight_kg'] !== null
            ? (float)$cargo['actual_weight_kg']
            : (float)($cargo['declared_weight_kg'] ?? 0);
        $heavyCargoSummary = evaluateHeavyCargoByVolumeAndWeight($evalWtDetail, max(1, (int)($cargo['quantity'] ?? 1)), $cargoVolCbm, (string)$cargo['awb_number']);
        $cargo['volume_cbm'] = $heavyCargoSummary['volume_cbm'];
        $cargo['volumetric_weight_kg'] = $heavyCargoSummary['volumetric_weight_kg'];
        $cargo['is_heavy_cargo'] = $heavyCargoSummary['is_hea'];
        $cargo['heavy_cargo_surcharge_idr'] = $heavyCargoSummary['heavy_cargo_surcharge_idr'];

        // Ambil jejak keputusan AI Agent AVSEC & Loadmaster (jika pernah diproses)
        ensureAvsecDecisionTable($db);
        $agentStmt = $db->prepare("SELECT result_json FROM avsec_agent_decisions WHERE cargo_id = ? ORDER BY created_at DESC LIMIT 1");
        $agentStmt->execute([$id]);
        $agentJson = $agentStmt->fetchColumn();
        $agentData = $agentJson ? json_decode($agentJson, true) : null;

        $loadmasterData = getLatestLoadmasterDecision($db, $id);
        $uldsList = $db->query("
            SELECT u.*, f.flight_number
            FROM uld_containers u
            LEFT JOIN flight_manifests f ON u.flight_id = f.id
            ORDER BY u.id ASC
        ")->fetchAll();

        jsonResponse([
            'success' => true,
            'data' => [
                'cargo' => $cargo,
                'tms_data' => $tmsData,
                'tms_trucks' => $tmsTrucks,
                'tms_total_trucks' => $tmsTotalTrucks,
                'tms_filtered_trucks' => $q['total_filtered'],
                'tms_page' => $q['page'],
                'tms_limit' => $q['limit'],
                'tms_total_pages' => $q['total_pages'],
                'tms_status_counts' => $q['status_counts'],
                'tms_active_docks' => $q['active_dock_trucks'],
                'ulds' => $uldsList,
                'logs' => $logs,
                'payload' => $masterPayload,
                'payload_id' => 'CMP-' . $cargo['id'],
                'agent' => $agentData,
                'loadmaster_agent' => $loadmasterData
            ]
        ]);
    }

    if ($action === 'create' && $method === 'POST') {
        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) {
            jsonResponse(['success' => false, 'message' => 'Body JSON tidak valid'], 400);
        }

        // Generate ID & Data
        $suffix3 = str_pad((string)random_int(100, 999), 3, '0', STR_PAD_LEFT);
        $timeTag = date('His');
        $cargoId = 'CGO-' . date('Ymd') . '-' . $timeTag . '-' . $suffix3;
        $awbNumber = '126-' . random_int(10000000, 99999999);
        // Format GS1 SSCC: 18 digits
        $serial = str_pad((string)random_int(1, 999999), 6, '0', STR_PAD_LEFT);
        $ssccRaw = '389912345000' . $serial;
        $sum = 0;
        for ($i = 0; $i < 17; $i++) {
            $val = (int)$ssccRaw[$i];
            $sum += ($i % 2 === 0) ? ($val * 3) : $val;
        }
        $checkDigit = (10 - ($sum % 10)) % 10;
        $sscc = $ssccRaw . $checkDigit;

        $validCommodities = ['GENERAL_CARGO', 'PERISHABLE', 'DANGEROUS_GOODS', 'VALUABLE', 'PHARMA'];
        $rawGtin = preg_replace('/[^0-9]/', '', (string)($input['gtin'] ?? ''));
        $gtin = ($rawGtin !== '') ? substr($rawGtin, 0, 14) : ('0899' . random_int(1000000000, 9999999999));
        $batchNo = sanitizePlainText($input['batch_no'] ?? '', 40) ?: ('LOT-GEN-' . random_int(1000, 9999));
        $rawExpiry = trim((string)($input['expiry_date'] ?? ''));
        $expiryDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawExpiry) ? $rawExpiry : date('Y-m-d', strtotime('+1 year'));
        $shipper = sanitizePlainText($input['shipper'] ?? '', 100) ?: 'PT Logistik Ekspor Nusantara';
        $consignee = sanitizePlainText($input['consignee'] ?? '', 100) ?: 'Bali Global Distribution Center';
        $description = sanitizePlainText($input['description'] ?? '', 255) ?: 'Paket Kargo Umum Terkonsolidasi';
        $commodityType = in_array($input['commodity_type'] ?? '', $validCommodities, true) ? $input['commodity_type'] : 'GENERAL_CARGO';
        $quantity = max(1, min(100000, (int)($input['quantity'] ?? 50)));
        $declaredWeight = round(max(1.0, min(100000.0, (float)($input['declared_weight_kg'] ?? 350.0))), 2);

        $truckId = 'TRK-' . date('Ymd') . '-' . $timeTag . '-' . random_int(10, 99);
        $rawPlate = strtoupper(sanitizePlainText($input['truck_plate'] ?? '', 20));
        $plate = $rawPlate !== '' ? $rawPlate : ('B ' . random_int(1000, 9999) . ' ' . chr(random_int(65, 90)) . chr(random_int(65, 90)));
        $validDocks = ['DOCK-01', 'DOCK-02', 'DOCK-03'];
        $dock = in_array($input['dock_slot'] ?? '', $validDocks, true) ? $input['dock_slot'] : 'DOCK-02';
        $driverName = sanitizePlainText($input['driver_name'] ?? '', 80) ?: 'Suryadi Pratama';
        $transporter = sanitizePlainText($input['transporter_company'] ?? '', 100) ?: 'PT Intermodal Logistik Sejahtera';
        $bookingCode = 'TAS-SLOT-' . random_int(1000, 9999);

        $db->beginTransaction();

        $stmtTruck = $db->prepare("
            INSERT INTO truck_arrivals (id, truck_plate, driver_name, transporter_company, dock_slot, booking_code, arrival_time, status, notes)
            VALUES (?, ?, ?, ?, ?, ?, NOW(), 'SCHEDULED', ?)
        ");
        $stmtTruck->execute([
            $truckId,
            $plate,
            $driverName,
            $transporter,
            $dock,
            $bookingCode,
            'Pre-alert booking otomatis dari Input Kargo (Zero Re-entry)'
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

        $db->commit();

        $masterPayload = syncCargoPayload($db, $cargoId);

        jsonResponse([
            'success' => true,
            'message' => 'Kargo berhasil dibuat (Zero Re-entry)',
            'cargo_id' => $cargoId,
            'cargo_payload_id' => 'CMP-' . $cargoId,
            'sscc' => $sscc,
            'awb_number' => $awbNumber,
            'payload' => $masterPayload
        ]);
    }

    jsonResponse(['success' => false, 'message' => 'Invalid action'], 400);

} catch (Exception $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    jsonResponse(['success' => false, 'message' => getSafeErrorMessage($e)], 500);
}
