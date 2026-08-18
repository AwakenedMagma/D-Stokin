<?php
/**
 * Fungsi prediksi stok D-Stokin.
 * Prioritas prediksi:
 * 1) Python AI service di app.py (statsmodels ARIMA jika library tersedia)
 * 2) Fallback PHP ARIMA sederhana agar aplikasi tetap berjalan tanpa Python service
 */

function aiForecastUrl(): string
{
    $url = getenv('AI_FORECAST_URL');
    return $url ?: 'http://127.0.0.1:5055/api/arima/forecast';
}

function callPythonForecast(array $data, int $periods = 1): ?array
{
    $data = array_values(array_map('floatval', $data));
    $periods = max(1, $periods);

    if (count($data) < 2) {
        return null;
    }

    $payload = json_encode([
        'series'  => $data,
        'periods' => $periods,
        'order'   => [1, 1, 1]
    ]);

    $url = aiForecastUrl();
    $response = false;

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_CONNECTTIMEOUT_MS => 250,
            CURLOPT_TIMEOUT_MS        => 900,
        ]);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($httpCode < 200 || $httpCode >= 300) {
            $response = false;
        }
    } else {
        $context = stream_context_create([
            'http' => [
                'method'  => 'POST',
                'header'  => "Content-Type: application/json\r\n",
                'content' => $payload,
                'timeout' => 1,
            ]
        ]);
        $response = @file_get_contents($url, false, $context);
    }

    if (!$response) {
        return null;
    }

    $json = json_decode($response, true);
    if (!is_array($json) || empty($json['forecast']) || !is_array($json['forecast'])) {
        return null;
    }

    return array_map(fn($v) => max(0, (float)$v), array_slice($json['forecast'], 0, $periods));
}

function arimaForecastSeries(array $data, int $periods = 1): array
{
    $periods = max(1, $periods);
    $python = callPythonForecast($data, $periods);
    if ($python !== null && count($python) === $periods) {
        return $python;
    }

    $forecast = [];
    for ($step = 1; $step <= $periods; $step++) {
        $forecast[] = phpArimaPrediction($data, $step);
    }
    return $forecast;
}

/**
 * Fallback ARIMA(1,1,1) sederhana di PHP.
 */
function phpArimaPrediction(array $data, int $step = 1): float
{
    $data = array_values(array_map('floatval', $data));
    $n = count($data);

    if ($n === 0) return 0.0;
    if ($n < 3) return max(0, array_sum($data) / max(1, $n));

    $diff = [];
    for ($i = 1; $i < $n; $i++) {
        $diff[] = $data[$i] - $data[$i - 1];
    }

    $phi = estimateAR1($diff);
    $residuals = [];
    $theta = estimateMA1($diff, $phi, $residuals);

    $lastDiff = end($diff);
    $lastResidual = end($residuals) ?: 0.0;
    $meanDiff = array_sum($diff) / max(1, count($diff));

    $variance = 0.0;
    foreach ($diff as $d) {
        $variance += pow($d - $meanDiff, 2);
    }
    $variance /= max(1, count($diff));

    // Jika data terlalu bising, gunakan rata-rata bergerak 7 periode agar prediksi tidak ekstrem.
    if (!is_finite($variance) || $variance > 10000) {
        $slice = array_slice($data, -7);
        return max(0, array_sum($slice) / max(1, count($slice)));
    }

    $forecast = end($data);
    $forecastDiff = 0.0;
    $maxDiff = max(1.0, max(array_map('abs', $diff)));

    for ($i = 1; $i <= $step; $i++) {
        if ($i === 1) {
            $forecastDiff = $meanDiff + $phi * ($lastDiff - $meanDiff) + $theta * $lastResidual;
        } else {
            $forecastDiff = $meanDiff + $phi * ($forecastDiff - $meanDiff);
        }

        $forecastDiff = max(-1.5 * $maxDiff, min(1.5 * $maxDiff, $forecastDiff));
        $forecast += $forecastDiff;
    }

    return max(0, $forecast);
}

function estimateAR1(array $data): float
{
    $n = count($data);
    if ($n < 2) return 0.0;

    $mean = array_sum($data) / $n;
    $cov0 = 0.0;
    $cov1 = 0.0;

    for ($i = 0; $i < $n; $i++) {
        $cov0 += pow($data[$i] - $mean, 2);
    }
    if (abs($cov0) < 1.0e-9) return 0.0;

    for ($i = 1; $i < $n; $i++) {
        $cov1 += ($data[$i] - $mean) * ($data[$i - 1] - $mean);
    }

    $cov0 /= $n;
    $cov1 /= max(1, $n - 1);
    if (abs($cov0) < 1.0e-9) return 0.0;

    $phi = $cov1 / $cov0;
    if (!is_finite($phi)) return 0.0;
    return max(-0.8, min(0.8, $phi));
}

