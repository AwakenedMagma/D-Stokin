<?php

require_once __DIR__ . '/../app/config/koneksi.php';
if (session_status() === PHP_SESSION_NONE) session_start();
if (!isset($_SESSION['login'])) { header('Location: login.php'); exit; }
hydrateSessionUser($conn);
requirePrediksiAccess();
include __DIR__ . '/../app/includes/header.php';
require_once __DIR__ . '/../app/helpers/fungsi_prediksi.php';

// Ambil semua barang 
$listBarang = mysqli_query($conn,
    "SELECT id, sku, nama_barang, stok FROM barang b WHERE " . tenantCondition('b') . " ORDER BY nama_barang ASC");

$tabelPrediksi = [];

while ($b = mysqli_fetch_assoc($listBarang)) {
    $idBarang = (int)$b['id'];
    $hist     = getHistorisKeluar($conn, $idBarang);

    if (array_sum($hist) <= 0) {
        // Data keluar belum tersedia
        $tabelPrediksi[] = [
            'id'           => $idBarang,
            'sku'          => $b['sku'],
            'nama_barang'  => $b['nama_barang'],
            'stok'         => (int)$b['stok'],
            'pred_besok'   => null,
            'pred_minggu'  => null,
            'pred_bulan'   => null,
            'pred_tahun'   => null,
            'restock'      => null,
            'cukup_data'   => false,
        ];
        continue;
    }

    // Prediksi keluar harian. Ambil 365 step sekaligus agar efisien ketika Python AI service aktif.
    $forecastKeluar = arimaForecastSeries($hist, 365);
    $predBesok  = round($forecastKeluar[0] ?? 0);
    $predMinggu = round(array_sum(array_slice($forecastKeluar, 0, 7)));
    $predBulan  = round(array_sum(array_slice($forecastKeluar, 0, 30)));
    $predTahun  = round(array_sum($forecastKeluar));

    // Rekomendasi restock: berapa unit yang perlu disiapkan agar stok cukup sebulan
    $restock = rekomendasiRestockBulanan($b['stok'], $predBulan);

    $tabelPrediksi[] = [
        'id'           => $idBarang,
        'sku'          => $b['sku'],
        'nama_barang'  => $b['nama_barang'],
        'stok'         => (int)$b['stok'],
        'pred_besok'   => $predBesok,
        'pred_minggu'  => $predMinggu,
        'pred_bulan'   => $predBulan,
        'pred_tahun'   => $predTahun,
        'restock'      => (int)$restock,
        'cukup_data'   => true,
    ];
}

// Urutkan: yang perlu restock paling banyak tampil dulu
usort($tabelPrediksi, fn($a,$b) => ($b['restock']??-1) <=> ($a['restock']??-1));

// Hitung ringkasan
$totalPerluRestock  = count(array_filter($tabelPrediksi, fn($r) => ($r['restock'] ?? 0) > 0));
$totalTidakCukupData= count(array_filter($tabelPrediksi, fn($r) => !$r['cukup_data']));
?>

