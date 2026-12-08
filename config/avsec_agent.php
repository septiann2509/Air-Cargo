<?php
// config/avsec_agent.php
// Jembatan Hybrid AI: LangGraph.js (Node :8787) + Google AI Studio (Gemini API) + Aturan Data-Buruk & IATA DGR.
// Prioritas:
//   1) Layanan LangGraph.js (:8787) [Perceive -> Think Rules -> Think Gemini -> Act]
//   2) Jika :8787 tidak aktif: Mesin Aturan IATA + Deteksi Data Buruk/Kepadatan + Panggilan langsung Gemini (bila GEMINI_API_KEY ada)
//   3) Jika tanpa key / offline: Aturan deterministik lokal PHP agar sistem tetap tangguh 100%.

if (!defined('AVSEC_AGENT_URL')) {
    define('AVSEC_AGENT_URL', 'http://127.0.0.1:8787');
}

/**
 * Cek cepat apakah daemon opsional Node.js LangGraph (:8787) sedang berjalan (maks ~80 ms)
 * agar PHP tidak menunggu timeout TCP berlama-lama saat memakai engine PHP Hybrid/Gemini.
 */
function isLocalLangGraphAlive(): bool {
    static $checked = null;
    if ($checked !== null) return $checked;
    if (function_exists('isOnlineWebHost') && isOnlineWebHost()) {
        $checked = false;
        return false;
    }
    $fp = @fsockopen('127.0.0.1', 8787, $errno, $errstr, 0.025);
    if (is_resource($fp)) {
        @fclose($fp);
        $checked = true;
        return true;
    }
    $checked = false;
    return false;
}

/**
 * Muat konfigurasi Google AI Studio (Gemini) dari environment atau file .env.
 */
function loadAvsecGeminiConfig(bool $forceReload = false): array {
    static $cached = null;
    if ($cached !== null && !$forceReload) return $cached;

    $envVars = [];
    foreach ([__DIR__ . '/../avsec_agent/.env', __DIR__ . '/../.env'] as $envPath) {
        if (is_file($envPath) && is_readable($envPath)) {
            $lines = @file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
            foreach ($lines as $line) {
                $trimmed = trim($line);
                if ($trimmed === '' || $trimmed[0] === '#') continue;
                if (preg_match('/^([A-Z0-9_]+)\s*=\s*(.*)$/i', $trimmed, $m)) {
                    $val = trim($m[2]);
                    $val = trim($val, "\"'");
                    if (!isset($envVars[$m[1]])) {
                        $envVars[$m[1]] = $val;
                    }
                }
            }
        }
    }

    $apiKey = trim((string)(getenv('GEMINI_API_KEY') ?: ($_ENV['GEMINI_API_KEY'] ?? ($envVars['GEMINI_API_KEY'] ?? ''))));
    if ($apiKey === 'ISI_API_KEY_ANDA') $apiKey = '';
    $model = trim((string)(getenv('GEMINI_MODEL') ?: ($_ENV['GEMINI_MODEL'] ?? ($envVars['GEMINI_MODEL'] ?? 'gemini-3.5-flash-lite')))) ?: 'gemini-3.5-flash-lite';
    $timeoutMs = (int)(getenv('GEMINI_TIMEOUT_MS') ?: ($_ENV['GEMINI_TIMEOUT_MS'] ?? ($envVars['GEMINI_TIMEOUT_MS'] ?? 4500)));
    if ($timeoutMs < 1500) $timeoutMs = 4500;

    $masked = '';
    if ($apiKey !== '') {
        $len = strlen($apiKey);
        $masked = $len > 10 ? (substr($apiKey, 0, 6) . '...' . substr($apiKey, -4)) : str_repeat('*', $len);
    }

    $cached = [
        'api_key'    => $apiKey,
        'masked_key' => $masked,
        'configured' => ($apiKey !== ''),
        'model'      => $model,
        'timeout_ms' => $timeoutMs,
    ];
    return $cached;
}

/**
 * Simpan GEMINI_API_KEY & GEMINI_MODEL secara aman ke avsec_agent/.env dari antarmuka web.
 */
function saveAvsecGeminiEnv(string $apiKey, string $model = 'gemini-3.5-flash-lite'): array {
    $envFile = __DIR__ . '/../avsec_agent/.env';
    $cleanKey = preg_replace('/[\r\n]+/', '', trim($apiKey));
    if ($cleanKey === '') {
        $cleanKey = 'ISI_API_KEY_ANDA';
    }
    $cleanModel = preg_replace('/[^a-zA-Z0-9._-]/', '', trim($model)) ?: 'gemini-3.5-flash-lite';

    $lines = [];
    if (is_file($envFile) && is_readable($envFile)) {
        $lines = @file($envFile, FILE_IGNORE_NEW_LINES) ?: [];
    } else {
        $exampleFile = __DIR__ . '/../avsec_agent/.env.example';
        if (is_file($exampleFile) && is_readable($exampleFile)) {
            $lines = @file($exampleFile, FILE_IGNORE_NEW_LINES) ?: [];
        }
    }

    $foundKey = false;
    $foundModel = false;
    $out = [];
    foreach ($lines as $line) {
        if (preg_match('/^\s*GEMINI_API_KEY\s*=/i', $line)) {
            $out[] = 'GEMINI_API_KEY=' . $cleanKey;
            $foundKey = true;
        } elseif (preg_match('/^\s*GEMINI_MODEL\s*=/i', $line)) {
            $out[] = 'GEMINI_MODEL=' . $cleanModel;
            $foundModel = true;
        } else {
            $out[] = $line;
        }
    }
    if (!$foundKey) $out[] = 'GEMINI_API_KEY=' . $cleanKey;
    if (!$foundModel) $out[] = 'GEMINI_MODEL=' . $cleanModel;

    $dir = dirname($envFile);
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $ok = @file_put_contents($envFile, implode(PHP_EOL, $out) . PHP_EOL);
    if ($ok === false) {
        return ['success' => false, 'message' => 'Gagal menulis ke avsec_agent/.env'];
    }
    $cfg = loadAvsecGeminiConfig(true);
    return ['success' => true, 'config' => $cfg];
}

