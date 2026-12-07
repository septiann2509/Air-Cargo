<?php
// api/avsec_agent.php
//   GET  ?action=health                     → status layanan AI Agent + konfigurasi Gemini
//   GET  ?action=decision&cargo_id=CGO-...  → hasil keputusan agen yang tersimpan (jejak audit)
//   POST ?action=save_config                → simpan GEMINI_API_KEY & model ke avsec_agent/.env lalu uji koneksi
//   POST ?action=test_gemini                → uji koneksi langsung ke Google AI Studio Gemini
//   POST (JSON {cargo:{...}, scenario})     → inspeksi langsung tanpa menyimpan (preview/demo)
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/avsec_agent.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = $_GET['action'] ?? '';

$isOnlineEnv = isOnlineWebHost() || ((Database::getActiveConfig()['mode'] ?? 'local') === 'online');

if ($method === 'GET' && $action === 'health') {
    $health = avsecAgentHealth();
    if ($isOnlineEnv) {
        $health['masked_key'] = '';
    }
    jsonResponse(['success' => true] + $health);
}

if ($method === 'GET' && $action === 'decision') {
    $cargoId = $_GET['cargo_id'] ?? '';
    if ($cargoId === '') jsonResponse(['success' => false, 'message' => 'cargo_id wajib'], 400);
    $db = getDb();
    ensureAvsecDecisionTable($db);
    $st = $db->prepare("SELECT result_json FROM avsec_agent_decisions WHERE cargo_id = ? ORDER BY created_at DESC LIMIT 1");
    $st->execute([$cargoId]);
    $json = $st->fetchColumn();
    if (!$json) jsonResponse(['success' => false, 'message' => 'Belum ada keputusan agen untuk kargo ini'], 404);
    jsonResponse(['success' => true, 'agent' => json_decode($json, true)]);
}

if ($method === 'POST' && ($action === 'save_config' || $action === 'test_gemini')) {
    if ($isOnlineEnv) {
        jsonResponse([
            'success' => false,
            'message' => 'Perubahan konfigurasi API Key & tes eksternal dinonaktifkan pada server online demi keamanan.'
        ], 403);
    }
    $input = json_decode(file_get_contents('php://input'), true) ?: [];
    $model = trim((string)($input['model'] ?? 'gemini-3.5-flash-lite')) ?: 'gemini-3.5-flash-lite';
    $rawKey = isset($input['api_key']) ? trim((string)$input['api_key']) : null;

    if ($action === 'save_config') {
        $clearKey = !empty($input['clear_key']);
        $cfgBefore = loadAvsecGeminiConfig(true);
        $keyToSave = $clearKey ? '' : (($rawKey !== null && $rawKey !== '') ? $rawKey : $cfgBefore['api_key']);
        $saveRes = saveAvsecGeminiEnv($keyToSave, $model);
        if (empty($saveRes['success'])) {
            jsonResponse(['success' => false, 'message' => $saveRes['message'] ?? 'Gagal menyimpan konfigurasi'], 500);
        }
        $health = avsecAgentHealth();
        if ($clearKey || empty($health['llm_configured'])) {
            jsonResponse([
                'success'   => true,
                'connected' => false,
                'message'   => 'API Key dibersihkan/belum diisi. Sistem memakai aturan Hybrid lokal (IATA DGR + Deteksi Data Buruk).',
                'health'    => $health,
            ]);
        }
        $ping = callGeminiJsonApi('Balas HANYA JSON valid: {"status":"OK","service":"air-cargo-avsec"}');
        jsonResponse([
            'success'    => true,
            'connected'  => !empty($ping['used']),
            'latency_ms' => $ping['latency_ms'] ?? null,
            'error'      => $ping['error'] ?? null,
            'message'    => !empty($ping['used'])
                ? "Terhubung ke Google AI Studio ({$ping['model']}) dalam {$ping['latency_ms']} ms!"
                : 'Konfigurasi tersimpan ke avsec_agent/.env, tetapi tes koneksi Gemini gagal: ' . ($ping['error'] ?? 'Unknown'),
            'health'     => avsecAgentHealth(),
        ]);
    }

    $ping = callGeminiJsonApi('Balas HANYA JSON valid: {"status":"OK","service":"air-cargo-avsec"}', ($rawKey !== null && $rawKey !== '') ? $rawKey : null, $model);
    jsonResponse([
        'success'    => true,
        'connected'  => !empty($ping['used']),
        'model'      => $ping['model'] ?? $model,
        'latency_ms' => $ping['latency_ms'] ?? null,
        'error'      => $ping['error'] ?? null,
        'health'     => avsecAgentHealth(),
    ]);
}

if ($method === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input) || !isset($input['cargo']) || !is_array($input['cargo'])) {
        jsonResponse(['success' => false, 'message' => 'Body JSON harus berisi "cargo"'], 400);
    }
    $scenario = ($input['scenario'] ?? 'CLEARED') === 'SUSPECT' ? 'SUSPECT' : 'CLEARED';
    $agent = avsecAgentInspect($input['cargo'], $scenario);
    $cargoId = trim((string)($input['cargo_id'] ?? ($input['cargo']['cargo_id'] ?? '')));
    if ($cargoId !== '' && $cargoId !== 'CRG-DEMO') {
        try {
            $db = getDb();
            ensureAvsecDecisionTable($db);
            saveAvsecDecision($db, $cargoId, $agent);
        } catch (Throwable $e) { /* audit opsional saat preview */ }
    }
    jsonResponse(['success' => true, 'agent' => $agent]);
}

jsonResponse(['success' => false, 'message' => 'Aksi tidak dikenal'], 400);
