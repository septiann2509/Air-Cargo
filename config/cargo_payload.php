<?php
// config/cargo_payload.php
// Modul Integrasi Master JSON Payload per Kargo (Hardware Replacement PoC)
// Memastikan 1 Kargo memiliki 1 Master Dokumen JSON Payload Terpadu di Semua Tahapan (1-7)

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/loadmaster_agent.php';

/**
 * Pastikan tabel cargo_shipments memiliki kolom cargo_payload (LONGTEXT)
 */
function ensureCargoPayloadColumn($db) {
    static $checked = false;
    if ($checked) return;
    if (php_sapi_name() !== 'cli' && session_status() === PHP_SESSION_ACTIVE && !empty($_SESSION['_ac_schema_cache']['cargo_payload'])) {
        $checked = true;
        return;
    }
    try {
        $stmt = $db->query("SHOW COLUMNS FROM `cargo_shipments` LIKE 'cargo_payload'");
        if (!$stmt->fetch()) {
            $db->exec("ALTER TABLE `cargo_shipments` ADD COLUMN `cargo_payload` LONGTEXT NULL AFTER `status`");
        }
        $checked = true;
        if (php_sapi_name() !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION['_ac_schema_cache']['cargo_payload'] = true;
        }
    } catch (Exception $e) {
        // Fallback jika alter table gagal
        error_log("Failed to ensure cargo_payload column: " . $e->getMessage());
    }
}

/**
 * Deteksi apakah rute penerbangan merupakan rute internasional (ekspor CEISA 4.0 NPE/PEB).
 */
function isInternationalCargoRoute(string $destination = '', string $flightNumber = ''): bool {
    $haystack = strtoupper(trim($destination . ' ' . $flightNumber));
    if ($haystack === '') {
        return false;
    }
    return (bool)preg_match(
        '/\b(SIN|HKG|NRT|HND|ICN|KUL|BKK|DXB|DOH|SYD|PVG|PEK|TPE|MNL|AMS|FRA|LHR|LAX|ORD|SQ-?\d+|CX-?\d+|NH-?\d+|KE-?\d+|MH-?\d+|EK-?\d+|QR-?\d+|TG-?\d+)\b|SINGAPORE|HONG\s*KONG|TOKYO|NARITA|SEOUL|INCHEON|KUALA\s*LUMPUR|DUBAI|DOHA|BANGKOK|SYDNEY|SHANGHAI/i',
        $haystack
    );
}

/**
 * Pastikan jadwal penerbangan kargo bandara yang beragam (Domestik & Internasional)
 * serta kontainer ULD terkait tersedia di database (idempoten, aman untuk DB lama/InfinityFree).
 */
