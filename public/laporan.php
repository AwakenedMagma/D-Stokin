<?php

require_once __DIR__ . '/../app/config/koneksi.php';
if (session_status() === PHP_SESSION_NONE) session_start();
if (!isset($_SESSION['login'])) { header('Location: login.php'); exit; }
hydrateSessionUser($conn);
requireReportsAccess();
include __DIR__ . '/../app/includes/header.php';

$tanggal     = trim($_GET['tanggal'] ?? '');
$adaLaporan  = ($tanggal !== '');
$tanggalCetak = date('d/m/Y H:i:s');

$rowsMasuk  = [];
$rowsKeluar = [];
$rowsStok   = [];
$totalMasuk = 0;
$totalKeluar= 0;
$tenantBm = tenantCondition('bm');
$tenantBk = tenantCondition('bk');
$tenantB  = tenantCondition('b');

if ($adaLaporan) {
    // Barang masuk
    $stmtM = mysqli_prepare($conn,
        "SELECT bm.id, b.sku, b.nama_barang, bm.jumlah
         FROM barang_masuk bm
         JOIN barang b ON bm.id_barang = b.id
         WHERE bm.tanggal = ? AND $tenantBm ORDER BY b.nama_barang ASC");
    mysqli_stmt_bind_param($stmtM, 's', $tanggal);
    mysqli_stmt_execute($stmtM);
    $rowsMasuk  = mysqli_fetch_all(mysqli_stmt_get_result($stmtM), MYSQLI_ASSOC);
    foreach ($rowsMasuk as $r) $totalMasuk += $r['jumlah'];

    // Barang keluar
    $stmtK = mysqli_prepare($conn,
        "SELECT bk.id, b.sku, b.nama_barang, bk.jumlah
         FROM barang_keluar bk
         JOIN barang b ON bk.id_barang = b.id
         WHERE bk.tanggal = ? AND $tenantBk ORDER BY b.nama_barang ASC");
    mysqli_stmt_bind_param($stmtK, 's', $tanggal);
    mysqli_stmt_execute($stmtK);
    $rowsKeluar  = mysqli_fetch_all(mysqli_stmt_get_result($stmtK), MYSQLI_ASSOC);
    foreach ($rowsKeluar as $r) $totalKeluar += $r['jumlah'];

    // Stok barang yang bergerak
    $stmtS = mysqli_prepare($conn,
        "SELECT b.id, b.sku, b.nama_barang, b.stok AS stok_sekarang,
                COALESCE(m.total_masuk,  0) AS total_masuk,
                COALESCE(k.total_keluar, 0) AS total_keluar
         FROM barang b
         LEFT JOIN (
             SELECT id_barang, SUM(jumlah) AS total_masuk
             FROM barang_masuk bm WHERE tanggal = ? AND $tenantBm GROUP BY id_barang
         ) m ON b.id = m.id_barang
         LEFT JOIN (
             SELECT id_barang, SUM(jumlah) AS total_keluar
             FROM barang_keluar bk WHERE tanggal = ? AND $tenantBk GROUP BY id_barang
         ) k ON b.id = k.id_barang
         WHERE $tenantB AND (m.id_barang IS NOT NULL OR k.id_barang IS NOT NULL)
         ORDER BY b.nama_barang ASC");
    mysqli_stmt_bind_param($stmtS, 'ss', $tanggal, $tanggal);
    mysqli_stmt_execute($stmtS);
    $rowsStok = mysqli_fetch_all(mysqli_stmt_get_result($stmtS), MYSQLI_ASSOC);
}

$tglFormatted = $adaLaporan ? date('d F Y', strtotime($tanggal)) : '';
?>

<style>
@media print {
  .sidebar, .topbar, .no-print { display: none !important; }
  .main  { display: block !important; margin: 0 !important; }
  .content { padding: 0 !important; margin: 0 !important; }
  body   { background: #fff !important; }

  #area-cetak-laporan { display: block !important; }

  #area-cetak-laporan table {
    width: 100%; border-collapse: collapse; font-size: 11pt; margin-bottom: 18px;
  }
  #area-cetak-laporan th, #area-cetak-laporan td {
    border: 1px solid #555; padding: 6px 10px;
  }
  #area-cetak-laporan th {
    background: #dde3ec !important;
    font-weight: bold;
    -webkit-print-color-adjust: exact;
    print-color-adjust: exact;
  }
  #area-cetak-laporan tfoot td {
    font-weight: bold;
    background: #f1f5f9 !important;
    -webkit-print-color-adjust: exact;
    print-color-adjust: exact;
  }
  .row-masuk  { background: #f0fdf4 !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
  .row-keluar { background: #fff1f2 !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
  .section-title { font-size: 12pt; font-weight: bold; margin: 16px 0 6px; border-left: 4px solid #333; padding-left: 8px; }
  .page-break { page-break-before: always; }
}

#area-cetak-laporan { display: none; }
</style>


<!-- AREA CETAK LAPORAN HARIAN                                  -->

<?php if ($adaLaporan): ?>
<div id="area-cetak-laporan" style="font-family:Arial,sans-serif;padding:20px;color:#000;">

  <!-- Kop -->
  <div style="border-bottom:2px solid #333;padding-bottom:12px;margin-bottom:16px;">
    <h2 style="margin:0 0 4px;font-size:16pt;">LAPORAN HARIAN INVENTARIS</h2>
    <p style="margin:2px 0;font-size:10pt;">Sistem D-Stokin</p>
    <table style="border:none;margin-top:8px;font-size:10pt;width:auto;">
      <tr>
        <td style="border:none;padding:1px 16px 1px 0;width:140px;">Tanggal Laporan</td>
        <td style="border:none;padding:1px 0;">: <b><?= $tglFormatted ?></b></td>
      </tr>
      <tr>
        <td style="border:none;padding:1px 16px 1px 0;">Tanggal Cetak</td>
        <td style="border:none;padding:1px 0;">: <?= $tanggalCetak ?></td>
      </tr>
      <tr>
        <td style="border:none;padding:1px 16px 1px 0;">Dicetak Oleh</td>
        <td style="border:none;padding:1px 0;">: <?= htmlspecialchars($_SESSION['username'] ?? 'Admin') ?></td>
      </tr>
      <tr>
        <td style="border:none;padding:1px 16px 1px 0;">Toko</td>
        <td style="border:none;padding:1px 0;">: <?= htmlspecialchars(isSuperAdmin() ? 'Semua Toko' : currentStoreName()) ?></td>
      </tr>
      <tr>
        <td style="border:none;padding:1px 16px 1px 0;">Total Masuk</td>
        <td style="border:none;padding:1px 0;">: <b><?= $totalMasuk ?> unit</b></td>
      </tr>
      <tr>
        <td style="border:none;padding:1px 16px 1px 0;">Total Keluar</td>
        <td style="border:none;padding:1px 0;">: <b><?= $totalKeluar ?> unit</b></td>
      </tr>
      <tr>
        <td style="border:none;padding:1px 16px 1px 0;">Barang Bergerak</td>
        <td style="border:none;padding:1px 0;">: <?= count($rowsStok) ?> jenis</td>
      </tr>
    </table>
  </div>

  <?php if (empty($rowsMasuk) && empty($rowsKeluar)): ?>
    <p style="color:#555;font-style:italic;">
      Tidak ada transaksi barang pada tanggal <?= $tglFormatted ?>.
    </p>
  <?php else: ?>

  <!-- Tabel Barang Masuk -->
  <div class="section-title">📥 BARANG MASUK</div>
  <?php if (empty($rowsMasuk)): ?>
    <p style="color:#666;font-size:10pt;margin-bottom:14px;">Tidak ada barang masuk pada tanggal ini.</p>
  <?php else: ?>
  <table>
    <thead>
      <tr>
        <th style="width:40px;text-align:center;">No</th>
        <th>Nama Barang</th>
        <th style="width:120px;text-align:center;">Jumlah Masuk</th>
      </tr>
    </thead>
    <tbody>
      <?php $no = 1; foreach ($rowsMasuk as $r): ?>
      <tr class="row-masuk">
        <td style="text-align:center;"><?= $no++ ?></td>
        <td><b><?= htmlspecialchars($r['sku']) ?></b> &nbsp; <?= htmlspecialchars($r['nama_barang']) ?></td>
        <td style="text-align:center;">+ <?= $r['jumlah'] ?> unit</td>
      </tr>
      <?php endforeach; ?>
    </tbody>
    <tfoot>
      <tr>
        <td colspan="2" style="text-align:right;">Total Masuk</td>
        <td style="text-align:center;">+ <?= $totalMasuk ?> unit</td>
      </tr>
    </tfoot>
  </table>
  <?php endif; ?>

  <!-- Tabel Barang Keluar -->
  <div class="section-title">📤 BARANG KELUAR</div>
  <?php if (empty($rowsKeluar)): ?>
    <p style="color:#666;font-size:10pt;margin-bottom:14px;">Tidak ada barang keluar pada tanggal ini.</p>
  <?php else: ?>
  <table>
    <thead>
      <tr>
        <th style="width:40px;text-align:center;">No</th>
        <th>Nama Barang</th>
        <th style="width:120px;text-align:center;">Jumlah Keluar</th>
      </tr>
    </thead>
    <tbody>
      <?php $no = 1; foreach ($rowsKeluar as $r): ?>
      <tr class="row-keluar">
        <td style="text-align:center;"><?= $no++ ?></td>
        <td><b><?= htmlspecialchars($r['sku']) ?></b> &nbsp; <?= htmlspecialchars($r['nama_barang']) ?></td>
        <td style="text-align:center;">- <?= $r['jumlah'] ?> unit</td>
      </tr>
      <?php endforeach; ?>
    </tbody>
    <tfoot>
      <tr>
        <td colspan="2" style="text-align:right;">Total Keluar</td>
        <td style="text-align:center;">- <?= $totalKeluar ?> unit</td>
      </tr>
    </tfoot>
  </table>
  <?php endif; ?>

  <!-- Tabel Ringkasan Stok -->
  <?php if (!empty($rowsStok)): ?>
  <div class="section-title">📦 RINGKASAN STOK BARANG BERGERAK</div>
  <table>
    <thead>
      <tr>
        <th style="width:40px;text-align:center;">No</th>
        <th>Nama Barang</th>
        <th style="width:90px;text-align:center;">Masuk</th>
        <th style="width:90px;text-align:center;">Keluar</th>
        <th style="width:110px;text-align:center;">Stok Saat Ini</th>
      </tr>
    </thead>
    <tbody>
      <?php $no = 1; foreach ($rowsStok as $r):
        $s = (int)$r['stok_sekarang'];
        $warna = $s < 10 ? 'color:#b91c1c;font-weight:bold;' : ($s < 30 ? 'color:#854d0e;' : 'color:#166534;');
      ?>
      <tr>
        <td style="text-align:center;"><?= $no++ ?></td>
        <td><b><?= htmlspecialchars($r['sku']) ?></b> &nbsp; <?= htmlspecialchars($r['nama_barang']) ?></td>
        <td style="text-align:center;color:#166534;">+ <?= $r['total_masuk'] ?></td>
        <td style="text-align:center;color:#b91c1c;">- <?= $r['total_keluar'] ?></td>
        <td style="text-align:center;<?= $warna ?>"><?= $s ?> unit<?= $s < 10 ? ' ⚠' : '' ?></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>

  <?php endif; // end empty check ?>

  <!-- Footer -->
  <div style="margin-top:20px;font-size:9pt;color:#555;border-top:1px solid #ccc;padding-top:8px;">
    <p>*** Laporan ini dicetak otomatis oleh Sistem D-Stokin pada <?= $tanggalCetak ?> ***</p>
  </div>

</div>
<?php endif; // end $adaLaporan ?>
<!-- ══════════════════════════════════════════════════════════ -->


<!-- HALAMAN NORMAL -->
<div class="topbar">📊 Laporan Harian</div>
<div class="content">

  <!-- Form Pilih Tanggal -->
  <div class="card no-print">
    <h3>📅 Pilih Tanggal Laporan</h3>
    <form method="GET" action="laporan.php">
      <div style="display:flex;gap:12px;align-items:flex-end;flex-wrap:wrap;">
        <div class="form-group" style="margin:0;min-width:200px;">
          <label>Tanggal</label>
          <input type="date" name="tanggal"
                 value="<?= htmlspecialchars($tanggal) ?>"
                 max="<?= date('Y-m-d') ?>" required>
        </div>
        <button type="submit" class="btn btn-primary" style="height:40px;">
          📊 Tampilkan Laporan
        </button>
        <?php if ($adaLaporan): ?>
          <a href="laporan.php" class="btn" style="background:#e2e8f0;color:#475569;height:40px;">
            ✕ Reset
          </a>
          <!-- Tombol Cetak PDF — hanya muncul setelah ada laporan -->
          <button type="button" onclick="cetakLaporan()"
                  class="btn" style="background:#dc2626;color:#fff;height:40px;">
            🖨️ Cetak PDF
          </button>
        <?php endif; ?>
      </div>
    </form>
  </div>

  <?php if (!$adaLaporan): ?>
    <div class="alert alert-info">
      ℹ️ Pilih tanggal di atas untuk menampilkan laporan harian.
    </div>

  <?php else: ?>

    <!-- Ringkasan Stat -->
    <div class="stats-grid no-print">
      <div class="stat-card">
        <div class="label">📅 Tanggal Laporan</div>
        <div class="value" style="font-size:1rem"><?= $tglFormatted ?></div>
      </div>
      <div class="stat-card">
        <div class="label">📥 Total Masuk</div>
        <div class="value" style="color:#22c55e"><?= $totalMasuk ?></div>
        <div class="sub">unit masuk</div>
      </div>
      <div class="stat-card">
        <div class="label">📤 Total Keluar</div>
        <div class="value" style="color:#ef4444"><?= $totalKeluar ?></div>
        <div class="sub">unit keluar</div>
      </div>
      <div class="stat-card">
        <div class="label">📦 Barang Bergerak</div>
        <div class="value"><?= count($rowsStok) ?></div>
        <div class="sub">jenis barang</div>
      </div>
    </div>

    <?php if (empty($rowsMasuk) && empty($rowsKeluar)): ?>
      <div class="alert alert-info">
        📭 Tidak ada transaksi barang pada <b><?= $tglFormatted ?></b>.
      </div>
    <?php endif; ?>

    <!-- Tabel Barang Masuk -->
    <div class="card">
      <h3>📥 Barang Masuk – <?= $tglFormatted ?></h3>
      <?php if (empty($rowsMasuk)): ?>
        <p style="color:#94a3b8;font-size:.9rem;">Tidak ada barang masuk pada tanggal ini.</p>
      <?php else: ?>
        <div class="tabel-wrap">
          <table>
            <thead>
              <tr>
                <th style="width:50px">No</th>
                <th>Nama Barang</th>
                <th style="width:140px">Jumlah Masuk</th>
              </tr>
            </thead>
            <tbody>
              <?php $no=1; foreach ($rowsMasuk as $r): ?>
              <tr>
                <td><?= $no++ ?></td>
                <td><b><?= htmlspecialchars($r['sku']) ?></b> &nbsp; <?= htmlspecialchars($r['nama_barang']) ?></td>
                <td><span class="badge badge-green">+<?= $r['jumlah'] ?> unit</span></td>
              </tr>
              <?php endforeach; ?>
              <tr style="font-weight:700;background:#f8fafc">
                <td colspan="2" style="text-align:right">Total</td>
                <td><span class="badge badge-green">+<?= $totalMasuk ?> unit</span></td>
              </tr>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>

    <!-- Tabel Barang Keluar -->
    <div class="card">
      <h3>📤 Barang Keluar – <?= $tglFormatted ?></h3>
      <?php if (empty($rowsKeluar)): ?>
        <p style="color:#94a3b8;font-size:.9rem;">Tidak ada barang keluar pada tanggal ini.</p>
      <?php else: ?>
        <div class="tabel-wrap">
          <table>
            <thead>
              <tr>
                <th style="width:50px">No</th>
                <th>Nama Barang</th>
                <th style="width:140px">Jumlah Keluar</th>
              </tr>
            </thead>
            <tbody>
              <?php $no=1; foreach ($rowsKeluar as $r): ?>
              <tr>
                <td><?= $no++ ?></td>
                <td><b><?= htmlspecialchars($r['sku']) ?></b> &nbsp; <?= htmlspecialchars($r['nama_barang']) ?></td>
                <td><span class="badge badge-red">-<?= $r['jumlah'] ?> unit</span></td>
              </tr>
              <?php endforeach; ?>
              <tr style="font-weight:700;background:#f8fafc">
                <td colspan="2" style="text-align:right">Total</td>
                <td><span class="badge badge-red">-<?= $totalKeluar ?> unit</span></td>
              </tr>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>

    <!-- Tabel Ringkasan Stok -->
    <?php if (!empty($rowsStok)): ?>
    <div class="card">
      <h3>📦 Ringkasan Stok Barang Bergerak</h3>
      <div class="tabel-wrap">
        <table>
          <thead>
            <tr>
              <th style="width:50px">No</th>
              <th>Nama Barang</th>
              <th>Masuk</th>
              <th>Keluar</th>
              <th>Stok Saat Ini</th>
            </tr>
          </thead>
          <tbody>
            <?php $no=1; foreach ($rowsStok as $r): ?>
            <tr>
              <td><?= $no++ ?></td>
              <td><b><?= htmlspecialchars($r['sku']) ?></b> &nbsp; <?= htmlspecialchars($r['nama_barang']) ?></td>
              <td><span class="badge badge-green">+<?= $r['total_masuk'] ?></span></td>
              <td><span class="badge badge-red">-<?= $r['total_keluar'] ?></span></td>
              <td>
                <?php
                  $s = $r['stok_sekarang'];
                  if ($s < 10)     echo "<span class='badge badge-red'>$s unit ⚠️</span>";
                  elseif ($s < 30) echo "<span class='badge badge-yellow'>$s unit</span>";
                  else             echo "<span class='badge badge-green'>$s unit</span>";
                ?>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
    <?php endif; ?>

  <?php endif; // end $adaLaporan ?>

</div><!-- .content -->

<script>
function cetakLaporan() {
  const area = document.getElementById('area-cetak-laporan');
  if (!area) return;
  area.style.display = 'block';
  window.print();
  setTimeout(() => { area.style.display = 'none'; }, 500);
}
</script>

<?php include __DIR__ . '/../app/includes/footer.php'; ?>
