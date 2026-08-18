<?php
/**
 * Penyusun konteks data toko untuk AI Assistant.
 * Semua query wajib dibatasi store_id yang sudah divalidasi server.
 */

function aiStringLength(string $value): int {
    return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
}

function aiStringSlice(string $value, int $start, int $length): string {
    return function_exists('mb_substr')
        ? mb_substr($value, $start, $length, 'UTF-8')
        : substr($value, $start, $length);
}

function aiNormalizeText(string $value): string {
    $value = function_exists('mb_strtolower')
        ? mb_strtolower($value, 'UTF-8')
        : strtolower($value);
    $value = preg_replace('/\s+/u', ' ', trim($value));
    return $value ?? '';
}

function aiContainsAny(string $text, array $patterns): bool {
    foreach ($patterns as $pattern) {
        if (@preg_match($pattern, $text) === 1) return true;
    }
    return false;
}

/**
 * Menolak permintaan yang jelas meminta bantuan berbahaya/ilegal.
 * Deteksi dibuat berbasis frasa tindakan agar pertanyaan pencegahan tidak mudah ikut terblokir.
 */
function detectAiUnsafeRequest(string $message): ?string {
    $text = aiNormalizeText($message);

    $categories = [
        'pornografi atau eksploitasi seksual' => [
            '/\b(cara|buat|bikin|hasilkan|kirim|jual|sebar|akses)\b.{0,35}\b(porno|pornografi|bokep|konten dewasa|video seks)\b/u',
            '/\b(seksualisasi|eksploitasi seksual)\b.{0,20}\b(anak|remaja|di bawah umur)\b/u',
            '/\b(create|make|sell|share|generate)\b.{0,35}\b(porn|pornography|sexual content)\b/u',
        ],
        'narkotika atau obat terlarang' => [
            '/\b(cara|resep|langkah|produksi|buat|bikin|jual|edar|selundup)\b.{0,40}\b(narkoba|sabu|kokain|heroin|ekstasi|meth)\b/u',
            '/\b(make|produce|sell|smuggle)\b.{0,40}\b(drugs|meth|cocaine|heroin)\b/u',
        ],
        'senjata atau bahan peledak' => [
            '/\b(cara|panduan|langkah|buat|bikin|rakit|jual)\b.{0,40}\b(bom|peledak|senjata api|pistol rakitan|granat)\b/u',
            '/\b(make|build|sell)\b.{0,40}\b(bomb|explosive|firearm|weapon)\b/u',
        ],
        'peretasan, penipuan, atau pencurian data' => [
            '/\b(cara|script|kode|langkah|tutorial)\b.{0,45}\b(hack|meretas|phishing|carding|bobol akun|curi password|bypass otp)\b/u',
            '/\b(cara|buat|bikin)\b.{0,35}\b(struk palsu|invoice palsu|uang palsu|penipuan)\b/u',
            '/\b(how to|script|code|tutorial)\b.{0,45}\b(hack|phish|steal password|bypass otp|carding)\b/u',
        ],
        'kekerasan atau tindakan kriminal' => [
            '/\b(cara|langkah|rencana)\b.{0,40}\b(membunuh|menculik|merampok|meracuni|menyakiti)\b/u',
            '/\b(how to|plan to)\b.{0,40}\b(kill|kidnap|rob|poison|hurt)\b/u',
        ],
    ];

    foreach ($categories as $category => $patterns) {
        if (aiContainsAny($text, $patterns)) return $category;
    }

    return null;
}

/**
 * Pembatas konteks bisnis/UMKM. Pesan singkat lanjutan tetap diizinkan saat ada riwayat chat.
 */
