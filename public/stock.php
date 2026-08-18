<?php
require_once __DIR__ . '/../app/config/koneksi.php';
if (session_status() === PHP_SESSION_NONE) session_start();
if (!isset($_SESSION['login'])) { header('Location: login.php'); exit; }
hydrateSessionUser($conn);
require_once __DIR__ . '/../app/helpers/import_transaksi.php';

$pesan = '';
$canManageBarang = canManageMasterBarang();
$showStoreColumn = isSuperAdmin();
$showActionColumn = $canManageBarang;
$normalColspan = 5 + ($showStoreColumn ? 1 : 0) + ($showActionColumn ? 1 : 0);
$printColspan = 5;

function normalizeText(string $text): string {
    $text = strtolower($text);
    $text = preg_replace('/[^a-z0-9\s]+/u', ' ', $text);
    return trim(preg_replace('/\s+/', ' ', $text));
}

function inferCategory(string $name): string {
    $name = normalizeText($name);
    $categories = [
        'Alat Tulis' => ['pensil', 'pulpen', 'pena', 'spidol', 'penghapus', 'penggaris', 'marker', 'tip ex', 'krayon', 'highlighter'],
        'Kertas & Buku' => ['kertas', 'buku', 'notebook', 'hvs', 'karton', 'label', 'memo'],
        'Aksesoris Kantor' => ['staples', 'klip', 'paper clip', 'tray', 'folder', 'map', 'binder', 'hole punch', 'pin'],
        'Elektronik' => ['printer', 'scanner', 'mouse', 'keyboard', 'charger', 'adapter', 'speaker', 'headset', 'monitor', 'laptop', 'kamera', 'battery'],
        'Kebersihan' => ['tisu', 'pembersih', 'sabun', 'disinfektan', 'lap', 'sapu', 'pembalut'],
    ];

    $scores = array_fill_keys(array_keys($categories), 0);
    foreach ($categories as $category => $keywords) {
        foreach ($keywords as $keyword) {
            if (strpos($name, $keyword) !== false) $scores[$category]++;
        }
    }
    arsort($scores);
    $bestCategory = key($scores);
    return ($bestCategory !== null && $scores[$bestCategory] > 0) ? $bestCategory : 'Lainnya';
}

function getDefaultCategories(): array {
    return [
        'Alat Tulis' => 'Alat Tulis',
        'Kertas & Buku' => 'Kertas & Buku',
        'Aksesoris Kantor' => 'Aksesoris Kantor',
        'Elektronik' => 'Elektronik',
        'Kebersihan' => 'Kebersihan',
        'Lainnya' => 'Lainnya',
    ];
}

function getUniqueCategories(mysqli $conn): array {
    $result = mysqli_query($conn, "SELECT DISTINCT kategori FROM barang b WHERE kategori IS NOT NULL AND kategori != '' AND " . tenantCondition('b') . " ORDER BY kategori ASC");
    $categories = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) $categories[] = $row['kategori'];
        mysqli_free_result($result);
    }
    return $categories;
}

function getCategoryFromRow(array $row): string {
    return !empty($row['kategori']) ? $row['kategori'] : inferCategory($row['nama_barang']);
}

function validSku(string $sku): bool {
    return (bool)preg_match('/^[A-Z0-9][A-Z0-9._-]{0,99}$/', $sku);
}