/**
 * Helper bersama memanggil Google AI Studio (Gemini JSON API) untuk AVSEC, Loadmaster, & Tes Koneksi.
 */
function callGeminiJsonApi(string $prompt, ?string $overrideApiKey = null, ?string $overrideModel = null): array {
    if (php_sapi_name() !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
        @session_write_close();
    }
    $cfg = loadAvsecGeminiConfig();
    $apiKey = $overrideApiKey !== null ? trim($overrideApiKey) : $cfg['api_key'];
    $model = $overrideModel !== null && trim($overrideModel) !== '' ? trim($overrideModel) : $cfg['model'];
    if ($apiKey === '' || $apiKey === 'ISI_API_KEY_ANDA') {
        return ['used' => false, 'model' => $model, 'parsed' => null, 'error' => 'GEMINI_API_KEY belum diisi'];
    }

    $t0 = microtime(true);
    $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($model) . ':generateContent';
    $payload = json_encode([
        'contents'         => [['role' => 'user', 'parts' => [['text' => $prompt]]]],
        'generationConfig' => ['temperature' => 0.1, 'responseMimeType' => 'application/json'],
    ], JSON_UNESCAPED_UNICODE);

    $raw = false;
    $httpStatus = 0;
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST              => true,
            CURLOPT_RETURNTRANSFER    => true,
            CURLOPT_HTTPHEADER        => ['Content-Type: application/json', 'x-goog-api-key: ' . $apiKey],
            CURLOPT_POSTFIELDS        => $payload,
            CURLOPT_CONNECTTIMEOUT_MS => 2500,
            CURLOPT_TIMEOUT_MS        => $cfg['timeout_ms'],
        ]);
        $raw = curl_exec($ch);
        $httpStatus = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);
        if ($raw === false) {
            return ['used' => false, 'model' => $model, 'parsed' => null, 'latency_ms' => (int)round((microtime(true) - $t0) * 1000), 'error' => substr($curlErr ?: 'cURL gagal', 0, 140)];
        }
    } else {
        $ctx = stream_context_create([
            'http' => [
                'method'        => 'POST',
                'header'        => "Content-Type: application/json\r\nx-goog-api-key: {$apiKey}\r\n",
                'content'       => $payload,
                'timeout'       => max(3, (int)ceil($cfg['timeout_ms'] / 1000)),
                'ignore_errors' => true,
            ],
        ]);
        $raw = @file_get_contents($url, false, $ctx);
        if ($raw === false) {
            return ['used' => false, 'model' => $model, 'parsed' => null, 'latency_ms' => (int)round((microtime(true) - $t0) * 1000), 'error' => 'Gagal menghubungi Google AI Studio'];
        }
        $httpStatus = 200;
        if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $hm)) {
            $httpStatus = (int)$hm[1];
        }
    }

    $latency = (int)round((microtime(true) - $t0) * 1000);
    $decoded = json_decode((string)$raw, true);
    if ($httpStatus >= 400) {
        $apiErr = $decoded['error']['message'] ?? "Gemini HTTP {$httpStatus}";
        return ['used' => false, 'model' => $model, 'parsed' => null, 'latency_ms' => $latency, 'error' => mb_substr((string)$apiErr, 0, 160)];
    }

    $parts = $decoded['candidates'][0]['content']['parts'] ?? [];
    $text = '';
    foreach ($parts as $p) {
        $text .= (string)($p['text'] ?? '');
    }
    $cleanJson = preg_replace('/^```json\s*|\s*```$/i', '', trim($text));
    $parsed = json_decode((string)$cleanJson, true);
    if (!is_array($parsed)) {
        return ['used' => false, 'model' => $model, 'parsed' => null, 'latency_ms' => $latency, 'error' => 'Format JSON Gemini tidak valid'];
    }

    return ['used' => true, 'model' => $model, 'parsed' => $parsed, 'latency_ms' => $latency, 'error' => null];
}

/**
 * Panggil agen. Selalu mengembalikan array hasil (tidak pernah melempar exception).
 * @param array $cargo     data manifes (awb, description, commodity_type, quantity, declared_weight_kg, volume_cbm, shipper, consignee)
 * @param string $scenario 'CLEARED'|'SUSPECT' → skenario X-Ray simulasi tambahan (opsional untuk uji batch/skenario)
 * @param bool $allowLlm   true untuk memakai Gemini bila key tersedia
 */