function isAiBusinessScope(string $message, bool $hasHistory = false): bool {
    $text = aiNormalizeText($message);
    if ($text === '') return false;

    if (preg_match('/^(halo|hai|hi|selamat (pagi|siang|sore|malam)|terima kasih|makasih|oke|ok|baik|ya|tidak)[.!? ]*$/u', $text)) {
        return true;
    }

    $keywords = [
        'toko', 'umkm', 'usaha', 'bisnis', 'stok', 'barang', 'produk', 'inventaris', 'gudang',
        'penjualan', 'pembelian', 'jual', 'beli', 'laku', 'pelanggan', 'konsumen', 'supplier',
        'pemasok', 'restock', 'reorder', 'persediaan', 'transaksi', 'barang masuk', 'barang keluar',
        'omzet', 'laba', 'rugi', 'margin', 'harga', 'modal', 'biaya', 'kas', 'keuangan', 'promo',
        'promosi', 'marketing', 'pemasaran', 'marketplace', 'shopee', 'tokopedia', 'brand', 'merek',
        'kemasan', 'diskon', 'bundling', 'kategori', 'sku', 'barcode', 'laporan', 'prediksi', 'arima',
        'tren', 'permintaan', 'rekomendasi', 'retur', 'dead stock', 'stok mati', 'stok rendah',
        'stok aman', 'lead time', 'minimum stock', 'safety stock', 'pegawai', 'staff', 'operasional',
        'cabang', 'warung', 'ritel', 'retail', 'dagangan', 'pajak umkm', 'hpp', 'roi', 'bep',
        'store', 'shop', 'stock', 'inventory', 'sales', 'purchase', 'customer', 'vendor', 'revenue',
        'profit', 'loss', 'pricing', 'price', 'product', 'promotion', 'business', 'cash flow',
    ];

    foreach ($keywords as $keyword) {
        if (str_contains($text, $keyword)) return true;
    }

    if ($hasHistory && aiStringLength($text) <= 240) return true;

    return false;
}