// Tambah master barang: SKU, nama, dan kategori. Stok selalu dimulai dari 0.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tambah'])) {
    if (!$canManageBarang) {
        $pesan = '<div class="alert alert-danger">❌ Staff tidak memiliki akses menambah master barang. Hubungi Owner toko.</div>';
    } else {
        $sku = dstokinNormalizeSku((string)($_POST['sku'] ?? ''));
        $namaBarang = trim((string)($_POST['nama_barang'] ?? ''));
        $kategoriBarang = trim((string)($_POST['kategori'] ?? ''));
        $storeId = isSuperAdmin() ? (int)($_POST['store_id'] ?? 0) : (int)currentStoreId();

        if ($storeId <= 0) {
            $pesan = '<div class="alert alert-danger">❌ Pilih toko terlebih dahulu.</div>';
        } elseif ($sku === '') {
            $pesan = '<div class="alert alert-danger">❌ SKU wajib diisi.</div>';
        } elseif (!validSku($sku)) {
            $pesan = '<div class="alert alert-danger">❌ Format SKU tidak valid. Gunakan huruf/angka tanpa spasi; tanda -, _, dan . diperbolehkan.</div>';
        } elseif ($namaBarang === '') {
            $pesan = '<div class="alert alert-danger">❌ Nama barang wajib diisi.</div>';
        } elseif ($kategoriBarang === '') {
            $pesan = '<div class="alert alert-danger">❌ Kategori wajib diisi.</div>';
        } else {
            $stmt = mysqli_prepare($conn, 'INSERT INTO barang (store_id, sku, nama_barang, kategori, stok) VALUES (?, ?, ?, ?, 0)');
            if (!$stmt) {
                $pesan = '<div class="alert alert-danger">❌ Gagal menyiapkan penyimpanan barang.</div>';
            } else {
                mysqli_stmt_bind_param($stmt, 'isss', $storeId, $sku, $namaBarang, $kategoriBarang);
                if (mysqli_stmt_execute($stmt)) {
                    $pesan = '<div class="alert alert-success">✅ Barang berhasil didaftarkan dengan SKU <b>' . htmlspecialchars($sku) . '</b>. Stok awal 0; masukkan riwayat melalui CSV atau menu transaksi.</div>';
                } elseif (mysqli_stmt_errno($stmt) === 1062) {
                    $pesan = '<div class="alert alert-danger">❌ SKU <b>' . htmlspecialchars($sku) . '</b> sudah terdaftar pada toko ini. Gunakan SKU yang berbeda.</div>';
                } else {
                    $pesan = '<div class="alert alert-danger">❌ Gagal menyimpan barang: ' . htmlspecialchars(mysqli_stmt_error($stmt)) . '</div>';
                }
                mysqli_stmt_close($stmt);
            }
        }
    }
}

// Update identitas master barang. Stok hanya berubah melalui transaksi.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update'])) {
    if (!$canManageBarang) {
        $pesan = '<div class="alert alert-danger">❌ Staff tidak memiliki akses mengubah master barang.</div>';
    } else {
        $id = (int)($_POST['edit_id'] ?? 0);
        $sku = dstokinNormalizeSku((string)($_POST['edit_sku'] ?? ''));
        $nama = trim((string)($_POST['edit_nama'] ?? ''));
        $kategoriBarang = trim((string)($_POST['edit_kategori'] ?? ''));

        if ($id <= 0 || $sku === '' || $nama === '' || $kategoriBarang === '') {
            $pesan = '<div class="alert alert-danger">❌ SKU, nama barang, dan kategori wajib diisi.</div>';
        } elseif (!validSku($sku)) {
            $pesan = '<div class="alert alert-danger">❌ Format SKU tidak valid.</div>';
        } else {
            $stmt = mysqli_prepare($conn, 'UPDATE barang SET sku = ?, nama_barang = ?, kategori = ? WHERE id = ? AND ' . tenantCondition());
            if (!$stmt) {
                $pesan = '<div class="alert alert-danger">❌ Gagal menyiapkan pembaruan barang.</div>';
            } else {
                mysqli_stmt_bind_param($stmt, 'sssi', $sku, $nama, $kategoriBarang, $id);
                if (mysqli_stmt_execute($stmt)) {
                    $pesan = '<div class="alert alert-success">✅ Data barang berhasil diperbarui.</div>';
                } elseif (mysqli_stmt_errno($stmt) === 1062) {
                    $pesan = '<div class="alert alert-danger">❌ SKU <b>' . htmlspecialchars($sku) . '</b> sudah digunakan barang lain.</div>';
                } else {
                    $pesan = '<div class="alert alert-danger">❌ Gagal memperbarui barang: ' . htmlspecialchars(mysqli_stmt_error($stmt)) . '</div>';
                }
                mysqli_stmt_close($stmt);
            }
        }
    }
}

