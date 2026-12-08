<?php
// api/reset.php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/cargo_payload.php';
require_once __DIR__ . '/../config/avsec_agent.php';
require_once __DIR__ . '/../config/loadmaster_agent.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Only POST allowed'], 405);
}

try {
    $db = getDb();
    if (session_status() === PHP_SESSION_ACTIVE) {
        unset($_SESSION['_ac_schema_cache']);
    }

    ensureCargoPayloadColumn($db);
    ensureAircraftHoldSchema($db);
    ensureAvsecDecisionTable($db);
    ensureLoadmasterDecisionTable($db);

    // Kosongkan seluruh tabel transaksi, operasional, log, dan keputusan AI menjadi 0 baris
    $db->exec("SET FOREIGN_KEY_CHECKS = 0;");
    $db->exec("TRUNCATE TABLE aircraft_hold_slots;");
    $db->exec("TRUNCATE TABLE avsec_agent_decisions;");
    $db->exec("TRUNCATE TABLE loadmaster_agent_decisions;");
    $db->exec("TRUNCATE TABLE scan_logs;");
    $db->exec("TRUNCATE TABLE weight_records;");
    $db->exec("TRUNCATE TABLE security_checks;");
    $db->exec("TRUNCATE TABLE cargo_shipments;");
    $db->exec("TRUNCATE TABLE truck_arrivals;");
    $db->exec("TRUNCATE TABLE uld_containers;");
    $db->exec("TRUNCATE TABLE flight_manifests;");
    $db->exec("SET FOREIGN_KEY_CHECKS = 1;");

    // Pertahankan jaringan 14 rute penerbangan OPEN (0 kg) & 15 kontainer ULD EMPTY agar form Input Kargo & Tahap 6 tetap siap pakai
    ensureDefaultAirportFlightNetwork($db, true);

    jsonResponse([
        'success' => true,
        'message' => 'Seluruh data kargo, truk, pemeriksaan, timbangan, dan log berhasil dikosongkan ke 0.'
    ]);

} catch (Exception $e) {
    jsonResponse(['success' => false, 'message' => getSafeErrorMessage($e)], 500);
}