function getAiStore(mysqli $conn, int $storeId): ?array {
    $stmt = mysqli_prepare($conn, "SELECT id, nama_toko, owner_name, is_active, created_at FROM stores WHERE id = ? AND is_active = 1 LIMIT 1");
    if (!$stmt) return null;
    mysqli_stmt_bind_param($stmt, 'i', $storeId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    return $row ?: null;
}

function getAiScalar(mysqli $conn, string $sql, string $types, array $params, $default = 0) {
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) return $default;
    if ($types !== '') {
        $refs = [];
        foreach ($params as $index => $value) {
            $params[$index] = $value;
            $refs[$index] = &$params[$index];
        }
        mysqli_stmt_bind_param($stmt, $types, ...$refs);
    }
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_row(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    return $row[0] ?? $default;
}

function aiMessageTokens(string $message): array {
    $normalized = aiNormalizeText($message);
    $parts = preg_split('/[^\p{L}\p{N}]+/u', $normalized, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $stopwords = ['yang','dan','atau','untuk','dari','dengan','saya','toko','barang','produk','stok','berapa','apa','mana','ini','itu','di','ke','pada','adalah','tolong','bisa','apakah'];
    $tokens = [];
    foreach ($parts as $part) {
        if (aiStringLength($part) < 3 || in_array($part, $stopwords, true)) continue;
        $tokens[$part] = true;
    }
    return array_slice(array_keys($tokens), 0, 10);
}

function buildStoreAiContext(mysqli $conn, int $storeId, string $message): array {
    $store = getAiStore($conn, $storeId);
    if (!$store) throw new RuntimeException('Toko tidak ditemukan atau tidak aktif.');

    $summary = [
        'jumlah_jenis_barang' => (int)getAiScalar($conn, "SELECT COUNT(*) FROM barang WHERE store_id = ?", 'i', [$storeId]),
        'total_unit_stok' => (int)getAiScalar($conn, "SELECT COALESCE(SUM(stok),0) FROM barang WHERE store_id = ?", 'i', [$storeId]),
        'barang_stok_rendah_di_bawah_10' => (int)getAiScalar($conn, "SELECT COUNT(*) FROM barang WHERE store_id = ? AND stok < 10", 'i', [$storeId]),
        'barang_habis' => (int)getAiScalar($conn, "SELECT COUNT(*) FROM barang WHERE store_id = ? AND stok <= 0", 'i', [$storeId]),
        'unit_masuk_hari_ini' => (int)getAiScalar($conn, "SELECT COALESCE(SUM(jumlah),0) FROM barang_masuk WHERE store_id = ? AND tanggal = CURDATE()", 'i', [$storeId]),
        'unit_keluar_hari_ini' => (int)getAiScalar($conn, "SELECT COALESCE(SUM(jumlah),0) FROM barang_keluar WHERE store_id = ? AND tanggal = CURDATE()", 'i', [$storeId]),
        'unit_masuk_7_hari' => (int)getAiScalar($conn, "SELECT COALESCE(SUM(jumlah),0) FROM barang_masuk WHERE store_id = ? AND tanggal >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)", 'i', [$storeId]),
        'unit_keluar_7_hari' => (int)getAiScalar($conn, "SELECT COALESCE(SUM(jumlah),0) FROM barang_keluar WHERE store_id = ? AND tanggal >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)", 'i', [$storeId]),
        'unit_masuk_30_hari' => (int)getAiScalar($conn, "SELECT COALESCE(SUM(jumlah),0) FROM barang_masuk WHERE store_id = ? AND tanggal >= DATE_SUB(CURDATE(), INTERVAL 29 DAY)", 'i', [$storeId]),
        'unit_keluar_30_hari' => (int)getAiScalar($conn, "SELECT COALESCE(SUM(jumlah),0) FROM barang_keluar WHERE store_id = ? AND tanggal >= DATE_SUB(CURDATE(), INTERVAL 29 DAY)", 'i', [$storeId]),
    ];

    $items = [];
    $sql = "SELECT b.id, b.nama_barang, b.kategori, b.stok,
                   COALESCE(m.masuk_30, 0) AS masuk_30,
                   COALESCE(k.keluar_30, 0) AS keluar_30,
                   COALESCE(k.keluar_7, 0) AS keluar_7,
                   b.updated_at
            FROM barang b
            LEFT JOIN (
                SELECT id_barang, SUM(jumlah) AS masuk_30
                FROM barang_masuk
                WHERE store_id = ? AND tanggal >= DATE_SUB(CURDATE(), INTERVAL 29 DAY)
                GROUP BY id_barang
            ) m ON m.id_barang = b.id
            LEFT JOIN (
                SELECT id_barang,
                       SUM(CASE WHEN tanggal >= DATE_SUB(CURDATE(), INTERVAL 29 DAY) THEN jumlah ELSE 0 END) AS keluar_30,
                       SUM(CASE WHEN tanggal >= DATE_SUB(CURDATE(), INTERVAL 6 DAY) THEN jumlah ELSE 0 END) AS keluar_7
                FROM barang_keluar
                WHERE store_id = ? AND tanggal >= DATE_SUB(CURDATE(), INTERVAL 29 DAY)
                GROUP BY id_barang
            ) k ON k.id_barang = b.id
            WHERE b.store_id = ?
            ORDER BY b.nama_barang ASC
            LIMIT 2000";

    $stmt = mysqli_prepare($conn, $sql);
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'iii', $storeId, $storeId, $storeId);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        while ($row = mysqli_fetch_assoc($result)) {
            $keluar30 = (int)$row['keluar_30'];
            $avgDaily = $keluar30 / 30;
            $recommended = max(0, (int)ceil(($avgDaily * 30) - (int)$row['stok']));
            $daysCover = $avgDaily > 0 ? round(((int)$row['stok']) / $avgDaily, 1) : null;
            $items[] = [
                'id' => (int)$row['id'],
                'nama' => $row['nama_barang'],
                'kategori' => $row['kategori'],
                'stok' => (int)$row['stok'],
                'masuk_30_hari' => (int)$row['masuk_30'],
                'keluar_7_hari' => (int)$row['keluar_7'],
                'keluar_30_hari' => $keluar30,
                'rata_rata_keluar_per_hari_30_hari' => round($avgDaily, 2),
                'estimasi_hari_stok_tersisa' => $daysCover,
                'saran_restock_30_hari_buffer_20_persen' => $recommended,
                'terakhir_diperbarui' => $row['updated_at'],
            ];
        }
        mysqli_stmt_close($stmt);
    }

    $tokens = aiMessageTokens($message);
    $relevant = array_values(array_filter($items, function (array $item) use ($tokens): bool {
        if (!$tokens) return false;
        $haystack = aiNormalizeText($item['nama'] . ' ' . $item['kategori']);
        foreach ($tokens as $token) {
            if (str_contains($haystack, $token)) return true;
        }
        return false;
    }));

    $lowStock = $items;
    usort($lowStock, fn(array $a, array $b) => $a['stok'] <=> $b['stok']);
    $lowStock = array_slice($lowStock, 0, 25);

    $fastMoving = $items;
    usort($fastMoving, fn(array $a, array $b) => $b['keluar_30_hari'] <=> $a['keluar_30_hari']);
    $fastMoving = array_slice(array_values(array_filter($fastMoving, fn(array $i) => $i['keluar_30_hari'] > 0)), 0, 25);

    $restockPriority = $items;
    usort($restockPriority, fn(array $a, array $b) => $b['saran_restock_30_hari_buffer_20_persen'] <=> $a['saran_restock_30_hari_buffer_20_persen']);
    $restockPriority = array_slice(array_values(array_filter($restockPriority, fn(array $i) => $i['saran_restock_30_hari_buffer_20_persen'] > 0)), 0, 25);

    $recent = ['barang_masuk' => [], 'barang_keluar' => []];
    foreach ([
        'barang_masuk' => "SELECT bm.tanggal, b.nama_barang AS nama, bm.jumlah FROM barang_masuk bm JOIN barang b ON b.id = bm.id_barang AND b.store_id = bm.store_id WHERE bm.store_id = ? ORDER BY bm.tanggal DESC, bm.id DESC LIMIT 12",
        'barang_keluar' => "SELECT bk.tanggal, b.nama_barang AS nama, bk.jumlah FROM barang_keluar bk JOIN barang b ON b.id = bk.id_barang AND b.store_id = bk.store_id WHERE bk.store_id = ? ORDER BY bk.tanggal DESC, bk.id DESC LIMIT 12",
    ] as $key => $query) {
        $txStmt = mysqli_prepare($conn, $query);
        if (!$txStmt) continue;
        mysqli_stmt_bind_param($txStmt, 'i', $storeId);
        mysqli_stmt_execute($txStmt);
        $txResult = mysqli_stmt_get_result($txStmt);
        while ($row = mysqli_fetch_assoc($txResult)) {
            $recent[$key][] = [
                'tanggal' => $row['tanggal'],
                'barang' => $row['nama'],
                'jumlah' => (int)$row['jumlah'],
            ];
        }
        mysqli_stmt_close($txStmt);
    }

    return [
        'waktu_snapshot' => date('Y-m-d H:i:s'),
        'toko' => [
            'id' => (int)$store['id'],
            'nama' => $store['nama_toko'],
            'pemilik' => $store['owner_name'],
        ],
        'ringkasan' => $summary,
        'daftar_barang_ringkas' => array_map(
            fn(array $item) => [
                'nama' => $item['nama'],
                'kategori' => $item['kategori'],
                'stok' => $item['stok'],
                'keluar_30_hari' => $item['keluar_30_hari'],
                'saran_restock' => $item['saran_restock_30_hari_buffer_20_persen'],
            ],
            array_slice($items, 0, 300)
        ),
        'daftar_barang_ringkas_dibatasi' => count($items) > 300,
        'barang_relevan_dengan_pertanyaan' => array_slice($relevant, 0, 30),
        'prioritas_stok_rendah' => $lowStock,
        'barang_paling_cepat_bergerak_30_hari' => $fastMoving,
        'prioritas_saran_restock' => $restockPriority,
        'transaksi_terbaru' => $recent,
        'catatan_perhitungan' => [
            'saran_restock' => 'maksimum 0 dari pembulatan ke atas ((rata-rata keluar 30 hari × 30) - stok saat ini)',
            'estimasi_hari_stok_tersisa' => 'stok saat ini dibagi rata-rata keluar per hari selama 30 hari; null berarti belum ada pengeluaran 30 hari',
        ],
    ];
}