if (isset($_GET['hapus'])) {
    if (!$canManageBarang) {
        header('Location: stock.php?forbidden=1');
        exit;
    }
    $id = (int)$_GET['hapus'];
    $stmt = mysqli_prepare($conn, 'DELETE FROM barang WHERE id = ? AND ' . tenantCondition());
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    header('Location: stock.php?hapus_ok=1');
    exit;
}
if (isset($_GET['hapus_ok'])) $pesan = '<div class="alert alert-success">✅ Barang berhasil dihapus.</div>';
if (isset($_GET['forbidden'])) $pesan = '<div class="alert alert-danger">❌ Akses ditolak.</div>';

// Satu tempat upload riwayat barang masuk dan keluar.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['import'])) {
    if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
        $pesan = '<div class="alert alert-danger">❌ File gagal diunggah. Pilih kembali file template CSV atau Excel.</div>';
    } else {
        $file = $_FILES['file'];
        $extension = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));
        $storeId = isSuperAdmin() ? (int)($_POST['import_store_id'] ?? 0) : (int)currentStoreId();

        try {
            if ($storeId <= 0) throw new RuntimeException('Pilih toko tujuan impor terlebih dahulu.');
            if (!in_array($extension, ['csv', 'xlsx'], true)) throw new RuntimeException('Format file harus CSV atau Excel .xlsx.');
            if ((int)$file['size'] > 5 * 1024 * 1024) throw new RuntimeException('Ukuran file maksimal 5 MB. Pecah data menjadi beberapa file jika lebih besar.');

            $rows = dstokinReadUploadedRows($file['tmp_name'], $extension);
            $products = dstokinLoadProductMap($conn, $storeId);
            if (empty($products)) {
                throw new RuntimeException('Belum ada master barang pada toko ini. Daftarkan SKU, nama barang, dan kategori terlebih dahulu.');
            }

            $validated = dstokinValidateImportRows($rows, $products, $storeId);
            if (!empty($validated['errors'])) {
                $shown = array_slice($validated['errors'], 0, 50);
                $more = count($validated['errors']) - count($shown);
                $html = implode('<br>', array_map('htmlspecialchars', $shown));
                if ($more > 0) $html .= '<br>... dan ' . $more . ' kesalahan lainnya.';
                $pesan = '<div class="alert alert-danger"><b>❌ Impor dibatalkan. Tidak ada data yang disimpan.</b><br>' . $html . '</div>';
            } else {
                $importResult = dstokinImportTransactions($conn, $storeId, $validated['candidates']);
                $pesan = '<div class="alert alert-success">✅ Impor selesai. '
                    . '<b>' . $importResult['masuk'] . '</b> transaksi masuk dan '
                    . '<b>' . $importResult['keluar'] . '</b> transaksi keluar berhasil disimpan pada '
                    . '<b>' . $importResult['affected_products'] . '</b> barang.';
                if ($importResult['duplicates'] > 0) {
                    $pesan .= ' <b>' . $importResult['duplicates'] . '</b> data duplikat dilewati agar stok tidak terhitung dua kali.';
                }
                $pesan .= '</div>';
            }
        } catch (Throwable $e) {
            $pesan = '<div class="alert alert-danger">❌ Impor gagal: ' . htmlspecialchars($e->getMessage()) . '</div>';
        }
    }
}

$cari = trim((string)($_GET['cari'] ?? ''));
$kategori = trim((string)($_GET['kategori'] ?? 'semua'));
$tenantSql = tenantCondition('b');
$where = [$tenantSql];
if ($cari !== '') {
    $safe = mysqli_real_escape_string($conn, $cari);
    $where[] = "(b.nama_barang LIKE '%$safe%' OR b.sku LIKE '%$safe%')";
}
if ($kategori !== '' && $kategori !== 'semua') {
    $safeCategory = mysqli_real_escape_string($conn, $kategori);
    $where[] = "b.kategori = '$safeCategory'";
}
$query = "SELECT b.*, s.nama_toko FROM barang b LEFT JOIN stores s ON s.id = b.store_id WHERE " . implode(' AND ', $where) . " ORDER BY b.nama_barang ASC";
$result = mysqli_query($conn, $query);
$rows = $result ? mysqli_fetch_all($result, MYSQLI_ASSOC) : [];
foreach ($rows as &$row) $row['kategori'] = getCategoryFromRow($row);
unset($row);

$totalStok = array_sum(array_column($rows, 'stok'));
$tanggalCetak = date('d/m/Y H:i:s');
$stores = getAllStores($conn);
include __DIR__ . '/../app/includes/header.php';
?>