function avsecAgentInspect(array $cargo, string $scenario = 'CLEARED', bool $allowLlm = true): array {
    $scenario = ($scenario === 'SUSPECT') ? 'SUSPECT' : 'CLEARED';
    $body = json_encode(['cargo' => $cargo, 'scenario' => $scenario], JSON_UNESCAPED_UNICODE);

    if (isLocalLangGraphAlive()) {
        $ctx = stream_context_create([
            'http' => [
                'method'        => 'POST',
                'header'        => "Content-Type: application/json\r\nConnection: close\r\n",
                'content'       => $body,
                'timeout'       => 14,
                'ignore_errors' => true,
            ],
        ]);

        $raw = @file_get_contents(AVSEC_AGENT_URL . '/inspect', false, $ctx);
        if ($raw !== false) {
            $decoded = json_decode($raw, true);
            if (is_array($decoded) && !empty($decoded['success']) && isset($decoded['decision'])) {
                return $decoded;
            }
        }
    }
    return avsecFallbackInspect($cargo, $scenario, $allowLlm);
}

/** Status layanan agen (untuk badge di UI). */
function avsecAgentHealth(): array {
    $gem = loadAvsecGeminiConfig();
    $raw = false;
    if (isLocalLangGraphAlive()) {
        $ctx = stream_context_create(['http' => ['timeout' => 1.5, 'ignore_errors' => true]]);
        $raw = @file_get_contents(AVSEC_AGENT_URL . '/health', false, $ctx);
    }
    $d = $raw ? json_decode($raw, true) : null;
    if (is_array($d) && !empty($d['ok'])) {
        $llmOn = !empty($d['llm_enabled']) || $gem['configured'];
        $model = $d['llm_model'] ?? ($gem['configured'] ? $gem['model'] : null);
        return [
            'online'                => true,
            'langgraph_node_online' => true,
            'php_hybrid_ready'      => true,
            'engine'                => $d['engine'] ?? 'langgraph-js',
            'llm_enabled'           => $llmOn,
            'llm_configured'        => $gem['configured'] || !empty($d['llm_enabled']),
            'llm_model'             => $model ?: $gem['model'],
            'masked_key'            => $gem['masked_key'],
            'mode'                  => $llmOn ? 'langgraph+gemini' : 'langgraph-rules',
            'mode_label'            => $llmOn ? "Hybrid Aktif: LangGraph.js + Gemini ({$model})" : 'LangGraph.js Aktif (Mode Aturan; atur GEMINI_API_KEY untuk LLM)',
        ];
    }
    return [
        'online'                => true,
        'langgraph_node_online' => false,
        'php_hybrid_ready'      => true,
        'engine'                => $gem['configured'] ? 'php-hybrid-gemini' : 'php-rules',
        'llm_enabled'           => $gem['configured'],
        'llm_configured'        => $gem['configured'],
        'llm_model'             => $gem['model'],
        'masked_key'            => $gem['masked_key'],
        'mode'                  => $gem['configured'] ? 'php+gemini' : 'php-rules',
        'mode_label'            => $gem['configured']
            ? "Hybrid PHP + Google AI Studio ({$gem['model']})"
            : 'Aturan Hybrid Lokal Aktif (Atur API Key Gemini untuk penalaran LLM)',
    ];
}

/**
 * Evaluasi kualitas data input manifes & ketidaksesuaian fisik (berat, volume, kepadatan, entitas).
 */
