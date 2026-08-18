<?php
// Mengirim template Excel statis agar unduhan tidak bergantung pada ZipArchive.
$template = __DIR__ . '/../templates/template_riwayat_stok_d-stokin.xlsx';

if (!is_file($template) || !is_readable($template)) {
    http_response_code(404);
    echo 'Template Excel tidak ditemukan. Gunakan template CSV atau pastikan folder templates tersedia.';
    exit;
}

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="template_riwayat_stok_d-stokin.xlsx"');
header('Content-Length: ' . filesize($template));
header('Cache-Control: no-store, no-cache, must-revalidate');
readfile($template);
exit;