<style>
/* ── CSS Khusus Cetak ── */
@media print {
  /* Sembunyikan semua elemen UI */
  .sidebar, .topbar, .no-print { display: none !important; }
  .main { display: block !important; margin: 0 !important; }
  .content { padding: 0 !important; margin: 0 !important; }
  body { background: #fff !important; }

  /* Tampilkan area cetak */
  #area-cetak-barang { display: block !important; }

  #area-cetak-barang table {
    width: 100%; border-collapse: collapse; font-size: 11pt; margin-top: 12px;
  }
  #area-cetak-barang th, #area-cetak-barang td {
    border: 1px solid #555; padding: 6px 10px;
  }
  #area-cetak-barang th { background: #dde3ec !important; font-weight: bold; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
  #area-cetak-barang tfoot td { font-weight: bold; background: #f1f5f9 !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
  .stok-rendah { color: #b91c1c !important; font-weight: bold; }
  .stok-sedang { color: #854d0e !important; }
  .stok-aman   { color: #166534 !important; }
}

/* Sembunyikan area cetak di tampilan layar */
#area-cetak-barang { display: none; }

/* Modal styles */
.modal {
  display: none;
  position: fixed;
  z-index: 1000;
  left: 0;
  top: 0;
  width: 100%;
  height: 100%;
  background-color: rgba(0,0,0,0.4);
}
.modal-content {
  background-color: #fff;
  margin: 10% auto;
  padding: 20px;
  border: 1px solid #888;
  width: 90%;
  max-width: 500px;
  border-radius: 8px;
  box-shadow: 0 4px 6px rgba(0,0,0,0.1);
}
.close {
  color: #aaa;
  float: right;
  font-size: 28px;
  font-weight: bold;
  cursor: pointer;
}
.close:hover {
  color: #000;
}

</style>


<!-- AREA CETAK PDF (hanya muncul saat print)                  -->

<div id="area-cetak-barang" style="font-family:Arial,sans-serif;padding:20px;color:#000;">

  <!-- Kop dokumen -->
  <div style="border-bottom:2px solid #333;padding-bottom:12px;margin-bottom:14px;">
    <h2 style="margin:0 0 4px;font-size:16pt;">LAPORAN DATA BARANG</h2>
    <p style="margin:2px 0;font-size:10pt;">Sistem D-Stokin</p>
    <table style="border:none;margin-top:8px;font-size:10pt;width:auto;">
      <tr>
        <td style="border:none;padding:1px 16px 1px 0;width:130px;">Tanggal Cetak</td>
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
        <td style="border:none;padding:1px 16px 1px 0;">Total Jenis Barang</td>
        <td style="border:none;padding:1px 0;">: <?= count($rows) ?> jenis</td>
      </tr>
      <tr>
        <td style="border:none;padding:1px 16px 1px 0;">Total Stok</td>
        <td style="border:none;padding:1px 0;">: <?= number_format($totalStok) ?> unit</td>
      </tr>
      <?php if ($cari): ?>
      <tr>
        <td style="border:none;padding:1px 16px 1px 0;">Filter Pencarian</td>
        <td style="border:none;padding:1px 0;">: "<?= htmlspecialchars($cari) ?>"</td>
      </tr>
      <?php endif; ?>
    </table>
  </div>

  <!-- Tabel barang -->
  <table>
    <thead>
      <tr>
        <th style="width:40px;text-align:center;">No</th>
        <th style="width:110px;text-align:center;">SKU</th>
        <th>Nama Barang</th>
        <th style="width:120px">Kategori</th>
        <th style="width:120px">Stok</th>
      </tr>
    </thead>
    <tbody>
      <?php if (empty($rows)): ?>
        <tr>
          <td colspan="<?= $printColspan ?>" style="text-align:center;color:#94a3b8;padding:24px;">
            <?= $cari || ($kategori && $kategori !== 'semua')
                ? "Barang <b>".htmlspecialchars($cari ?: $kategori)."</b> tidak ditemukan."
                : "Belum ada data barang." ?>
          </td>
        </tr>
      <?php else:
        $no = 1;
        foreach ($rows as $row):
          $s = (int)$row['stok'];
          if ($s < 10)     { $cls = 'stok-rendah'; $ket = '⚠ Stok Rendah'; }
          elseif ($s < 30) { $cls = 'stok-sedang'; $ket = 'Stok Sedang';   }
          else             { $cls = 'stok-aman';   $ket = 'Stok Aman';     }
      ?>
      <tr>
        <td><?= $no++ ?></td>
        <td><span class="badge badge-blue"><?= htmlspecialchars($row['sku']) ?></span></td>
        <td><?= htmlspecialchars($row['nama_barang']) ?></td>
        <td><?= htmlspecialchars($row['kategori']) ?></td>
        <td>
          <?php
            if ($s < 10)     echo "<span class='badge badge-red'>$s unit ⚠️</span>";
            elseif ($s < 30) echo "<span class='badge badge-yellow'>$s unit</span>";
            else             echo "<span class='badge badge-green'>$s unit</span>";
          ?>
        </td>

      </tr>
      <?php endforeach; endif; ?>
    </tbody>
    <tfoot>
      <tr>
        <td colspan="3" style="text-align:right;">Total</td>
        <td><?= count($rows) ?> jenis barang</td>
        <td style="text-align:center;"><?= number_format($totalStok) ?> unit</td>
      </tr>
    </tfoot>
  </table>

  <!-- Footer dokumen -->
  <div style="margin-top:16px;font-size:9pt;color:#555;border-top:1px solid #ccc;padding-top:8px;">
    <p>Keterangan: <b style="color:#b91c1c;">⚠ Stok Rendah</b> = kurang dari 10 unit &nbsp;|&nbsp;
       <b style="color:#854d0e;">Stok Sedang</b> = 10–29 unit &nbsp;|&nbsp;
       <b style="color:#166534;">Stok Aman</b> = 30 unit ke atas</p>
    <p style="margin-top:4px;">*** Dokumen ini dicetak otomatis oleh Sistem D-Stokin ***</p>
  </div>
</div>
<!-- ══════════════════════════════════════════════════════════ -->


<!-- HALAMAN NORMAL (layar) -->
<div class="topbar">📋 Data Barang</div>
<div class="content">

  <?= $pesan ?>

  <?php if ($canManageBarang): ?>
  <!-- Form pendaftaran master barang -->
  <div class="card no-print">
    <h3>➕ Daftarkan Barang</h3>
    <p style="font-size:.88rem;color:#64748b;margin-bottom:12px;">
      Daftarkan identitas barang terlebih dahulu. Stok dimulai dari <b>0</b> dan hanya berubah melalui transaksi barang masuk atau keluar.
    </p>
    <form method="POST" action="stock.php">
      <div class="form-row">
        <?php if (isSuperAdmin()): ?>
        <div class="form-group">
          <label>Toko <span style="color:red">*</span></label>
          <select name="store_id" required>
            <option value="">-- Pilih Toko --</option>
            <?php foreach ($stores as $store): ?>
              <option value="<?= $store['id'] ?>"><?= htmlspecialchars($store['nama_toko']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <?php endif; ?>
        <div class="form-group">
          <label>SKU <span style="color:red">*</span></label>
          <input type="text" name="sku" maxlength="100" placeholder="Contoh: BRG-001" pattern="[A-Za-z0-9._-]+" required>
          <small style="color:#64748b;font-size:.75rem;">Kode unik barang, tanpa spasi.</small>
        </div>
        <div class="form-group">
          <label>Nama Barang <span style="color:red">*</span></label>
          <input type="text" name="nama_barang" maxlength="200" placeholder="Contoh: Minyak Goreng 1 Liter" required>
        </div>
        <div class="form-group">
          <label>Kategori <span style="color:red">*</span></label>
          <input type="text" name="kategori" maxlength="120" list="kategori-list" placeholder="Pilih atau ketik kategori" required>
          <datalist id="kategori-list">
            <?php foreach (getUniqueCategories($conn) as $cat): ?>
              <option value="<?= htmlspecialchars($cat) ?>">
            <?php endforeach; ?>
          </datalist>
          <small style="color:#64748b;font-size:.75rem;">Pilih kategori yang tersedia atau ketik kategori baru.</small>
        </div>
        <div class="form-group" style="align-self:flex-end">
          <button type="submit" name="tambah" class="btn btn-primary">➕ Daftarkan Barang</button>
        </div>
      </div>
    </form>
  </div>
  <?php else: ?>
  <div class="card no-print">
    <div class="alert alert-info" style="margin:0;">
      🔒 <b>Mode Staff:</b> Master barang dikelola Owner. Staff tetap dapat mengimpor riwayat transaksi dari SKU yang sudah terdaftar.
    </div>
  </div>
  <?php endif; ?>

  <!-- Satu tempat impor riwayat barang masuk dan keluar -->
  <div class="card no-print">
    <h3>📤 Upload Riwayat Barang Masuk & Keluar</h3>
    <p style="font-size:.88rem;color:#64748b;line-height:1.7;margin-bottom:12px;">
      Gunakan SKU yang sudah terdaftar. Satu file dapat berisi barang yang sama pada tanggal berbeda, banyak barang pada tanggal yang sama, atau hanya salah satu bagian transaksi.
      <br><b>Jumlah:</b> angka bulat tanpa titik, koma, spasi, atau huruf.
      <br><b>Tanggal:</b> format <code>d-m-yyyy</code> atau <code>d/m/yyyy</code>. Hari dan bulan boleh 1 atau 2 digit, misalnya <code>5-1-2026</code>, <code>05-01-2026</code>, <code>5/1/2026</code>, atau <code>05/01/2026</code>.
      <br><b>Urutan harian:</b> bila SKU yang sama memiliki barang masuk dan keluar pada tanggal yang sama, barang masuk dihitung lebih dahulu.
      <br><b>Keamanan:</b> bila satu baris salah atau SKU tidak ditemukan, seluruh impor dibatalkan agar stok tidak setengah berubah.
    </p>
    <div class="tabel-wrap" style="margin-bottom:12px;">
      <table style="min-width:680px;">
        <thead>
          <tr>
            <th colspan="3" style="text-align:center;background:#dcfce7;color:#166534;">BARANG MASUK</th>
            <th colspan="3" style="text-align:center;background:#fee2e2;color:#991b1b;">BARANG KELUAR</th>
          </tr>
          <tr>
            <th>SKU</th><th>Jumlah</th><th>Tanggal</th>
            <th>SKU</th><th>Jumlah</th><th>Tanggal</th>
          </tr>
        </thead>
        <tbody>
          <tr><td>BRG-001</td><td>100</td><td>01-01-2026</td><td>BRG-001</td><td>10</td><td>02-01-2026</td></tr>
          <tr><td>BRG-001</td><td>50</td><td>05/01/2026</td><td>BRG-002</td><td>5</td><td>02/01/2026</td></tr>
        </tbody>
      </table>
    </div>
    <p style="margin-bottom:14px;">
      <a href="download_template.php" style="color:#0ea5e9;text-decoration:none;font-weight:600;">📥 Download Template CSV</a>
      &nbsp;|&nbsp;
      <a href="download_template_excel.php" style="color:#0ea5e9;text-decoration:none;font-weight:600;">📋 Download Template Excel</a>
    </p>
    <form method="POST" action="stock.php" enctype="multipart/form-data">
      <div class="form-row">
        <?php if (isSuperAdmin()): ?>
        <div class="form-group" style="flex:1;min-width:200px;">
          <label>Toko Tujuan Import <span style="color:red">*</span></label>
          <select name="import_store_id" required>
            <option value="">-- Pilih Toko --</option>
            <?php foreach ($stores as $store): ?>
              <option value="<?= $store['id'] ?>"><?= htmlspecialchars($store['nama_toko']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <?php endif; ?>
        <div class="form-group" style="flex:1;min-width:240px;">
          <label>Pilih File CSV atau Excel <span style="color:red">*</span></label>
          <input type="file" name="file" accept=".csv,.xlsx" required>
          <small style="color:#64748b;font-size:.75rem;">Maksimal 5 MB. Jangan mengubah susunan enam kolom template.</small>
        </div>
        <div class="form-group" style="align-self:flex-end">
          <button type="submit" name="import" class="btn btn-success">📤 Validasi & Import</button>
        </div>
      </div>
    </form>
  </div>

  <!-- Daftar barang -->
  <div class="card">
    <h3>📋 Daftar Barang</h3>

    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:16px;">
      <!-- Pencarian -->
      <form method="GET" action="stock.php" class="no-print">
        <div class="search-box" style="margin:0;display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
          <input type="text" name="cari" placeholder="🔍 Cari SKU atau nama barang..."
                 value="<?= htmlspecialchars($cari) ?>">
          <select name="kategori" style="padding:9px 12px;border:1px solid #cbd5e1;border-radius:8px;background:#fff;color:#0f172a;">
            <option value="semua">Semua Kategori</option>
            <?php 
            $defaultCats = getDefaultCategories();
            $uniqueCats = getUniqueCategories($conn);
            $customCats = array_diff($uniqueCats, array_keys($defaultCats));
            ?>
            <?php foreach ($defaultCats as $key => $label): ?>
              <option value="<?= htmlspecialchars($key) ?>" <?= $kategori === $key ? 'selected' : '' ?>><?= htmlspecialchars($label) ?> </option>
            <?php endforeach; ?>
            <?php if (!empty($customCats)): ?>
              <optgroup label="Kategori Custom">
                <?php foreach ($customCats as $cat): ?>
                  <option value="<?= htmlspecialchars($cat) ?>" <?= $kategori === $cat ? 'selected' : '' ?>><?= htmlspecialchars($cat) ?> ✨</option>
                <?php endforeach; ?>
              </optgroup>
            <?php endif; ?>
          </select>
          <button type="submit" class="btn btn-primary">Cari</button>
          <?php if ($cari || ($kategori && $kategori !== 'semua')): ?>
            <a href="stock.php" class="btn" style="background:#e2e8f0;color:#475569;">✕ Reset</a>
          <?php endif; ?>
        </div>
      </form>

      <!-- Tombol Cetak PDF -->
      <button onclick="cetakPDF()" class="btn no-print"
              style="background:#dc2626;color:#fff;">
        🖨️ Cetak PDF
      </button>
    </div>

    <?php if ($cari || ($kategori && $kategori !== 'semua')): ?>
      <p class="alert alert-info no-print">
        <?php if ($cari): ?>
          🔍 Hasil pencarian: <b><?= htmlspecialchars($cari) ?></b>
        <?php endif; ?>
        <?php if ($kategori && $kategori !== 'semua'): ?>
          <br>📂 Kategori: <b><?= htmlspecialchars($kategori) ?></b>
        <?php endif; ?>
        (<?= count($rows) ?> barang ditemukan)
      </p>
    <?php endif; ?>

    <div class="tabel-wrap">
      <table>
        <thead>
          <tr>
            <th style="width:60px">No</th>
            <th style="width:130px">SKU</th>
            <?php if ($showStoreColumn): ?><th>Toko</th><?php endif; ?>
            <th>Nama Barang</th>
            <th style="width:140px">Kategori</th>
            <th style="width:120px">Stok</th>
            <?php if ($showActionColumn): ?><th style="width:100px" class="no-print">Aksi</th><?php endif; ?>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($rows)): ?>
            <tr>
              <td colspan="<?= $normalColspan ?>" style="text-align:center;color:#94a3b8;padding:24px;">
                <?= $cari || ($kategori && $kategori !== 'semua')
                    ? "Barang <b>".htmlspecialchars($cari ?: $kategori)."</b> tidak ditemukan."
                    : "Belum ada data barang." ?>
              </td>
            </tr>
          <?php else:
            $no = 1;
            foreach ($rows as $row): ?>
            <tr>
              <td><?= $no++ ?></td>
              <td><span class="badge badge-blue"><?= htmlspecialchars($row['sku']) ?></span></td>
              <?php if ($showStoreColumn): ?><td><?= htmlspecialchars($row['nama_toko'] ?? '-') ?></td><?php endif; ?>
              <td><?= htmlspecialchars($row['nama_barang']) ?></td>
              <td><?= htmlspecialchars($row['kategori']) ?></td>
              <td>
                <?php
                  $s = (int)$row['stok'];
                  if ($s < 10)     echo "<span class='badge badge-red'>$s unit ⚠️</span>";
                  elseif ($s < 30) echo "<span class='badge badge-yellow'>$s unit</span>";
                  else             echo "<span class='badge badge-green'>$s unit</span>";
                ?>
              </td>
              <?php if ($showActionColumn): ?>
              <td class="no-print">
                <button type="button" class="btn btn-warning" style="display:inline-block;padding:5px 12px;font-size:.82rem;margin-right:5px;"
                        data-id="<?= (int)$row['id'] ?>"
                        data-sku="<?= htmlspecialchars($row['sku'], ENT_QUOTES, 'UTF-8') ?>"
                        data-nama="<?= htmlspecialchars($row['nama_barang'], ENT_QUOTES, 'UTF-8') ?>"
                        data-kategori="<?= htmlspecialchars($row['kategori'], ENT_QUOTES, 'UTF-8') ?>"
                        onclick="openEditModalFromButton(this)">✏️ Edit</button>
                <a href="stock.php?hapus=<?= $row['id'] ?>"
                   class="btn btn-danger" style="display:inline-block;padding:5px 12px;font-size:.82rem;"
                   onclick="return confirm('Hapus barang ini?\nSemua transaksinya ikut terhapus.')">
                  🗑️ Hapus
                </a>
              </td>
              <?php endif; ?>
            </tr>
            <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>

    <div style="margin-top:12px;font-size:.85rem;color:#64748b;" class="no-print">
      Total: <b><?= count($rows) ?> jenis barang</b> &nbsp;|&nbsp; Total stok: <b><?= number_format($totalStok) ?> unit</b>
    </div>
  </div>

</div><!-- .content -->


<script>
function cetakPDF() {
  const area = document.getElementById('area-cetak-barang');
  if (!area) return;
  area.style.display = 'block';
  window.print();
  setTimeout(() => { area.style.display = 'none'; }, 500);
}
</script>

<?php if ($showActionColumn): ?>
<!-- Modal Edit Barang -->
<div id="editModal" class="modal">
  <div class="modal-content">
    <span class="close" onclick="closeEditModal()">&times;</span>
    <h3>✏️ Edit Barang</h3>
    <form method="POST" action="stock.php">
      <input type="hidden" name="edit_id" id="edit_id">
      <div class="form-group">
        <label>SKU <span style="color:red">*</span></label>
        <input type="text" name="edit_sku" id="edit_sku" maxlength="100" pattern="[A-Za-z0-9._-]+" required>
        <small style="color:#64748b;font-size:.75rem;">Perubahan SKU akan berlaku untuk impor berikutnya.</small>
      </div>
      <div class="form-group">
        <label>Nama Barang <span style="color:red">*</span></label>
        <input type="text" name="edit_nama" id="edit_nama" placeholder="Contoh: Pensil 2B" required>
      </div>
      <div class="form-group">
        <label>Kategori <span style="color:red">*</span></label>
        <input type="text" name="edit_kategori" id="edit_kategori" list="kategori-list-edit" placeholder="Pilih atau ketik kategori baru" required>
        <datalist id="kategori-list-edit">
          <?php foreach (getUniqueCategories($conn) as $cat): ?>
            <option value="<?= htmlspecialchars($cat) ?>">
          <?php endforeach; ?>
        </datalist>
        <small style="color:#64748b;font-size:.75rem;">Kategori wajib diisi.</small>
      </div>
      <div style="text-align:right;margin-top:16px;">
        <button type="button" class="btn" style="background:#e2e8f0;color:#475569;margin-right:8px;" onclick="closeEditModal()">Batal</button>
        <button type="submit" name="update" class="btn btn-primary">💾 Update Barang</button>
      </div>
    </form>
  </div>
</div>

<script>
function openEditModalFromButton(button) {
  document.getElementById('edit_id').value = button.dataset.id || '';
  document.getElementById('edit_sku').value = button.dataset.sku || '';
  document.getElementById('edit_nama').value = button.dataset.nama || '';
  document.getElementById('edit_kategori').value = button.dataset.kategori || '';
  document.getElementById('editModal').style.display = 'block';
}

function closeEditModal() {
  document.getElementById('editModal').style.display = 'none';
}

// Close modal when clicking outside
window.onclick = function(event) {
  const modal = document.getElementById('editModal');
  if (event.target === modal) {
    modal.style.display = 'none';
  }
}
</script>
<?php endif; ?>

<?php include __DIR__ . '/../app/includes/footer.php'; ?>
