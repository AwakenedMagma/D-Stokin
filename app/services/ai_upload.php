<?php
/**
 * Validasi upload gambar untuk AI Assistant.
 * File tidak disimpan permanen. Backend hanya membaca temporary upload,
 * mengubahnya menjadi data URL, lalu mengirimkannya ke provider vision.
 */

function aiParseAllowedImageTypes(string $value): array {
    $default = ['image/jpeg', 'image/png', 'image/webp'];
    $types = array_values(array_unique(array_filter(array_map(
        static fn(string $type): string => strtolower(trim($type)),
        explode(',', $value)
    ))));

    $allowed = array_values(array_intersect($types, $default));
    return $allowed ?: $default;
}

function aiImageUploadConfig(array $providerConfig): array {
    $maxMb = max(0.5, min(3.0, (float)envValue('AI_MAX_IMAGE_SIZE_MB', '2')));
    $maxPixels = max(1_000_000, min(33_177_600, (int)envValue('AI_MAX_IMAGE_PIXELS', '20000000')));
    $allowedTypes = aiParseAllowedImageTypes((string)envValue(
        'AI_ALLOWED_IMAGE_TYPES',
        'image/jpeg,image/png,image/webp'
    ));

    return [
        'enabled' => !empty($providerConfig['vision_enabled']),
        'max_bytes' => (int)floor($maxMb * 1024 * 1024),
        'max_mb' => $maxMb,
        'max_pixels' => $maxPixels,
        'allowed_types' => $allowedTypes,
    ];
}

function aiUploadErrorMessage(int $code): string {
    return match ($code) {
        UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Ukuran gambar melebihi batas upload server.',
        UPLOAD_ERR_PARTIAL => 'Upload gambar tidak selesai. Silakan coba lagi.',
        UPLOAD_ERR_NO_TMP_DIR => 'Folder temporary upload tidak tersedia di server.',
        UPLOAD_ERR_CANT_WRITE => 'Server gagal menulis file temporary.',
        UPLOAD_ERR_EXTENSION => 'Upload gambar dihentikan oleh ekstensi PHP.',
        default => 'Gambar gagal diunggah.',
    };
}

function validateAiUploadedImage(?array $file, array $providerConfig): ?array {
    if ($file === null || (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    $uploadConfig = aiImageUploadConfig($providerConfig);
    if (!$uploadConfig['enabled']) {
        throw new InvalidArgumentException('Fitur analisis gambar dinonaktifkan. Aktifkan AI_VISION_ENABLED pada .env.');
    }

    $error = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($error !== UPLOAD_ERR_OK) {
        throw new InvalidArgumentException(aiUploadErrorMessage($error));
    }

    $tmpPath = (string)($file['tmp_name'] ?? '');
    $size = (int)($file['size'] ?? 0);
    if ($tmpPath === '' || !is_file($tmpPath) || !is_readable($tmpPath)) {
        throw new InvalidArgumentException('File gambar temporary tidak dapat dibaca.');
    }
    if ($size <= 0) {
        throw new InvalidArgumentException('File gambar kosong.');
    }
    if ($size > $uploadConfig['max_bytes']) {
        throw new InvalidArgumentException(
            'Ukuran gambar maksimal ' . rtrim(rtrim(number_format($uploadConfig['max_mb'], 1, '.', ''), '0'), '.') . ' MB.'
        );
    }

    $mime = '';
    if (class_exists('finfo')) {
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = strtolower((string)$finfo->file($tmpPath));
    } elseif (function_exists('mime_content_type')) {
        $mime = strtolower((string)mime_content_type($tmpPath));
    }

    if (!in_array($mime, $uploadConfig['allowed_types'], true)) {
        throw new InvalidArgumentException('Format gambar harus JPG, PNG, atau WebP.');
    }

    $imageInfo = @getimagesize($tmpPath);
    if ($imageInfo === false) {
        throw new InvalidArgumentException('File yang dipilih bukan gambar yang valid.');
    }

    $width = (int)($imageInfo[0] ?? 0);
    $height = (int)($imageInfo[1] ?? 0);
    $detectedMime = strtolower((string)($imageInfo['mime'] ?? ''));
    if ($width <= 0 || $height <= 0 || $detectedMime !== $mime) {
        throw new InvalidArgumentException('Struktur atau tipe gambar tidak valid.');
    }

    $pixels = (float)$width * (float)$height;
    if ($pixels > $uploadConfig['max_pixels']) {
        throw new InvalidArgumentException('Resolusi gambar terlalu besar. Gunakan gambar dengan resolusi lebih rendah.');
    }

    $binary = file_get_contents($tmpPath);
    if ($binary === false || $binary === '') {
        throw new RuntimeException('Server gagal membaca isi gambar.');
    }

    $dataUrl = 'data:' . $mime . ';base64,' . base64_encode($binary);
    // Groq membatasi request dengan gambar base64 hingga 4 MB. Sisakan ruang untuk prompt dan snapshot toko.
    if (strlen($dataUrl) > 3_200_000) {
        throw new InvalidArgumentException('Gambar masih terlalu besar setelah dikodekan. Kompres atau perkecil gambar.');
    }

    $safeName = basename((string)($file['name'] ?? 'gambar'));
    $safeName = preg_replace('/[^A-Za-z0-9._ -]/u', '_', $safeName) ?: 'gambar';

    return [
        'data_url' => $dataUrl,
        'mime' => $mime,
        'size' => $size,
        'width' => $width,
        'height' => $height,
        'name' => aiStringSlice($safeName, 0, 120),
    ];
}
