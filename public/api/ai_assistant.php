<?php
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');

require_once __DIR__ . '/../../app/config/koneksi.php';
require_once __DIR__ . '/../../app/services/ai_provider.php';
require_once __DIR__ . '/../../app/services/ai_upload.php';
require_once __DIR__ . '/../../app/services/local_assistant.php';

function aiJsonResponse(int $status, array $payload): never {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (session_status() === PHP_SESSION_NONE) session_start();
if (empty($_SESSION['login']) || empty($_SESSION['user_id'])) {
    aiJsonResponse(401, ['ok' => false, 'error' => 'Sesi login berakhir. Silakan login kembali.']);
}

hydrateSessionUser($conn);
if (!canUseAiAssistant()) {
    aiJsonResponse(403, ['ok' => false, 'error' => 'AI Assistant hanya dapat diakses Owner UMKM dan Platform Admin.']);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    aiJsonResponse(405, ['ok' => false, 'error' => 'Metode request tidak diizinkan.']);
}

$csrfHeader = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
$csrfSession = (string)($_SESSION['ai_csrf'] ?? '');
if ($csrfSession === '' || $csrfHeader === '' || !hash_equals($csrfSession, $csrfHeader)) {
    aiJsonResponse(419, ['ok' => false, 'error' => 'Token keamanan tidak valid. Muat ulang halaman AI Assistant.']);
}

$contentType = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? ''));
$providerConfig = aiProviderConfig();
$image = null;
$data = [];

if (str_contains($contentType, 'multipart/form-data')) {
    $contentLength = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
    if ($contentLength > 0 && empty($_POST) && empty($_FILES)) {
        aiJsonResponse(413, ['ok' => false, 'error' => 'Upload melebihi batas post_max_size atau upload_max_filesize pada PHP.']);
    }

    $data = [
        'message' => $_POST['message'] ?? '',
        'store_id' => $_POST['store_id'] ?? 0,
    ];

    $historyRaw = (string)($_POST['history'] ?? '[]');
    $decodedHistory = json_decode($historyRaw, true);
    $data['history'] = is_array($decodedHistory) ? $decodedHistory : [];

    try {
        $image = validateAiUploadedImage($_FILES['image'] ?? null, $providerConfig);
    } catch (Throwable $error) {
        aiJsonResponse(422, ['ok' => false, 'error' => aiStringSlice($error->getMessage(), 0, 320)]);
    }
} elseif (str_contains($contentType, 'application/json')) {
    $body = file_get_contents('php://input');
    $data = json_decode($body ?: '', true);
    if (!is_array($data)) {
        aiJsonResponse(400, ['ok' => false, 'error' => 'Payload JSON tidak valid.']);
    }
} else {
    aiJsonResponse(415, ['ok' => false, 'error' => 'Request harus menggunakan application/json atau multipart/form-data.']);
}

$message = trim((string)($data['message'] ?? ''));
if ($message === '' && $image !== null) {
    $message = 'Analisis gambar ini dalam konteks pengelolaan toko. Jelaskan objek yang terlihat, informasi yang dapat dibaca, dan tindakan bisnis yang relevan.';
}
if ($message === '') {
    aiJsonResponse(422, ['ok' => false, 'error' => 'Tulis pertanyaan atau pilih satu gambar untuk dianalisis.']);
}
if (aiStringLength($message) > 2000) {
    aiJsonResponse(422, ['ok' => false, 'error' => 'Pertanyaan maksimal 2.000 karakter.']);
}

$history = is_array($data['history'] ?? null) ? sanitizeAiHistory($data['history']) : [];
$unsafeCategory = detectAiUnsafeRequest($message);
if ($unsafeCategory !== null) {
    aiJsonResponse(200, [
        'ok' => true,
        'answer' => 'Maaf, saya tidak dapat membantu permintaan terkait ' . $unsafeCategory . '. Saya hanya dapat membantu pengelolaan toko, UMKM, stok, transaksi, dan rekomendasi bisnis yang aman serta legal.',
        'blocked' => true,
        'source' => 'local',
        'provider' => 'local',
        'model' => 'D-Stokin Safety Rules',
    ]);
}

if ($image === null && !isAiBusinessScope($message, !empty($history))) {
    aiJsonResponse(200, [
        'ok' => true,
        'answer' => 'Pertanyaan tersebut berada di luar ruang lingkup D-Stokin AI Assistant. Silakan tanyakan tentang toko, UMKM, stok barang, transaksi, restock, pemasaran, atau rekomendasi operasional bisnis.',
        'blocked' => true,
        'source' => 'local',
        'provider' => 'local',
        'model' => 'D-Stokin Scope Rules',
    ]);
}

