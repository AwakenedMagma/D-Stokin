<?php
// Template CSV riwayat barang masuk dan keluar D-Stokin.

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="template_riwayat_stok_d-stokin.csv"');
header('Cache-Control: no-store, no-cache, must-revalidate');

$out = fopen('php://output', 'w');
// BOM UTF-8 agar huruf Indonesia terbaca baik di Microsoft Excel.
fwrite($out, "\xEF\xBB\xBF");

fputcsv($out, ['BARANG MASUK', '', '', 'BARANG KELUAR', '', '']);
fputcsv($out, ['SKU', 'Jumlah', 'Tanggal', 'SKU', 'Jumlah', 'Tanggal']);
fputcsv($out, ['BRG-001', '100', '01-01-2026', 'BRG-001', '10', '02-01-2026']);
fputcsv($out, ['BRG-001', '50', '05/01/2026', 'BRG-002', '5', '02/01/2026']);
fputcsv($out, ['BRG-002', '75', '01-01-2026', '', '', '']);
fputcsv($out, ['', '', '', 'BRG-001', '12', '03-01-2026']);

fclose($out);
exit;
