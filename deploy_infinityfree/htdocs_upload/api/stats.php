<?php
// api/stats.php — Single Source of Truth API untuk Executive Dashboard (100% Terintegrasi air_cargo_db)
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/cargo_payload.php';

/**
 * Hitung Single Exponential Smoothing (SES), Moving Average 3-periode (MA-3),
 * beserta MAE & MAPE evaluasi pada jendela periodik yang tersedia.
 */
function computeForecastSeries(array $actualKg, float $alpha): array
{
    $n = count($actualKg);
    if ($n === 0) {
        return [
            'eval_start' => 0,
            'eval_window' => 0,
            'ses' => ['forecast_kg' => [], 'next_day_kg' => 0.0, 'mae_kg' => 0.0, 'mape_pct' => 0.0, 'accuracy_pct' => 100.0],
            'ma3' => ['forecast_kg' => [], 'next_day_kg' => 0.0, 'mae_kg' => 0.0, 'mape_pct' => 0.0, 'accuracy_pct' => 100.0],
        ];
    }

    // SES: F[0] = A[0], F[t] = alpha*A[t-1] + (1-alpha)*F[t-1]
    $forecastSes = [round((float)$actualKg[0], 1)];
    for ($t = 1; $t < $n; $t++) {
        $forecastSes[$t] = round(($alpha * (float)$actualKg[$t - 1]) + ((1.0 - $alpha) * $forecastSes[$t - 1]), 1);
    }
    $nextSes = round(($alpha * (float)$actualKg[$n - 1]) + ((1.0 - $alpha) * $forecastSes[$n - 1]), 1);

    // Moving Average (3-periode): untuk n >= 4 gunakan window 3 periode, jika n < 4 fallback rata-rata tersedia
    $forecastMa3 = [];
    for ($t = 0; $t < $n; $t++) {
        if ($t < 3) {
            $forecastMa3[$t] = null;
        } else {
            $forecastMa3[$t] = round(((float)$actualKg[$t - 1] + (float)$actualKg[$t - 2] + (float)$actualKg[$t - 3]) / 3.0, 1);
        }
    }
    if ($n >= 3) {
        $nextMa3 = round(((float)$actualKg[$n - 1] + (float)$actualKg[$n - 2] + (float)$actualKg[$n - 3]) / 3.0, 1);
    } else {
        $nextMa3 = round(array_sum($actualKg) / $n, 1);
    }

    // Evaluasi apple-to-apple SES vs MA-3 jika n >= 4 (mulai t = 3); jika n in [2,3] evaluasi SES di t = 1..n-1
    $sesAbs = 0.0;
    $sesPct = 0.0;
    $maAbs = 0.0;
    $maPct = 0.0;

    if ($n >= 4) {
        $evalStart = 3;
        $evalN = $n - $evalStart;
        for ($t = $evalStart; $t < $n; $t++) {
            $a = (float)$actualKg[$t];
            $eSes = abs($a - $forecastSes[$t]);
            $sesAbs += $eSes;
            $sesPct += ($a > 0) ? (($eSes / $a) * 100.0) : 0.0;

            $eMa = abs($a - (float)$forecastMa3[$t]);
            $maAbs += $eMa;
            $maPct += ($a > 0) ? (($eMa / $a) * 100.0) : 0.0;
        }
        $sesMae = round($sesAbs / $evalN, 1);
        $sesMape = round($sesPct / $evalN, 2);
        $maMae = round($maAbs / $evalN, 1);
        $maMape = round($maPct / $evalN, 2);
    } elseif ($n >= 2) {
        $evalStart = 1;
        $evalN = $n - 1;
        for ($t = 1; $t < $n; $t++) {
            $a = (float)$actualKg[$t];
            $eSes = abs($a - $forecastSes[$t]);
            $sesAbs += $eSes;
            $sesPct += ($a > 0) ? (($eSes / $a) * 100.0) : 0.0;
        }
        $sesMae = round($sesAbs / $evalN, 1);
        $sesMape = round($sesPct / $evalN, 2);
        $maMae = $sesMae;
        $maMape = $sesMape;
    } else {
        $evalStart = 0;
        $evalN = 0;
        $sesMae = 0.0;
        $sesMape = 0.0;
        $maMae = 0.0;
        $maMape = 0.0;
    }

    return [
        'eval_start' => $evalStart,
        'eval_window' => $evalN,
        'ses' => [
            'forecast_kg' => $forecastSes,
            'next_day_kg' => $nextSes,
            'mae_kg' => $sesMae,
            'mape_pct' => $sesMape,
            'accuracy_pct' => round(max(0.0, 100.0 - $sesMape), 2),
        ],
        'ma3' => [
            'forecast_kg' => $forecastMa3,
            'next_day_kg' => $nextMa3,
            'mae_kg' => $maMae,
            'mape_pct' => $maMape,
            'accuracy_pct' => round(max(0.0, 100.0 - $maMape), 2),
        ],
    ];
}