function evaluateManifestDataQualityPhp(array $cargo): array {
    $desc = trim((string)($cargo['description'] ?? ''));
    $descLower = mb_strtolower($desc, 'UTF-8');
    $normDesc = preg_replace('/[^a-z0-9]/', '', $descLower);
    $shipper = trim((string)($cargo['shipper'] ?? ''));
    $consignee = trim((string)($cargo['consignee'] ?? ''));
    $commType = strtoupper(trim((string)($cargo['commodity_type'] ?? 'GENERAL_CARGO')));

    $qty = isset($cargo['quantity']) ? (float)$cargo['quantity'] : 1.0;
    $weightKg = isset($cargo['declared_weight_kg']) ? (float)$cargo['declared_weight_kg'] : 0.0;
    $volCbm = (isset($cargo['volume_cbm']) && is_numeric($cargo['volume_cbm']) && (float)$cargo['volume_cbm'] > 0)
        ? round((float)$cargo['volume_cbm'], 2)
        : null;
    $densityKgM3 = ($volCbm && $weightKg > 0) ? round($weightKg / $volCbm, 1) : null;
    $avgPieceKg = ($qty > 0 && $weightKg > 0) ? round($weightKg / $qty, 2) : null;

    $placeholders = [
        'barang', 'paket', 'dos', 'dus', 'kargo', 'cargo', 'item', 'lain', 'lain-lain', 'lainnya', 'misc',
        'sample', 'tes', 'test', 'testing', 'coba', 'dummy', 'asdf', 'qwer', 'xxx', 'zzz', 'abc', '123',
        'general', 'none', 'n/a', 'na', 'unknown', '-',
    ];

    $issues = [];
    $hasRepeats = (bool)preg_match('/(.)\1{3,}/i', (string)$normDesc);
    $noLetters = !preg_match('/[a-z]/i', $desc);
    $isPlaceholder = in_array($descLower, $placeholders, true) || in_array($normDesc, $placeholders, true);

    if ($desc === '' || mb_strlen($desc, 'UTF-8') < 5 || strlen((string)$normDesc) < 4 || $hasRepeats || $noLetters || $isPlaceholder) {
        $issues[] = [
            'code'       => 'POOR_MANIFEST_DESCRIPTION',
            'label'      => 'Deskripsi Manifes Tidak Valid / Terlalu Samar',
            'severity'   => 0.78,
            'mismatch'   => true,
            'regulation' => 'IATA e-AWB Resolution 600a · ICAO Annex 17 §4.5 (Clear Cargo Description)',
            'detail'     => 'Deskripsi barang "' . ($desc ?: '-') . '" terlalu singkat, generik, atau tidak spesifik sehingga berisiko menyamarkan isi kargo berbahaya.',
        ];
    }

    $badShipper = ($shipper !== '' && (mb_strlen($shipper, 'UTF-8') < 3 || preg_match('/^\d+$/', $shipper) || in_array(mb_strtolower($shipper, 'UTF-8'), $placeholders, true)));
    $badConsignee = ($consignee !== '' && (mb_strlen($consignee, 'UTF-8') < 3 || preg_match('/^\d+$/', $consignee) || in_array(mb_strtolower($consignee, 'UTF-8'), $placeholders, true)));
    if ($badShipper || $badConsignee) {
        $issues[] = [
            'code'       => 'INVALID_PARTY_DATA',
            'label'      => 'Data Shipper / Consignee Tidak Lengkap atau Mencurigakan',
            'severity'   => 0.65,
            'mismatch'   => true,
            'regulation' => 'ICAO Annex 17 §4.5 (Known Consignor Verification)',
            'detail'     => 'Identitas pengirim ("' . ($shipper ?: '-') . '") atau penerima ("' . ($consignee ?: '-') . '") tidak memenuhi format standar entitas logistik.',
        ];
    }

    if ($weightKg <= 0 || $qty <= 0) {
        $issues[] = [
            'code'       => 'INVALID_WEIGHT_OR_QTY',
            'label'      => 'Data Berat atau Jumlah Koli Tidak Valid',
            'severity'   => 0.75,
            'mismatch'   => true,
            'regulation' => 'IATA CSC Resolution 600b (Manifest Weight Accuracy)',
            'detail'     => "Berat deklarasi ({$weightKg} kg) atau jumlah koli ({$qty}) bernilai tidak valid.",
        ];
    } elseif ($avgPieceKg !== null && $avgPieceKg < 0.15 && $qty >= 10) {
        $issues[] = [
            'code'       => 'ABNORMAL_PIECE_WEIGHT_RATIO',
            'label'      => 'Rasio Berat per Koli Tidak Wajar',
            'severity'   => 0.68,
            'mismatch'   => true,
            'regulation' => 'IATA Cargo Handling Manual · Anomaly Detection',
            'detail'     => "Berat rata-rata {$avgPieceKg} kg/koli ({$weightKg} kg untuk {$qty} koli) terlalu kecil/tidak wajar; indikasi salah input data atau deklarasi fiktif.",
        ];
    }

    $lightHints = ['garmen', 'tekstil', 'pakaian', 'baju', 'kaos', 'kain', 'katun', 'kapas', 'busa', 'spons', 'kertas', 'karton',
                   'makanan', 'buah', 'sayur', 'kopi', 'teh', 'kerupuk', 'roti', 'snack', 'mainan', 'boneka', 'sepatu', 'tas', 'insulasi'];
    $isLightCommodity = false;
    foreach ($lightHints as $lh) {
        if (preg_match('/(?<![a-z0-9])' . preg_quote($lh, '/') . '(?![a-z0-9])/i', $descLower)) {
            $isLightCommodity = true;
            break;
        }
    }
    $hasHeavyMetalTerm = (bool)preg_match('/(besi|baja|logam|mesin|turbin|kompresor|valve|aki|baterai|timbal|steel|metal)/i', $descLower);

    if ($densityKgM3 !== null) {
        if ($isLightCommodity && !$hasHeavyMetalTerm && $densityKgM3 >= 950) {
            $issues[] = [
                'code'       => 'DENSITY_MISMATCH_CONCEALMENT',
                'label'      => 'Anomali Kepadatan Ekstrem vs Deskripsi Ringan (Indikasi Penyelundupan)',
                'severity'   => 0.92,
                'mismatch'   => true,
                'regulation' => 'ICAO Annex 17 §4.5 · IATA DGR Undeclared Cargo Profiling',
                'detail'     => "Manifes menyebut barang ringan (\"{$desc}\"), tetapi kepadatan {$densityKgM3} kg/m³ ({$weightKg} kg / {$volCbm} m³ ≥ 950 kg/m³) setara muatan logam rapat / sel baterai / cairan kimia bertekanan.",
            ];
        } elseif (!$hasHeavyMetalTerm && $densityKgM3 >= 2200) {
            $issues[] = [
                'code'       => 'EXTREME_HIGH_DENSITY_PAYLOAD',
                'label'      => 'Kepadatan Fisik Ekstrem (> 2.200 kg/m³)',
                'severity'   => 0.85,
                'mismatch'   => true,
                'regulation' => 'ICAO Annex 17 §4.5 (High-Density Shielding Anomaly)',
                'detail'     => "Kepadatan tercatat {$densityKgM3} kg/m³ ({$weightKg} kg dalam {$volCbm} m³) melampaui ambang wajar kargo umum tanpa deklarasi material berat/logam.",
            ];
        } elseif ($volCbm >= 1.5 && $densityKgM3 <= 12) {
            $issues[] = [
                'code'       => 'IMPLAUSIBLE_LOW_DENSITY',
                'label'      => 'Ketidaksesuaian Data Berat & Volume',
                'severity'   => 0.62,
                'mismatch'   => true,
                'regulation' => 'IATA e-AWB Data Consistency Rule',
                'detail'     => "Kepadatan sangat rendah ({$densityKgM3} kg/m³: {$weightKg} kg untuk {$volCbm} m³) mengindikasikan kesalahan atau manipulasi data berat/volume.",
            ];
        }
    }

    if (in_array($commType, ['PHARMA', 'PERISHABLE'], true) && preg_match('/(besi|baja|oli|bensin|thinner|elektronik|baterai|kimia|cat)/i', $descLower)) {
        $issues[] = [
            'code'       => 'COMMODITY_CATEGORY_MISMATCH',
            'label'      => 'Ketidaksesuaian Kategori Komoditas vs Deskripsi',
            'severity'   => 0.82,
            'mismatch'   => true,
            'regulation' => 'IATA Perishable / Healthcare Cargo Handling Regulation',
            'detail'     => "Kategori dipilih {$commType}, namun deskripsi (\"{$desc}\") tidak sesuai untuk kategori cold-chain/perishable.",
        ];
    }

    return [
        'bad_data_detected' => count($issues) > 0,
        'has_mismatch'      => count(array_filter($issues, fn($i) => !empty($i['mismatch']))) > 0,
        'density_kg_m3'     => $densityKgM3,
        'avg_piece_kg'      => $avgPieceKg,
        'volume_cbm'        => $volCbm,
        'issues'            => $issues,
    ];
}

