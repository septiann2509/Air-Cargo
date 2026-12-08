<?php
// api/tables.php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/cargo_payload.php';
require_once __DIR__ . '/../config/avsec_agent.php';
require_once __DIR__ . '/../config/loadmaster_agent.php';

$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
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

function ensureTablesBeforeTx(PDO $db, string $table): void {
    ensureCargoPayloadColumn($db);
    ensureAircraftHoldSchema($db);
    ensureAvsecDecisionTable($db);
    ensureLoadmasterDecisionTable($db);
}

function recalculateUldAndFlightState(PDO $db, ?string $uldId, ?string $flightId): void {
    $resolvedFlightId = $flightId;
    if (!empty($uldId)) {
        $uStmt = $db->prepare("SELECT id, tare_weight_kg, max_weight_kg, flight_id FROM uld_containers WHERE id = ? LIMIT 1");
        $uStmt->execute([$uldId]);
        $uRow = $uStmt->fetch();
        if ($uRow) {
            if (empty($resolvedFlightId) && !empty($uRow['flight_id'])) {
                $resolvedFlightId = (string)$uRow['flight_id'];
            }
            $sumStmt = $db->prepare("
                SELECT
                    COALESCE(SUM(COALESCE(actual_weight_kg, declared_weight_kg)), 0) AS cargo_wt,
                    SUM(CASE WHEN status = 'LOADED' THEN 1 ELSE 0 END) AS loaded_cnt,
                    COUNT(*) AS total_cnt
                FROM cargo_shipments
                WHERE uld_id = ? AND status IN ('ALLOCATED', 'LOADED')
            ");
            $sumStmt->execute([$uldId]);
            $sumData = $sumStmt->fetch() ?: ['cargo_wt' => 0, 'loaded_cnt' => 0, 'total_cnt' => 0];
            $tare = (float)($uRow['tare_weight_kg'] ?? 75.0);
            $maxW = max(1.0, (float)($uRow['max_weight_kg'] ?? 1588.0));
            $newWeight = round($tare + (float)$sumData['cargo_wt'], 2);
            $totalCnt = (int)$sumData['total_cnt'];
            $loadedCnt = (int)$sumData['loaded_cnt'];

            if ($totalCnt === 0) {
                $newStatus = 'EMPTY';
            } elseif ($loadedCnt > 0 && $loadedCnt === $totalCnt) {
                $newStatus = 'LOADED';
            } elseif ($newWeight >= ($maxW * 0.85)) {
                $newStatus = 'FULL';
            } else {
                $newStatus = 'LOADING';
            }

            $db->prepare("UPDATE uld_containers SET current_weight_kg = ?, status = ? WHERE id = ?")
               ->execute([$newWeight, $newStatus, $uldId]);
        }
    }

    if (!empty($resolvedFlightId)) {
        $fStmt = $db->prepare("SELECT id, status FROM flight_manifests WHERE id = ? LIMIT 1");
        $fStmt->execute([$resolvedFlightId]);
        $fRow = $fStmt->fetch();
        if ($fRow) {
            $holdStmt = $db->prepare("SELECT COUNT(*) AS cnt, COALESCE(SUM(weight_kg), 0) AS hold_wt FROM aircraft_hold_slots WHERE flight_id = ?");
            $holdStmt->execute([$resolvedFlightId]);
            $holdData = $holdStmt->fetch() ?: ['cnt' => 0, 'hold_wt' => 0];
            $holdCnt = (int)$holdData['cnt'];
            $holdWt = (float)$holdData['hold_wt'];

            $cargoLoadedStmt = $db->prepare("
                SELECT COALESCE(SUM(COALESCE(c.actual_weight_kg, c.declared_weight_kg)), 0) AS loaded_wt
                FROM cargo_shipments c
                JOIN uld_containers u ON c.uld_id = u.id
                WHERE u.flight_id = ? AND c.status = 'LOADED'
            ");
            $cargoLoadedStmt->execute([$resolvedFlightId]);
            $cargoLoadedWt = (float)$cargoLoadedStmt->fetchColumn();

            $finalFlightWt = round($holdCnt > 0 ? max($holdWt, $cargoLoadedWt) : $cargoLoadedWt, 2);
            $curFlightStatus = strtoupper((string)($fRow['status'] ?? 'OPEN'));
            $newFlightStatus = $curFlightStatus;
            if ($curFlightStatus !== 'DEPARTED') {
                if ($holdCnt >= 6) {
                    $newFlightStatus = 'CLOSED';
                } elseif ($finalFlightWt > 0 || $holdCnt > 0) {
                    $newFlightStatus = 'LOADING';
                } else {
                    $newFlightStatus = 'OPEN';
                }
            }
            $db->prepare("UPDATE flight_manifests SET current_total_weight_kg = ?, status = ? WHERE id = ?")
               ->execute([$finalFlightWt, $newFlightStatus, $resolvedFlightId]);
        }
    }
}

function deleteCargoCascade(PDO $db, string $cargoId, bool $deleteTruckIfUnused = false): array {
    $cStmt = $db->prepare("
        SELECT c.id, c.truck_arrival_id, c.uld_id, u.flight_id AS uld_flight_id
        FROM cargo_shipments c
        LEFT JOIN uld_containers u ON c.uld_id = u.id
        WHERE c.id = ?
        LIMIT 1
    ");
    $cStmt->execute([$cargoId]);
    $cargoRow = $cStmt->fetch();
    if (!$cargoRow) {
        return ['deleted' => false, 'cargo_id' => $cargoId];
    }

    $holdFlightIdsStmt = $db->prepare("SELECT DISTINCT flight_id FROM aircraft_hold_slots WHERE cargo_id = ?");
    $holdFlightIdsStmt->execute([$cargoId]);
    $holdFlightIds = array_values(array_filter(array_column($holdFlightIdsStmt->fetchAll(), 'flight_id')));

    $db->prepare("DELETE FROM aircraft_hold_slots WHERE cargo_id = ?")->execute([$cargoId]);
    $db->prepare("DELETE FROM avsec_agent_decisions WHERE cargo_id = ?")->execute([$cargoId]);
    $db->prepare("DELETE FROM loadmaster_agent_decisions WHERE cargo_id = ?")->execute([$cargoId]);
    $db->prepare("DELETE FROM scan_logs WHERE cargo_id = ?")->execute([$cargoId]);
    $db->prepare("DELETE FROM weight_records WHERE cargo_id = ?")->execute([$cargoId]);
    $db->prepare("DELETE FROM security_checks WHERE cargo_id = ?")->execute([$cargoId]);
    $db->prepare("DELETE FROM cargo_shipments WHERE id = ?")->execute([$cargoId]);

    $affectedFlights = $holdFlightIds;
    if (!empty($cargoRow['uld_flight_id'])) {
        $affectedFlights[] = (string)$cargoRow['uld_flight_id'];
    }
    $affectedFlights = array_values(array_unique(array_filter($affectedFlights)));
    recalculateUldAndFlightState($db, $cargoRow['uld_id'] ?: null, $affectedFlights[0] ?? null);
    for ($fi = 1; $fi < count($affectedFlights); $fi++) {
        recalculateUldAndFlightState($db, null, $affectedFlights[$fi]);
    }

    $truckId = $cargoRow['truck_arrival_id'] ?? null;
    if (!empty($truckId)) {
        $cntStmt = $db->prepare("SELECT COUNT(*) FROM cargo_shipments WHERE truck_arrival_id = ?");
        $cntStmt->execute([$truckId]);
        $remCargos = (int)$cntStmt->fetchColumn();
        if ($remCargos === 0) {
            if ($deleteTruckIfUnused) {
                $db->prepare("DELETE FROM truck_arrivals WHERE id = ?")->execute([$truckId]);
            } else {
                $db->prepare("UPDATE truck_arrivals SET status = 'COMPLETED' WHERE id = ? AND status IN ('SCHEDULED', 'ARRIVED', 'UNLOADING')")
                   ->execute([$truckId]);
            }
        }
    }

    return ['deleted' => true, 'cargo_id' => $cargoId];
}

if ($method === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true) ?: [];
    $action = (string)($input['action'] ?? '');
    $table = (string)($input['table'] ?? '');

    if ($action !== 'delete') {
        jsonResponse(['success' => false, 'message' => 'Aksi tidak didukung'], 400);
    }
    if (!in_array($table, $allowedTables, true)) {
        jsonResponse(['success' => false, 'message' => 'Tabel tidak valid'], 400);
    }

    $rawIds = $input['ids'] ?? (isset($input['id']) ? [$input['id']] : []);
    if (!is_array($rawIds)) {
        $rawIds = [$rawIds];
    }
    $ids = array_values(array_unique(array_filter(array_map(fn($v) => trim((string)$v), $rawIds), fn($v) => $v !== '')));
    if (empty($ids)) {
        jsonResponse(['success' => false, 'message' => 'Pilih minimal satu baris data yang akan dihapus'], 400);
    }
    if (count($ids) > 100) {
        jsonResponse(['success' => false, 'message' => 'Maksimal 100 baris dapat dihapus dalam satu operasi'], 400);
    }

    try {
        $db = getDb();
        ensureTablesBeforeTx($db, $table);
        $currentUser = getCurrentUser();
        $deleteTruckOpt = !empty($input['delete_truck']);
        $truckMode = (string)($input['truck_mode'] ?? 'auto'); // 'auto' | 'cascade' | 'unlink'

        $db->beginTransaction();

        $deletedCount = 0;
        $affectedCargoIds = [];
        $syncCargoIds = [];
        $skippedMessages = [];

        if ($table === 'cargo_shipments') {
            foreach ($ids as $id) {
                $resDel = deleteCargoCascade($db, $id, $deleteTruckOpt);
                if (!empty($resDel['deleted'])) {
                    $deletedCount++;
                    $affectedCargoIds[] = $id;
                }
            }
        } elseif ($table === 'truck_arrivals') {
            foreach ($ids as $id) {
                $tExist = $db->prepare("SELECT id, truck_plate FROM truck_arrivals WHERE id = ? LIMIT 1");
                $tExist->execute([$id]);
                $tRow = $tExist->fetch();
                if (!$tRow) continue;

                $linkedStmt = $db->prepare("SELECT id FROM cargo_shipments WHERE truck_arrival_id = ?");
                $linkedStmt->execute([$id]);
                $linkedCargoIds = array_column($linkedStmt->fetchAll(), 'id');

                if (!empty($linkedCargoIds)) {
                    if ($truckMode === 'cascade') {
                        foreach ($linkedCargoIds as $cid) {
                            deleteCargoCascade($db, (string)$cid, false);
                            $affectedCargoIds[] = (string)$cid;
                        }
                        $db->prepare("DELETE FROM truck_arrivals WHERE id = ?")->execute([$id]);
                        $deletedCount++;
                    } elseif ($truckMode === 'unlink') {
                        $db->prepare("UPDATE cargo_shipments SET truck_arrival_id = NULL WHERE truck_arrival_id = ?")->execute([$id]);
                        $db->prepare("DELETE FROM truck_arrivals WHERE id = ?")->execute([$id]);
                        $deletedCount++;
                        foreach ($linkedCargoIds as $cid) {
                            $syncCargoIds[] = (string)$cid;
                            $affectedCargoIds[] = (string)$cid;
                        }
                    } else {
                        $db->rollBack();
                        jsonResponse([
                            'success' => false,
                            'needs_confirmation' => true,
                            'linked_cargo_count' => count($linkedCargoIds),
                            'message' => "Truk {$tRow['truck_plate']} masih terhubung dengan " . count($linkedCargoIds) . " data kargo. Pilih apakah kargo terkait ikut dihapus atau dilepas relasinya."
                        ], 409);
                    }
                } else {
                    $db->prepare("DELETE FROM truck_arrivals WHERE id = ?")->execute([$id]);
                    $deletedCount++;
                }
            }
        } elseif ($table === 'aircraft_hold_slots') {
            foreach ($ids as $id) {
                $sStmt = $db->prepare("SELECT id, flight_id, uld_id, cargo_id FROM aircraft_hold_slots WHERE id = ? LIMIT 1");
                $sStmt->execute([$id]);
                $sRow = $sStmt->fetch();
                if (!$sRow) continue;

                $db->prepare("DELETE FROM aircraft_hold_slots WHERE id = ?")->execute([$id]);
                $deletedCount++;

                $cid = $sRow['cargo_id'] ?? null;
                if (!empty($cid)) {
                    $affectedCargoIds[] = (string)$cid;
                    $otherSlot = $db->prepare("SELECT COUNT(*) FROM aircraft_hold_slots WHERE cargo_id = ?");
                    $otherSlot->execute([$cid]);
                    if ((int)$otherSlot->fetchColumn() === 0) {
                        $cSt = $db->prepare("SELECT id, status, uld_id FROM cargo_shipments WHERE id = ? LIMIT 1");
                        $cSt->execute([$cid]);
                        $cRow = $cSt->fetch();
                        if ($cRow && $cRow['status'] === 'LOADED') {
                            $fallbackSt = !empty($cRow['uld_id']) ? 'ALLOCATED' : 'WEIGHED';
                            $fallbackStage = !empty($cRow['uld_id']) ? 7 : 6;
                            $db->prepare("UPDATE cargo_shipments SET current_stage = ?, status = ? WHERE id = ?")
                               ->execute([$fallbackStage, $fallbackSt, $cid]);
                            $syncCargoIds[] = (string)$cid;
                        }
                    }
                }
                recalculateUldAndFlightState($db, $sRow['uld_id'] ?: null, $sRow['flight_id'] ?: null);
            }
        } elseif ($table === 'security_checks') {
            foreach ($ids as $id) {
                $rStmt = $db->prepare("SELECT cargo_id FROM security_checks WHERE id = ? LIMIT 1");
                $rStmt->execute([$id]);
                $cid = $rStmt->fetchColumn();
                if ($cid === false) continue;

                $db->prepare("DELETE FROM security_checks WHERE id = ?")->execute([$id]);
                $deletedCount++;
                if (!empty($cid)) {
                    $affectedCargoIds[] = (string)$cid;
                    $remSec = $db->prepare("SELECT COUNT(*) FROM security_checks WHERE cargo_id = ?");
                    $remSec->execute([$cid]);
                    if ((int)$remSec->fetchColumn() === 0) {
                        $db->prepare("UPDATE cargo_shipments SET status = 'SECURITY_CHECK' WHERE id = ? AND current_stage = 4 AND status IN ('SUSPECT', 'RETURNED_TO_TRUCK', 'CLEARED')")
                           ->execute([$cid]);
                    }
                    $syncCargoIds[] = (string)$cid;
                }
            }
        } elseif ($table === 'weight_records') {
            foreach ($ids as $id) {
                $rStmt = $db->prepare("SELECT cargo_id FROM weight_records WHERE id = ? LIMIT 1");
                $rStmt->execute([$id]);
                $cid = $rStmt->fetchColumn();
                if ($cid === false) continue;

                $db->prepare("DELETE FROM weight_records WHERE id = ?")->execute([$id]);
                $deletedCount++;
                if (!empty($cid)) {
                    $affectedCargoIds[] = (string)$cid;
                    $remW = $db->prepare("SELECT COUNT(*) FROM weight_records WHERE cargo_id = ?");
                    $remW->execute([$cid]);
                    if ((int)$remW->fetchColumn() === 0) {
                        $db->prepare("UPDATE cargo_shipments SET current_stage = 5, status = 'CLEARED', actual_weight_kg = NULL WHERE id = ? AND current_stage = 6 AND status = 'WEIGHED'")
                           ->execute([$cid]);
                    }
                    $syncCargoIds[] = (string)$cid;
                }
            }
        } elseif (in_array($table, ['avsec_agent_decisions', 'loadmaster_agent_decisions', 'scan_logs'], true)) {
            foreach ($ids as $id) {
                $rStmt = $db->prepare("SELECT cargo_id FROM `{$table}` WHERE id = ? LIMIT 1");
                $rStmt->execute([$id]);
                $cid = $rStmt->fetchColumn();
                if ($cid === false) continue;

                $db->prepare("DELETE FROM `{$table}` WHERE id = ?")->execute([$id]);
                $deletedCount++;
                if ($table === 'scan_logs' && !empty($cid)) {
                    $syncCargoIds[] = (string)$cid;
                }
            }
        } elseif ($table === 'uld_containers') {
            $totalUlds = (int)$db->query("SELECT COUNT(*) FROM uld_containers")->fetchColumn();
            foreach ($ids as $id) {
                $uStmt = $db->prepare("SELECT id, uld_code, flight_id FROM uld_containers WHERE id = ? LIMIT 1");
                $uStmt->execute([$id]);
                $uRow = $uStmt->fetch();
                if (!$uRow) continue;

                $activeCargoCnt = $db->prepare("SELECT COUNT(*) FROM cargo_shipments WHERE uld_id = ? AND status IN ('ALLOCATED', 'LOADED')");
                $activeCargoCnt->execute([$id]);
                $holdCnt = $db->prepare("SELECT COUNT(*) FROM aircraft_hold_slots WHERE uld_id = ?");
                $holdCnt->execute([$id]);
                if ((int)$activeCargoCnt->fetchColumn() > 0 || (int)$holdCnt->fetchColumn() > 0) {
                    $skippedMessages[] = "ULD {$uRow['uld_code']} masih terisi kargo/slot pesawat aktif";
                    continue;
                }
                if (($totalUlds - $deletedCount) <= 1) {
                    $skippedMessages[] = "Minimal 1 kontainer ULD harus disisakan agar Tahap 6 tetap berfungsi";
                    continue;
                }

                $db->prepare("UPDATE cargo_shipments SET uld_id = NULL WHERE uld_id = ?")->execute([$id]);
                $db->prepare("DELETE FROM uld_containers WHERE id = ?")->execute([$id]);
                $deletedCount++;
                if (!empty($uRow['flight_id'])) {
                    recalculateUldAndFlightState($db, null, (string)$uRow['flight_id']);
                }
            }
        } elseif ($table === 'flight_manifests') {
            $totalFlights = (int)$db->query("SELECT COUNT(*) FROM flight_manifests WHERE status IN ('OPEN', 'LOADING')")->fetchColumn();
            foreach ($ids as $id) {
                $fStmt = $db->prepare("SELECT id, flight_number, status FROM flight_manifests WHERE id = ? LIMIT 1");
                $fStmt->execute([$id]);
                $fRow = $fStmt->fetch();
                if (!$fRow) continue;

                $holdCnt = $db->prepare("SELECT COUNT(*) FROM aircraft_hold_slots WHERE flight_id = ?");
                $holdCnt->execute([$id]);
                $activeUldCnt = $db->prepare("SELECT COUNT(*) FROM uld_containers WHERE flight_id = ? AND status != 'EMPTY'");
                $activeUldCnt->execute([$id]);
                if ((int)$holdCnt->fetchColumn() > 0 || (int)$activeUldCnt->fetchColumn() > 0) {
                    $skippedMessages[] = "Penerbangan {$fRow['flight_number']} masih memiliki muatan/ULD aktif";
                    continue;
                }
                $isActiveFlt = in_array(strtoupper((string)$fRow['status']), ['OPEN', 'LOADING'], true);
                if ($isActiveFlt && $totalFlights <= 1) {
                    $skippedMessages[] = "Minimal 1 jadwal penerbangan OPEN/LOADING harus tersisa untuk input kargo";
                    continue;
                }

                $db->prepare("UPDATE uld_containers SET flight_id = NULL WHERE flight_id = ?")->execute([$id]);
                $db->prepare("DELETE FROM flight_manifests WHERE id = ?")->execute([$id]);
                $deletedCount++;
                if ($isActiveFlt) $totalFlights--;
            }
        } elseif ($table === 'users') {
            $totalUsers = (int)$db->query("SELECT COUNT(*) FROM users")->fetchColumn();
            foreach ($ids as $id) {
                $uStmt = $db->prepare("SELECT id, username FROM users WHERE id = ? LIMIT 1");
                $uStmt->execute([$id]);
                $uRow = $uStmt->fetch();
                if (!$uRow) continue;

                if ((string)$uRow['id'] === (string)($currentUser['id'] ?? '') || strcasecmp((string)$uRow['username'], (string)($currentUser['username'] ?? '')) === 0) {
                    $skippedMessages[] = "Akun yang sedang aktif digunakan ({$uRow['username']}) tidak dapat dihapus";
                    continue;
                }
                if (($totalUsers - $deletedCount) <= 1) {
                    $skippedMessages[] = "Minimal 1 akun pengguna harus dipertahankan agar sistem tidak terkunci";
                    continue;
                }
                $db->prepare("DELETE FROM users WHERE id = ?")->execute([$id]);
                $deletedCount++;
            }
        }

        // Sinkronkan ulang JSON payload kargo yang relasinya berubah
        foreach (array_values(array_unique($syncCargoIds)) as $scid) {
            syncCargoPayload($db, $scid);
        }

        if ($deletedCount === 0 && !empty($skippedMessages)) {
            $db->rollBack();
            jsonResponse([
                'success' => false,
                'message' => implode(' · ', $skippedMessages)
            ], 409);
        }

        $db->commit();

        $msg = "Berhasil menghapus {$deletedCount} baris dari tabel `{$table}`.";
        if (!empty($skippedMessages)) {
            $msg .= ' Dilewati: ' . implode(' · ', $skippedMessages);
        }

        jsonResponse([
            'success' => true,
            'table' => $table,
            'deleted_count' => $deletedCount,
            'affected_cargo_ids' => array_values(array_unique($affectedCargoIds)),
            'skipped' => $skippedMessages,
            'message' => $msg
        ]);
    } catch (Exception $e) {
        if (isset($db) && $db->inTransaction()) {
            $db->rollBack();
        }
        jsonResponse(['success' => false, 'message' => getSafeErrorMessage($e)], 500);
    }
}

$table = $_GET['table'] ?? 'cargo_shipments';
$search = sanitizePlainText($_GET['search'] ?? '', 100);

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

    $currentUser = getCurrentUser();
    $protectedIds = [];
    if ($table === 'users') {
        foreach ($rows as $ur) {
            if ((string)$ur['id'] === (string)($currentUser['id'] ?? '') || strcasecmp((string)($ur['username'] ?? ''), (string)($currentUser['username'] ?? '')) === 0) {
                $protectedIds[] = (string)$ur['id'];
            }
        }
    }

    jsonResponse([
        'success' => true,
        'table' => $table,
        'primary_key' => 'id',
        'protected_ids' => $protectedIds,
        'columns' => $columns,
        'total_rows' => count($rows),
        'rows' => $rows
    ]);

} catch (Exception $e) {
    jsonResponse(['success' => false, 'message' => getSafeErrorMessage($e)], 500);
}