try {
    $db = getDb();

    // Parameter alpha SES (0.10 - 0.90)
    $alpha = isset($_GET['alpha']) && is_numeric($_GET['alpha']) ? (float)$_GET['alpha'] : 0.35;
    $alpha = max(0.10, min(0.90, $alpha));

    // Mode granularity forecasting: 'auto' (default), 'daily', 'shipment'
    $fcModeReq = $_GET['fc_mode'] ?? 'auto';
    if (!in_array($fcModeReq, ['auto', 'daily', 'shipment'], true)) {
        $fcModeReq = 'auto';
    }

    // 1. Total Inbound Shipments
    $totalShipments = (int)$db->query("SELECT COUNT(*) AS total FROM cargo_shipments")->fetch()['total'];

    // 2. Kargo per Stage
    $stmt = $db->query("
        SELECT current_stage, COUNT(*) as count
        FROM cargo_shipments
        GROUP BY current_stage
        ORDER BY current_stage ASC
    ");
    $stagesCount = array_fill(1, 7, 0);
    while ($row = $stmt->fetch()) {
        $stg = (int)$row['current_stage'];
        if ($stg >= 1 && $stg <= 7) {
            $stagesCount[$stg] = (int)$row['count'];
        }
    }

    // 3. Status Keamanan (AVSEC)
    $stmt = $db->query("SELECT xray_result, COUNT(*) as count FROM security_checks GROUP BY xray_result");
    $avsecStats = ['CLEARED' => 0, 'SUSPECT' => 0, 'RETURNED_TO_TRUCK' => 0];
    while ($row = $stmt->fetch()) {
        $avsecStats[$row['xray_result']] = (int)$row['count'];
    }
    $avsecTotalChecked = $avsecStats['CLEARED'] + $avsecStats['SUSPECT'] + $avsecStats['RETURNED_TO_TRUCK'];
    $avsecClearanceRatePct = $avsecTotalChecked > 0
        ? round(($avsecStats['CLEARED'] / $avsecTotalChecked) * 100, 1)
        : null;

    // 4. Status & Spesifikasi ULD langsung dari uld_containers
    $uldRows = $db->query("
        SELECT u.id, u.uld_code, u.uld_type, u.tare_weight_kg, u.max_weight_kg,
               u.current_weight_kg, u.status, u.compartment, f.flight_number
        FROM uld_containers u
        LEFT JOIN flight_manifests f ON u.flight_id = f.id
        ORDER BY u.uld_code ASC
    ")->fetchAll();

    $uldStats = ['EMPTY' => 0, 'LOADING' => 0, 'FULL' => 0, 'LOADED' => 0];
    $uldTypeCounts = [];
    $uldActiveCount = 0;
    $uldGrossCapTotal = 0.0;
    $uldNetCapTotal = 0.0;
    $uldCurrentWeightTotal = 0.0;
    $akeNetCaps = [];

    foreach ($uldRows as $u) {
        $st = $u['status'];
        $uldStats[$st] = ($uldStats[$st] ?? 0) + 1;
        if ($st !== 'EMPTY') {
            $uldActiveCount++;
        }
        $tp = $u['uld_type'];
        $uldTypeCounts[$tp] = ($uldTypeCounts[$tp] ?? 0) + 1;
        $maxW = (float)$u['max_weight_kg'];
        $tareW = (float)$u['tare_weight_kg'];
        $curW = (float)$u['current_weight_kg'];
        $uldGrossCapTotal += $maxW;
        $uldNetCapTotal += max(0.0, $maxW - $tareW);
        // Berat muatan bersih di dalam ULD: 0 kg jika ULD berstatus EMPTY
        $uldCurrentWeightTotal += ($st === 'EMPTY') ? 0.0 : max(0.0, $curW - $tareW);
        if ($tp === 'AKE' && $maxW > $tareW) {
            $akeNetCaps[] = $maxW - $tareW;
        }
    }
    $akeNetCapacityKg = count($akeNetCaps) > 0 ? round(array_sum($akeNetCaps) / count($akeNetCaps), 1) : 1513.0;
    $uldCount = count($uldRows);

    // 5. Flight Manifests langsung dari flight_manifests
    $flightRows = $db->query("
        SELECT id, flight_number, airline, aircraft_type, origin, destination,
               departure_time, max_cargo_weight_kg, current_total_weight_kg, status
        FROM flight_manifests
        ORDER BY departure_time ASC
    ")->fetchAll();

    $flightLoadedTotal = 0.0;
    $flightMaxCapTotal = 0.0;
    $flightNumbers = [];
    $flightsActiveCount = 0;
    $domesticFlightsCount = 0;
    $intlFlightsCount = 0;
    foreach ($flightRows as $fl) {
        $flW = (float)$fl['current_total_weight_kg'];
        $flightLoadedTotal += $flW;
        $flightMaxCapTotal += (float)$fl['max_cargo_weight_kg'];
        $flightNumbers[] = $fl['flight_number'];
        if ($flW > 0 || ($fl['status'] ?? 'OPEN') !== 'OPEN') {
            $flightsActiveCount++;
        }
        if (isInternationalCargoRoute((string)($fl['destination'] ?? ''), (string)($fl['flight_number'] ?? ''), '')) {
            $intlFlightsCount++;
        } else {
            $domesticFlightsCount++;
        }
    }
    $flightLoadFactorPct = $flightMaxCapTotal > 0 ? round(($flightLoadedTotal / $flightMaxCapTotal) * 100, 1) : 0.0;

    // 6. Total Truk Tiba & Utilisasi per Dock langsung dari truck_arrivals
    $truckRows = $db->query("SELECT dock_slot, COUNT(*) as cnt FROM truck_arrivals GROUP BY dock_slot ORDER BY dock_slot ASC")->fetchAll();
    $dockBreakdown = [];
    $totalTrucks = 0;
    foreach ($truckRows as $tr) {
        $cnt = (int)$tr['cnt'];
        $dockBreakdown[$tr['dock_slot']] = $cnt;
        $totalTrucks += $cnt;
    }
    $activeDockCount = max(1, count($dockBreakdown));

    // 7. Total Log Transaksi Pertukaran Data
    $totalLogs = (int)$db->query("SELECT COUNT(*) as total FROM scan_logs")->fetch()['total'];

    // 8. Komoditas
    $stmt = $db->query("SELECT commodity_type, COUNT(*) as count FROM cargo_shipments GROUP BY commodity_type");
    $commodities = [];
    while ($row = $stmt->fetch()) {
        $commodities[$row['commodity_type']] = (int)$row['count'];
    }

    // 9. Telemetri AI Agents (AVSEC LangGraph & Loadmaster LangGraph)
    $avsecAi = ['total' => 0, 'cleared' => 0, 'suspect' => 0, 'avg_risk_score' => null, 'avg_confidence' => null];
    try {
        $aiStmt = $db->query("
            SELECT decision, COUNT(*) AS cnt, AVG(risk_score) AS avg_risk, AVG(confidence) AS avg_conf
            FROM avsec_agent_decisions
            GROUP BY decision
        ");
        $riskSum = 0.0;
        $confSum = 0.0;
        while ($ar = $aiStmt->fetch()) {
            $c = (int)$ar['cnt'];
            $avsecAi['total'] += $c;
            $riskSum += ((float)$ar['avg_risk']) * $c;
            $confSum += ((float)$ar['avg_conf']) * $c;
            if ($ar['decision'] === 'CLEARED') {
                $avsecAi['cleared'] += $c;
            } elseif ($ar['decision'] === 'SUSPECT') {
                $avsecAi['suspect'] += $c;
            }
        }
        if ($avsecAi['total'] > 0) {
            $avsecAi['avg_risk_score'] = round($riskSum / $avsecAi['total'], 2);
            $avsecAi['avg_confidence'] = round(($confSum / $avsecAi['total']) * 100, 1);
        }
    } catch (Exception $ignored) {
    }

    $loadmasterAi = ['total' => 0, 'cca_required' => 0, 'uld_overload' => 0, 'avg_confidence' => null];
    try {
        $lmRow = $db->query("
            SELECT COUNT(*) AS cnt,
                   COALESCE(SUM(cca_required), 0) AS cca_cnt,
                   COALESCE(SUM(uld_overload), 0) AS ov_cnt,
                   AVG(confidence) AS avg_conf
            FROM loadmaster_agent_decisions
        ")->fetch();
        $lmTotal = (int)($lmRow['cnt'] ?? 0);
        $loadmasterAi['total'] = $lmTotal;
        $loadmasterAi['cca_required'] = (int)($lmRow['cca_cnt'] ?? 0);
        $loadmasterAi['uld_overload'] = (int)($lmRow['ov_cnt'] ?? 0);
        $loadmasterAi['avg_confidence'] = $lmTotal > 0 ? round(((float)$lmRow['avg_conf']) * 100, 1) : null;
    } catch (Exception $ignored) {
    }

    // 10. Per-Stage Real Log Telemetry dari scan_logs
    $stageLogCounts = array_fill(1, 7, 0);
    $stageStepSecSums = array_fill(1, 7, 0.0);
    $stageStepSecCounts = array_fill(1, 7, 0);

    $allLogRows = $db->query("
        SELECT cargo_id, stage, UNIX_TIMESTAMP(timestamp) AS ts
        FROM scan_logs
        ORDER BY cargo_id ASC, stage ASC, timestamp ASC
    ")->fetchAll();

    $prevCargoId = null;
    $prevTs = null;
    foreach ($allLogRows as $lr) {
        $stg = (int)$lr['stage'];
        $ts = (int)$lr['ts'];
        if ($stg >= 1 && $stg <= 7) {
            $stageLogCounts[$stg]++;
        }
        if ($prevCargoId === $lr['cargo_id'] && $prevTs !== null && $stg >= 2 && $stg <= 7) {
            $delta = $ts - $prevTs;
            // Sesi langkah aktif antar tahap (0 < delta <= 600 dtk); abaikan batch 0 dtk atau jeda lintas hari
            if ($delta > 0 && $delta <= 600) {
                $stageStepSecSums[$stg] += $delta;
                $stageStepSecCounts[$stg]++;
            }
        }
        $prevCargoId = $lr['cargo_id'];
        $prevTs = $ts;
    }

    // 11. Quantitative KPI Metrics: OTIF, Cycle Time, Weight MAE/MAPE
    $slaTurnaroundMinutes = 45.0; // Acuan SLA Blueprint Bab 7
    $asIsTurnaroundMinutes = 120.0; // Acuan Manual 120 menit di Materi Integrasi Data Bab 11
    $toBeModelMinutes = 22.0; // Acuan Otomatis 22 menit di Materi Integrasi Data Bab 11

    $shipStmt = $db->query("
        SELECT
            c.id, c.awb_number, c.status, c.current_stage, c.quantity,
            c.declared_weight_kg, c.actual_weight_kg, c.created_at,
            w.tolerance_status, w.weight_discrepancy_kg,
            f.departure_time AS flight_departure_time,
            sl.min_ts, sl.max_ts, sl.log_count
        FROM cargo_shipments c
        LEFT JOIN weight_records w ON w.cargo_id = c.id
        LEFT JOIN uld_containers u ON c.uld_id = u.id
        LEFT JOIN flight_manifests f ON u.flight_id = f.id
        LEFT JOIN (
            SELECT cargo_id, MIN(timestamp) AS min_ts, MAX(timestamp) AS max_ts, COUNT(*) AS log_count
            FROM scan_logs
            GROUP BY cargo_id
        ) sl ON sl.cargo_id = c.id
        ORDER BY c.created_at ASC, c.id ASC
    ");
    $shipments = $shipStmt->fetchAll();

    $loadedCount = 0;
    $returnedCount = 0;
    $suspectCount = 0;
    $inProgressCount = 0;
    $onTimeCount = 0;
    $inFullCount = 0;
    $otifCompliantCount = 0;

    $allLoadedDurationsSec = [];
    $interactiveDurationsSec = [];
    $instantAutoRunCount = 0;

    $totalCargoWeightKg = 0.0;
    $totalDeclaredWeightKg = 0.0;

    foreach ($shipments as $s) {
        $decl = (float)$s['declared_weight_kg'];
        $actOrDecl = $s['actual_weight_kg'] !== null ? (float)$s['actual_weight_kg'] : $decl;
        $totalDeclaredWeightKg += $decl;
        $totalCargoWeightKg += $actOrDecl;

        $status = strtoupper((string)$s['status']);
        if ($status === 'LOADED') {
            $loadedCount++;
            $durSec = null;
            if (!empty($s['min_ts']) && !empty($s['max_ts'])) {
                $tMin = strtotime($s['min_ts']);
                $tMax = strtotime($s['max_ts']);
                if ($tMin !== false && $tMax !== false && $tMax >= $tMin) {
                    $durSec = $tMax - $tMin;
                    $allLoadedDurationsSec[] = $durSec;
                    if ($durSec > 0 && $durSec <= 3600) {
                        $interactiveDurationsSec[] = $durSec;
                    } elseif ($durSec === 0) {
                        $instantAutoRunCount++;
                    }
                }
            }

            $durMin = ($durSec !== null) ? ($durSec / 60.0) : 0.0;
            $beforeDeparture = true;
            if (!empty($s['flight_departure_time']) && !empty($s['created_at']) && !empty($s['max_ts'])) {
                $tDep = strtotime($s['flight_departure_time']);
                $tCre = strtotime($s['created_at']);
                $tEnd = strtotime($s['max_ts']);
                if ($tDep !== false && $tCre !== false && $tEnd !== false && $tDep >= $tCre) {
                    $beforeDeparture = ($tEnd <= $tDep);
                }
            }

            $isOnTime = ($durMin <= $slaTurnaroundMinutes) && $beforeDeparture;
            $tol = $s['tolerance_status'] ?? null;
            $isInFull = ((int)$s['quantity'] > 0) && ($tol === null || $tol === 'WITHIN_TOLERANCE');

            if ($isOnTime) {
                $onTimeCount++;
            }
            if ($isInFull) {
                $inFullCount++;
            }
            if ($isOnTime && $isInFull) {
                $otifCompliantCount++;
            }
        } elseif ($status === 'RETURNED_TO_TRUCK') {
            $returnedCount++;
        } elseif ($status === 'SUSPECT') {
            $suspectCount++;
        } else {
            $inProgressCount++;
        }
    }

    $otifEvaluatedCount = $loadedCount + $returnedCount;
    $hasOtifData = $otifEvaluatedCount > 0;
    $otifRatePct = $hasOtifData ? round(($otifCompliantCount / $otifEvaluatedCount) * 100, 1) : null;
    $onTimePct = $hasOtifData ? round(($onTimeCount / $otifEvaluatedCount) * 100, 1) : null;
    $inFullPct = $hasOtifData ? round(($inFullCount / $otifEvaluatedCount) * 100, 1) : null;
    $endToEndCompletionPct = $totalShipments > 0 ? round(($loadedCount / $totalShipments) * 100, 1) : 0.0;

    // Cycle time statistics
    $completedWithLogs = count($allLoadedDurationsSec);
    $avgDigitalSec = $completedWithLogs > 0 ? round(array_sum($allLoadedDurationsSec) / $completedWithLogs, 1) : null;
    $minDigitalSec = $completedWithLogs > 0 ? min($allLoadedDurationsSec) : null;
    $maxDigitalSec = $completedWithLogs > 0 ? max($allLoadedDurationsSec) : null;

    $interactiveCount = count($interactiveDurationsSec);
    $avgInteractiveSec = $interactiveCount > 0 ? round(array_sum($interactiveDurationsSec) / $interactiveCount, 1) : null;
    $cycleReductionPct = round((($asIsTurnaroundMinutes - $toBeModelMinutes) / $asIsTurnaroundMinutes) * 100, 1);

    $stageDefs = [
        1 => ['stage' => '1. Gate & TAS Check-In', 'as_is_min' => 25.0, 'to_be_min' => 2.0, 'system' => 'Intermodal TMS/TAS'],
        2 => ['stage' => '2. AIDC Scan & Label SSCC', 'as_is_min' => 15.0, 'to_be_min' => 0.5, 'system' => 'High-Speed Scanner'],
        3 => ['stage' => '3. Registrasi & e-AWB Match', 'as_is_min' => 15.0, 'to_be_min' => 0.5, 'system' => 'CMS Core'],
        4 => ['stage' => '4. X-Ray Screening & e-CSD', 'as_is_min' => 20.0, 'to_be_min' => 4.0, 'system' => 'AVSEC System + AI Agent'],
        5 => ['stage' => '5. Smart Scale & Verifikasi Berat', 'as_is_min' => 15.0, 'to_be_min' => 2.0, 'system' => 'Smart Scale 15T + Loadmaster'],
        6 => ['stage' => '6. Build-Up ULD & CoG Plan', 'as_is_min' => 18.0, 'to_be_min' => 8.0, 'system' => 'Weight & Balance'],
        7 => ['stage' => '7. Loadsheet & Ramp Loading', 'as_is_min' => 12.0, 'to_be_min' => 5.0, 'system' => 'CMS & Flight Ops']
    ];

    $cycleBreakdown = [];
    foreach ($stageDefs as $stgNum => $def) {
        $cntSteps = $stageStepSecCounts[$stgNum];
        $avgStepSec = $cntSteps > 0 ? round($stageStepSecSums[$stgNum] / $cntSteps, 1) : null;
        $cycleBreakdown[] = [
            'stage_num' => $stgNum,
            'stage' => $def['stage'],
            'system' => $def['system'],
            'as_is_min' => $def['as_is_min'],
            'to_be_min' => $def['to_be_min'],
            'live_logs_count' => $stageLogCounts[$stgNum],
            'live_avg_sec' => $avgStepSec
        ];
    }

    // Weight Records Accuracy (MAE, MAPE, RMSE) langsung dari weight_records
    $wRows = $db->query("
        SELECT declared_weight_kg, actual_weight_kg, weight_discrepancy_kg, tolerance_status
        FROM weight_records
    ")->fetchAll();

    $wCount = count($wRows);
    $sumAbsErr = 0.0;
    $sumAbsPctErr = 0.0;
    $sumSqErr = 0.0;
    $withinTolCount = 0;
    $discrepancyCount = 0;

    foreach ($wRows as $w) {
        $actual = (float)$w['actual_weight_kg'];
        $declared = (float)$w['declared_weight_kg'];
        $absErr = abs($actual - $declared);
        $sumAbsErr += $absErr;
        $sumSqErr += ($absErr * $absErr);
        if ($actual > 0) {
            $sumAbsPctErr += ($absErr / $actual) * 100.0;
        }
        if (($w['tolerance_status'] ?? '') === 'WITHIN_TOLERANCE') {
            $withinTolCount++;
        } else {
            $discrepancyCount++;
        }
    }

    $weightMaeKg = $wCount > 0 ? round($sumAbsErr / $wCount, 2) : null;
    $weightMapePct = $wCount > 0 ? round($sumAbsPctErr / $wCount, 2) : null;
    $weightRmseKg = $wCount > 0 ? round(sqrt($sumSqErr / $wCount), 2) : null;

    // 12. 100% REAL MYSQL FORECASTING (NO HARDCODED SYNTHETIC SERIES)
    $dailyDbRows = $db->query("
        SELECT DATE(created_at) AS dt,
               COUNT(*) AS shipments_cnt,
               ROUND(SUM(COALESCE(actual_weight_kg, declared_weight_kg)), 1) AS total_kg
        FROM cargo_shipments
        GROUP BY DATE(created_at)
        ORDER BY dt ASC
    ")->fetchAll();

    $dailyLabels = [];
    $dailyActualKg = [];
    $dailyShipmentCounts = [];
    foreach ($dailyDbRows as $dr) {
        $dailyLabels[] = $dr['dt'];
        $dailyActualKg[] = (float)$dr['total_kg'];
        $dailyShipmentCounts[] = (int)$dr['shipments_cnt'];
    }

    // Series per-kargo kronologis dari cargo_shipments (selalu nyata dari DB, berguna bila tanggal aktif masih sedikit)
    $shipmentLabels = [];
    $shipmentWeights = [];
    $shipmentCountsSeries = [];
    foreach ($shipments as $s) {
        $shipmentLabels[] = $s['awb_number'];
        $wVal = $s['actual_weight_kg'] !== null ? (float)$s['actual_weight_kg'] : (float)$s['declared_weight_kg'];
        $shipmentWeights[] = round($wVal, 1);
        $shipmentCountsSeries[] = 1;
    }

    $activeDailyCount = count($dailyActualKg);
    if ($fcModeReq === 'shipment' || ($fcModeReq === 'auto' && $activeDailyCount < 4 && count($shipmentWeights) > $activeDailyCount)) {
        $activeSeriesMode = 'shipment';
        $activeLabels = $shipmentLabels;
        $activeValues = $shipmentWeights;
        $activeShipCounts = $shipmentCountsSeries;
        $sourceDescription = "100% Data Nyata per e-AWB di MySQL cargo_shipments (" . count($shipmentWeights) . " Kargo)";
    } else {
        $activeSeriesMode = 'daily';
        $activeLabels = $dailyLabels;
        $activeValues = $dailyActualKg;
        $activeShipCounts = $dailyShipmentCounts;
        $sourceDescription = "100% Data Nyata Harian MySQL cargo_shipments ({$activeDailyCount} Tanggal Aktif · {$totalShipments} Kargo)";
    }

    $fcCalc = computeForecastSeries($activeValues, $alpha);
    $dailyCalc = computeForecastSeries($dailyActualKg, $alpha);
    $shipmentCalc = computeForecastSeries($shipmentWeights, $alpha);

    $estimatedAkeActiveSes = $akeNetCapacityKg > 0 ? (int)ceil($fcCalc['ses']['next_day_kg'] / $akeNetCapacityKg) : 0;
    $estimatedAkeActiveMa3 = $akeNetCapacityKg > 0 ? (int)ceil($fcCalc['ma3']['next_day_kg'] / $akeNetCapacityKg) : 0;

    // 13. Project & Financial Baselines yang Diturunkan Langsung dari DB
    $avgWeightPerShipmentKg = $totalShipments > 0 ? round($totalCargoWeightKg / $totalShipments, 1) : 350.0;
    $activeDaysForAvg = max(1, $activeDailyCount);
    $avgDailyKg = round($totalCargoWeightKg / $activeDaysForAvg, 1);
    $avgDailyAwb = round($totalShipments / $activeDaysForAvg, 1);
    $fleetTargetFactor = 0.65; // 65% load factor armada harian GA-707 + SQ-801
    $fleetTargetTonsDay = $flightMaxCapTotal > 0 ? round(($flightMaxCapTotal * $fleetTargetFactor) / 1000.0, 1) : 41.0;
    $fleetTargetAwbDay = $avgWeightPerShipmentKg > 0 ? (int)round(($fleetTargetTonsDay * 1000.0) / $avgWeightPerShipmentKg) : 115;
    $suspectRatePct = $avsecTotalChecked > 0 ? round(($avsecStats['SUSPECT'] / $avsecTotalChecked) * 100, 1) : 0.0;

    $financialBaseline = [
        'live_db' => [
            'tonsDay' => max(0.5, round($avgDailyKg / 1000.0, 2)),
            'awbDay' => max(1.0, $avgDailyAwb),
            'tariffKg' => 1850,
            'leakagePct' => ($weightMapePct !== null && $weightMapePct > 0) ? $weightMapePct : 1.17,
            'delayCases' => max(2, (int)round($activeDockCount * 1.5)),
            'delayCost' => 4.5,
            'misrouteCases' => max(2, min(12, $avsecStats['SUSPECT'] > 0 ? $avsecStats['SUSPECT'] : 3)),
            'laborFte' => $activeDockCount,
            'capexAidc' => 320,
            'capexXray' => 680,
            'capexAsrs' => 380,
            'capexSoft' => 270,
            'opexHw' => 90,
            'opexSw' => 70
        ],
        'fleet_target' => [
            'tonsDay' => $fleetTargetTonsDay,
            'awbDay' => $fleetTargetAwbDay,
            'tariffKg' => 1500,
            'leakagePct' => ($weightMapePct !== null && $weightMapePct > 0) ? $weightMapePct : 1.17,
            'delayCases' => 14,
            'delayCost' => 5.0,
            'misrouteCases' => max(6, $avsecStats['SUSPECT'] + 3),
            'laborFte' => $activeDockCount * 2,
            'capexAidc' => 550,
            'capexXray' => 1050,
            'capexAsrs' => 950,
            'capexSoft' => 550,
            'opexHw' => 200,
            'opexSw' => 160
        ],
        'hub' => [
            'tonsDay' => 120,
            'awbDay' => max(240, (int)round(120000 / max(100, $avgWeightPerShipmentKg))),
            'tariffKg' => 1350,
            'leakagePct' => ($weightMapePct !== null && $weightMapePct > 0) ? $weightMapePct : 1.17,
            'delayCases' => 38,
            'delayCost' => 6.5,
            'misrouteCases' => 26,
            'laborFte' => 18,
            'capexAidc' => 1800,
            'capexXray' => 3800,
            'capexAsrs' => 4200,
            'capexSoft' => 1700,
            'opexHw' => 650,
            'opexSw' => 500
        ]
    ];

    jsonResponse([
        'success' => true,
        'data' => [
            'total_shipments' => $totalShipments,
            'stages_breakdown' => $stagesCount,
            'avsec_stats' => $avsecStats,
            'uld_stats' => $uldStats,
            'weight_stats' => [
                'loaded_kg' => round($flightLoadedTotal, 2),
                'max_capacity_kg' => round($flightMaxCapTotal, 2),
                'utilization_pct' => $flightLoadFactorPct
            ],
            'total_trucks' => $totalTrucks,
            'total_logs' => $totalLogs,
            'commodities' => $commodities,
            'project_summary' => [
                'flights_count' => count($flightRows),
                'flights_active_count' => $flightsActiveCount,
                'domestic_flights_count' => $domesticFlightsCount,
                'intl_flights_count' => $intlFlightsCount,
                'flight_codes' => $flightNumbers,
                'flights' => $flightRows,
                'flight_loaded_kg' => round($flightLoadedTotal, 1),
                'flight_max_kg' => round($flightMaxCapTotal, 1),
                'flight_load_factor_pct' => $flightLoadFactorPct,
                'ulds_count' => $uldCount,
                'ulds_active_count' => $uldActiveCount,
                'uld_types' => $uldTypeCounts,
                'uld_current_kg' => round($uldCurrentWeightTotal, 1),
                'uld_gross_max_kg' => round($uldGrossCapTotal, 1),
                'uld_net_max_kg' => round($uldNetCapTotal, 1),
                'ake_net_capacity_kg' => $akeNetCapacityKg,
                'docks_count' => $activeDockCount,
                'dock_breakdown' => $dockBreakdown,
                'total_cargo_weight_kg' => round($totalCargoWeightKg, 1),
                'total_declared_weight_kg' => round($totalDeclaredWeightKg, 1),
                'avg_weight_per_shipment_kg' => $avgWeightPerShipmentKg,
                'active_operational_days' => $activeDailyCount,
                'avg_daily_kg' => $avgDailyKg,
                'avg_daily_awb' => $avgDailyAwb,
                'avsec_clearance_rate_pct' => $avsecClearanceRatePct,
                'avsec_suspect_rate_pct' => $suspectRatePct,
                'avsec_ai' => $avsecAi,
                'loadmaster_ai' => $loadmasterAi
            ],
            'kpi_metrics' => [
                'otif' => [
                    'has_data' => $hasOtifData,
                    'otif_rate_pct' => $otifRatePct,
                    'on_time_pct' => $onTimePct,
                    'in_full_pct' => $inFullPct,
                    'end_to_end_completion_pct' => $endToEndCompletionPct,
                    'avsec_clearance_rate_pct' => $avsecClearanceRatePct,
                    'target_otif_pct' => 95.0,
                    'as_is_baseline_pct' => 78.5,
                    'loaded_count' => $loadedCount,
                    'on_time_count' => $onTimeCount,
                    'in_full_count' => $inFullCount,
                    'otif_compliant_count' => $otifCompliantCount,
                    'returned_count' => $returnedCount,
                    'suspect_quarantined_count' => $suspectCount,
                    'in_progress_count' => $inProgressCount,
                    'evaluated_count' => $otifEvaluatedCount
                ],
                'cycle_time' => [
                    'sla_target_min' => $slaTurnaroundMinutes,
                    'as_is_manual_min' => $asIsTurnaroundMinutes,
                    'to_be_target_min' => $toBeModelMinutes,
                    'reduction_pct' => $cycleReductionPct,
                    'completed_shipments' => $completedWithLogs,
                    'interactive_shipments' => $interactiveCount,
                    'instant_autorun_shipments' => $instantAutoRunCount,
                    'avg_digital_sec' => $avgDigitalSec,
                    'avg_interactive_sec' => $avgInteractiveSec,
                    'min_digital_sec' => $minDigitalSec,
                    'max_digital_sec' => $maxDigitalSec,
                    'stage_breakdown' => $cycleBreakdown
                ],
                'weight_accuracy' => [
                    'has_data' => ($wCount > 0),
                    'sample_size' => $wCount,
                    'mae_kg' => $weightMaeKg,
                    'mape_pct' => $weightMapePct,
                    'rmse_kg' => $weightRmseKg,
                    'within_tolerance_count' => $withinTolCount,
                    'discrepancy_count' => $discrepancyCount,
                    'iata_tolerance_limit_pct' => 5.0
                ]
            ],
            'forecasting' => [
                'alpha' => $alpha,
                'active_mode' => $activeSeriesMode,
                'source_description' => $sourceDescription,
                'ake_net_capacity_kg' => $akeNetCapacityKg,
                'eval_window_days' => $fcCalc['eval_window'],
                'dates' => $activeLabels,
                'actual_kg' => $activeValues,
                'shipments_per_period' => $activeShipCounts,
                'ses' => [
                    'forecast_kg' => $fcCalc['ses']['forecast_kg'],
                    'next_day_kg' => $fcCalc['ses']['next_day_kg'],
                    'mae_kg' => $fcCalc['ses']['mae_kg'],
                    'mape_pct' => $fcCalc['ses']['mape_pct'],
                    'accuracy_pct' => $fcCalc['ses']['accuracy_pct'],
                    'estimated_ake_units' => $estimatedAkeActiveSes
                ],
                'ma3' => [
                    'forecast_kg' => $fcCalc['ma3']['forecast_kg'],
                    'next_day_kg' => $fcCalc['ma3']['next_day_kg'],
                    'mae_kg' => $fcCalc['ma3']['mae_kg'],
                    'mape_pct' => $fcCalc['ma3']['mape_pct'],
                    'accuracy_pct' => $fcCalc['ma3']['accuracy_pct'],
                    'estimated_ake_units' => $estimatedAkeActiveMa3
                ],
                'series_by_mode' => [
                    'daily' => [
                        'labels' => $dailyLabels,
                        'actual_kg' => $dailyActualKg,
                        'shipments' => $dailyShipmentCounts,
                        'eval_window' => $dailyCalc['eval_window']
                    ],
                    'shipment' => [
                        'labels' => $shipmentLabels,
                        'actual_kg' => $shipmentWeights,
                        'shipments' => $shipmentCountsSeries,
                        'eval_window' => $shipmentCalc['eval_window']
                    ]
                ]
            ],
            'financial_baseline' => $financialBaseline
        ]
    ]);
} catch (Exception $e) {
    jsonResponse(['success' => false, 'message' => getSafeErrorMessage($e)], 500);
}