$now = time();
$maxRequests = max(2, min(30, (int)envValue('AI_RATE_LIMIT_PER_MINUTE', '10')));
$requests = array_values(array_filter(
    $_SESSION['ai_request_times'] ?? [],
    static fn($timestamp): bool => is_int($timestamp) && $timestamp > $now - 60
));
if (count($requests) >= $maxRequests) {
    aiJsonResponse(429, ['ok' => false, 'error' => 'Terlalu banyak permintaan. Coba lagi setelah satu menit.']);
}
$requests[] = $now;
$_SESSION['ai_request_times'] = $requests;

if (isSuperAdmin()) {
    $storeId = (int)($data['store_id'] ?? 0);
    if ($storeId <= 0) {
        aiJsonResponse(422, ['ok' => false, 'error' => 'Platform Admin harus memilih toko terlebih dahulu.']);
    }
} else {
    $storeId = (int)(currentStoreId() ?? 0);
}

if ($storeId <= 0) {
    aiJsonResponse(422, ['ok' => false, 'error' => 'Akun ini belum terhubung ke toko yang valid.']);
}
$store = getAiStore($conn, $storeId);
if (!$store) {
    aiJsonResponse(404, ['ok' => false, 'error' => 'Toko tidak ditemukan atau tidak aktif.']);
}

try {
    $context = buildStoreAiContext($conn, $storeId, $message);
    $localResult = $image === null ? tryLocalAssistant($context, $message, $history) : null;

    if ($image === null && $providerConfig['local_first'] && $localResult !== null) {
        aiJsonResponse(200, [
            'ok' => true,
            'answer' => $localResult['answer'],
            'store' => $store['nama_toko'],
            'source' => 'local',
            'provider' => 'local',
            'model' => $localResult['model'],
            'intent' => $localResult['intent'],
        ]);
    }

    if ($image !== null && !aiProviderIsConfigured($providerConfig)) {
        aiJsonResponse(422, [
            'ok' => false,
            'error' => 'Analisis gambar memerlukan provider eksternal vision. Pastikan AI_API_KEY terisi, AI_ENABLED=true, AI_LOCAL_ONLY=false, dan AI_VISION_ENABLED=true.',
        ]);
    }

    if (aiProviderIsConfigured($providerConfig)) {
        session_write_close();
        try {
            $result = callExternalAiAssistant($context, $message, $history, $image);

            if ($image === null && localAiShouldReplaceExternalAnswer($localResult, (string)$result['answer'], $context)) {
                aiJsonResponse(200, [
                    'ok' => true,
                    'answer' => $localResult['answer'],
                    'store' => $store['nama_toko'],
                    'source' => 'local-quality-fallback',
                    'provider' => 'local',
                    'model' => $localResult['model'],
                    'intent' => $localResult['intent'],
                    'fallback_reason' => 'Provider eksternal tidak memberikan rekomendasi kategori untuk toko baru.',
                ]);
            }

            aiJsonResponse(200, [
                'ok' => true,
                'answer' => $result['answer'],
                'store' => $store['nama_toko'],
                'source' => 'external',
                'provider' => $result['provider'],
                'model' => $result['model'],
                'image_analyzed' => $image !== null,
            ]);
        } catch (Throwable $providerError) {
            error_log('[D-Stokin External AI] ' . $providerError->getMessage());
            if ($image !== null) {
                aiJsonResponse(502, [
                    'ok' => false,
                    'error' => 'Analisis gambar gagal: ' . aiStringSlice($providerError->getMessage(), 0, 420),
                ]);
            }
            if (!$providerConfig['local_fallback']) throw $providerError;
        }
    }

    if ($localResult !== null) {
        aiJsonResponse(200, [
            'ok' => true,
            'answer' => $localResult['answer'],
            'store' => $store['nama_toko'],
            'source' => 'local',
            'provider' => 'local',
            'model' => $localResult['model'],
            'intent' => $localResult['intent'],
        ]);
    }

    $fallback = localAssistantUnavailableMessage();
    aiJsonResponse(200, [
        'ok' => true,
        'answer' => $fallback['answer'],
        'store' => $store['nama_toko'],
        'source' => 'local-fallback',
        'provider' => 'local',
        'model' => $fallback['model'],
        'intent' => $fallback['intent'],
    ]);
} catch (Throwable $error) {
    error_log('[D-Stokin AI Assistant] ' . $error->getMessage());
    aiJsonResponse(502, [
        'ok' => false,
        'error' => 'AI Assistant gagal memproses permintaan. Periksa log server dan konfigurasi .env.',
    ]);
}
