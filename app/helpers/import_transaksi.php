<?php
/**
 * Helper impor riwayat barang masuk dan barang keluar D-Stokin.
 *
 * Format template (6 kolom):
 * BARANG MASUK,,,BARANG KELUAR,,
 * SKU,Jumlah,Tanggal,SKU,Jumlah,Tanggal
 *
 * Tanggal menerima d-m-yyyy, dd-mm-yyyy, d/m/yyyy, atau dd/mm/yyyy dan jumlah wajib bilangan bulat positif.
 */

function dstokinNormalizeSku(string $sku): string
{
    return strtoupper(trim($sku));
}

function dstokinNormalizeHeader(string $value): string
{
    $value = preg_replace('/^\xEF\xBB\xBF/', '', trim($value));
    $value = strtolower($value);
    $value = preg_replace('/\s+/', ' ', $value);
    return trim($value);
}

function dstokinParseDate(string $value): ?string
{
    // Excel sering mengubah 12/07/2026 menjadi 12/7/2026 ketika CSV dibuka.
    // Karena itu hari dan bulan menerima 1 atau 2 digit, sementara tahun tetap 4 digit.
    $value = trim($value);
    $value = ltrim($value, "'");

    // Separator harus konsisten dalam satu tanggal.
    if (!preg_match('/^(\d{1,2})([-\/])(\d{1,2})\2(\d{4})$/', $value, $matches)) {
        return null;
    }

    $day = (int)$matches[1];
    $month = (int)$matches[3];
    $year = (int)$matches[4];

    if (!checkdate($month, $day, $year)) {
        return null;
    }

    $date = DateTime::createFromFormat('!Y-n-j', $year . '-' . $month . '-' . $day);
    if (!$date) {
        return null;
    }

    $today = new DateTime('today');
    if ($date > $today) {
        return null;
    }

    return $date->format('Y-m-d');
}

function dstokinParsePositiveInteger(string $value): ?int
{
    $value = trim($value);
    if ($value === '' || !preg_match('/^[0-9]+$/', $value)) {
        return null;
    }

    // Kolom database memakai INT signed. Tolak angka yang akan melampaui batas
    // agar MySQL tidak memotong nilai secara diam-diam.
    if (strlen($value) > 10 || (strlen($value) === 10 && strcmp($value, '2147483647') > 0)) {
        return null;
    }

    $quantity = (int)$value;
    return $quantity > 0 ? $quantity : null;
}

function dstokinXlsxColumnIndex(string $cellRef): int
{
    $letters = preg_replace('/[^A-Z]/', '', strtoupper($cellRef));
    $index = 0;
    for ($i = 0; $i < strlen($letters); $i++) {
        $index = $index * 26 + (ord($letters[$i]) - 64);
    }
    return max(1, $index) - 1;
}

function dstokinXmlMainChildren(SimpleXMLElement $xml): SimpleXMLElement
{
    $namespaces = $xml->getNamespaces(true);
    $uri = $namespaces[''] ?? $namespaces['x'] ?? null;
    if ($uri === null && !empty($namespaces)) {
        $uri = reset($namespaces);
    }
    return $uri ? $xml->children($uri) : $xml;
}

function dstokinParseSharedStrings(SimpleXMLElement $xml): array
{
    $strings = [];
    $root = dstokinXmlMainChildren($xml);
    foreach ($root->si as $si) {
        $siMain = dstokinXmlMainChildren($si);
        $text = '';
        if (isset($siMain->t)) {
            $text = (string)$siMain->t;
        } else {
            foreach ($siMain->r as $run) {
                $runMain = dstokinXmlMainChildren($run);
                $text .= (string)($runMain->t ?? '');
            }
        }
        $strings[] = $text;
    }
    return $strings;
}

