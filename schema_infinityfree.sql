-- =============================================================================
-- Schema SQL Bersih Siap Import untuk InfinityFree / Shared Hosting (phpMyAdmin)
-- CATATAN: File ini sengaja TANPA "CREATE DATABASE" & "USE" agar langsung
-- berhasil di-import ke database yang dibuat di InfinityFree vPanel.
-- Kondisi awal: 0 kargo aktif (siap disimulasikan dari awal), 2 Flight OPEN, 3 ULD EMPTY.
-- =============================================================================

SET FOREIGN_KEY_CHECKS = 0;

-- 0. Tabel Users
DROP TABLE IF EXISTS `aircraft_hold_slots`;
DROP TABLE IF EXISTS `avsec_agent_decisions`;
DROP TABLE IF EXISTS `loadmaster_agent_decisions`;
DROP TABLE IF EXISTS `scan_logs`;
DROP TABLE IF EXISTS `weight_records`;
DROP TABLE IF EXISTS `security_checks`;
DROP TABLE IF EXISTS `cargo_shipments`;
DROP TABLE IF EXISTS `truck_arrivals`;
DROP TABLE IF EXISTS `uld_containers`;
DROP TABLE IF EXISTS `flight_manifests`;
DROP TABLE IF EXISTS `users`;

CREATE TABLE `users` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `username` VARCHAR(50) NOT NULL UNIQUE,
    `password` VARCHAR(255) NOT NULL,
    `full_name` VARCHAR(100) NOT NULL,
    `role` ENUM('consultant', 'client', 'admin') NOT NULL DEFAULT 'consultant',
    `organization` VARCHAR(100) NOT NULL DEFAULT 'Kelompok 1 - ITL Trisakti',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 1. Tabel: flight_manifests