function ensureDefaultAirportFlightNetwork(PDO $db, bool $force = false): void {
    static $ensured = false;
    if ($ensured && !$force) {
        return;
    }
    try {
        if (!$force) {
            $existingCount = (int)$db->query("SELECT COUNT(*) FROM flight_manifests")->fetchColumn();
            if ($existingCount >= 14) {
                $ensured = true;
                return;
            }
        }

        $flights = [
            // Domestik Indonesia
            ['FL-GA707-2026', 'GA-707',  'Garuda Indonesia Cargo',   'Boeing 737-800F',   'CGK (Jakarta)', 'DPS (Denpasar/Bali)',     3,  18000.00],
            ['FL-GA712-2026', 'GA-712',  'Garuda Indonesia Cargo',   'Airbus A330-300',   'CGK (Jakarta)', 'SUB (Surabaya)',          2,  24000.00],
            ['FL-JT890-2026', 'JT-890',  'Lion Air Cargo',           'Boeing 737-900ER',  'CGK (Jakarta)', 'UPG (Makassar)',          4,  15000.00],
            ['FL-ID751-2026', 'ID-751',  'Batik Air Cargo',          'Airbus A320-200',   'CGK (Jakarta)', 'KNO (Medan/Kualanamu)',   5,  14000.00],
            ['FL-QG410-2026', 'QG-410',  'Citilink Cargo',           'Airbus A320neo',    'CGK (Jakarta)', 'BPN (Balikpapan)',        6,  14500.00],
            ['FL-8B905-2026', '8B-905',  'My Indo Airlines',         'Boeing 737-300F',   'CGK (Jakarta)', 'MDC (Manado)',            7,  16000.00],
            ['FL-TRI310-2026','TRI-310', 'Trigana Air Cargo',        'Boeing 737-300F',   'CGK (Jakarta)', 'DJJ (Jayapura/Sentani)',  8,  15500.00],
            // Internasional Ekspor / Freighter
            ['FL-SQ801-2026', 'SQ-801',  'Singapore Airlines Cargo', 'Boeing 777F',       'CGK (Jakarta)', 'SIN (Singapore)',         6,  45000.00],
            ['FL-CX209-2026', 'CX-209',  'Cathay Cargo',             'Boeing 747-8F',     'CGK (Jakarta)', 'HKG (Hong Kong)',         5,  65000.00],
            ['FL-NH836-2026', 'NH-836',  'ANA Cargo',                'Boeing 767-300F',   'CGK (Jakarta)', 'NRT (Tokyo/Narita)',      8,  50000.00],
            ['FL-KE628-2026', 'KE-628',  'Korean Air Cargo',         'Boeing 747-400F',   'CGK (Jakarta)', 'ICN (Seoul/Incheon)',     9,  60000.00],
            ['FL-MH720-2026', 'MH-720',  'MASkargo',                 'Airbus A330-200F',  'CGK (Jakarta)', 'KUL (Kuala Lumpur)',      4,  38000.00],
            ['FL-EK359-2026', 'EK-359',  'Emirates SkyCargo',        'Boeing 777-300ER',  'CGK (Jakarta)', 'DXB (Dubai)',            10,  42000.00],
            ['FL-QR895-2026', 'QR-895',  'Qatar Airways Cargo',      'Airbus A350F',      'CGK (Jakarta)', 'DOH (Doha)',             11,  55000.00],
        ];

        $insFl = $db->prepare("
            INSERT IGNORE INTO flight_manifests (
                id, flight_number, airline, aircraft_type, origin, destination,
                departure_time, max_cargo_weight_kg, current_total_weight_kg, status
            ) VALUES (?, ?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL ? HOUR), ?, 0.00, 'OPEN')
        ");
        foreach ($flights as $fl) {
            $insFl->execute($fl);
        }

        $ulds = [
            ['ULD-AKE-12345', 'AKE-12345-GA', 'AKE', 75.00,  1588.00, 75.00,  'FL-GA707-2026',  'AFT-LOWER-1'],
            ['ULD-AKE-67890', 'AKE-67890-GA', 'AKE', 75.00,  1588.00, 75.00,  'FL-GA707-2026',  'FWD-LOWER-2'],
            ['ULD-AKE-71201', 'AKE-71201-GA', 'AKE', 75.00,  1588.00, 75.00,  'FL-GA712-2026',  'FWD-LOWER-1'],
            ['ULD-AKE-89001', 'AKE-89001-JT', 'AKE', 75.00,  1588.00, 75.00,  'FL-JT890-2026',  'AFT-LOWER-1'],
            ['ULD-AKE-75101', 'AKE-75101-ID', 'AKE', 75.00,  1588.00, 75.00,  'FL-ID751-2026',  'FWD-LOWER-1'],
            ['ULD-AKE-41001', 'AKE-41001-QG', 'AKE', 75.00,  1588.00, 75.00,  'FL-QG410-2026',  'AFT-LOWER-2'],
            ['ULD-AKE-90501', 'AKE-90501-8B', 'AKE', 75.00,  1588.00, 75.00,  'FL-8B905-2026',  'MAIN-DECK-01'],
            ['ULD-AKE-31001', 'AKE-31001-TR', 'AKE', 75.00,  1588.00, 75.00,  'FL-TRI310-2026', 'MAIN-DECK-01'],
            ['ULD-PMC-99120', 'PMC-99120-SQ', 'PMC', 110.00, 6800.00, 110.00, 'FL-SQ801-2026',  'MAIN-DECK-01'],
            ['ULD-PMC-20901', 'PMC-20901-CX', 'PMC', 110.00, 6800.00, 110.00, 'FL-CX209-2026',  'MAIN-DECK-01'],
            ['ULD-AKE-83601', 'AKE-83601-NH', 'AKE', 75.00,  1588.00, 75.00,  'FL-NH836-2026',  'FWD-LOWER-1'],
            ['ULD-PMC-62801', 'PMC-62801-KE', 'PMC', 110.00, 6800.00, 110.00, 'FL-KE628-2026',  'MAIN-DECK-02'],
            ['ULD-AKE-72001', 'AKE-72001-MH', 'AKE', 75.00,  1588.00, 75.00,  'FL-MH720-2026',  'AFT-LOWER-1'],
            ['ULD-PMC-35901', 'PMC-35901-EK', 'PMC', 110.00, 6800.00, 110.00, 'FL-EK359-2026',  'AFT-LOWER-1'],
            ['ULD-PMC-89501', 'PMC-89501-QR', 'PMC', 110.00, 6800.00, 110.00, 'FL-QR895-2026',  'MAIN-DECK-01'],
        ];

        $insUld = $db->prepare("
            INSERT IGNORE INTO uld_containers (
                id, uld_code, uld_type, tare_weight_kg, max_weight_kg, current_weight_kg,
                flight_id, compartment, status
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'EMPTY')
        ");
        foreach ($ulds as $u) {
            $insUld->execute($u);
        }

        $ensured = true;
    } catch (Throwable $e) {
        error_log("Failed to ensure default airport flight network: " . $e->getMessage());
    }
}

/**
 * Buat data pembacaan sensor virtual Layer 1 (pengganti hardware fisik lapangan)
 */
function generateVirtualHardwareLayer1($cargo) {
    $seed = abs(crc32($cargo['id'] . ($cargo['sscc'] ?? '')));
    $declaredWeight = (float)($cargo['declared_weight_kg'] ?? 350.0);
    $actualWeight = isset($cargo['actual_weight_kg']) && $cargo['actual_weight_kg'] !== null 
        ? (float)$cargo['actual_weight_kg'] 
        : ($declaredWeight + (($seed % 5) - 2));

    $currentStage = (int)($cargo['current_stage'] ?? 1);
    $isGateVerified = ($currentStage >= 2) || (($cargo['truck_status'] ?? '') !== 'SCHEDULED');
    $isSuspect = ($cargo['status'] === 'SUSPECT');
    $isCleared = ($cargo['status'] === 'CLEARED' || $cargo['status'] === 'WEIGHED' || $cargo['status'] === 'ALLOCATED' || $cargo['status'] === 'LOADED');
    $isReturned = ($cargo['status'] === 'RETURNED_TO_TRUCK');

    return [
        "tms_gate" => [
            "device_id" => "TMS-UHF-GATE-01",
            "device_name" => "TMS Long-Range RFID Reader & Barrier Gate",
            "frequency" => "902-928 MHz EPC Gen2",
            "truck_plate" => $cargo['truck_plate'] ?? "B 9482 KXT",
            "driver_name" => $cargo['driver_name'] ?? "Bambang Supriyanto",
            "transporter_company" => $cargo['transporter_company'] ?? "PT Indotruck Multimoda Logistik",
            "assigned_dock" => $cargo['dock_slot'] ?? "DOCK-02",
            "barrier_status" => $isGateVerified ? "BARRIER_OPENED" : "STANDBY_AWAITING_TRUCK",
            "booking_code" => $cargo['booking_code'] ?? "TAS-SLOT-9482",
            "truck_status" => $cargo['truck_status'] ?? "SCHEDULED",
            "sensor_health" => "OPTIMAL_100%"
        ],
        "tunnel_scanner" => [
            "device_id" => "EDGE-AIDC-TUNNEL-02",
            "device_name" => "High-Speed Barcode & RFID UHF Tunnel Scanner",
            "conveyor_speed" => "2.5 m/s",
            "carrier_frequency" => "865.7 MHz (EPC Gen2 TDS 2.0)",
            "rssi_signal_dbm" => -41.5 - ($seed % 5),
            "read_confidence" => "99.98%",
            "optical_barcode_scanned" => "(00)" . ($cargo['sscc'] ?? '') . "(01)" . ($cargo['gtin'] ?? ''),
            "protection_rating" => "IP65 Industrial Waterproof"
        ],
        "cms_server" => [
            "server_id" => "CMS-CORE-SRV-01",
            "server_name" => "Cargo Management Software Core Gateway",
            "gateway_endpoint" => "https://cms.terminal-cargo.id/api/v1/inbound",
            "protocol" => "GS1_DIGITAL_LINK / REST_MQTT",
            "e_awb_matching_status" => "MATCHED_VALID",
            "matched_awb" => $cargo['awb_number'] ?? '',
            "session_token" => "CMS-SESS-" . strtoupper(substr(md5($cargo['id']), 0, 8))
        ],
        "avsec_xray" => [
            "device_id" => "XRAY-DUALVIEW-01",
            "device_name" => "Dual-View High-Energy Air Cargo X-Ray Scanner",
            "generator_power" => "320 kV / 180x180 cm Tunnel",
            "steel_penetration" => "80 mm",
            "density_analysis_z_effective" => $isSuspect ? 22.8 : 7.4,
            "threat_classification" => $isSuspect ? "SUSPECT_ANOMALY_DETECTED" : ($isReturned ? "REJECTED_RETURNED_TO_TRUCK" : "CLEARED_ORGANIC_SAFE"),
            "csd_certificate" => $cargo['csd_number'] ?? ($isCleared ? ("CSD-ID-" . date('Ymd') . "-" . substr($cargo['sscc'], -4)) : null),
            "inspector_badge" => $cargo['inspector_id'] ?? "AVSEC-OPR-07",
            "quarantine_vault_lock" => $isSuspect ? "LOCKED_IN_VAULT" : "UNLOCKED_TRANSIT"
        ],
        "smart_floor_scale" => (function() use ($cargo, $declaredWeight, $actualWeight) {
            $heaInfo = evaluateHeavyCargoByVolumeAndWeight(
                $actualWeight,
                max(1, (int)($cargo['quantity'] ?? 1)),
                extractCargoVolumeCbm($cargo),
                (string)($cargo['awb_number'] ?? '')
            );
            return [
                "device_id" => "SCALE-FLOOR-ULD-01",
                "device_name" => "Smart ULD Pit Floor Scale (15 Ton Capacity)",
                "dimensions" => "3.5m x 2.5m Industrial Steel Platform",
                "sensor_type" => "IP68 Hermetic Stainless Load Cells",
                "oiml_standard" => "OIML R76 Class III (Accuracy ±1.0 kg)",
                "iata_resolution" => "IATA CSC Res. 600b (Weight Tolerance ±5.0%) & Volumetric Rule (>= 0.90 m³)",
                "declared_weight_kg" => $declaredWeight,
                "actual_weight_kg" => $actualWeight,
                "volume_cbm" => $heaInfo['volume_cbm'],
                "volume_threshold_cbm" => $heaInfo['volume_threshold_cbm'],
                "volumetric_weight_kg" => $heaInfo['volumetric_weight_kg'],
                "chargeable_weight_kg" => $heaInfo['chargeable_weight_kg'],
                "discrepancy_kg" => round($actualWeight - $declaredWeight, 2),
                "discrepancy_percent" => $declaredWeight > 0 ? round((($actualWeight - $declaredWeight) / $declaredWeight) * 100, 2) : 0.0,
                "max_tolerance_allowed_kg" => round($declaredWeight * 0.05, 2),
                "tolerance_limit_percent" => 5.0,
                "tolerance_evaluation" => (abs($actualWeight - $declaredWeight) <= ($declaredWeight * 0.05)) ? "PASSED_WITHIN_TOLERANCE" : "EXCEEDED_TOLERANCE_WARNING",
                "is_heavy_cargo" => $heaInfo['is_hea'],
                "heavy_by_volume" => $heaInfo['heavy_by_volume'],
                "heavy_by_weight" => $heaInfo['heavy_by_weight'],
                "hea_trigger_reason" => $heaInfo['hea_trigger_reason'],
                "heavy_cargo_surcharge_idr" => $heaInfo['heavy_cargo_surcharge_idr'],
                "payment_notification" => $heaInfo['payment_notification'],
                "iata_special_handling" => $heaInfo['is_hea'] ? "HEA (Heavy Cargo: {$heaInfo['hea_trigger_reason']})" : "GEN (General Cargo)"
            ];
        })(),
        "uld_workstation" => (function() use ($cargo, $actualWeight) {
            $uType = $cargo['uld_type'] ?? 'AKE';
            $tare = ($uType === 'PMC') ? 110.0 : 75.0;
            $maxG = ($uType === 'PMC') ? 6800.0 : 1588.0;
            $gross = round($tare + $actualWeight, 2);
            return [
                "station_id" => "WS-ULD-BUILDUP-03",
                "station_name" => "Automated ULD Workstation & ETV / AS-RS Conveyor",
                "assigned_uld_code" => $cargo['uld_code'] ?? "AKE-12345-GA",
                "uld_type" => $uType,
                "container_spec" => ($uType === 'PMC') ? "IATA Main-Deck 96x125 PMC Pallet" : "IATA Certified LD3 Lower Deck Container",
                "compartment" => $cargo['compartment'] ?? "AFT-LOWER-1",
                "tare_weight_kg" => $tare,
                "cargo_payload_kg" => $actualWeight,
                "gross_weight_kg" => $gross,
                "max_gross_weight_capacity_kg" => $maxG,
                "max_net_cargo_capacity_kg" => $maxG - $tare,
                "is_overload" => $gross > $maxG,
                "utilization_percent" => round(($gross / $maxG) * 100, 1),
                "structural_status" => ($gross <= $maxG) ? "COMPLIANT_WITHIN_{$uType}_LIMIT" : "OVERLOAD_EXCEEDS_{$uType}_LIMIT",
                "center_of_gravity_percent" => 28.4,
                "cg_safety_envelope" => "18.0% - 34.0% MAC",
                "envelope_compliance" => "WITHIN_SAFETY_LIMITS",
                "wcs_etv_rack" => "ASRS-{$uType}-" . substr($cargo['id'], -2)
            ];
        })(),
        "ramp_loader" => [
            "loader_id" => "RAMP-HIGH-LOADER-02",
            "loader_name" => "Airport Ramp Dolly & Scissor High-Loader (15T)",
            "flight_number" => $cargo['flight_number'] ?? "GA-707",
            "airline" => $cargo['airline'] ?? ((stripos($cargo['flight_number'] ?? '', 'SQ') !== false) ? "Singapore Airlines Cargo" : "Garuda Indonesia Cargo"),
            "aircraft_type" => $cargo['aircraft_type'] ?? "Boeing 737-800F",
            "origin" => $cargo['flight_origin'] ?? "CGK (Jakarta)",
            "destination" => $cargo['flight_destination'] ?? "DPS (Denpasar/Bali)",
            "loadsheet_number" => "LS-" . ($cargo['flight_number'] ?? "GA707") . "-" . date('Ymd'),
            "ramp_transfer_status" => ($cargo['status'] === 'LOADED') ? "LOADED_INTO_AIRCRAFT_BELLY_COMPLETED" : "PENDING_RAMP_DISPATCH",
            "electronic_loadsheet_sent" => ($cargo['status'] === 'LOADED'),
            "flight_dispatch_status" => ($cargo['status'] === 'LOADED') ? "DISPATCHED_AND_SENT" : "AWAITING_FINALIZATION"
        ]
    ];
}

/**
 * Buat struktur payload untuk setiap tahapan (1-7) yang terikat pada kargo ini
 */
function generateIntegratedStagesPayload($cargo, $logsByStage, $hardwareFeed) {
    $cargoId = $cargo['id'];
    $payloadId = "CMP-" . $cargoId;
    $currentStage = (int)($cargo['current_stage'] ?? 1);
    $status = $cargo['status'] ?? 'REGISTERED';

    $stages = [];

    // TAHAP 1: TMS / TAS (Hanya data transportasi, gate & slot dock — Zero Re-entry)
    $s1Done = ($currentStage >= 2) || ($status !== 'REGISTERED');
    $stages[1] = [
        "stage_number" => 1,
        "stage_name" => "Kedatangan Truk & Booking Slot (TMS/TAS)",
        "hardware_layer1" => "TMS RFID Gate Reader & Boom Barrier",
        "software_layer3" => "Intermodal TMS / Truck Appointment System (TAS)",
        "status" => $s1Done ? "COMPLETED" : "CURRENT_ACTIVE",
        "request_payload" => [
            "cargo_payload_id" => $payloadId,
            "event_type" => "TMS_TRUCK_GATE_CHECKIN",
            "data_source" => "SINGLE_ENTRY_INPUT_KARGO (ZERO_REENTRY)",
            "filtered_domain" => "TMS_TRANSPORT_AND_DOCK_ONLY",
            "truck_id" => $cargo['truck_arrival_id'] ?? ("TRK-" . date('Ymd') . "-01"),
            "truck_plate" => $cargo['truck_plate'] ?? "B 9482 KXT",
            "driver_name" => $cargo['driver_name'] ?? "Bambang Supriyanto",
            "transporter_company" => $cargo['transporter_company'] ?? "PT Indotruck Multimoda Logistik",
            "dock_slot" => $cargo['dock_slot'] ?? "DOCK-02",
            "booking_code" => $cargo['booking_code'] ?? "TAS-SLOT-9482",
            "arrival_time" => $cargo['arrival_time'] ?? ($cargo['created_at'] ?? date('c')),
            "truck_status" => $cargo['truck_status'] ?? "SCHEDULED",
            "hardware_telemetry" => $hardwareFeed['tms_gate'],
            "timestamp" => $cargo['created_at'] ?? date('c')
        ],
        "response_payload" => [
            "cargo_payload_id" => $payloadId,
            "status" => "200_OK",
            "message" => $s1Done
                ? ("Truk " . ($cargo['truck_plate'] ?? "B 9482 KXT") . " diverifikasi di gerbang TAS & dialokasikan ke " . ($cargo['dock_slot'] ?? "DOCK-02"))
                : ("Booking TAS " . ($cargo['booking_code'] ?? "TAS-SLOT-9482") . " otomatis diterima dari Input Kargo untuk " . ($cargo['dock_slot'] ?? "DOCK-02")),
            "tms_pass_token" => "TAS-TOKEN-" . strtoupper(substr(md5($cargoId . '1'), 0, 8)),
            "next_stage" => "CMS_AIDC_JSON_INGEST"
        ]
    ];

    // TAHAP 2: Inbound JSON Ingestion (AIDC Tunnel)
    $s2Done = ($currentStage >= 3) || ($status === 'SCANNED') || isset($logsByStage[2]);
    $stages[2] = [
        "stage_number" => 2,
        "stage_name" => "Scan RFID & Barcode Gerbang Inbound (AIDC Tunnel)",
        "hardware_layer1" => "High-Speed Barcode & RFID UHF Tunnel Scanner (2.5 m/s, IP65)",
        "software_layer3" => "Cargo Management Software (CMS) Inbound Edge",
        "status" => $s2Done ? "COMPLETED" : ($currentStage === 2 ? "CURRENT_ACTIVE" : "PENDING"),
        "request_payload" => [
            "cargo_payload_id" => $payloadId,
            "event_type" => "AIDC_INBOUND_JSON_INGEST",
            "master_sscc" => $cargo['sscc'],
            "device_id" => "EDGE-AIDC-SCANNER-01",
            "stream_protocol" => "GS1_DIGITAL_LINK_JSON / REST_MQTT",
            "hardware_telemetry" => $hardwareFeed['tunnel_scanner'],
            "gs1_data" => [
                "ai_00_sscc" => $cargo['sscc'],
                "ai_01_gtin" => $cargo['gtin'],
                "ai_10_batch_no" => $cargo['batch_no'],
                "ai_17_expiry_date" => $cargo['expiry_date'],
                "quantity_koli" => (int)$cargo['quantity'],
                "declared_weight_kg" => (float)$cargo['declared_weight_kg']
            ],
            "ingested_at" => $cargo['scan_time'] ?? date('c')
        ],
        "response_payload" => [
            "cargo_payload_id" => $payloadId,
            "status" => "200_OK",
            "message" => "Payload JSON AIDC (SSCC-18: " . $cargo['sscc'] . ") berhasil diidentifikasi dan dikirim ke CMS",
            "cms_ingest_token" => "CMS-TOKEN-" . strtoupper(substr(md5($cargoId . '2'), 0, 8)),
            "next_action" => "CMS_REGISTRATION"
        ]
    ];

    // TAHAP 3: Registrasi CMS & e-AWB Matching
    $s3Done = ($currentStage >= 4) || isset($logsByStage[3]);
    $stages[3] = [
        "stage_number" => 3,
        "stage_name" => "Registrasi Data & Pencocokan e-AWB di CMS",
        "hardware_layer1" => "CMS Core Application Server & Industrial Network",
        "software_layer3" => "Cargo Management Software (CMS Master e-AWB)",
        "status" => $s3Done ? "COMPLETED" : ($currentStage === 3 ? "CURRENT_ACTIVE" : "PENDING"),
        "request_payload" => [
            "cargo_payload_id" => $payloadId,
            "event_type" => "CMS_AWB_MATCHING",
            "action" => "VALIDATE_ELECTRONIC_AIR_WAYBILL",
            "master_sscc" => $cargo['sscc'],
            "e_awb_number" => $cargo['awb_number'],
            "hardware_telemetry" => $hardwareFeed['cms_server'],
            "shipment_details" => [
                "shipper" => $cargo['shipper'],
                "shipper_address" => $cargo['shipper_address'] ?? null,
                "consignee" => $cargo['consignee'],
                "consignee_address" => $cargo['consignee_address'] ?? null,
                "commodity" => $cargo['description'],
                "commodity_class" => $cargo['commodity_type'],
                "declared_pieces" => (int)$cargo['quantity'],
                "declared_weight_kg" => (float)$cargo['declared_weight_kg'],
                "origin" => $cargo['flight_origin'] ?? "CGK (Jakarta)",
                "destination" => $cargo['flight_destination'] ?? "DPS (Denpasar/Bali)",
                "flight_number" => $cargo['flight_number'] ?? "GA-707"
            ],
            "timestamp" => date('c')
        ],
        "response_payload" => [
            "cargo_payload_id" => $payloadId,
            "status" => "200_OK",
            "cms_status" => "AWB_VERIFIED",
            "routing_instruction" => "MOVE_TO_AVSEC_XRAY_LANE_02",
            "priority_level" => ($cargo['commodity_type'] === 'PHARMA' ? "URGENT_COLD_CHAIN" : "STANDARD")
        ]
    ];

    // TAHAP 4: Pemeriksaan AVSEC X-Ray
    $isSuspect = ($status === 'SUSPECT');
    $isReturned = ($status === 'RETURNED_TO_TRUCK');
    $isReturnedAt4 = ($isReturned && $currentStage <= 4);
    $isReturnedAt5 = ($isReturned && $currentStage === 5);
    $isReturnedAt6 = ($isReturned && $currentStage >= 6);
    $s4Done = ($currentStage >= 5) || ($status === 'CLEARED');
    $avsecResultText = ($s4Done && !$isSuspect && !$isReturnedAt4) ? 'CLEARED' : ($isSuspect ? 'SUSPECT' : ($isReturnedAt4 ? 'RETURNED_TO_TRUCK' : 'PENDING_SCREENING'));
    $stages[4] = [
        "stage_number" => 4,
        "stage_name" => "Pemeriksaan Keamanan X-Ray (AVSEC System)",
        "hardware_layer1" => "Dual-View High-Energy Air Cargo X-Ray Scanner (180x180cm, 320kV)",
        "software_layer3" => "Aviation Security Management System (AVSEC System)",
        "status" => $isSuspect ? "BLOCKED_SUSPECT" : ($isReturnedAt4 ? "RETURNED_TO_TRUCK" : ($s4Done ? "COMPLETED" : ($currentStage === 4 ? "CURRENT_ACTIVE" : "PENDING"))),
        "request_payload" => [
            "cargo_payload_id" => $payloadId,
            "event_type" => "SECURITY_SCREENING_EVALUATION",
            "master_sscc" => $cargo['sscc'],
            "cargo_id" => $cargoId,
            "awb_number" => $cargo['awb_number'],
            "hardware_telemetry" => $hardwareFeed['avsec_xray'],
            "inspection_result" => $avsecResultText,
            "csd_certificate" => $hardwareFeed['avsec_xray']['csd_certificate'],
            "rejection_notes" => $isReturnedAt4 ? ($cargo['avsec_notes'] ?? 'Kargo ditolak AVSEC dan dikembalikan ke truk pengirim') : null,
            "timestamp" => date('c')
        ],
        "response_payload" => [
            "cargo_payload_id" => $payloadId,
            "status" => $isSuspect ? "403_FORBIDDEN" : "200_OK",
            "security_clearance" => ($s4Done && !$isSuspect && !$isReturnedAt4) ? 'CLEARED' : ($isSuspect ? 'SUSPECT' : ($isReturnedAt4 ? 'RETURNED_TO_TRUCK' : 'AWAITING_INSPECTION')),
            "action_required" => $isSuspect ? "HOLD_IN_QUARANTINE_VAULT" : ($isReturnedAt4 ? "RETURN_CARGO_TO_TRUCK" : "PROCEED_TO_WEIGHING_STATION"),
            "alert_triggered" => $isSuspect
        ]
    ];

    // TAHAP 5: Penimbangan Kargo (Smart Floor Scale)
    $s5Done = ($currentStage >= 6) || in_array($status, ['WEIGHED', 'ALLOCATED', 'LOADED']);
    $declaredWeight = (float)($cargo['declared_weight_kg'] ?? 350.0);
    $actualWeight = (float)($cargo['actual_weight_kg'] ?? $declaredWeight);
    $diffKg = round($actualWeight - $declaredWeight, 2);
    $diffPercent = $declaredWeight > 0 ? round(($diffKg / $declaredWeight) * 100, 2) : 0.0;
    $isWithinTolerance = (abs($diffPercent) <= 5.0);
    $heaEval = evaluateHeavyCargoByVolumeAndWeight($actualWeight, max(1, (int)($cargo['quantity'] ?? 1)), extractCargoVolumeCbm($cargo), (string)($cargo['awb_number'] ?? ''));
    $isHeavyCargo = $heaEval['is_hea'];

    $stages[5] = [
        "stage_number" => 5,
        "stage_name" => "Penimbangan Kargo (Smart ULD Weighing Station)",
        "hardware_layer1" => "Smart ULD Floor Scale (15 Ton Capacity, Load Cell IP68)",
        "software_layer3" => "CMS & Modul Integrasi Weight & Balance",
        "status" => $isReturnedAt5 ? "RETURNED_TO_TRUCK" : ($isReturnedAt4 ? "CANCELLED_RETURNED" : ($s5Done ? "COMPLETED" : ($currentStage === 5 ? "CURRENT_ACTIVE" : "PENDING"))),
        "request_payload" => [
            "cargo_payload_id" => $payloadId,
            "event_type" => "CARGO_WEIGHT_ACQUISITION",
            "master_sscc" => $cargo['sscc'],
            "hardware_telemetry" => $hardwareFeed['smart_floor_scale'],
            "weight_analysis" => [
                "declared_gross_weight_kg" => $declaredWeight,
                "actual_scale_weight_kg" => $actualWeight,
                "volume_cbm" => $heaEval['volume_cbm'],
                "volumetric_weight_kg" => $heaEval['volumetric_weight_kg'],
                "chargeable_weight_kg" => $heaEval['chargeable_weight_kg'],
                "discrepancy_kg" => $diffKg,
                "discrepancy_percent" => $diffPercent . "%",
                "iata_tolerance_limit" => "±5.00% (Maks ±" . round($declaredWeight * 0.05, 2) . " kg)",
                "tolerance_status" => $isWithinTolerance ? "PASSED_WITHIN_TOLERANCE" : "EXCEEDED_TOLERANCE_WARNING",
                "is_heavy_cargo" => $isHeavyCargo,
                "heavy_cargo_surcharge_idr" => $heaEval['heavy_cargo_surcharge_idr'],
                "special_handling" => $isHeavyCargo ? "HEA (Heavy Cargo: {$heaEval['hea_trigger_reason']})" : "GEN (General Cargo)"
            ],
            "flight_loading_criteria" => (function() use ($cargo, $actualWeight) {
                $uT = $cargo['uld_type'] ?? 'AKE';
                $maxU = ($uT === 'PMC') ? 6800.0 : 1588.0;
                $tareU = ($uT === 'PMC') ? 110.0 : 75.0;
                $maxNet = $maxU - $tareU;
                $fltNo = $cargo['flight_number'] ?? 'GA-707';
                $acType = $cargo['aircraft_type'] ?? 'Boeing 737-800F';
                $maxAc = isset($cargo['flight_max_cargo_weight_kg']) && (float)$cargo['flight_max_cargo_weight_kg'] > 0
                    ? (float)$cargo['flight_max_cargo_weight_kg']
                    : (isInternationalCargoRoute((string)($cargo['flight_destination'] ?? ''), (string)$fltNo) ? 45000.0 : 18500.0);
                return [
                    "uld_type" => $uT,
                    "max_uld_gross_weight_kg" => $maxU,
                    "max_aircraft_payload_kg" => $maxAc,
                    "aircraft_type" => "{$acType} ({$fltNo})",
                    "criteria_status" => ($actualWeight <= $maxNet) ? "APPROVED_FOR_{$uT}_LOADING" : "OVERWEIGHT_REQUIRES_RETURN_OR_PMC"
                ];
            })(),
            "weighed_at" => date('c')
        ],
        "response_payload" => [
            "cargo_payload_id" => $payloadId,
            "status" => "200_OK",
            "message" => $isReturnedAt5
                ? "DITOLAK TAHAP 5 (Smart Scale): Kargo dikembalikan ke truk asal karena melebihi batas muat aman."
                : ($isWithinTolerance 
                    ? "Data berat aktual terverifikasi dalam batas toleransi IATA (±5%). Siap untuk ULD build-up."
                    : "Peringatan: Selisih berat aktual melebihi toleransi IATA (±5%). Dokumen e-AWB diterbitkan amandemen CCA, berat fisik disinkronkan ke Weight & Balance."),
            "allow_uld_buildup" => !$isReturnedAt5 && !$isReturnedAt4,
            "criteria_result" => $isReturnedAt5 ? "RETURNED_TO_TRUCK" : ($isWithinTolerance ? "PASSED_WITHIN_TOLERANCE" : "DISCREPANCY_FLAGGED_PASSED_PHYSICAL"),
            "document_amendment_required" => !$isWithinTolerance && !$isReturnedAt5
        ]
    ];

    // TAHAP 6: Build-Up ULD & Kalkulasi Weight & Balance + WCS ETV AS-RS
    $s6Done = ($status === 'LOADED') || ($currentStage === 7 && $status === 'ALLOCATED');
    $uldType = $cargo['uld_type'] ?? 'AKE';
    $tareWeightUld = ($uldType === 'PMC') ? 110.0 : 75.0;
    $maxCapUld = ($uldType === 'PMC') ? 6800.0 : 1588.0;
    $grossUldWeight = round($tareWeightUld + $actualWeight, 2);
    $isUldOverload = ($grossUldWeight > $maxCapUld);

    $stages[6] = [
        "stage_number" => 6,
        "stage_name" => "Build-Up ULD, Weight Balance & ETV AS-RS",
        "hardware_layer1" => "Automated ULD Workstation, ETV & AS-RS ULD Rack",
        "software_layer3" => "Weight & Balance + Warehouse Control System (WCS)",
        "status" => $isReturnedAt6 ? "RETURNED_TO_TRUCK" : (($isReturnedAt4 || $isReturnedAt5) ? "CANCELLED_RETURNED" : ($s6Done ? "COMPLETED" : ($currentStage === 6 ? "CURRENT_ACTIVE" : "PENDING"))),
        "request_payload" => [
            "cargo_payload_id" => $payloadId,
            "event_type" => "ULD_CONSOLIDATION_AND_LOAD_PLANNING",
            "master_sscc" => $cargo['sscc'],
            "cargo_id" => $cargoId,
            "hardware_telemetry" => $hardwareFeed['uld_workstation'],
            "container_breakdown" => [
                "assigned_uld" => $cargo['uld_code'] ?? "AKE-12345-GA",
                "container_type" => ($uldType === 'PMC') ? "PMC Main-Deck Pallet" : "AKE (LD3 Contour)",
                "tare_weight_kg" => $tareWeightUld,
                "net_cargo_weight_kg" => $actualWeight,
                "total_gross_weight_kg" => $grossUldWeight,
                "max_certified_capacity_kg" => $maxCapUld,
                "capacity_utilization" => round(($grossUldWeight / $maxCapUld) * 100, 1) . "%",
                "structural_status" => $isUldOverload ? "OVERLOAD_EXCEEDS_{$uldType}_LIMIT" : "COMPLIANT_WITHIN_LIMIT"
            ],
            "weight_and_balance_engine" => [
                "aircraft" => $cargo['aircraft_type'] ?? "Boeing 737-800F",
                "assigned_compartment" => $cargo['compartment'] ?? "AFT-LOWER-1",
                "center_of_gravity_mac" => 28.4,
                "cg_safety_envelope" => "18.0% - 34.0% MAC",
                "within_safety_envelope" => true,
                "floor_load_limit_status" => "WITHIN_STRUCTURAL_LIMIT"
            ],
            "wcs_mhe_execution" => [
                "wcs_controller" => "WCS-PLC-ASRS-01",
                "actuator" => "ETV (Elevating Transfer Vehicle) & AS-RS Rack",
                "thermal_zone" => ($cargo['commodity_type'] === 'PHARMA') ? "COLD_STORAGE_PHARMA_2_8C" : (($cargo['commodity_type'] === 'PERISHABLE') ? "CHILLER_BAY_4_10C" : "AMBIENT_HIGHBAY"),
                "rack_cell_assigned" => "ASRS-{$uldType}-" . substr($cargoId, -2)
            ],
            "timestamp" => date('c')
        ],
        "response_payload" => [
            "cargo_payload_id" => $payloadId,
            "status" => $isReturnedAt6 ? "RETURNED_TO_TRUCK" : ($isUldOverload ? "422_OVERLOAD_WARNING" : "200_OK"),
            "message" => $isReturnedAt6
                ? "DITOLAK TAHAP 6 (ULD Build-Up): Beban ({$grossUldWeight} kg) melebihi kapasitas kontainer {$uldType} ({$maxCapUld} kg). Kargo dikembalikan ke truk pengirim."
                : ($isUldOverload
                    ? "Beban kargo (" . $grossUldWeight . " kg) melebihi batas struktural kontainer {$uldType} ({$maxCapUld} kg). Kargo dapat ditolak & dikembalikan ke truk atau dialihkan ke palet PMC!"
                    : "Kargo berhasil dikonsolidasikan ke dalam kontainer ULD " . ($cargo['uld_code'] ?? "AKE-12345-GA") . " (Gross: " . $grossUldWeight . " kg). Posisi ETV & kompartemen terkunci."),
            "load_position_locked" => !$isUldOverload && !$isReturned,
            "allocated_compartment" => $isReturned ? null : ($cargo['compartment'] ?? "AFT-LOWER-1")
        ]
    ];

    // TAHAP 7: Update Manifes, CEISA 4.0, ERP Settlement & Flight Loading
    $s7Done = ($status === 'LOADED');
    $flightNo = $cargo['flight_number'] ?? 'GA-707';
    $destVal = (string)($cargo['flight_destination'] ?? 'DPS (Denpasar/Bali)');
    $isIntl = isInternationalCargoRoute($destVal, (string)$flightNo);
    $ceisaRef = ($isIntl ? 'NPE-CEISA4-' : 'REL-DOM-') . date('Ymd') . '-' . substr(strtoupper(md5($cargoId)), 0, 5);
    $erpInv = 'INV-ERP-' . date('Ymd') . '-' . substr(strtoupper(md5($cargoId)), 0, 5);
    $tariffIdr = 1850;
    $coldFeeIdr = ($cargo['commodity_type'] === 'PHARMA') ? 350000 : 0;
    $heaSurcharge7 = (int)$heaEval['heavy_cargo_surcharge_idr'];
    $chargeableWt7 = (float)$heaEval['chargeable_weight_kg'];
    $totalFeeIdr = (int)round(($chargeableWt7 * $tariffIdr) + $coldFeeIdr + $heaSurcharge7);
    $needsCca7 = isset($cargo['declared_weight_kg']) && (float)$cargo['declared_weight_kg'] > 0
        ? (abs($actualWeight - (float)$cargo['declared_weight_kg']) / (float)$cargo['declared_weight_kg']) > 0.05
        : false;

    $stages[7] = [
        "stage_number" => 7,
        "stage_name" => "Update Manifes, CEISA 4.0, ERP Billing & Load Pesawat",
        "hardware_layer1" => "Airport Ramp Dolly, Cargo High-Loader, & Cockpit EFB",
        "software_layer3" => "CMS, Airline DCS (Cargo-XML), CEISA 4.0 & ERP Finance",
        "status" => $isReturned ? "CANCELLED_RETURNED" : ($s7Done ? "COMPLETED" : ($currentStage === 7 && $status !== 'LOADED' ? "CURRENT_ACTIVE" : "PENDING")),
        "request_payload" => [
            "cargo_payload_id" => $payloadId,
            "event_type" => "FLIGHT_MANIFEST_FINALIZATION",
            "master_sscc" => $cargo['sscc'],
            "flight_number" => $flightNo,
            "aircraft_type" => $cargo['aircraft_type'] ?? "Boeing 737-800F",
            "hardware_telemetry" => $hardwareFeed['ramp_loader'],
            "loaded_uld_list" => [
                [
                    "uld_code" => $cargo['uld_code'] ?? "AKE-12345-GA",
                    "final_weight_kg" => (float)($hardwareFeed['uld_workstation']['gross_weight_kg'] ?? 850.0),
                    "contains_cargo_awb" => $cargo['awb_number'],
                    "ramp_loading_status" => ($status === 'LOADED') ? "TRANSFERRED_TO_AIRCRAFT_BELLY" : "PENDING_RAMP_LOADING"
                ]
            ],
            "customs_ceisa_40" => [
                "gateway" => "CEISA 4.0 Bea Cukai EDI/REST Hub",
                "regime" => $isIntl ? "EXPORT_INTERNATIONAL_SPPB" : "DOMESTIC_AIRWAY_EXEMPT",
                "document_number" => $ceisaRef,
                "clearance_status" => $s7Done ? ($isIntl ? "NPE_SPPB_APPROVED" : "DOMESTIC_CLEARED") : "PENDING_MANIFEST_CLOSE"
            ],
            "erp_finance_settlement" => [
                "erp_system" => "Enterprise ERP AR Billing Webhook",
                "invoice_number" => $erpInv,
                "chargeable_weight_kg" => $chargeableWt7,
                "heavy_cargo_surcharge_idr" => $heaSurcharge7,
                "total_amount_idr" => $totalFeeIdr,
                "e_cca_adjustment_required" => $needsCca7 || $heaEval['is_hea'],
                "posting_status" => $s7Done ? "AUTO_POSTED_NO_REENTRY" : "AWAITING_FLIGHT_CLOSE"
            ],
            "departure_clearance" => ($status === 'LOADED') ? "APPROVED" : "PENDING",
            "timestamp" => date('c')
        ],
        "response_payload" => [
            "cargo_payload_id" => $payloadId,
            "status" => $s7Done ? "200_OK_DISPATCHED" : "PENDING_EXECUTION",
            "message" => $s7Done
                ? "SELESAI & TERKIRIM: Manifes final, Loadsheet Kokpit (EFB), CEISA ($ceisaRef), & Auto-Invoice ERP ($erpInv) berhasil diterbitkan."
                : "Menunggu eksekusi Tahap 7 untuk penerbitan manifes final, sinkronisasi CEISA & billing ERP.",
            "delivery_status" => $s7Done ? "SENT_TO_COCKPIT_AND_LOADED" : "PENDING_DISPATCH",
            "ceisa_customs_ref" => $ceisaRef,
            "erp_invoice_ref" => $erpInv,
            "erp_total_idr" => $totalFeeIdr,
            "aircraft_ramp_status" => $s7Done ? "LOADED_ONBOARD_READY_FOR_DEPARTURE" : "AWAITING_FINAL_DISPATCH",
            "workflow_completed" => $s7Done
        ]
    ];

    return $stages;
}

/**
 * Generate dan susun satu Master JSON Payload utuh untuk kargo tertentu
 */
function generateMasterCargoPayload($db, $cargoId, $preAlertXray = null, $extraMeta = []) {
    ensureCargoPayloadColumn($db);

    // Ambil detail kargo dengan semua relasi
    $stmt = $db->prepare("
        SELECT 
            c.*, 
            t.truck_plate, t.dock_slot, t.driver_name, t.transporter_company, t.booking_code, t.arrival_time, t.status as truck_status,
            u.uld_code, u.uld_type, u.compartment, u.current_weight_kg as uld_weight, u.max_weight_kg as uld_max_weight,
            f.id as flight_id, f.flight_number, f.airline, f.origin as flight_origin, f.destination as flight_destination, f.aircraft_type, f.max_cargo_weight_kg as flight_max_cargo_weight_kg, f.departure_time,
            s.xray_result, s.inspector_id, s.csd_number, s.notes as avsec_notes,
            w.actual_weight_kg as weighed_kg, w.weight_discrepancy_kg, w.tolerance_status
        FROM cargo_shipments c
        LEFT JOIN truck_arrivals t ON c.truck_arrival_id = t.id
        LEFT JOIN uld_containers u ON c.uld_id = u.id
        LEFT JOIN flight_manifests f ON u.flight_id = f.id
        LEFT JOIN security_checks s ON s.cargo_id = c.id
        LEFT JOIN weight_records w ON w.cargo_id = c.id
        WHERE c.id = ?
    ");
    $stmt->execute([$cargoId]);
    $cargo = $stmt->fetch();

    if (!$cargo) return null;

    $prevMeta = [];
    $prevIdentity = [];
    if (!empty($cargo['cargo_payload'])) {
        $prevDoc = json_decode($cargo['cargo_payload'], true);
        if (is_array($prevDoc)) {
            if (!empty($prevDoc['system_metadata'])) {
                $prevMeta = $prevDoc['system_metadata'];
            }
            if (!empty($prevDoc['cargo_identity'])) {
                $prevIdentity = $prevDoc['cargo_identity'];
            }
        }
    }

    // Pertahankan alamat pengirim/penerima & rute penerbangan yang dipilih saat Single Entry
    $shipperAddress = trim((string)($extraMeta['shipper_address'] ?? ($prevMeta['shipper_address'] ?? ($prevIdentity['shipper_address'] ?? ''))));
    $consigneeAddress = trim((string)($extraMeta['consignee_address'] ?? ($prevMeta['consignee_address'] ?? ($prevIdentity['consignee_address'] ?? ''))));
    $selectedFlightId = trim((string)($extraMeta['selected_flight_id'] ?? ($prevMeta['selected_flight_id'] ?? ($cargo['flight_id'] ?? ''))));
    $selectedFlightNumber = trim((string)($extraMeta['selected_flight_number'] ?? ($prevMeta['selected_flight_number'] ?? '')));
    $selectedAirline = trim((string)($extraMeta['selected_airline'] ?? ($prevMeta['selected_airline'] ?? '')));
    $selectedAircraftType = trim((string)($extraMeta['selected_aircraft_type'] ?? ($prevMeta['selected_aircraft_type'] ?? '')));
    $selectedFlightOrigin = trim((string)($extraMeta['selected_flight_origin'] ?? ($prevMeta['selected_flight_origin'] ?? '')));
    $selectedFlightDestination = trim((string)($extraMeta['selected_flight_destination'] ?? ($prevMeta['selected_flight_destination'] ?? '')));

    if (empty($cargo['flight_number']) && $selectedFlightId !== '') {
        try {
            $flStmt = $db->prepare("SELECT id, flight_number, airline, aircraft_type, origin, destination, max_cargo_weight_kg FROM flight_manifests WHERE id = ? LIMIT 1");
            $flStmt->execute([$selectedFlightId]);
            $flRow = $flStmt->fetch();
            if ($flRow) {
                $selectedFlightNumber = $flRow['flight_number'];
                $selectedAirline = $flRow['airline'];
                $selectedAircraftType = $flRow['aircraft_type'];
                $selectedFlightOrigin = $flRow['origin'];
                $selectedFlightDestination = $flRow['destination'];
                if (empty($cargo['flight_max_cargo_weight_kg'])) {
                    $cargo['flight_max_cargo_weight_kg'] = $flRow['max_cargo_weight_kg'];
                }
            }
        } catch (Throwable $flEx) {}
    }

    if (empty($cargo['flight_number']) && $selectedFlightNumber !== '') {
        $cargo['flight_number'] = $selectedFlightNumber;
    }
    if (empty($cargo['airline']) && $selectedAirline !== '') {
        $cargo['airline'] = $selectedAirline;
    }
    if (empty($cargo['aircraft_type']) && $selectedAircraftType !== '') {
        $cargo['aircraft_type'] = $selectedAircraftType;
    }
    if (empty($cargo['flight_origin']) && $selectedFlightOrigin !== '') {
        $cargo['flight_origin'] = $selectedFlightOrigin;
    }
    if (empty($cargo['flight_destination']) && $selectedFlightDestination !== '') {
        $cargo['flight_destination'] = $selectedFlightDestination;
    }
    $cargo['shipper_address'] = $shipperAddress !== '' ? $shipperAddress : null;
    $cargo['consignee_address'] = $consigneeAddress !== '' ? $consigneeAddress : null;

    // Pertahankan pre_alert_xray_scenario yang sudah diset pada Input Kargo jika ada
    if ($preAlertXray === null && !empty($prevMeta['pre_alert_xray_scenario'])) {
        $preAlertXray = $prevMeta['pre_alert_xray_scenario'];
    }
    if ($preAlertXray === null) {
        $preAlertXray = ($cargo['xray_result'] === 'SUSPECT' || $cargo['status'] === 'SUSPECT') ? 'SUSPECT' : 'CLEARED';
    }

    $preGateProfile = $extraMeta['pre_gate_profile'] ?? ($prevMeta['pre_gate_profile'] ?? ($preAlertXray === 'SUSPECT' ? 'ANOMALY_XRAY_SMUGGLING' : 'NORMAL_PREGATE'));
    $preGateLabel = $extraMeta['pre_gate_anomaly_label'] ?? ($prevMeta['pre_gate_anomaly_label'] ?? null);
    $simScaleWt = array_key_exists('simulated_scale_weight_kg', $extraMeta)
        ? $extraMeta['simulated_scale_weight_kg']
        : ($prevMeta['simulated_scale_weight_kg'] ?? null);
    $explicitVolCbm = array_key_exists('volume_cbm', $extraMeta) && $extraMeta['volume_cbm'] !== null && is_numeric($extraMeta['volume_cbm']) && (float)$extraMeta['volume_cbm'] > 0
        ? round((float)$extraMeta['volume_cbm'], 2)
        : (isset($prevMeta['volume_cbm']) && is_numeric($prevMeta['volume_cbm']) && (float)$prevMeta['volume_cbm'] > 0 ? round((float)$prevMeta['volume_cbm'], 2) : null);
    if ($explicitVolCbm !== null) {
        $cargo['volume_cbm'] = $explicitVolCbm;
    }
    $masterHeaMeta = evaluateHeavyCargoByVolumeAndWeight(
        (float)($cargo['actual_weight_kg'] ?? $cargo['declared_weight_kg'] ?? 350.0),
        max(1, (int)($cargo['quantity'] ?? 1)),
        $explicitVolCbm,
        (string)($cargo['awb_number'] ?? '')
    );
    $batchId = $extraMeta['pre_gate_batch_id'] ?? ($prevMeta['pre_gate_batch_id'] ?? null);
    $rejectedAtStage = $extraMeta['rejected_at_stage'] ?? ($prevMeta['rejected_at_stage'] ?? (($cargo['status'] === 'RETURNED_TO_TRUCK') ? (int)$cargo['current_stage'] : null));
    $rejectionReason = $extraMeta['rejection_reason'] ?? ($prevMeta['rejection_reason'] ?? null);
    $rejectionReceiptNo = $extraMeta['rejection_receipt_no'] ?? ($prevMeta['rejection_receipt_no'] ?? null);
    $rejectionNote = array_key_exists('rejection_note', $extraMeta)
        ? $extraMeta['rejection_note']
        : ($prevMeta['rejection_note'] ?? null);
    $rejectedAtTime = $extraMeta['rejected_at_time'] ?? ($prevMeta['rejected_at_time'] ?? null);
    if (($cargo['status'] ?? '') !== 'RETURNED_TO_TRUCK') {
        $rejectedAtStage = null;
        $rejectionReason = null;
        $rejectionReceiptNo = null;
        $rejectionNote = null;
        $rejectedAtTime = null;
    }
    $isPreGatePhase = ((int)($cargo['current_stage'] ?? 1) === 1 && ($cargo['status'] ?? 'REGISTERED') === 'REGISTERED');
    $preGateStatus = ($cargo['status'] === 'RETURNED_TO_TRUCK')
        ? 'RETURNED_TO_TRUCK_CLOSED'
        : ($isPreGatePhase ? 'PRE_GATE_SCHEDULED' : 'IN_TERMINAL_FLOW');

    // Ambil log transaksi yang ada
    $logStmt = $db->prepare("SELECT * FROM scan_logs WHERE cargo_id = ? ORDER BY stage ASC, timestamp ASC");
    $logStmt->execute([$cargoId]);
    $logs = $logStmt->fetchAll();
    $logsByStage = [];
    foreach ($logs as $l) {
        $logsByStage[(int)$l['stage']] = $l;
    }

    $hardwareFeed = generateVirtualHardwareLayer1($cargo);
    $stages = generateIntegratedStagesPayload($cargo, $logsByStage, $hardwareFeed);

    $payloadId = "CMP-" . $cargo['id'];

    $masterDocument = [
        "cargo_payload_id" => $payloadId,
        "master_tracking_key" => "GS1-(00)-" . $cargo['sscc'],
        "poc_architecture" => [
            "role" => "Virtual Hardware Sensing & Telemetry Payload Replacement",
            "layer_1_hardware" => "Virtual Sensing Capture (RFID, X-Ray, Floor Scale, ULD WS, Ramp Loader)",
            "layer_2_network" => "Industrial Ethernet / Wi-Fi 6 / REST MQTT Gateway",
            "layer_3_software" => "Intermodal TMS / CMS / AVSEC / Weight & Balance Engine",
            "layer_4_protocol" => "GS1 SSCC 18-Digit / JSON Schema Standard"
        ],
        "system_metadata" => [
            "generated_by" => "PT Aerospace Consultant Advisory Group",
            "project_topic" => "Topic 6: Air Cargo & Intermodal Terminal",
            "institution" => "ITL Trisakti",
            "single_entry_zero_reentry" => true,
            "pre_alert_xray_scenario" => $preAlertXray,
            "pre_gate_status" => $preGateStatus,
            "pre_gate_profile" => $preGateProfile,
            "pre_gate_anomaly_label" => $preGateLabel,
            "pre_gate_batch_id" => $batchId,
            "simulated_scale_weight_kg" => $simScaleWt,
            "volume_cbm" => $masterHeaMeta['volume_cbm'],
            "shipper_address" => $cargo['shipper_address'],
            "consignee_address" => $cargo['consignee_address'],
            "selected_flight_id" => $selectedFlightId !== '' ? $selectedFlightId : null,
            "selected_flight_number" => $cargo['flight_number'] ?? null,
            "selected_airline" => $cargo['airline'] ?? null,
            "selected_aircraft_type" => $cargo['aircraft_type'] ?? null,
            "selected_flight_origin" => $cargo['flight_origin'] ?? null,
            "selected_flight_destination" => $cargo['flight_destination'] ?? null,
            "rejected_at_stage" => $rejectedAtStage,
            "rejection_reason" => $rejectionReason,
            "rejection_receipt_no" => $rejectionReceiptNo,
            "rejection_note" => $rejectionNote,
            "rejected_at_time" => $rejectedAtTime,
            "last_synced_at" => date('c')
        ],
        "cargo_identity" => [
            "cargo_id" => $cargo['id'],
            "awb_number" => $cargo['awb_number'],
            "sscc_18" => $cargo['sscc'],
            "gtin" => $cargo['gtin'],
            "batch_no" => $cargo['batch_no'],
            "expiry_date" => $cargo['expiry_date'],
            "commodity_description" => $cargo['description'],
            "commodity_type" => $cargo['commodity_type'],
            "quantity_koli" => (int)$cargo['quantity'],
            "declared_weight_kg" => (float)$cargo['declared_weight_kg'],
            "actual_weight_kg" => isset($cargo['actual_weight_kg']) ? (float)$cargo['actual_weight_kg'] : null,
            "volume_cbm" => $masterHeaMeta['volume_cbm'],
            "volumetric_weight_kg" => $masterHeaMeta['volumetric_weight_kg'],
            "is_heavy_cargo" => $masterHeaMeta['is_hea'],
            "heavy_cargo_surcharge_idr" => $masterHeaMeta['heavy_cargo_surcharge_idr'],
            "shipper" => $cargo['shipper'],
            "shipper_address" => $cargo['shipper_address'],
            "consignee" => $cargo['consignee'],
            "consignee_address" => $cargo['consignee_address'],
            "origin" => $cargo['flight_origin'] ?? "CGK (Jakarta)",
            "destination" => $cargo['flight_destination'] ?? "DPS (Denpasar/Bali)",
            "handling_code" => $masterHeaMeta['is_hea']
                ? ("HEA / " . (($cargo['commodity_type'] === 'PHARMA') ? "COL" : (($cargo['commodity_type'] === 'PERISHABLE') ? "PER" : "Heavy Cargo")))
                : (($cargo['commodity_type'] === 'PHARMA') ? "COL / PIL (Cold Chain Pharma)" : (($cargo['commodity_type'] === 'PERISHABLE') ? "PER (Perishable)" : "GEN (General Cargo)"))
        ],
        "virtual_hardware_layer1_feed" => $hardwareFeed,
        "stages" => $stages,
        "lifecycle" => [
            "current_stage" => (int)$cargo['current_stage'],
            "current_status" => $cargo['status'],
            "is_suspect" => ($cargo['status'] === 'SUSPECT'),
            "is_returned_to_truck" => ($cargo['status'] === 'RETURNED_TO_TRUCK'),
            "rejected_at_stage" => $rejectedAtStage,
            "rejection_receipt_no" => $rejectionReceiptNo,
            "rejection_reason" => $rejectionReason,
            "is_cleared" => in_array($cargo['status'], ['CLEARED', 'WEIGHED', 'ALLOCATED', 'LOADED']),
            "is_loaded" => ($cargo['status'] === 'LOADED'),
            "workflow_completed" => in_array($cargo['status'], ['LOADED', 'RETURNED_TO_TRUCK'], true),
            "delivery_status" => ($cargo['status'] === 'LOADED')
                ? "SENT_TO_COCKPIT_AND_LOADED"
                : (($cargo['status'] === 'RETURNED_TO_TRUCK') ? "RETURNED_TO_TRUCK_REJECTED" : "IN_PROGRESS"),
            "active_dock" => $cargo['dock_slot'] ?? 'DOCK-02',
            "assigned_uld" => $cargo['uld_code'] ?? 'AKE-12345-GA',
            "assigned_flight" => $cargo['flight_number'] ?? 'GA-707'
        ]
    ];

    return $masterDocument;
}

/**
 * Sinkronkan Master JSON Payload ke database cargo_shipments.cargo_payload
 */
function syncCargoPayload($db, $cargoId, $preAlertXray = null, $extraMeta = []) {
    $masterDoc = generateMasterCargoPayload($db, $cargoId, $preAlertXray, $extraMeta);
    if (!$masterDoc) return null;

    $jsonString = json_encode($masterDoc, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    try {
        $stmt = $db->prepare("UPDATE cargo_shipments SET cargo_payload = ? WHERE id = ?");
        $stmt->execute([$jsonString, $cargoId]);
    } catch (Exception $e) {
        error_log("Failed to update cargo_payload: " . $e->getMessage());
    }

    return $masterDoc;
}

/**
 * Pastikan tabel aircraft_hold_slots ada di DB (panggil di luar transaksi).
 */
function ensureAircraftHoldSchema(PDO $db): void {
    static $checked = false;
    if ($checked) return;
    if (php_sapi_name() !== 'cli' && session_status() === PHP_SESSION_ACTIVE && !empty($_SESSION['_ac_schema_cache']['aircraft_hold'])) {
        $checked = true;
        return;
    }
    $db->exec("
        CREATE TABLE IF NOT EXISTS aircraft_hold_slots (
            id INT AUTO_INCREMENT PRIMARY KEY,
            flight_id VARCHAR(50) NOT NULL,
            slot_no TINYINT NOT NULL,
            slot_code VARCHAR(16) NOT NULL,
            uld_id VARCHAR(50) NULL,
            uld_code VARCHAR(30) NOT NULL,
            cargo_id VARCHAR(50) NULL,
            awb_number VARCHAR(30) NOT NULL,
            description VARCHAR(255) NOT NULL,
            weight_kg DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            is_demo TINYINT(1) NOT NULL DEFAULT 0,
            loaded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_flight_slot (flight_id, slot_no),
            KEY idx_hold_cargo (cargo_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    $checked = true;
    if (php_sapi_name() !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION['_ac_schema_cache']['aircraft_hold'] = true;
    }
}

/**
 * Alokasi otomatis dermaga kosong oleh TMS saat truk tiba di gerbang check-in (Stage 1).
 */
function allocateTmsGateDock(PDO $db, string $excludeTruckId = '', string $commodityType = 'GENERAL_CARGO', ?string $requestedDock = null): array {
    $validDocks = ['DOCK-01', 'DOCK-02', 'DOCK-03'];
    $req = strtoupper(trim((string)($requestedDock ?? '')));

    $stmtOcc = $db->prepare("
        SELECT dock_slot, COUNT(*) AS cnt
        FROM truck_arrivals
        WHERE status IN ('ARRIVED', 'UNLOADING')
          AND id != ?
          AND dock_slot IN ('DOCK-01', 'DOCK-02', 'DOCK-03')
        GROUP BY dock_slot
    ");
    $stmtOcc->execute([$excludeTruckId]);
    $occMap = [];
    foreach ($stmtOcc->fetchAll() as $r) {
        $occMap[$r['dock_slot']] = (int)$r['cnt'];
    }
    $occupiedDocks = array_keys($occMap);
    $freeDocks = array_values(array_diff($validDocks, $occupiedDocks));

    if (in_array($req, $validDocks, true) && !isset($occMap[$req])) {
        return [
            'assigned_dock'  => $req,
            'mode'           => 'PREBOOKED_DOCK_CONFIRMED',
            'occupied_docks' => $occupiedDocks,
            'free_docks'     => $freeDocks,
            'queue_overflow' => false,
        ];
    }

    $comm = strtoupper(trim($commodityType));
    if ($comm === 'PHARMA' || $comm === 'PERISHABLE') {
        $order = ['DOCK-01', 'DOCK-02', 'DOCK-03'];
    } elseif ($comm === 'DANGEROUS_GOODS') {
        $order = ['DOCK-03', 'DOCK-02', 'DOCK-01'];
    } else {
        $order = ['DOCK-02', 'DOCK-01', 'DOCK-03'];
    }

    $chosen = null;
    foreach ($order as $cand) {
        if (!isset($occMap[$cand])) {
            $chosen = $cand;
            break;
        }
    }

    $queueOverflow = false;
    if ($chosen === null) {
        $queueOverflow = true;
        $minCnt = PHP_INT_MAX;
        foreach ($order as $cand) {
            $c = $occMap[$cand] ?? 0;
            if ($c < $minCnt) {
                $minCnt = $c;
                $chosen = $cand;
            }
        }
        $chosen = $chosen ?: 'DOCK-02';
    }

    $mode = in_array($req, $validDocks, true)
        ? 'AUTO_TMS_REROUTED_CONFLICT'
        : ($queueOverflow ? 'AUTO_TMS_SHARED_QUEUE' : 'AUTO_TMS_FREE_DOCK');

    return [
        'assigned_dock'  => $chosen,
        'mode'           => $mode,
        'occupied_docks' => $occupiedDocks,
        'free_docks'     => $freeDocks,
        'queue_overflow' => $queueOverflow,
    ];
}

/**
 * Ambil atau buat penerbangan Boeing 777F yang aktif menampung muatan palka (6 slot ULD).
 */
function getActiveAircraftHoldFlight(PDO $db): array {
    ensureAircraftHoldSchema($db);

    $stmtWithSlots = $db->query("
        SELECT f.*
        FROM flight_manifests f
        WHERE f.aircraft_type LIKE '%777F%'
          AND f.status IN ('OPEN', 'LOADING', 'CLOSED')
          AND EXISTS (SELECT 1 FROM aircraft_hold_slots s WHERE s.flight_id = f.id)
        ORDER BY f.created_at DESC, f.id DESC
        LIMIT 1
    ");
    $flight = $stmtWithSlots->fetch();
    if ($flight) {
        return $flight;
    }

    $stmtOpen = $db->query("
        SELECT *
        FROM flight_manifests
        WHERE aircraft_type LIKE '%777F%'
          AND status IN ('OPEN', 'LOADING')
        ORDER BY created_at DESC, id DESC
        LIMIT 1
    ");
    $flight = $stmtOpen->fetch();
    if ($flight) {
        return $flight;
    }

    return createNextBoardingFlight($db);
}

function createNextBoardingFlight(PDO $db): array {
    $count777 = (int)$db->query("SELECT COUNT(*) FROM flight_manifests WHERE aircraft_type LIKE '%777F%'")->fetchColumn();
    $seq = max(1, $count777);
    $flightNum = ($seq <= 1) ? 'GA-777F' : ('GA-777F-' . $seq);
    $flightId = 'FL-B777F-' . date('YmdHis') . '-' . random_int(10, 99);

    $stmt = $db->prepare("
        INSERT INTO flight_manifests (
            id, flight_number, airline, aircraft_type, origin, destination,
            departure_time, max_cargo_weight_kg, current_total_weight_kg, status
        ) VALUES (?, ?, 'InJourney Freighter Ops', 'Boeing 777F', 'CGK (Jakarta)', 'SIN (Singapore)', DATE_ADD(NOW(), INTERVAL 4 HOUR), 45000.00, 0.00, 'OPEN')
    ");
    $stmt->execute([$flightId, $flightNum]);

    $row = $db->prepare("SELECT * FROM flight_manifests WHERE id = ? LIMIT 1");
    $row->execute([$flightId]);
    return $row->fetch();
}

function getActiveAircraftHoldState(PDO $db): array {
    $flight = getActiveAircraftHoldFlight($db);
    $stmtSlots = $db->prepare("
        SELECT slot_no, slot_code, uld_id, uld_code, cargo_id, awb_number, description, weight_kg, is_demo, loaded_at
        FROM aircraft_hold_slots
        WHERE flight_id = ?
        ORDER BY slot_no ASC
    ");
    $stmtSlots->execute([$flight['id']]);
    $slots = $stmtSlots->fetchAll();

    $totalWt = 0.0;
    foreach ($slots as &$s) {
        $s['slot_no'] = (int)$s['slot_no'];
        $s['weight_kg'] = (float)$s['weight_kg'];
        $s['is_demo'] = (int)$s['is_demo'] === 1;
        $totalWt += $s['weight_kg'];
    }
    unset($s);

    return [
        'flight_id'       => $flight['id'],
        'flight_number'   => $flight['flight_number'],
        'aircraft_type'   => $flight['aircraft_type'],
        'destination'     => $flight['destination'],
        'status'          => $flight['status'],
        'max_slots'       => 6,
        'loaded_count'    => count($slots),
        'total_weight_kg' => round($totalWt, 1),
        'slots'           => $slots,
    ];
}

/**
 * Masukkan 1 ULD/kargo ke slot palka kosong berikutnya (1..6) di penerbangan Boeing 777F aktif secara persisten.
 */
function assignCargoToAircraftHoldSlot(PDO $db, array $item): array {
    ensureAircraftHoldSchema($db);
    $slotDefs = ['POS-1R', 'POS-1L', 'POS-2R', 'POS-2L', 'POS-3R', 'POS-3L'];
    $cargoId = isset($item['cargo_id']) && $item['cargo_id'] !== '' ? (string)$item['cargo_id'] : null;

    if ($cargoId !== null) {
        $stmtExisting = $db->prepare("
            SELECT s.*, f.status AS flight_status
            FROM aircraft_hold_slots s
            JOIN flight_manifests f ON f.id = s.flight_id
            WHERE s.cargo_id = ? AND f.status IN ('OPEN', 'LOADING', 'CLOSED')
            ORDER BY s.id DESC
            LIMIT 1
        ");
        $stmtExisting->execute([$cargoId]);
        $ex = $stmtExisting->fetch();
        if ($ex) {
            return [
                'already_stowed' => true,
                'slot_no'        => (int)$ex['slot_no'],
                'slot_code'      => $ex['slot_code'],
                'aircraft_hold'  => getActiveAircraftHoldState($db),
            ];
        }
    }

    $flight = getActiveAircraftHoldFlight($db);
    $stmtCur = $db->prepare("SELECT slot_no FROM aircraft_hold_slots WHERE flight_id = ? ORDER BY slot_no ASC");
    $stmtCur->execute([$flight['id']]);
    $usedNos = array_map('intval', $stmtCur->fetchAll(PDO::FETCH_COLUMN));

    $nextSlot = null;
    for ($n = 1; $n <= 6; $n++) {
        if (!in_array($n, $usedNos, true)) {
            $nextSlot = $n;
            break;
        }
    }

    if ($nextSlot === null) {
        // Palka flight aktif sudah 6/6; bila ini demo penuh, kembalikan status penuh tanpa overflow
        if (!empty($item['reject_if_full'])) {
            return [
                'full'          => true,
                'aircraft_hold' => getActiveAircraftHoldState($db),
            ];
        }
        // Untuk kargo baru nyata saat flight lama sudah penuh & belum berangkat, buka flight berikutnya
        $db->prepare("UPDATE flight_manifests SET status = 'DEPARTED' WHERE id = ?")->execute([$flight['id']]);
        $flight = createNextBoardingFlight($db);
        $nextSlot = 1;
    }

    $slotCode = $slotDefs[$nextSlot - 1];
    $uldCode = trim((string)($item['uld_code'] ?? '')) ?: ('AKE-' . (14900 + ($nextSlot - 1) * 113) . '-GA');
    $awbNumber = trim((string)($item['awb_number'] ?? '')) ?: ('126-' . random_int(10000000, 99999999));
    $desc = trim((string)($item['description'] ?? '')) ?: 'Kargo Udara ULD';
    $wt = round(max(1.0, (float)($item['weight_kg'] ?? 350.0)), 2);
    $isDemo = !empty($item['is_demo']) ? 1 : 0;

    $ins = $db->prepare("
        INSERT INTO aircraft_hold_slots (
            flight_id, slot_no, slot_code, uld_id, uld_code, cargo_id, awb_number, description, weight_kg, is_demo
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $ins->execute([
        $flight['id'],
        $nextSlot,
        $slotCode,
        $item['uld_id'] ?? null,
        $uldCode,
        $cargoId,
        $awbNumber,
        substr($desc, 0, 250),
        $wt,
        $isDemo,
    ]);

    $stmtSum = $db->prepare("SELECT COUNT(*) AS cnt, COALESCE(SUM(weight_kg), 0) AS total_wt FROM aircraft_hold_slots WHERE flight_id = ?");
    $stmtSum->execute([$flight['id']]);
    $sumRow = $stmtSum->fetch();
    $cntAfter = (int)($sumRow['cnt'] ?? 1);
    $totalWtAfter = round((float)($sumRow['total_wt'] ?? $wt), 2);
    $newFlightStatus = ($cntAfter >= 6) ? 'CLOSED' : 'LOADING';

    $db->prepare("UPDATE flight_manifests SET current_total_weight_kg = ?, status = ? WHERE id = ?")
       ->execute([$totalWtAfter, $newFlightStatus, $flight['id']]);

    return [
        'already_stowed' => false,
        'slot_no'        => $nextSlot,
        'slot_code'      => $slotCode,
        'aircraft_hold'  => getActiveAircraftHoldState($db),
    ];
}

function departActiveAircraftFlight(PDO $db, bool $spawnNext = true): array {
    ensureAircraftHoldSchema($db);
    $flight = getActiveAircraftHoldFlight($db);
    $db->prepare("UPDATE flight_manifests SET status = 'DEPARTED' WHERE id = ?")->execute([$flight['id']]);
    if ($spawnNext) {
        createNextBoardingFlight($db);
    }
    return getActiveAircraftHoldState($db);
}