function dstokinParseXlsxRows(string $path): array
{
    if (!class_exists('ZipArchive')) {
        throw new RuntimeException('Ekstensi PHP ZipArchive belum aktif. Gunakan file CSV atau aktifkan ekstensi zip.');
    }
    if (!function_exists('simplexml_load_string')) {
        throw new RuntimeException('Ekstensi PHP SimpleXML belum aktif. Gunakan file CSV atau aktifkan SimpleXML.');
    }

    $zip = new ZipArchive();
    if ($zip->open($path) !== true) {
        throw new RuntimeException('File Excel tidak dapat dibuka.');
    }

    $sharedStrings = [];
    $sharedXml = $zip->getFromName('xl/sharedStrings.xml');
    if ($sharedXml !== false) {
        $shared = simplexml_load_string($sharedXml);
        if ($shared !== false) {
            $sharedStrings = dstokinParseSharedStrings($shared);
        }
    }

    $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
    $zip->close();
    if ($sheetXml === false) {
        throw new RuntimeException('Sheet pertama tidak ditemukan di file Excel.');
    }

    $xml = simplexml_load_string($sheetXml);
    if ($xml === false) {
        throw new RuntimeException('Isi file Excel tidak valid.');
    }
    $worksheet = dstokinXmlMainChildren($xml);
    if (!isset($worksheet->sheetData)) {
        throw new RuntimeException('Isi sheet Excel tidak valid.');
    }

    $rows = [];
    foreach ($worksheet->sheetData->row as $row) {
        $rowMain = dstokinXmlMainChildren($row);
        $cells = [];
        foreach ($rowMain->c as $cell) {
            $attr = $cell->attributes();
            $ref = isset($attr['r']) ? (string)$attr['r'] : '';
            $type = isset($attr['t']) ? (string)$attr['t'] : '';
            $idx = $ref !== '' ? dstokinXlsxColumnIndex($ref) : count($cells);
            $cellMain = dstokinXmlMainChildren($cell);

            if ($type === 's') {
                $valueIndex = (int)($cellMain->v ?? 0);
                $value = $sharedStrings[$valueIndex] ?? '';
            } elseif ($type === 'inlineStr') {
                $value = '';
                if (isset($cellMain->is)) {
                    $inlineMain = dstokinXmlMainChildren($cellMain->is);
                    if (isset($inlineMain->t)) {
                        $value = (string)$inlineMain->t;
                    } else {
                        foreach ($inlineMain->r as $run) {
                            $runMain = dstokinXmlMainChildren($run);
                            $value .= (string)($runMain->t ?? '');
                        }
                    }
                }
            } else {
                $value = (string)($cellMain->v ?? '');
            }
            $cells[$idx] = trim($value);
        }

        if (!empty($cells)) {
            ksort($cells);
            $max = max(5, max(array_keys($cells)));
            $normalized = [];
            for ($i = 0; $i <= $max; $i++) {
                $normalized[] = $cells[$i] ?? '';
            }
            $rows[] = $normalized;
        }
    }

    return $rows;
}

function dstokinDetectCsvDelimiter(string $path): string
{
    $handle = fopen($path, 'r');
    if ($handle === false) {
        throw new RuntimeException('File CSV tidak dapat dibaca.');
    }
    $firstLine = fgets($handle);
    fclose($handle);

    if ($firstLine === false) {
        return ',';
    }

    $delimiters = [',', ';', "\t"];
    $best = ',';
    $bestCount = 0;
    foreach ($delimiters as $delimiter) {
        $count = count(str_getcsv($firstLine, $delimiter));
        if ($count > $bestCount) {
            $bestCount = $count;
            $best = $delimiter;
        }
    }
    return $best;
}

function dstokinReadUploadedRows(string $path, string $extension): array
{
    if ($extension === 'xlsx') {
        return dstokinParseXlsxRows($path);
    }

    $delimiter = dstokinDetectCsvDelimiter($path);
    $handle = fopen($path, 'r');
    if ($handle === false) {
        throw new RuntimeException('File CSV tidak dapat dibaca.');
    }

    $rows = [];
    while (($row = fgetcsv($handle, 0, $delimiter)) !== false) {
        $rows[] = array_map(static fn($value) => trim((string)$value), $row);
    }
    fclose($handle);
    return $rows;
}