CREATE TABLE `flight_manifests` (
    `id` VARCHAR(50) PRIMARY KEY,
    `flight_number` VARCHAR(20) NOT NULL,
    `airline` VARCHAR(50) NOT NULL DEFAULT 'Garuda Indonesia Cargo',
    `aircraft_type` VARCHAR(50) NOT NULL DEFAULT 'Boeing 737-800F',
    `origin` VARCHAR(50) NOT NULL DEFAULT 'CGK (Jakarta)',
    `destination` VARCHAR(50) NOT NULL,
    `departure_time` DATETIME NOT NULL,
    `max_cargo_weight_kg` DECIMAL(10,2) NOT NULL DEFAULT 20000.00,
    `current_total_weight_kg` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `status` ENUM('OPEN', 'LOADING', 'CLOSED', 'DEPARTED') NOT NULL DEFAULT 'OPEN',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 2. Tabel: uld_containers
CREATE TABLE `uld_containers` (
    `id` VARCHAR(50) PRIMARY KEY,
    `uld_code` VARCHAR(30) NOT NULL UNIQUE,
    `uld_type` ENUM('AKE', 'PMC', 'PLA', 'PAG') NOT NULL DEFAULT 'AKE',
    `tare_weight_kg` DECIMAL(8,2) NOT NULL DEFAULT 75.00,
    `max_weight_kg` DECIMAL(10,2) NOT NULL DEFAULT 1588.00,
    `current_weight_kg` DECIMAL(10,2) NOT NULL DEFAULT 75.00,
    `flight_id` VARCHAR(50) NULL,
    `compartment` VARCHAR(30) NOT NULL DEFAULT 'AFT-LOWER-1',
    `status` ENUM('EMPTY', 'LOADING', 'FULL', 'LOADED') NOT NULL DEFAULT 'EMPTY',
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (`flight_id`) REFERENCES `flight_manifests`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 3. Tabel: truck_arrivals
CREATE TABLE `truck_arrivals` (
    `id` VARCHAR(50) PRIMARY KEY,
    `truck_plate` VARCHAR(20) NOT NULL,
    `driver_name` VARCHAR(100) NOT NULL,
    `transporter_company` VARCHAR(100) NOT NULL DEFAULT 'PT Antar Lintas Logistik',
    `dock_slot` VARCHAR(20) NOT NULL,
    `booking_code` VARCHAR(50) NOT NULL,
    `arrival_time` DATETIME NOT NULL,
    `status` ENUM('SCHEDULED', 'ARRIVED', 'UNLOADING', 'COMPLETED') NOT NULL DEFAULT 'ARRIVED',
    `notes` TEXT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 4. Tabel: cargo_shipments (termasuk kolom cargo_payload LONGTEXT & status ENUM lengkap)
CREATE TABLE `cargo_shipments` (
    `id` VARCHAR(50) PRIMARY KEY,
    `awb_number` VARCHAR(30) NOT NULL,
    `sscc` VARCHAR(20) NOT NULL UNIQUE,
    `gtin` VARCHAR(20) NOT NULL,
    `batch_no` VARCHAR(50) NOT NULL,
    `expiry_date` DATE NOT NULL,
    `shipper` VARCHAR(100) NOT NULL,
    `consignee` VARCHAR(100) NOT NULL,
    `description` VARCHAR(255) NOT NULL,
    `commodity_type` ENUM('GENERAL_CARGO', 'PERISHABLE', 'DANGEROUS_GOODS', 'VALUABLE', 'PHARMA') NOT NULL DEFAULT 'GENERAL_CARGO',
    `quantity` INT NOT NULL DEFAULT 1,
    `declared_weight_kg` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `actual_weight_kg` DECIMAL(10,2) NULL,
    `truck_arrival_id` VARCHAR(50) NULL,
    `uld_id` VARCHAR(50) NULL,
    `scan_time` DATETIME NULL,
    `current_stage` INT NOT NULL DEFAULT 1,
    `status` ENUM('REGISTERED', 'ARRIVED', 'SCANNED', 'SECURITY_CHECK', 'CLEARED', 'SUSPECT', 'RETURNED_TO_TRUCK', 'WEIGHED', 'ALLOCATED', 'LOADED') NOT NULL DEFAULT 'REGISTERED',
    `cargo_payload` LONGTEXT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`truck_arrival_id`) REFERENCES `truck_arrivals`(`id`) ON DELETE SET NULL,
    FOREIGN KEY (`uld_id`) REFERENCES `uld_containers`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 5. Tabel: security_checks
CREATE TABLE `security_checks` (
    `id` VARCHAR(50) PRIMARY KEY,
    `cargo_id` VARCHAR(50) NOT NULL,
    `scanner_type` VARCHAR(100) NOT NULL DEFAULT 'Dual-View High-Energy X-Ray (180x180cm)',
    `xray_result` ENUM('CLEARED', 'SUSPECT', 'RETURNED_TO_TRUCK') NOT NULL DEFAULT 'CLEARED',
    `inspector_id` VARCHAR(50) NOT NULL DEFAULT 'AVSEC-OPR-07',
    `csd_number` VARCHAR(50) NULL COMMENT 'Consignment Security Declaration Number',
    `check_time` DATETIME NOT NULL,
    `density_reading` VARCHAR(50) NOT NULL DEFAULT 'Normal Organic/Inorganic Level',
    `notes` TEXT NULL,
    FOREIGN KEY (`cargo_id`) REFERENCES `cargo_shipments`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 6. Tabel: weight_records
CREATE TABLE `weight_records` (
    `id` VARCHAR(50) PRIMARY KEY,
    `cargo_id` VARCHAR(50) NOT NULL,
    `declared_weight_kg` DECIMAL(10,2) NOT NULL,
    `actual_weight_kg` DECIMAL(10,2) NOT NULL,
    `weight_discrepancy_kg` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `scale_device_id` VARCHAR(50) NOT NULL DEFAULT 'SCALE-FLOOR-ULD-01',
    `weigh_time` DATETIME NOT NULL,
    `tolerance_status` ENUM('WITHIN_TOLERANCE', 'DISCREPANCY_WARNING', 'OVERWEIGHT') NOT NULL DEFAULT 'WITHIN_TOLERANCE',
    FOREIGN KEY (`cargo_id`) REFERENCES `cargo_shipments`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 7. Tabel: scan_logs
CREATE TABLE `scan_logs` (
    `id` VARCHAR(50) PRIMARY KEY,
    `cargo_id` VARCHAR(50) NOT NULL,
    `stage` INT NOT NULL,
    `stage_name` VARCHAR(100) NOT NULL,
    `hardware_device` VARCHAR(100) NOT NULL,
    `software_system` VARCHAR(100) NOT NULL,
    `action` VARCHAR(150) NOT NULL,
    `json_payload` LONGTEXT NOT NULL,
    `response_payload` LONGTEXT NOT NULL,
    `http_status` INT NOT NULL DEFAULT 200,
    `timestamp` DATETIME NOT NULL,
    FOREIGN KEY (`cargo_id`) REFERENCES `cargo_shipments`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 8. Tabel: aircraft_hold_slots (Slot ULD Hold Pesawat B737-800F / B777F)
CREATE TABLE `aircraft_hold_slots` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `flight_id` VARCHAR(50) NOT NULL,
    `slot_no` TINYINT NOT NULL,
    `slot_code` VARCHAR(16) NOT NULL,
    `uld_id` VARCHAR(50) NULL,
    `uld_code` VARCHAR(30) NOT NULL,
    `cargo_id` VARCHAR(50) NULL,
    `awb_number` VARCHAR(30) NOT NULL,
    `description` VARCHAR(255) NOT NULL,
    `weight_kg` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `loaded_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uniq_flight_slot` (`flight_id`, `slot_no`),
    KEY `idx_hold_cargo` (`cargo_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 9. Tabel: avsec_agent_decisions
CREATE TABLE `avsec_agent_decisions` (
    `id` VARCHAR(50) PRIMARY KEY,
    `cargo_id` VARCHAR(50) NOT NULL,
    `decision` ENUM('CLEARED','SUSPECT') NOT NULL,
    `risk_score` DECIMAL(4,2) NOT NULL DEFAULT 0,
    `confidence` DECIMAL(4,2) NOT NULL DEFAULT 0,
    `engine` VARCHAR(40) NOT NULL DEFAULT 'langgraph-js',
    `llm_model` VARCHAR(60) NULL,
    `mismatch` TINYINT(1) NOT NULL DEFAULT 0,
    `headline` VARCHAR(500) NULL,
    `result_json` LONGTEXT NULL COMMENT 'Hasil lengkap: reasoning, findings, actions, trace',
    `created_at` DATETIME NOT NULL,
    INDEX (`cargo_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 10. Tabel: loadmaster_agent_decisions
CREATE TABLE `loadmaster_agent_decisions` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

SET FOREIGN_KEY_CHECKS = 1;

-- Seed Data Master Awal (0 kargo — siap disimulasikan dari awal)
INSERT INTO `users` (`username`, `password`, `full_name`, `role`, `organization`) VALUES
('consultant', '$2y$10$e84Womk8L0V3U/bVnB6/1.kR7Y01X10QpQWcQ1lJ7/P0c7E.M8G/e', 'Tim Konsultan Kelompok 1', 'consultant', 'ITL Trisakti - Advisory Group'),
('client', '$2y$10$e84Womk8L0V3U/bVnB6/1.kR7Y01X10QpQWcQ1lJ7/P0c7E.M8G/e', 'Direktur Operasional Terminal Kargo', 'client', 'PT Bandara Cargo Terminal Internasional');

INSERT INTO `flight_manifests` (`id`, `flight_number`, `airline`, `aircraft_type`, `origin`, `destination`, `departure_time`, `max_cargo_weight_kg`, `current_total_weight_kg`, `status`) VALUES
('FL-GA707-2026', 'GA-707', 'Garuda Indonesia Cargo', 'Boeing 737-800F', 'CGK (Jakarta)', 'DPS (Denpasar/Bali)', DATE_ADD(NOW(), INTERVAL 3 HOUR), 18000.00, 0.00, 'OPEN'),
('FL-GA712-2026', 'GA-712', 'Garuda Indonesia Cargo', 'Airbus A330-300', 'CGK (Jakarta)', 'SUB (Surabaya)', DATE_ADD(NOW(), INTERVAL 2 HOUR), 24000.00, 0.00, 'OPEN'),
('FL-JT890-2026', 'JT-890', 'Lion Air Cargo', 'Boeing 737-900ER', 'CGK (Jakarta)', 'UPG (Makassar)', DATE_ADD(NOW(), INTERVAL 4 HOUR), 15000.00, 0.00, 'OPEN'),
('FL-ID751-2026', 'ID-751', 'Batik Air Cargo', 'Airbus A320-200', 'CGK (Jakarta)', 'KNO (Medan/Kualanamu)', DATE_ADD(NOW(), INTERVAL 5 HOUR), 14000.00, 0.00, 'OPEN'),
('FL-QG410-2026', 'QG-410', 'Citilink Cargo', 'Airbus A320neo', 'CGK (Jakarta)', 'BPN (Balikpapan)', DATE_ADD(NOW(), INTERVAL 6 HOUR), 14500.00, 0.00, 'OPEN'),
('FL-8B905-2026', '8B-905', 'My Indo Airlines', 'Boeing 737-300F', 'CGK (Jakarta)', 'MDC (Manado)', DATE_ADD(NOW(), INTERVAL 7 HOUR), 16000.00, 0.00, 'OPEN'),
('FL-TRI310-2026', 'TRI-310', 'Trigana Air Cargo', 'Boeing 737-300F', 'CGK (Jakarta)', 'DJJ (Jayapura/Sentani)', DATE_ADD(NOW(), INTERVAL 8 HOUR), 15500.00, 0.00, 'OPEN'),
('FL-SQ801-2026', 'SQ-801', 'Singapore Airlines Cargo', 'Boeing 777F', 'CGK (Jakarta)', 'SIN (Singapore)', DATE_ADD(NOW(), INTERVAL 6 HOUR), 45000.00, 0.00, 'OPEN'),
('FL-CX209-2026', 'CX-209', 'Cathay Cargo', 'Boeing 747-8F', 'CGK (Jakarta)', 'HKG (Hong Kong)', DATE_ADD(NOW(), INTERVAL 5 HOUR), 65000.00, 0.00, 'OPEN'),
('FL-NH836-2026', 'NH-836', 'ANA Cargo', 'Boeing 767-300F', 'CGK (Jakarta)', 'NRT (Tokyo/Narita)', DATE_ADD(NOW(), INTERVAL 8 HOUR), 50000.00, 0.00, 'OPEN'),
('FL-KE628-2026', 'KE-628', 'Korean Air Cargo', 'Boeing 747-400F', 'CGK (Jakarta)', 'ICN (Seoul/Incheon)', DATE_ADD(NOW(), INTERVAL 9 HOUR), 60000.00, 0.00, 'OPEN'),
('FL-MH720-2026', 'MH-720', 'MASkargo', 'Airbus A330-200F', 'CGK (Jakarta)', 'KUL (Kuala Lumpur)', DATE_ADD(NOW(), INTERVAL 4 HOUR), 38000.00, 0.00, 'OPEN'),
('FL-EK359-2026', 'EK-359', 'Emirates SkyCargo', 'Boeing 777-300ER', 'CGK (Jakarta)', 'DXB (Dubai)', DATE_ADD(NOW(), INTERVAL 10 HOUR), 42000.00, 0.00, 'OPEN'),
('FL-QR895-2026', 'QR-895', 'Qatar Airways Cargo', 'Airbus A350F', 'CGK (Jakarta)', 'DOH (Doha)', DATE_ADD(NOW(), INTERVAL 11 HOUR), 55000.00, 0.00, 'OPEN');

INSERT INTO `uld_containers` (`id`, `uld_code`, `uld_type`, `tare_weight_kg`, `max_weight_kg`, `current_weight_kg`, `flight_id`, `compartment`, `status`) VALUES
('ULD-AKE-12345', 'AKE-12345-GA', 'AKE', 75.00, 1588.00, 75.00, 'FL-GA707-2026', 'AFT-LOWER-1', 'EMPTY'),
('ULD-AKE-67890', 'AKE-67890-GA', 'AKE', 75.00, 1588.00, 75.00, 'FL-GA707-2026', 'FWD-LOWER-2', 'EMPTY'),
('ULD-AKE-71201', 'AKE-71201-GA', 'AKE', 75.00, 1588.00, 75.00, 'FL-GA712-2026', 'FWD-LOWER-1', 'EMPTY'),
('ULD-AKE-89001', 'AKE-89001-JT', 'AKE', 75.00, 1588.00, 75.00, 'FL-JT890-2026', 'AFT-LOWER-1', 'EMPTY'),
('ULD-AKE-75101', 'AKE-75101-ID', 'AKE', 75.00, 1588.00, 75.00, 'FL-ID751-2026', 'FWD-LOWER-1', 'EMPTY'),
('ULD-AKE-41001', 'AKE-41001-QG', 'AKE', 75.00, 1588.00, 75.00, 'FL-QG410-2026', 'AFT-LOWER-2', 'EMPTY'),
('ULD-AKE-90501', 'AKE-90501-8B', 'AKE', 75.00, 1588.00, 75.00, 'FL-8B905-2026', 'MAIN-DECK-01', 'EMPTY'),
('ULD-AKE-31001', 'AKE-31001-TR', 'AKE', 75.00, 1588.00, 75.00, 'FL-TRI310-2026', 'MAIN-DECK-01', 'EMPTY'),
('ULD-PMC-99120', 'PMC-99120-SQ', 'PMC', 110.00, 6800.00, 110.00, 'FL-SQ801-2026', 'MAIN-DECK-01', 'EMPTY'),
('ULD-PMC-20901', 'PMC-20901-CX', 'PMC', 110.00, 6800.00, 110.00, 'FL-CX209-2026', 'MAIN-DECK-01', 'EMPTY'),
('ULD-AKE-83601', 'AKE-83601-NH', 'AKE', 75.00, 1588.00, 75.00, 'FL-NH836-2026', 'FWD-LOWER-1', 'EMPTY'),
('ULD-PMC-62801', 'PMC-62801-KE', 'PMC', 110.00, 6800.00, 110.00, 'FL-KE628-2026', 'MAIN-DECK-02', 'EMPTY'),
('ULD-AKE-72001', 'AKE-72001-MH', 'AKE', 75.00, 1588.00, 75.00, 'FL-MH720-2026', 'AFT-LOWER-1', 'EMPTY'),
('ULD-PMC-35901', 'PMC-35901-EK', 'PMC', 110.00, 6800.00, 110.00, 'FL-EK359-2026', 'AFT-LOWER-1', 'EMPTY'),
('ULD-PMC-89501', 'PMC-89501-QR', 'PMC', 110.00, 6800.00, 110.00, 'FL-QR895-2026', 'MAIN-DECK-01', 'EMPTY');
