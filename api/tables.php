<?php
// api/tables.php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/cargo_payload.php';
require_once __DIR__ . '/../config/avsec_agent.php';
require_once __DIR__ . '/../config/loadmaster_agent.php';

$table = $_GET['table'] ?? 'cargo_shipments';
$search = sanitizePlainText($_GET['search'] ?? '', 100);
$allowedTables = [
    'cargo_shipments',
    'truck_arrivals',
    'security_checks',
    'weight_records',
    'uld_containers',
    'flight_manifests',
    'aircraft_hold_slots',
    'avsec_agent_decisions',
    'loadmaster_agent_decisions',
    'scan_logs',
    'users'
];

if (!in_array($table, $allowedTables, true)) {
    jsonResponse(['success' => false, 'message' => 'Tabel tidak valid'], 400);
}

try {
    $db = getDb();

    if ($table === 'aircraft_hold_slots') {
        ensureAircraftHoldSchema($db);
    } elseif ($table === 'avsec_agent_decisions') {
        ensureAvsecDecisionTable($db);
    } elseif ($table === 'loadmaster_agent_decisions') {
        ensureLoadmasterDecisionTable($db);
    }
    
    // Dapatkan skema kolom
    $colsStmt = $db->query("DESCRIBE `$table`");
    $columns = $colsStmt->fetchAll();
    $columnNames = array_column($columns, 'Field');

    $sql = "SELECT * FROM `$table`";
    $params = [];

    if ($search !== '') {
        $whereClauses = [];
        foreach ($columnNames as $col) {
            if ($table === 'users' && $col === 'password') {
                continue;
            }
            $whereClauses[] = "`$col` LIKE ?";
            $params[] = "%$search%";
        }
        if (!empty($whereClauses)) {
            $sql .= " WHERE " . implode(' OR ', $whereClauses);
        }
    }

    // Default sorting
    if (in_array('created_at', $columnNames, true)) {
        $sql .= " ORDER BY created_at DESC";
    } elseif (in_array('timestamp', $columnNames, true)) {
        $sql .= " ORDER BY timestamp DESC";
    } elseif (in_array('loaded_at', $columnNames, true)) {
        $sql .= " ORDER BY loaded_at DESC";
    } elseif (in_array('id', $columnNames, true)) {
        $sql .= " ORDER BY id DESC";
    }

    $sql .= " LIMIT 100";

    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    // Lindungi hash password agar tidak terekspos ke UI maupun ekspor CSV
    if ($table === 'users') {
        foreach ($rows as &$r) {
            if (array_key_exists('password', $r)) {
                $r['password'] = '[PROTECTED HASH]';
            }
        }
        unset($r);
    }

    jsonResponse([
        'success' => true,
        'table' => $table,
        'columns' => $columns,
        'total_rows' => count($rows),
        'rows' => $rows
    ]);

} catch (Exception $e) {
    jsonResponse(['success' => false, 'message' => getSafeErrorMessage($e)], 500);
}
