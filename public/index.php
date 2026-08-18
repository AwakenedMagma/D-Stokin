<?php

require_once __DIR__ . '/../app/config/koneksi.php';
include __DIR__ . '/../app/includes/header.php';
require_once __DIR__ . '/../app/helpers/fungsi_prediksi.php';
$showAiDashboard = canViewPrediksi();

// Statistik ringkasan 
$totalBarang = mysqli_fetch_row(mysqli_query($conn, "SELECT COUNT(*) FROM barang b WHERE " . tenantCondition('b')))[0];
$totalStok   = mysqli_fetch_row(mysqli_query($conn, "SELECT SUM(stok) FROM barang b WHERE " . tenantCondition('b')))[0] ?? 0;

$masukHariIni  = mysqli_fetch_row(mysqli_query($conn,
    "SELECT COALESCE(SUM(jumlah),0) FROM barang_masuk bm WHERE tanggal = CURDATE() AND " . tenantCondition('bm')))[0];
$keluarHariIni = mysqli_fetch_row(mysqli_query($conn,
    "SELECT COALESCE(SUM(jumlah),0) FROM barang_keluar bk WHERE tanggal = CURDATE() AND " . tenantCondition('bk')))[0];

$stokRendah = mysqli_fetch_row(mysqli_query($conn,
    "SELECT COUNT(*) FROM barang b WHERE stok < 10 AND " . tenantCondition('b')))[0];

// Data 7 hari terakhir (masuk & keluar) untuk chart 
$labels    = [];
$dataMasuk = [];
$dataKeluar= [];

for ($i = 6; $i >= 0; $i--) {
    $tgl = date('Y-m-d', strtotime("-$i days"));
    $labels[] = date('d M', strtotime($tgl));

    $m = mysqli_fetch_row(mysqli_query($conn,
        "SELECT COALESCE(SUM(jumlah),0) FROM barang_masuk bm WHERE tanggal='$tgl' AND " . tenantCondition('bm')))[0];
    $k = mysqli_fetch_row(mysqli_query($conn,
        "SELECT COALESCE(SUM(jumlah),0) FROM barang_keluar bk WHERE tanggal='$tgl' AND " . tenantCondition('bk')))[0];

    $dataMasuk[]  = (int)$m;
    $dataKeluar[] = (int)$k;
}

// Prediksi 7 hari ke depan hanya dihitung untuk Owner UMKM dan Platform Admin.
$prediksiMasuk  = [];
$prediksiKeluar = [];
$labelPrediksi  = [];

if ($showAiDashboard) {
    for ($i = 1; $i <= 7; $i++) {
        $labelPrediksi[] = date('d M', strtotime("+$i days"));
    }

    // Hitung prediksi total keluar per hari ke depan
    $allBarang = mysqli_query($conn, "SELECT id FROM barang b WHERE " . tenantCondition('b'));
    $kHistorisTotal = [];

    while ($b = mysqli_fetch_assoc($allBarang)) {
        $hist = getHistorisKeluar($conn, (int)$b['id']);
        if (array_sum($hist) > 0) {
            $forecastKeluar = arimaForecastSeries($hist, 7);
            for ($step = 1; $step <= 7; $step++) {
                $kHistorisTotal[$step] = ($kHistorisTotal[$step] ?? 0) + ($forecastKeluar[$step - 1] ?? 0);
            }
        }
    }

    // Prediksi masuk (gunakan data masuk 30 hari terakhir)
    $allBarang2 = mysqli_query($conn, "SELECT id FROM barang b WHERE " . tenantCondition('b'));
    $mHistorisTotal = [];
    while ($b = mysqli_fetch_assoc($allBarang2)) {
        $histM = getHistorisMasuk($conn, (int)$b['id']);
        if (array_sum($histM) > 0) {
            $forecastMasuk = arimaForecastSeries($histM, 7);
            for ($step = 1; $step <= 7; $step++) {
                $mHistorisTotal[$step] = ($mHistorisTotal[$step] ?? 0) + ($forecastMasuk[$step - 1] ?? 0);
            }
        }
    }

    for ($step = 1; $step <= 7; $step++) {
        $prediksiKeluar[] = round($kHistorisTotal[$step] ?? 0);
        $prediksiMasuk[]  = round($mHistorisTotal[$step] ?? 0);
    }
}

$labelsJson          = json_encode(array_merge($labels, $labelPrediksi));
$dataMasukJson       = json_encode($dataMasuk);
$dataKeluarJson      = json_encode($dataKeluar);
$prediksiMasukJson   = json_encode($prediksiMasuk);
$prediksiKeluarJson  = json_encode($prediksiKeluar);
?>

<div class="topbar">
  <div>🏠 Dashboard</div>
  <div class="subtitle"><?= $showAiDashboard ? 'Pantau stok, transaksi terbaru, dan estimasi kebutuhan barang dalam satu tampilan.' : 'Pantau stok dan transaksi terbaru dalam satu tampilan.' ?></div>