/**
 * Panggil Google AI Studio (Gemini) langsung dari PHP saat layanan Node :8787 belum dijalankan.
 */
function callGeminiAvsecDirect(array $cargo, array $quality, array $findings, string $currentDecision, float $riskScore): array {
    $cfg = loadAvsecGeminiConfig();
    if (!$cfg['configured']) {
        return ['used' => false, 'model' => null, 'error' => 'GEMINI_API_KEY belum diisi'];
    }

    $prompt = implode("\n", [
        'Anda adalah Petugas Keamanan Penerbangan (AVSEC) & Analis Kualitas Data Kargo Udara (IATA DGR & ICAO Annex 17).',
        'Periksa data manifes kargo di bawah ini apakah mengandung:',
        '1) Barang berbahaya (Dangerous Goods) baik terang-terangan maupun terselubung / sinonim / salah eja,',
        '2) Data input buruk, manipulatif, atau tidak masuk akal (deskripsi ngawur/samar, mismatch kategori, atau kepadatan kg/m3 janggal).',
        'Jawab HANYA JSON valid dengan skema:',
        '{"verdict":"CLEARED"|"SUSPECT","confidence":0.0,"bad_data_detected":false,"anomaly_type":"NONE"|"UNDECLARED_DG"|"POOR_DATA"|"DENSITY_MISMATCH"|"CONCEALMENT","explanation":"2 kalimat singkat Bahasa Indonesia","extra_concerns":[]}',
        '',
        'DATA:',
        json_encode([
            'cargo'           => $cargo,
            'physical_check'  => [
                'volume_cbm'    => $quality['volume_cbm'],
                'density_kg_m3' => $quality['density_kg_m3'],
                'avg_piece_kg'  => $quality['avg_piece_kg'],
            ],
            'rule_assessment' => [
                'decision' => $currentDecision,
                'risk'     => $riskScore,
                'findings' => array_map(fn($f) => $f['detail'] ?? '', $findings),
            ],
        ], JSON_UNESCAPED_UNICODE),
    ]);

    $gem = callGeminiJsonApi($prompt);
    if (empty($gem['used']) || !is_array($gem['parsed'])) {
        return ['used' => false, 'model' => $gem['model'] ?? $cfg['model'], 'error' => $gem['error'] ?? 'Gemini tidak tersedia'];
    }
    $parsed = $gem['parsed'];
    if (empty($parsed['verdict'])) {
        return ['used' => false, 'model' => $gem['model'], 'error' => 'Format JSON Gemini tidak memiliki verdict'];
    }

    return [
        'used'              => true,
        'model'             => $gem['model'],
        'verdict'           => ($parsed['verdict'] === 'SUSPECT') ? 'SUSPECT' : 'CLEARED',
        'confidence'        => max(0.0, min(1.0, (float)($parsed['confidence'] ?? 0.85))),
        'bad_data_detected' => !empty($parsed['bad_data_detected']),
        'anomaly_type'      => (string)($parsed['anomaly_type'] ?? 'NONE'),
        'explanation'       => mb_substr((string)($parsed['explanation'] ?? ''), 0, 600),
        'extra_concerns'    => is_array($parsed['extra_concerns'] ?? null) ? array_slice($parsed['extra_concerns'], 0, 5) : [],
        'error'             => null,
    ];
}

