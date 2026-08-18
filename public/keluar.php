<?php
require_once __DIR__ . '/../app/config/koneksi.php';
include __DIR__ . '/../app/includes/header.php';

$pesan = '';

// Simpan transaksi keluar
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['keluar'])) {
    $id_barang = (int)($_POST['id_barang'] ?? 0);
    $tanggal   = trim($_POST['tanggal'] ?? '');
    $jumlah    = (int)($_POST['jumlah'] ?? 0);

    if ($id_barang <= 0) {
        $pesan = '<div class="alert alert-danger">❌ Pilih barang terlebih dahulu.</div>';
    } elseif ($tanggal === '') {
        $pesan = '<div class="alert alert-danger">❌ Tanggal harus diisi.</div>';
    } elseif ($jumlah <= 0) {
        $pesan = '<div class="alert alert-danger">❌ Jumlah harus lebih dari 0.</div>';
    } else {
        $barangSql = "SELECT id, store_id, sku, stok, nama_barang FROM barang b WHERE id = ? AND " . tenantCondition('b') . " LIMIT 1";
        $stmtBarang = mysqli_prepare($conn, $barangSql);
        mysqli_stmt_bind_param($stmtBarang, 'i', $id_barang);
        mysqli_stmt_execute($stmtBarang);
        $barang = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtBarang));
        mysqli_stmt_close($stmtBarang);

        if (!$barang) {
            $pesan = '<div class="alert alert-danger">❌ Barang tidak ditemukan atau bukan milik toko ini.</div>';
        } elseif ((int)$barang['stok'] < $jumlah) {
            $pesan = '<div class="alert alert-danger">❌ Stok tidak mencukupi! Stok <b>' . htmlspecialchars($barang['nama_barang']) . '</b> saat ini hanya <b>' . (int)$barang['stok'] . ' unit</b>.</div>';
        } else {
            $storeId = (int)$barang['store_id'];
            mysqli_begin_transaction($conn);
            try {
                $stmt = mysqli_prepare($conn, "INSERT INTO barang_keluar (store_id, id_barang, tanggal, jumlah) VALUES (?, ?, ?, ?)");
                if (!$stmt) throw new RuntimeException('Query barang keluar gagal.');
                mysqli_stmt_bind_param($stmt, 'iisi', $storeId, $id_barang, $tanggal, $jumlah);
                if (!mysqli_stmt_execute($stmt)) throw new RuntimeException(mysqli_stmt_error($stmt));
                mysqli_stmt_close($stmt);

                $stmt2 = mysqli_prepare($conn, "UPDATE barang SET stok = stok - ? WHERE id = ? AND store_id = ?");
                if (!$stmt2) throw new RuntimeException('Query update stok gagal.');
                mysqli_stmt_bind_param($stmt2, 'iii', $jumlah, $id_barang, $storeId);
                if (!mysqli_stmt_execute($stmt2)) throw new RuntimeException(mysqli_stmt_error($stmt2));
                mysqli_stmt_close($stmt2);

                mysqli_commit($conn);
                $pesan = '<div class="alert alert-success">✅ Barang keluar berhasil dicatat.</div>';
            } catch (Throwable $e) {
                mysqli_rollback($conn);
                $pesan = '<div class="alert alert-danger">❌ Gagal menyimpan barang keluar: ' . htmlspecialchars($e->getMessage()) . '</div>';
            }
        }
    }
}

$listBarang = mysqli_query($conn,
    "SELECT b.id, b.sku, b.nama_barang, b.stok, s.nama_toko FROM barang b LEFT JOIN stores s ON s.id = b.store_id WHERE " . tenantCondition('b') . " ORDER BY b.nama_barang ASC");

$riwayat = mysqli_query($conn,
    "SELECT bk.*, b.sku, b.nama_barang, s.nama_toko
     FROM barang_keluar bk
     JOIN barang b ON bk.id_barang = b.id
     LEFT JOIN stores s ON s.id = bk.store_id
     WHERE " . tenantCondition('bk') . "
     ORDER BY bk.tanggal DESC, bk.id DESC
     LIMIT 20");
?>

<div class="topbar">📤 Barang Keluar</div>
<div class="content">

  <?= $pesan ?>

  <div class="card">
    <h3>📤 Catat Barang Keluar</h3>
    <form method="POST" action="keluar.php">
      <div class="form-row">
        <div class="form-group">
          <label>Tanggal Barang Keluar <span style="color:red">*</span></label>
          <input type="date" name="tanggal" value="<?= date('Y-m-d') ?>" required>
        </div>
        <div class="form-group">
          <label>Nama Barang <span style="color:red">*</span></label>
          <select name="id_barang" required>
            <option value="">-- Pilih Barang --</option>
            <?php while ($b = mysqli_fetch_assoc($listBarang)): ?>
              <option value="<?= $b['id'] ?>">
                [<?= htmlspecialchars($b['sku']) ?>] <?= htmlspecialchars($b['nama_barang']) ?><?= isSuperAdmin() ? " - " . htmlspecialchars($b['nama_toko'] ?? '-') : "" ?> (Stok: <?= $b['stok'] ?>)
              </option>
            <?php endwhile; ?>
          </select>
        </div>
        <div class="form-group">
          <label>Jumlah <span style="color:red">*</span></label>
          <input type="number" name="jumlah" placeholder="Contoh: 10" min="1" required>
        </div>
        <div class="form-group" style="align-self:flex-end">
          <button type="submit" name="keluar" class="btn btn-danger">📤 Simpan Keluar</button>
        </div>
      </div>
    </form>
  </div>

  <div class="card">
    <h3>📋 Riwayat Barang Keluar (20 Terakhir)</h3>
    <div class="tabel-wrap">
      <table>
        <thead>
          <tr>
            <th style="width:50px">No</th>
            <?php if (isSuperAdmin()): ?><th>Toko</th><?php endif; ?>
            <th>Tanggal Keluar</th>
            <th>Nama Barang</th>
            <th>Jumlah</th>
          </tr>
        </thead>
        <tbody>
          <?php $no = 1; if (mysqli_num_rows($riwayat) === 0): ?>
            <tr><td colspan="<?= isSuperAdmin() ? 5 : 4 ?>" style="text-align:center;color:#94a3b8;padding:20px;">Belum ada data barang keluar.</td></tr>
          <?php else: while ($row = mysqli_fetch_assoc($riwayat)): ?>
            <tr>
              <td><?= $no++ ?></td>
              <?php if (isSuperAdmin()): ?><td><?= htmlspecialchars($row['nama_toko'] ?? '-') ?></td><?php endif; ?>
              <td><?= date('d/m/Y', strtotime($row['tanggal'])) ?></td>
              <td><span class="badge badge-blue"><?= htmlspecialchars($row['sku']) ?></span> <?= htmlspecialchars($row['nama_barang']) ?></td>
              <td><span class="badge badge-red">-<?= $row['jumlah'] ?> unit</span></td>
            </tr>
          <?php endwhile; endif; ?>
        </tbody>
      </table>
    </div>
  </div>

</div>
<?php include __DIR__ . '/../app/includes/footer.php'; ?>