</div>
<div class="content">
  <?php if (isset($_GET['forbidden'])): ?>
    <div class="alert alert-danger">❌ Akses ditolak. Menu tersebut hanya tersedia untuk Owner UMKM atau Platform Admin.</div>
  <?php endif; ?>


  <div class="hero-card">
    <div>
      <div class="hero-title">Selamat datang, <?= htmlspecialchars($_SESSION['username'] ?? 'Admin') ?>.</div>
      <p>Kelola inventaris <?= isSuperAdmin() ? "seluruh toko" : "toko " . htmlspecialchars(currentStoreName()) ?> dengan lebih cepat. Periksa stok penting, aktivitas barang masuk dan keluar<?= $showAiDashboard ? ", serta estimasi pergerakan 7 hari berikutnya" : "" ?>.</p>
    </div>
    <div class="hero-badges">
      <span class="badge badge-blue">Data 7 hari</span>
      <?php if ($showAiDashboard): ?><span class="badge badge-yellow">Estimasi 7 hari</span><?php endif; ?>
      <span class="badge badge-green">Siap Dipantau</span>
    </div>
  </div>

  <!-- Stat cards -->
  <div class="stats-grid">
    <div class="stat-card" data-theme="info">
      <div class="label">📦 Total Jenis Barang</div>
      <div class="value"><?= $totalBarang ?></div>
      <div class="sub">jenis produk</div>
    </div>
    <div class="stat-card" data-theme="success">
      <div class="label">🗂️ Total Stok</div>
      <div class="value"><?= number_format($totalStok) ?></div>
      <div class="sub">unit keseluruhan</div>
    </div>
    <div class="stat-card" data-theme="success">
      <div class="label">📥 Masuk Hari Ini</div>
      <div class="value" style="color:#16a34a"><?= $masukHariIni ?></div>
      <div class="sub">unit masuk</div>
    </div>
    <div class="stat-card" data-theme="warning">
      <div class="label">📤 Keluar Hari Ini</div>
      <div class="value" style="color:#c2410c"><?= $keluarHariIni ?></div>
      <div class="sub">unit keluar</div>
    </div>
    <div class="stat-card" data-theme="danger">
      <div class="label">⚠️ Stok Rendah</div>
      <div class="value" style="color:#b91c1c"><?= $stokRendah ?></div>
      <div class="sub">barang &lt; 10 unit</div>
    </div>
  </div>

  <!-- Chart prediksi AI -->
  <div class="card chart-card">
    <h3><?= $showAiDashboard ? '📈 Pergerakan Stok: 7 Hari Terakhir dan 7 Hari Berikutnya' : '📈 Pergerakan Stok 7 Hari Terakhir' ?></h3>
    <p class="card-description">
      <?= $showAiDashboard ? 'Garis penuh menunjukkan data aktual. Garis putus-putus menunjukkan estimasi untuk 7 hari berikutnya.' : 'Grafik ini menampilkan data aktual barang masuk dan keluar selama 7 hari terakhir.' ?>
    </p>
    <canvas id="chartPrediksi" height="90"></canvas>
    <?php if ($showAiDashboard): ?>
    <div class="chart-legend">
      <span class="chart-key"><span class="chart-line in"></span> Estimasi barang masuk</span>
      <span class="chart-key"><span class="chart-line out"></span> Estimasi barang keluar</span>
    </div>
    <?php endif; ?>
  </div>

  <!-- Link cepat -->
  <div class="card quick-card">
    <h3>⚡ Akses Cepat</h3>
    <p>Pintasan penting untuk melihat data barang, menambahkan stok, dan membuka laporan maupun prediksi dalam satu klik.</p>
    <div class="quick-actions">
      <a href="stock.php"   class="btn btn-primary">📋 Data Barang</a>
      <a href="masuk.php"   class="btn btn-success">📥 Tambah Masuk</a>
      <a href="keluar.php"  class="btn btn-danger">📤 Tambah Keluar</a>
      <?php if (canViewReports()): ?><a href="laporan.php" class="btn btn-secondary">📊 Laporan Harian</a><?php endif; ?>
      <?php if (canViewPrediksi()): ?><a href="prediksi.php"class="btn btn-secondary">🤖 Prediksi Lengkap</a><?php endif; ?>
      <?php if (canUseAiAssistant()): ?><a href="ai_assistant.php" class="btn btn-secondary">💬 AI Assistant</a><?php endif; ?>
    </div>
  </div>

</div><!-- .content -->

<script>
window.dashboardData = {
  labels7: <?= json_encode($labels) ?>,
  labelP7: <?= json_encode($labelPrediksi) ?>,
  aktualMasuk: <?= $dataMasukJson ?>,
  aktualKeluar: <?= $dataKeluarJson ?>,
  predMasuk: <?= $prediksiMasukJson ?>,
  predKeluar: <?= $prediksiKeluarJson ?>,
  showPrediction: <?= $showAiDashboard ? 'true' : 'false' ?>
};
</script>
<script src="assets/js/dashboard.js"></script>

<?php include __DIR__ . '/../app/includes/footer.php'; ?>