/**
 * Fallback & Hybrid PHP Engine (Aturan DGR + Deteksi Data Buruk/Kepadatan + Google AI Studio opsional).
 */
function avsecFallbackInspect(array $cargo, string $scenario = 'CLEARED', bool $allowLlm = true): array {
    $t0 = microtime(true);
    $text = mb_strtolower((string)($cargo['description'] ?? '') . ' ' . (string)($cargo['commodity_type'] ?? ''), 'UTF-8');
    $commType = strtoupper(trim((string)($cargo['commodity_type'] ?? 'GENERAL_CARGO')));

    $keywords = [
        'lithium', 'li-ion', 'li ion', 'lipo', 'baterai', 'battery', 'batteries', 'power bank', 'powerbank',
        'sel baterai', 'aki litium', 'vape', 'rokok elektrik', 'e-cigarette', 'lithium metal', 'coin cell', 'cr2032',
        'aerosol', 'semprotan', 'spray', 'pengharum', 'deodoran', 'hairspray', 'cat semprot', 'pylox', 'pilox',
        'tabung', 'gas', 'lpg', 'oksigen', 'oxygen', 'nitrogen', 'cylinder', 'bertekanan', 'pressurized',
        'acetylene', 'asetilen', 'apar', 'pemadam', 'butana', 'butane', 'propana', 'propane', 'korek api', 'lighter',
        'bensin', 'thinner', 'tiner', 'spiritus', 'terpentin', 'aseton', 'acetone', 'pelarut', 'solvent',
        'alkohol', 'etanol', 'ethanol', 'metanol', 'parfum', 'perfume', 'cat', 'pernis', 'varnish', 'adhesive', 'flammable',
        'petasan', 'mercon', 'kembang api', 'mesiu', 'detonator', 'dinamit', 'explosive', 'peledak', 'amunisi', 'ammunition',
        'asam', 'acid', 'aki basah', 'accu', 'korosif', 'corrosive', 'soda api', 'kaustik', 'hcl', 'air raksa', 'merkuri', 'mercury',
        'peroksida', 'peroxide', 'kaporit', 'oksidator', 'oxidizer', 'klorin', 'chlorine',
        'pestisida', 'pesticide', 'herbisida', 'insektisida', 'racun', 'poison', 'beracun', 'toxic', 'biohazard',
        'radioaktif', 'radioactive', 'isotop', 'uranium', 'magnet', 'magnetik', 'es kering', 'dry ice', 'dangerous',
    ];
    $hits = [];
    foreach ($keywords as $k) {
        if (preg_match('/(?<![a-z0-9])' . preg_quote($k, '/') . '(?![a-z0-9])/i', $text)) {
            $hits[] = $k;
        }
    }

    $quality = evaluateManifestDataQualityPhp($cargo);
    $findings = [];
    $reasoning = [];

    if (!empty($hits)) {
        $findings[] = [
            'source'     => 'MANIFEST',
            'rule_id'    => 'DG_KEYWORD_MATCH',
            'label'      => 'Indikator Dangerous Goods di Manifes',
            'regulation' => 'IATA DGR Sec. 8 · ICAO Annex 17 §4.5',
            'detail'     => 'Kata kunci DG pada manifes: ' . implode(', ', $hits) . '.',
        ];
    }
    if (strpos($commType, 'DANGER') !== false && empty($hits)) {
        $findings[] = [
            'source'     => 'MANIFEST',
            'rule_id'    => 'DECLARED_DG_GENERIC',
            'label'      => 'Dangerous Goods (Dideklarasikan)',
            'regulation' => 'IATA DGR Sec. 8 · ICAO Annex 18',
            'detail'     => 'Jenis komoditas dideklarasikan sebagai DANGEROUS_GOODS; wajib verifikasi dokumen DGD.',
        ];
    }
    foreach ($quality['issues'] as $qi) {
        $findings[] = [
            'source'     => 'DATA_QUALITY',
            'rule_id'    => $qi['code'],
            'label'      => $qi['label'],
            'regulation' => $qi['regulation'],
            'detail'     => $qi['detail'],
        ];
    }
    if ($scenario === 'SUSPECT') {
        $findings[] = [
            'source'     => 'XRAY',
            'rule_id'    => 'XRAY_SENSOR_ANOMALY',
            'label'      => 'Anomali Pemindai X-Ray Dual-View',
            'regulation' => 'ICAO Annex 17 §4.5',
            'detail'     => 'Sensor X-Ray mendeteksi objek padat/logam anomali yang tidak sesuai dengan profil kargo aman.',
        ];
    }

    $declaredDg = !empty($hits) || strpos($commType, 'DANGER') !== false;
    $undeclaredFromManifest = !empty($hits) && strpos($commType, 'DANGER') === false;
    $mismatch = $quality['has_mismatch'] || $undeclaredFromManifest || ($scenario === 'SUSPECT' && !$declaredDg);
    $badDataDetected = $quality['bad_data_detected'] || $undeclaredFromManifest;

    $suspect = !empty($findings);
    $decision = $suspect ? 'SUSPECT' : 'CLEARED';
    $riskScore = 0.05;
    if ($suspect) {
        $maxSev = 0.78;
        foreach ($quality['issues'] as $qi) {
            if (($qi['severity'] ?? 0) > $maxSev) $maxSev = (float)$qi['severity'];
        }
        if (!empty($hits)) $maxSev = max($maxSev, 0.88);
        $riskScore = round(min(0.99, $maxSev + ($mismatch ? 0.08 : 0.0)), 2);
    }
    $confidence = $suspect ? round(min(0.97, 0.72 + 0.25 * $riskScore), 2) : 0.89;

    if ($suspect) {
        foreach ($findings as $f) {
            $reasoning[] = $f['detail'];
        }
        if ($mismatch) {
            array_unshift($reasoning, '⚠ KETIDAKSESUAIAN DATA / DEKLARASI: Data input manifes tidak konsisten dengan profil keamanan penerbangan (indikasi barang berbahaya terselubung / data buruk).');
        }
        $reasoning[] = 'Kargo otomatis ditahan untuk pemeriksaan sekunder di Ruang Karantina Zone 3B (ICAO Annex 17).';
    } else {
        $reasoning[] = 'Deskripsi, kategori komoditas, serta rasio berat/volume konsisten dengan kargo umum aman.';
        if ($quality['density_kg_m3'] !== null) {
            $reasoning[] = "Kepadatan fisik {$quality['density_kg_m3']} kg/m³ ({$quality['volume_cbm']} m³) berada dalam batas wajar.";
        }
    }

    // Node Think LLM (Panggilan langsung Google AI Studio jika tersedia API key)
    $llm = ['used' => false, 'model' => null, 'error' => 'Layanan LangGraph tidak berjalan; mode aturan lokal'];
    $llmTraceDetail = 'Menggunakan aturan deterministik lokal (isi GEMINI_API_KEY di avsec_agent/.env untuk mengaktifkan Gemini).';
    $engineName = 'php-rules';
    if ($allowLlm) {
        $gemRes = callGeminiAvsecDirect($cargo, $quality, $findings, $decision, $riskScore);
        if (!empty($gemRes['used'])) {
            $llm = [
                'used'  => true,
                'model' => $gemRes['model'],
                'error' => null,
            ];
            $engineName = 'php-hybrid-gemini';
            if ($gemRes['verdict'] === 'SUSPECT' && !$suspect && ($gemRes['confidence'] >= 0.75 || !empty($gemRes['bad_data_detected']))) {
                $suspect = true;
                $decision = 'SUSPECT';
                $mismatch = true;
                $badDataDetected = $badDataDetected || !empty($gemRes['bad_data_detected']);
                $riskScore = max($riskScore, round($gemRes['confidence'], 2));
                $confidence = max($confidence, round($gemRes['confidence'], 2));
                $findings[] = [
                    'source'     => 'GEMINI_LLM',
                    'rule_id'    => (string)($gemRes['anomaly_type'] ?: 'LLM_SEMANTIC_ANOMALY'),
                    'label'      => 'Analisis Semantik Gemini AI: Indikasi Data Tidak Sesuai / Berbahaya',
                    'regulation' => 'ICAO Annex 17 §4.5 · Hybrid AI Semantic Screening',
                    'detail'     => $gemRes['explanation'] ?: 'Gemini mendeteksi potensi barang berbahaya atau ketidaksesuaian pada data manifes.',
                ];
                $reasoning[] = "🤖 Gemini ({$gemRes['model']}) menaikkan status → SUSPECT: " . $gemRes['explanation'];
                $llmTraceDetail = "Gemini ({$gemRes['model']}) mengeskalasi ke SUSPECT (" . round($gemRes['confidence'] * 100) . "%): " . $gemRes['explanation'];
            } else {
                if (!empty($gemRes['explanation'])) {
                    $reasoning[] = "🤖 Penalaran Gemini ({$gemRes['model']}): " . $gemRes['explanation'];
                }
                $llmTraceDetail = "Gemini ({$gemRes['model']}) mengonfirmasi status {$decision} (" . round($gemRes['confidence'] * 100) . "%).";
            }
            foreach ($gemRes['extra_concerns'] as $ec) {
                $reasoning[] = 'Catatan Gemini: ' . (string)$ec;
            }
        } elseif (!empty($gemRes['error'])) {
            $llm = ['used' => false, 'model' => $gemRes['model'], 'error' => $gemRes['error']];
            $llmTraceDetail = 'Gemini dilewati (' . $gemRes['error'] . '); memakai keputusan aturan deterministik.';
        }
    }

    $headline = $suspect
        ? ($mismatch
            ? 'SUSPECT — ' . ($findings[0]['label'] ?? 'Data input tidak sesuai / indikasi barang berbahaya terselubung') . '.'
            : 'SUSPECT — ' . ($findings[0]['label'] ?? 'Indikator Dangerous Goods terdeteksi') . '.')
        : 'CLEARED — Manifes, densitas fisik, dan profil komoditas konsisten aman.';

    $now = date('c');
    $meanZ = $suspect ? 24.6 : 8.4;
    $maxDensGcm3 = $quality['density_kg_m3'] !== null ? round(max($suspect ? 2.4 : 0.4, $quality['density_kg_m3'] / 1000), 2) : ($suspect ? 2.8 : 0.65);

    $refs = array_values(array_unique(array_filter(array_map(fn($f) => $f['regulation'] ?? null, $findings))));
    if (empty($refs)) $refs = ['ICAO Annex 17 §4.5 · IATA DGR Sec. 8'];

    $trace = [
        [
            'node'   => 'perceive',
            'title'  => 'PERCEIVE — Membaca Manifes & Profil Kepadatan',
            'detail' => 'Manifes "' . ($cargo['description'] ?? '-') . "\" ({$commType})" . ($quality['density_kg_m3'] !== null ? " · Kepadatan {$quality['density_kg_m3']} kg/m³ ({$quality['volume_cbm']} m³)." : '.'),
            'ts'     => $now,
        ],
        [
            'node'   => 'think_rules',
            'title'  => 'THINK — Aturan DGR & Kualitas Data Buruk',
            'detail' => count($findings) . ' temuan, risiko ' . round($riskScore * 100) . '%, keputusan sementara: ' . ($suspect ? 'SUSPECT' : 'CLEARED') . '.',
            'ts'     => $now,
        ],
    ];
    if ($allowLlm) {
        $trace[] = [
            'node'   => 'think_llm',
            'title'  => 'THINK — Penalaran Kedua (Google AI Studio / Gemini)',
            'detail' => $llmTraceDetail,
            'ts'     => $now,
        ];
    }
    $trace[] = [
        'node'   => 'act',
        'title'  => 'ACT — Perintah Aktuator AVSEC',
        'detail' => $suspect ? 'Diverter EXTEND → Zone 3B, sirine ON, status dikunci SUSPECT, CSD ditahan.' : 'Diverter RETRACT → Central Storage, status CLEARED, CSD terbit.',
        'ts'     => $now,
    ];

    return [
        'success'               => true,
        'engine'                => $engineName,
        'llm'                   => $llm,
        'decision'              => $decision,
        'risk_score'            => $riskScore,
        'confidence'            => $confidence,
        'mismatch'              => $mismatch,
        'bad_data_detected'     => $badDataDetected,
        'headline'              => $headline,
        'reasoning'             => $reasoning,
        'findings'              => $findings,
        'regulation_refs'       => $refs,
        'actions'               => $suspect
            ? [['device' => 'DIVERTER_ARM_01', 'command' => 'EXTEND', 'target' => 'QUARANTINE_ZONE_3B', 'description' => 'Diverter mendorong kargo ke Ruang Karantina Zone 3B.'],
               ['device' => 'ALARM_SIREN_RED', 'command' => 'ON', 'target' => 'ZONE_3B', 'description' => 'Sirine merah menyala.'],
               ['device' => 'CMS_STATUS', 'command' => 'LOCK', 'target' => 'SUSPECT', 'description' => 'Status dikunci SUSPECT.']]
            : [['device' => 'DIVERTER_ARM_01', 'command' => 'RETRACT', 'target' => 'CENTRAL_STORAGE', 'description' => 'Lurus ke Central Storage.'],
               ['device' => 'CMS_STATUS', 'command' => 'SET', 'target' => 'CLEARED', 'description' => 'Status CLEARED.']],
        'human_review_required' => $suspect,
        'perception'            => [
            'manifest' => [
                'description'    => $cargo['description'] ?? '-',
                'commodity_type' => $commType,
                'volume_cbm'     => $quality['volume_cbm'],
                'density_kg_m3'  => $quality['density_kg_m3'],
                'data_quality'   => $quality,
            ],
            'xray' => [
                'summary'          => ['object_count' => $suspect ? 2 : 1, 'mean_z_eff' => $meanZ, 'max_density_gcm3' => $maxDensGcm3],
                'detected_objects' => [],
            ],
        ],
        'trace'                 => $trace,
        'elapsed_ms'            => (int)round((microtime(true) - $t0) * 1000),
    ];
}