function dstokinFindHeaderRow(array $rows): ?int
{
    $expected = ['sku', 'jumlah', 'tanggal', 'sku', 'jumlah', 'tanggal'];
    foreach (array_slice($rows, 0, 4, true) as $index => $row) {
        $normalized = [];
        for ($i = 0; $i < 6; $i++) {
            $normalized[] = dstokinNormalizeHeader((string)($row[$i] ?? ''));
        }
        if ($normalized === $expected) {
            return (int)$index;
        }
    }
    return null;
}

function dstokinLoadProductMap(mysqli $conn, int $storeId): array
{
    $products = [];
    $stmt = mysqli_prepare($conn, 'SELECT id, sku, nama_barang, stok FROM barang WHERE store_id = ? ORDER BY sku ASC');
    if (!$stmt) {
        throw new RuntimeException('Gagal membaca master barang.');
    }
    mysqli_stmt_bind_param($stmt, 'i', $storeId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($result)) {
        $products[dstokinNormalizeSku((string)$row['sku'])] = [
            'id' => (int)$row['id'],
            'sku' => (string)$row['sku'],
            'nama_barang' => (string)$row['nama_barang'],
            'stok' => (int)$row['stok'],
        ];
    }
    mysqli_stmt_close($stmt);
    return $products;
}

function dstokinValidateImportRows(array $rows, array $products, int $storeId): array
{
    $headerIndex = dstokinFindHeaderRow($rows);
    if ($headerIndex === null) {
        return [
            'candidates' => [],
            'errors' => ['Header template tidak sesuai. Gunakan template resmi dengan kolom SKU, Jumlah, Tanggal untuk Barang Masuk dan Barang Keluar.'],
        ];
    }

    $candidates = [];
    $errors = [];
    $dataRows = array_slice($rows, $headerIndex + 1, null, true);

    foreach ($dataRows as $zeroBasedIndex => $rawRow) {
        $lineNumber = $zeroBasedIndex + 1;
        $extraColumns = array_slice($rawRow, 6);
        if (count(array_filter($extraColumns, static fn($value) => trim((string)$value) !== '')) > 0) {
            $errors[] = "Baris {$lineNumber}: terdapat kolom tambahan. Jangan mengubah susunan enam kolom template.";
            continue;
        }
        $row = array_pad(array_slice($rawRow, 0, 6), 6, '');
        $row = array_map(static fn($value) => trim((string)$value), $row);

        if (count(array_filter($row, static fn($value) => $value !== '')) === 0) {
            continue;
        }

        $sides = [
            ['type' => 'masuk', 'label' => 'Barang Masuk', 'offset' => 0],
            ['type' => 'keluar', 'label' => 'Barang Keluar', 'offset' => 3],
        ];

        foreach ($sides as $side) {
            $skuRaw = $row[$side['offset']] ?? '';
            $quantityRaw = $row[$side['offset'] + 1] ?? '';
            $dateRaw = $row[$side['offset'] + 2] ?? '';
            $filled = array_filter([$skuRaw, $quantityRaw, $dateRaw], static fn($value) => $value !== '');

            if (count($filled) === 0) {
                continue;
            }

            if (count($filled) !== 3) {
                $errors[] = "Baris {$lineNumber} bagian {$side['label']}: SKU, Jumlah, dan Tanggal wajib diisi lengkap.";
                continue;
            }

            $sku = dstokinNormalizeSku($skuRaw);
            if (!preg_match('/^[A-Z0-9][A-Z0-9._-]{0,99}$/', $sku)) {
                $errors[] = "Baris {$lineNumber} bagian {$side['label']}: SKU '{$skuRaw}' tidak valid. Gunakan huruf/angka tanpa spasi; tanda -, _, dan . diperbolehkan.";
                continue;
            }

            if (!isset($products[$sku])) {
                $errors[] = "Baris {$lineNumber}: kode SKU ({$sku}) tidak ditemukan / belum terdaftar. Daftarkan barang terlebih dahulu atau periksa kembali penulisan SKU.";
                continue;
            }

            $quantity = dstokinParsePositiveInteger($quantityRaw);
            if ($quantity === null) {
                $errors[] = "Baris {$lineNumber} bagian {$side['label']}: Jumlah '{$quantityRaw}' tidak valid. Masukkan angka bulat 1-2147483647 tanpa titik, koma, spasi, atau huruf.";
                continue;
            }

            $date = dstokinParseDate($dateRaw);
            if ($date === null) {
                $errors[] = "Baris {$lineNumber} bagian {$side['label']}: Tanggal '{$dateRaw}' tidak valid. Gunakan format d-m-yyyy, dd-mm-yyyy, d/m/yyyy, atau dd/mm/yyyy dan jangan memakai tanggal masa depan.";
                continue;
            }

            $hash = hash('sha256', implode('|', [$storeId, $side['type'], $products[$sku]['id'], $date, $quantity]));
            $candidates[] = [
                'line' => $lineNumber,
                'type' => $side['type'],
                'store_id' => $storeId,
                'product_id' => $products[$sku]['id'],
                'sku' => $sku,
                'product_name' => $products[$sku]['nama_barang'],
                'date' => $date,
                'quantity' => $quantity,
                'hash' => $hash,
            ];
        }
    }

    if (empty($candidates) && empty($errors)) {
        $errors[] = 'Tidak ada data transaksi yang dapat diimpor. Isi minimal satu bagian Barang Masuk atau Barang Keluar.';
    }

    return ['candidates' => $candidates, 'errors' => array_values(array_unique($errors))];
}

