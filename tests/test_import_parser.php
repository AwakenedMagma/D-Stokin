<?php
require_once __DIR__ . '/../app/helpers/import_transaksi.php';

$rows = dstokinReadUploadedRows(__DIR__ . '/../templates/template_riwayat_stok_d-stokin.csv', 'csv');
$products = [
    'BRG-001' => ['id' => 1, 'sku' => 'BRG-001', 'nama_barang' => 'Barang 1', 'stok' => 0],
    'BRG-002' => ['id' => 2, 'sku' => 'BRG-002', 'nama_barang' => 'Barang 2', 'stok' => 0],
];
$result = dstokinValidateImportRows($rows, $products, 1);

if (!empty($result['errors'])) {
    fwrite(STDERR, "TEST GAGAL:\n" . implode("\n", $result['errors']) . "\n");
    exit(1);
}
if (count($result['candidates']) !== 6) {
    fwrite(STDERR, 'TEST GAGAL: jumlah transaksi seharusnya 6.' . PHP_EOL);
    exit(1);
}
if (dstokinParsePositiveInteger('1.000') !== null || dstokinParsePositiveInteger('abc') !== null) {
    fwrite(STDERR, 'TEST GAGAL: validasi jumlah tidak ketat.' . PHP_EOL);
    exit(1);
}
if (
    dstokinParseDate('01-01-2026') !== '2026-01-01'
    || dstokinParseDate('01/01/2026') !== '2026-01-01'
    || dstokinParseDate('1-1-2026') !== '2026-01-01'
    || dstokinParseDate('1/1/2026') !== '2026-01-01'
    || dstokinParseDate('12/7/2026') !== '2026-07-12'
) {
    fwrite(STDERR, 'TEST GAGAL: format tanggal dengan tanda - atau / seharusnya diterima.' . PHP_EOL);
    exit(1);
}
if (
    dstokinParseDate('2026-01-01') !== null
    || dstokinParseDate('31-02-2026') !== null
    || dstokinParseDate('01-01/2026') !== null
) {
    fwrite(STDERR, 'TEST GAGAL: validasi tanggal tidak ketat.' . PHP_EOL);
    exit(1);
}

echo "TEST BERHASIL: parser template, SKU, jumlah, dan tanggal valid.\n";