/** Buat tabel jejak audit keputusan agen bila belum ada. */
function ensureAvsecDecisionTable(PDO $db): void {
    // DDL memicu implicit commit di MySQL: panggil SEBELUM beginTransaction(); cukup diverifikasi sekali per sesi.
    static $done = false;
    if ($done) return;
    $done = true;
    if (php_sapi_name() !== 'cli' && session_status() === PHP_SESSION_ACTIVE && !empty($_SESSION['_ac_schema_cache']['avsec'])) {
        return;
    }
    $db->exec("
        CREATE TABLE IF NOT EXISTS `avsec_agent_decisions` (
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
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    if (php_sapi_name() !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION['_ac_schema_cache']['avsec'] = true;
    }
}

function saveAvsecDecision(PDO $db, string $cargoId, array $r): void {
    ensureAvsecDecisionTable($db);
    $db->prepare("DELETE FROM avsec_agent_decisions WHERE cargo_id = ?")->execute([$cargoId]);
    $db->prepare("
        INSERT INTO avsec_agent_decisions (id, cargo_id, decision, risk_score, confidence, engine, llm_model, mismatch, headline, result_json, created_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
    ")->execute([
        'AGT-' . uniqid(),
        $cargoId,
        $r['decision'],
        (float)($r['risk_score'] ?? 0),
        (float)($r['confidence'] ?? 0),
        substr((string)($r['engine'] ?? 'langgraph-js'), 0, 40),
        $r['llm']['model'] ?? null,
        !empty($r['mismatch']) ? 1 : 0,
        mb_substr((string)($r['headline'] ?? ''), 0, 500),
        json_encode($r, JSON_UNESCAPED_UNICODE),
    ]);
}