<div class="topbar"><div>🤖 Prediksi AI</div><div class="subtitle">Estimasi kebutuhan barang berdasarkan riwayat barang keluar yang tersimpan.</div></div>
<div class="content">


  <!-- Statistik ringkas -->
  <div class="stats-grid">
    <div class="stat-card">
      <div class="label">📦 Total Barang Dianalisis</div>
      <div class="value"><?= count($tabelPrediksi) ?></div>
      <div class="sub">jenis barang</div>
    </div>
    <div class="stat-card">
      <div class="label">⚠️ Perlu Restock Bulan Ini</div>
      <div class="value" style="color:#ef4444"><?= $totalPerluRestock ?></div>
      <div class="sub">berdasarkan kebutuhan 30 hari</div>
    </div>
    <div class="stat-card">
      <div class="label">❓ Data Kurang</div>
      <div class="value" style="color:#f59e0b"><?= $totalTidakCukupData ?></div>
      <div class="sub">belum memiliki riwayat keluar</div>
    </div>
  </div>

  <!-- Tabel Prediksi Per Barang -->
  <div class="card">
    <h3>📊 Tabel Prediksi Keluar Barang</h3>
    <div class="tabel-wrap">
      <table>
        <thead>
          <tr>
            <th style="width:40px">No</th>
            <th>SKU</th>
            <th>Nama Barang</th>
            <th style="text-align:center">Stok Saat Ini</th>
            <th style="text-align:center">Prediksi Besok</th>
            <th style="text-align:center">Prediksi Seminggu</th>
            <th style="text-align:center">Prediksi Sebulan</th>
            <th style="text-align:center">Prediksi Setahun</th>
            <th style="text-align:center">Rekomendasi Restock/Bulan</th>
          </tr>
        </thead>
        <tbody>
          <?php $no = 1; foreach ($tabelPrediksi as $r): ?>
          <tr>
            <td><?= $no++ ?></td>
            <td><span class="badge badge-blue"><?= htmlspecialchars($r['sku']) ?></span></td>
            <td><?= htmlspecialchars($r['nama_barang']) ?></td>
            <td style="text-align:center">
              <?php
                $stok = $r['stok'];
                if ($stok < 10)     echo "<span class='badge badge-red'>$stok unit ⚠️</span>";
                elseif ($stok < 30) echo "<span class='badge badge-yellow'>$stok unit</span>";
                else                echo "<span class='badge badge-green'>$stok unit</span>";
              ?>
            </td>

            <?php if (!$r['cukup_data']): ?>
              <td colspan="5" style="text-align:center;color:#94a3b8;font-size:.85rem;">
                ⚠️ Data keluar belum tersedia untuk diprediksi
              </td>
            <?php else: ?>
              <td style="text-align:center">
                <span class="badge badge-blue"><?= $r['pred_besok'] ?> unit</span>
              </td>
              <td style="text-align:center">
                <span class="badge badge-blue"><?= $r['pred_minggu'] ?> unit</span>
              </td>
              <td style="text-align:center">
                <span class="badge badge-blue"><?= $r['pred_bulan'] ?> unit</span>
              </td>
              <td style="text-align:center">
                <span class="badge badge-blue"><?= number_format($r['pred_tahun']) ?> unit</span>
              </td>
              <td style="text-align:center">
                <?php if ($r['restock'] > 0): ?>
                  <span class="badge badge-red">
                    🛒 +<?= number_format($r['restock']) ?> unit
                  </span>
                <?php else: ?>
                  <span class="badge badge-green">✅ Cukup</span>
                <?php endif; ?>
              </td>
            <?php endif; ?>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- Keterangan restock -->
  <div class="card">
    <h3>📌 Keterangan & Cara Baca Tabel</h3>
    <div style="font-size:.88rem;color:#475569;line-height:1.8;">
      <p>
        <b>Prediksi Besok</b> – Estimasi jumlah unit yang akan keluar <em>hari berikutnya</em>
        berdasarkan riwayat hingga 180 hari yang berakhir pada transaksi terakhir.
      </p>
      <p>
        <b>Prediksi Seminggu</b> – Total estimasi keluar selama 7 hari ke depan.
      </p>
      <p>
        <b>Prediksi Sebulan</b> – Total estimasi keluar selama 30 hari ke depan.
      </p>
      <p>
        <b>Prediksi Setahun</b> – Total estimasi keluar selama 365 hari ke depan.
      </p>
      <p style="margin-top:10px;">
        🛒 <b>Rekomendasi Restock per Bulan</b> dihitung dari estimasi kebutuhan 30 hari dikurangi stok saat ini.<br>
        Angka yang tampil adalah jumlah unit yang disarankan untuk ditambahkan agar stok mencukupi kebutuhan satu bulan. Jika tampil "✅ Cukup", stok saat ini sudah memenuhi estimasi kebutuhan 30 hari.
      </p>
      <p style="margin-top:10px;color:#94a3b8;">
        ⚠️ Prediksi adalah estimasi matematis. Akurasi meningkat seiring bertambahnya data historis.
      </p>
    </div>
  </div>

</div><!-- .content -->
<?php include __DIR__ . '/../app/includes/footer.php'; ?>