function dstokinImportTransactions(mysqli $conn, int $storeId, array $candidates): array
{
    $result = [
        'masuk' => 0,
        'keluar' => 0,
        'duplicates' => 0,
        'affected_products' => 0,
    ];

    mysqli_begin_transaction($conn);
    try {
        $stmtMasuk = mysqli_prepare($conn, 'INSERT IGNORE INTO barang_masuk (store_id, id_barang, tanggal, jumlah, import_hash) VALUES (?, ?, ?, ?, ?)');
        $stmtKeluar = mysqli_prepare($conn, 'INSERT IGNORE INTO barang_keluar (store_id, id_barang, tanggal, jumlah, import_hash) VALUES (?, ?, ?, ?, ?)');
        if (!$stmtMasuk || !$stmtKeluar) {
            throw new RuntimeException('Gagal menyiapkan query transaksi impor.');
        }

        $netByProduct = [];
        foreach ($candidates as $candidate) {
            $sid = (int)$candidate['store_id'];
            $pid = (int)$candidate['product_id'];
            $date = (string)$candidate['date'];
            $quantity = (int)$candidate['quantity'];
            $hash = (string)$candidate['hash'];
            $stmt = $candidate['type'] === 'masuk' ? $stmtMasuk : $stmtKeluar;

            mysqli_stmt_bind_param($stmt, 'iisis', $sid, $pid, $date, $quantity, $hash);
            if (!mysqli_stmt_execute($stmt)) {
                throw new RuntimeException('Gagal menyimpan transaksi pada baris ' . (int)$candidate['line'] . ': ' . mysqli_stmt_error($stmt));
            }

            if (mysqli_stmt_affected_rows($stmt) === 0) {
                $result['duplicates']++;
                continue;
            }

            if (!isset($netByProduct[$pid])) {
                $netByProduct[$pid] = 0;
            }
            if ($candidate['type'] === 'masuk') {
                $netByProduct[$pid] += $quantity;
                $result['masuk']++;
            } else {
                $netByProduct[$pid] -= $quantity;
                $result['keluar']++;
            }
        }

        mysqli_stmt_close($stmtMasuk);
        mysqli_stmt_close($stmtKeluar);

        if (!empty($netByProduct)) {
            $stmtLock = mysqli_prepare($conn, 'SELECT id, sku, nama_barang, stok FROM barang WHERE id = ? AND store_id = ? FOR UPDATE');
            $stmtHistory = mysqli_prepare($conn, "SELECT tanggal, SUM(masuk) AS total_masuk, SUM(keluar) AS total_keluar
                FROM (
                    SELECT tanggal, jumlah AS masuk, 0 AS keluar
                    FROM barang_masuk WHERE store_id = ? AND id_barang = ?
                    UNION ALL
                    SELECT tanggal, 0 AS masuk, jumlah AS keluar
                    FROM barang_keluar WHERE store_id = ? AND id_barang = ?
                ) pergerakan
                GROUP BY tanggal
                ORDER BY tanggal ASC");
            $stmtUpdate = mysqli_prepare($conn, 'UPDATE barang SET stok = stok + ? WHERE id = ? AND store_id = ?');
            if (!$stmtLock || !$stmtHistory || !$stmtUpdate) {
                throw new RuntimeException('Gagal menyiapkan pembaruan stok.');
            }

            foreach ($netByProduct as $productId => $netChange) {
                $pid = (int)$productId;
                mysqli_stmt_bind_param($stmtLock, 'ii', $pid, $storeId);
                mysqli_stmt_execute($stmtLock);
                $product = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtLock));
                if (!$product) {
                    throw new RuntimeException("Barang ID {$pid} tidak ditemukan saat memperbarui stok.");
                }

                $newStock = (int)$product['stok'] + (int)$netChange;
                if ($newStock < 0) {
                    throw new RuntimeException(
                        "Stok SKU {$product['sku']} ({$product['nama_barang']}) akan menjadi negatif. " .
                        "Stok saat ini: {$product['stok']}, perubahan bersih dari file: {$netChange}. " .
                        'Tambahkan riwayat barang masuk/stok awal terlebih dahulu atau periksa jumlah barang keluar.'
                    );
                }

                // Validasi kronologis. Saldo awal diturunkan dari stok saat ini dan
                // seluruh transaksi lama, kemudian transaksi harian dijalankan ulang.
                mysqli_stmt_bind_param($stmtHistory, 'iiii', $storeId, $pid, $storeId, $pid);
                if (!mysqli_stmt_execute($stmtHistory)) {
                    throw new RuntimeException('Gagal memeriksa kronologi stok SKU ' . $product['sku'] . '.');
                }
                $historyResult = mysqli_stmt_get_result($stmtHistory);
                $dailyMovements = [];
                $fullNet = 0;
                while ($movement = mysqli_fetch_assoc($historyResult)) {
                    $in = (int)$movement['total_masuk'];
                    $out = (int)$movement['total_keluar'];
                    $dailyMovements[] = [
                        'date' => (string)$movement['tanggal'],
                        'in' => $in,
                        'out' => $out,
                    ];
                    $fullNet += $in - $out;
                }
                mysqli_free_result($historyResult);

                $oldNet = $fullNet - (int)$netChange;
                $runningStock = (int)$product['stok'] - $oldNet;
                if ($runningStock < 0) {
                    throw new RuntimeException(
                        "Riwayat stok SKU {$product['sku']} tidak konsisten: saldo awal sebelum transaksi bernilai negatif. " .
                        'Periksa stok atau riwayat transaksi yang sudah tersimpan.'
                    );
                }

                foreach ($dailyMovements as $movement) {
                    // Pada ringkasan harian, barang masuk dianggap terjadi lebih dahulu.
                    $runningStock += $movement['in'];
                    $runningStock -= $movement['out'];
                    if ($runningStock < 0) {
                        $displayDate = date('d-m-Y', strtotime($movement['date']));
                        throw new RuntimeException(
                            "Stok SKU {$product['sku']} menjadi negatif pada {$displayDate}. " .
                            'Tambahkan stok awal/barang masuk sebelum tanggal tersebut atau kurangi barang keluar.'
                        );
                    }
                }

                if ($runningStock !== $newStock) {
                    throw new RuntimeException('Perhitungan stok SKU ' . $product['sku'] . ' tidak konsisten. Impor dibatalkan.');
                }

                mysqli_stmt_bind_param($stmtUpdate, 'iii', $netChange, $pid, $storeId);
                if (!mysqli_stmt_execute($stmtUpdate)) {
                    throw new RuntimeException('Gagal memperbarui stok SKU ' . $product['sku'] . '.');
                }
            }

            mysqli_stmt_close($stmtLock);
            mysqli_stmt_close($stmtHistory);
            mysqli_stmt_close($stmtUpdate);
            $result['affected_products'] = count($netByProduct);
        }

        mysqli_commit($conn);
        return $result;
    } catch (Throwable $e) {
        mysqli_rollback($conn);
        throw $e;
    }
}