function estimateMA1(array $data, float $phi, array &$residuals): float
{
    $n = count($data);
    $residuals = [];
    if ($n < 2) return 0.0;

    for ($i = 0; $i < $n; $i++) {
        $residuals[] = ($i === 0) ? $data[0] : $data[$i] - ($phi * $data[$i - 1]);
    }

    $residualMean = array_sum($residuals) / $n;
    $rac1 = 0.0;
    for ($i = 1; $i < $n; $i++) {
        $rac1 += ($residuals[$i] - $residualMean) * ($residuals[$i - 1] - $residualMean);
    }
    $rac1 /= max(1, $n - 1);

    $varResidual = 0.0;
    foreach ($residuals as $r) {
        $varResidual += pow($r - $residualMean, 2);
    }
    $varResidual /= $n;

    if (abs($varResidual) < 1.0e-9) return 0.0;
    $theta = $rac1 / $varResidual;
    if (!is_finite($theta)) return 0.0;
    return max(-0.8, min(0.8, $theta));
}

/**
 * Ambil data historis harian sampai 180 hari yang berakhir pada tanggal transaksi
 * terbaru milik barang. Dengan cara ini, CSV historis tetap dapat langsung
 * diprediksi walaupun tanggalnya bukan hari ini.
 */
function getHistorisHarian(mysqli $conn, int $idBarang, string $table, int $days = 180): array
{
    $allowed = ['barang_keluar', 'barang_masuk'];
    if (!in_array($table, $allowed, true)) return [];

    $days = max(30, min(730, $days));
    $tenantSql = tenantCondition('t');

    $rangeSql = "SELECT MIN(tanggal) AS tanggal_pertama, MAX(tanggal) AS tanggal_terakhir
                 FROM `$table` t
                 WHERE id_barang = ? AND $tenantSql";
    $stmtRange = mysqli_prepare($conn, $rangeSql);
    if (!$stmtRange) return [];
    mysqli_stmt_bind_param($stmtRange, 'i', $idBarang);
    mysqli_stmt_execute($stmtRange);
    $rangeRow = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtRange));
    mysqli_stmt_close($stmtRange);

    $firstDate = $rangeRow['tanggal_pertama'] ?? null;
    $endDate = $rangeRow['tanggal_terakhir'] ?? null;
    if (!$firstDate || !$endDate) return [];

    $first = DateTime::createFromFormat('!Y-m-d', $firstDate);
    $end = DateTime::createFromFormat('!Y-m-d', $endDate);
    if (!$first || !$end) return [];

    // Gunakan tanggal transaksi pertama yang nyata, kecuali histori melebihi
    // batas periode. Ini mencegah hari sebelum usaha mulai dicatat sebagai nol.
    $windowStart = (clone $end)->modify('-' . ($days - 1) . ' days');
    $start = $first > $windowStart ? $first : $windowStart;

    $series = [];
    $cursor = clone $start;
    while ($cursor <= $end) {
        $series[$cursor->format('Y-m-d')] = 0;
        $cursor->modify('+1 day');
    }

    $startSql = $start->format('Y-m-d');
    $endSql = $end->format('Y-m-d');
    $sql = "SELECT tanggal, SUM(jumlah) AS total
            FROM `$table` t
            WHERE id_barang = ?
              AND tanggal BETWEEN ? AND ?
              AND $tenantSql
            GROUP BY tanggal
            ORDER BY tanggal ASC";
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) return array_values($series);
    mysqli_stmt_bind_param($stmt, 'iss', $idBarang, $startSql, $endSql);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($result)) {
        if (isset($series[$row['tanggal']])) {
            $series[$row['tanggal']] = (int)$row['total'];
        }
    }
    mysqli_stmt_close($stmt);

    return array_values($series);
}

function getHistorisKeluar(mysqli $conn, int $idBarang): array
{
    return getHistorisHarian($conn, $idBarang, 'barang_keluar');
}

function getHistorisMasuk(mysqli $conn, int $idBarang): array
{
    return getHistorisHarian($conn, $idBarang, 'barang_masuk');
}

function rekomendasiRestockBulanan(float $stokSekarang, float $prediksiSebulan): float
{
    $kebutuhanSebulan = ceil(max(0, $prediksiSebulan));
    return max(0, $kebutuhanSebulan - max(0, $stokSekarang));
}

// Alias lama dipertahankan agar modul lain tetap kompatibel.
function rekomendasiRestock(float $stokSekarang, float $prediksiSebulan): float
{
    return rekomendasiRestockBulanan($stokSekarang, $prediksiSebulan);
}
?>
