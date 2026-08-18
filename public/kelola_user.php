<?php
require_once __DIR__ . '/../app/config/koneksi.php';
if (session_status() === PHP_SESSION_NONE) session_start();
if (!isset($_SESSION['login'])) { header('Location: login.php'); exit; }
hydrateSessionUser($conn);
requireStaffManager();
include __DIR__ . '/../app/includes/header.php';

$pesan = '';
$isPlatformAdmin = isSuperAdmin();
$isOwner = isOwner();
$currentStoreId = currentStoreId();

function selectedStoreList(mysqli $conn): array {
    if (isSuperAdmin()) return getAllStores($conn);
    $store = getCurrentStore($conn);
    return $store ? [$store] : [];
}

function getUserForManagement(mysqli $conn, int $id): ?array {
    $stmt = mysqli_prepare($conn, "SELECT id, username, full_name, role, store_id FROM users WHERE id = ? LIMIT 1");
    if (!$stmt) return null;
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    if (!$row) return null;

    if (isSuperAdmin()) return $row;
    if (isOwner() && $row['role'] === 'staff' && (int)$row['store_id'] === (int)currentStoreId()) return $row;
    return null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tambah_toko']) && $isPlatformAdmin) {
    $namaToko = trim($_POST['nama_toko'] ?? '');
    $ownerName = trim($_POST['owner_name'] ?? '');
    if ($namaToko === '') {
        $pesan = '<div class="alert alert-danger">❌ Nama toko wajib diisi.</div>';
    } else {
        $stmt = mysqli_prepare($conn, "INSERT INTO stores (nama_toko, owner_name) VALUES (?, ?)");
        mysqli_stmt_bind_param($stmt, 'ss', $namaToko, $ownerName);
        if (mysqli_stmt_execute($stmt)) {
            header('Location: kelola_user.php?toko_ok=1');
            exit;
        }
        $pesan = '<div class="alert alert-danger">❌ Gagal tambah toko. Nama toko mungkin sudah ada.</div>';
        mysqli_stmt_close($stmt);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tambah'])) {
    $username = trim($_POST['new_username'] ?? '');
    $password = trim($_POST['new_password'] ?? '');
    $fullName = trim($_POST['new_full_name'] ?? '');
    $role = $isPlatformAdmin ? trim($_POST['new_role'] ?? 'staff') : 'staff';
    $storeId = $isPlatformAdmin ? (int)($_POST['new_store_id'] ?? 0) : (int)$currentStoreId;
    $newStoreName = $isPlatformAdmin ? trim($_POST['new_store_name'] ?? '') : '';

    if (!in_array($role, ['owner', 'staff'], true)) $role = 'staff';

    if ($username === '' || $password === '') {
        $pesan = '<div class="alert alert-danger">❌ Username dan password wajib diisi.</div>';
    } elseif (strlen($password) < 6) {
        $pesan = '<div class="alert alert-danger">❌ Password minimal 6 karakter.</div>';
    } elseif (!$isPlatformAdmin && $storeId <= 0) {
        $pesan = '<div class="alert alert-danger">❌ Akun owner belum terhubung ke toko.</div>';
    } else {
        mysqli_begin_transaction($conn);
        try {
            if ($isPlatformAdmin && $newStoreName !== '') {
                $stmtStore = mysqli_prepare($conn, "INSERT INTO stores (nama_toko, owner_name) VALUES (?, ?)");
                if (!$stmtStore) throw new RuntimeException('Query toko gagal.');
                $ownerForStore = $fullName ?: $username;
                mysqli_stmt_bind_param($stmtStore, 'ss', $newStoreName, $ownerForStore);
                if (!mysqli_stmt_execute($stmtStore)) throw new RuntimeException('Nama toko baru sudah digunakan.');
                $storeId = mysqli_insert_id($conn);
                mysqli_stmt_close($stmtStore);
            }

            if ($storeId <= 0) throw new RuntimeException('Pilih toko atau isi nama toko baru.');

            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = mysqli_prepare($conn, "INSERT INTO users (username, password, role, store_id, full_name) VALUES (?, ?, ?, ?, ?)");
            if (!$stmt) throw new RuntimeException('Query user gagal.');
            mysqli_stmt_bind_param($stmt, 'sssis', $username, $hash, $role, $storeId, $fullName);
            if (!mysqli_stmt_execute($stmt)) throw new RuntimeException('Username mungkin sudah digunakan.');
            mysqli_stmt_close($stmt);

            mysqli_commit($conn);
            header('Location: kelola_user.php?tambah_ok=1');
            exit;
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            $pesan = '<div class="alert alert-danger">❌ Gagal tambah user: ' . htmlspecialchars($e->getMessage()) . '</div>';
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['simpan'])) {
    $id = (int)($_POST['id'] ?? 0);
    $usernameBaru = trim($_POST['username'] ?? '');
    $passwordBaru = trim($_POST['password'] ?? '');
    $fullName = trim($_POST['full_name'] ?? '');
    $target = getUserForManagement($conn, $id);

    if (!$target || $usernameBaru === '') {
        $pesan = '<div class="alert alert-danger">❌ Data user tidak valid atau bukan kewenangan akun ini.</div>';
    } elseif (!$isPlatformAdmin && $target['role'] !== 'staff') {
        $pesan = '<div class="alert alert-danger">❌ Owner hanya dapat mengelola staff di toko sendiri.</div>';
    } elseif ($isPlatformAdmin && $target['role'] === 'superadmin') {
        if ($passwordBaru !== '') {
            $hash = password_hash($passwordBaru, PASSWORD_DEFAULT);
            $stmt = mysqli_prepare($conn, "UPDATE users SET username=?, password=?, full_name=? WHERE id=? AND role='superadmin'");
            mysqli_stmt_bind_param($stmt, 'sssi', $usernameBaru, $hash, $fullName, $id);
        } else {
            $stmt = mysqli_prepare($conn, "UPDATE users SET username=?, full_name=? WHERE id=? AND role='superadmin'");
            mysqli_stmt_bind_param($stmt, 'ssi', $usernameBaru, $fullName, $id);
        }
        if ($stmt && mysqli_stmt_execute($stmt)) {
            $pesan = '<div class="alert alert-success">✅ Admin platform berhasil diupdate.</div>';
            if ($id === (int)($_SESSION['user_id'] ?? 0)) $_SESSION['username'] = $usernameBaru;
        } else {
            $pesan = '<div class="alert alert-danger">❌ Gagal update admin. Username mungkin sudah digunakan.</div>';
        }
        if ($stmt) mysqli_stmt_close($stmt);
    } else {
        $role = $isPlatformAdmin ? trim($_POST['role'] ?? 'staff') : 'staff';
        $storeId = $isPlatformAdmin ? (int)($_POST['store_id'] ?? 0) : (int)$currentStoreId;

        if ($storeId <= 0 || !in_array($role, ['owner', 'staff'], true)) {
            $pesan = '<div class="alert alert-danger">❌ Role dan toko wajib valid.</div>';
        } else {
            if ($passwordBaru !== '') {
                $hash = password_hash($passwordBaru, PASSWORD_DEFAULT);
                $stmt = mysqli_prepare($conn, "UPDATE users SET username=?, password=?, role=?, store_id=?, full_name=? WHERE id=? AND role <> 'superadmin'");
                mysqli_stmt_bind_param($stmt, 'sssisi', $usernameBaru, $hash, $role, $storeId, $fullName, $id);
            } else {
                $stmt = mysqli_prepare($conn, "UPDATE users SET username=?, role=?, store_id=?, full_name=? WHERE id=? AND role <> 'superadmin'");
                mysqli_stmt_bind_param($stmt, 'ssisi', $usernameBaru, $role, $storeId, $fullName, $id);
            }
            if ($stmt && mysqli_stmt_execute($stmt)) {
                $pesan = '<div class="alert alert-success">✅ User berhasil diupdate.</div>';
            } else {
                $pesan = '<div class="alert alert-danger">❌ Gagal update user. Username mungkin sudah digunakan.</div>';
            }
            if ($stmt) mysqli_stmt_close($stmt);
        }
    }
}

if (isset($_GET['hapus'])) {
    $id = (int)$_GET['hapus'];
    if ($id === (int)($_SESSION['user_id'] ?? 0)) {
        $pesan = '<div class="alert alert-danger">❌ User yang sedang login tidak bisa menghapus akun sendiri.</div>';
    } else {
        $target = getUserForManagement($conn, $id);
        if (!$target) {
            $pesan = '<div class="alert alert-danger">❌ User tidak ditemukan atau bukan kewenangan akun ini.</div>';
        } elseif ($target['role'] === 'superadmin') {
            $pesan = '<div class="alert alert-danger">❌ Akun Platform Admin tidak boleh dihapus dari UI.</div>';
        } elseif (!$isPlatformAdmin && $target['role'] !== 'staff') {
            $pesan = '<div class="alert alert-danger">❌ Owner hanya dapat menghapus staff di toko sendiri.</div>';
        } else {
            $stmt = mysqli_prepare($conn, "DELETE FROM users WHERE id=? AND role <> 'superadmin'");
            mysqli_stmt_bind_param($stmt, 'i', $id);
            if (mysqli_stmt_execute($stmt)) {
                header('Location: kelola_user.php?hapus_ok=1');
                exit;
            }
            mysqli_stmt_close($stmt);
            $pesan = '<div class="alert alert-danger">❌ Gagal menghapus user.</div>';
        }
    }
}

if (isset($_GET['tambah_ok'])) $pesan = '<div class="alert alert-success">✅ User baru berhasil ditambahkan.</div>';
if (isset($_GET['hapus_ok'])) $pesan = '<div class="alert alert-success">✅ User berhasil dihapus.</div>';
if (isset($_GET['toko_ok'])) $pesan = '<div class="alert alert-success">✅ Toko baru berhasil dibuat.</div>';

$stores = selectedStoreList($conn);
if ($isPlatformAdmin) {
    $users = mysqli_query($conn, "SELECT u.id, u.username, u.full_name, u.role, u.store_id, u.created_at, s.nama_toko
                                  FROM users u
                                  LEFT JOIN stores s ON s.id = u.store_id
                                  ORDER BY FIELD(u.role, 'superadmin', 'owner', 'staff'), s.nama_toko ASC, u.id ASC");
} else {
    $sid = (int)$currentStoreId;
    $users = mysqli_query($conn, "SELECT u.id, u.username, u.full_name, u.role, u.store_id, u.created_at, s.nama_toko
                                  FROM users u
                                  LEFT JOIN stores s ON s.id = u.store_id
                                  WHERE u.role = 'staff' AND u.store_id = $sid
                                  ORDER BY u.id ASC");
}
?>

<div class="topbar">👥 <?= $isPlatformAdmin ? 'Kelola User & Toko' : 'Kelola Staff' ?></div>
<div class="content">
  <?= $pesan ?>

  <div class="alert alert-info">
    🔒 <b>Struktur akses:</b>
    <?php if ($isPlatformAdmin): ?>
      Platform Admin mengelola seluruh toko/client. Owner mengelola staff di toko sendiri. Staff hanya dapat melihat dashboard, data barang, serta input barang masuk/keluar sesuai toko masing-masing.
    <?php else: ?>
      Owner hanya dapat membuat, mengubah, dan menghapus akun staff pada toko sendiri. Owner tidak dapat membuat admin platform dan tidak dapat mengakses data toko lain.
    <?php endif; ?>
  </div>

  <div class="card">
    <h3>➕ <?= $isPlatformAdmin ? 'Tambah User Client' : 'Tambah Staff' ?></h3>
    <form method="POST" action="kelola_user.php">
      <div class="form-row">
        <div class="form-group">
          <label>Username</label>
          <input name="new_username" placeholder="Username baru" required>
        </div>
        <div class="form-group">
          <label>Nama Lengkap</label>
          <input name="new_full_name" placeholder="Nama lengkap">
        </div>
        <div class="form-group">
          <label>Password</label>
          <input type="password" name="new_password" placeholder="Minimal 6 karakter" required>
        </div>
        <?php if ($isPlatformAdmin): ?>
        <div class="form-group">
          <label>Role</label>
          <select name="new_role" required>
            <option value="owner">Owner UMKM</option>
            <option value="staff" selected>Staff</option>
          </select>
        </div>
        <div class="form-group">
          <label>Pilih Toko Existing</label>
          <select name="new_store_id">
            <option value="">-- Pilih toko --</option>
            <?php foreach ($stores as $store): ?>
              <option value="<?= $store['id'] ?>"><?= htmlspecialchars($store['nama_toko']) ?></option>
            <?php endforeach; ?>
          </select>
          <small style="color:#64748b;font-size:.75rem;">Pilih toko ini atau isi nama toko baru di bawah.</small>
        </div>
        <div class="form-group">
          <label>Atau Buat Toko Baru</label>
          <input name="new_store_name" placeholder="Nama toko baru">
        </div>
        <?php else: ?>
          <input type="hidden" name="new_role" value="staff">
          <input type="hidden" name="new_store_id" value="<?= (int)$currentStoreId ?>">
          <div class="form-group">
            <label>Toko</label>
            <input value="<?= htmlspecialchars(currentStoreName()) ?>" disabled>
          </div>
        <?php endif; ?>
        <div class="form-group" style="align-self:flex-end">
          <button type="submit" name="tambah" class="btn btn-primary">Tambah</button>
        </div>
      </div>
    </form>
  </div>

  <?php if ($isPlatformAdmin): ?>
  <div class="card">
    <h3>🏪 Tambah Toko Tanpa User</h3>
    <form method="POST" action="kelola_user.php">
      <div class="form-row">
        <div class="form-group">
          <label>Nama Toko</label>
          <input name="nama_toko" placeholder="Contoh: Toko Cabang 2" required>
        </div>
        <div class="form-group">
          <label>Nama Pemilik</label>
          <input name="owner_name" placeholder="Opsional">
        </div>
        <div class="form-group" style="align-self:flex-end">
          <button type="submit" name="tambah_toko" class="btn btn-success">Tambah Toko</button>
        </div>
      </div>
    </form>
  </div>
  <?php endif; ?>

  <div class="card">
    <h3>📋 <?= $isPlatformAdmin ? 'Daftar User' : 'Daftar Staff Toko' ?></h3>
    <div class="tabel-wrap">
      <table>
        <thead>
          <tr>
            <th style="width:70px">ID</th>
            <th>Username</th>
            <th>Nama</th>
            <th>Role</th>
            <th>Toko</th>
            <th>Dibuat</th>
            <th>Edit</th>
            <th style="width:90px">Hapus</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$users || mysqli_num_rows($users) === 0): ?>
            <tr><td colspan="8" style="text-align:center;color:#94a3b8;padding:20px;">Belum ada staff.</td></tr>
          <?php else: while ($u = mysqli_fetch_assoc($users)): ?>
          <tr>
            <td><span class="badge badge-blue">#<?= $u['id'] ?></span></td>
            <td><?= htmlspecialchars($u['username']) ?></td>
            <td><?= htmlspecialchars($u['full_name'] ?? '-') ?></td>
            <td><span class="badge <?= $u['role']==='superadmin' ? 'badge-red' : ($u['role']==='owner' ? 'badge-green' : 'badge-yellow') ?>"><?= htmlspecialchars(roleLabel($u['role'])) ?></span></td>
            <td><?= htmlspecialchars($u['nama_toko'] ?? 'Platform Admin') ?></td>
            <td><?= date('d/m/Y H:i', strtotime($u['created_at'])) ?></td>
            <td>
              <form method="POST" action="kelola_user.php" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                <input type="hidden" name="id" value="<?= $u['id'] ?>">
                <input name="username" value="<?= htmlspecialchars($u['username']) ?>" placeholder="Username" style="max-width:150px;">
                <input name="full_name" value="<?= htmlspecialchars($u['full_name'] ?? '') ?>" placeholder="Nama" style="max-width:150px;">
                <input type="password" name="password" placeholder="Password baru" style="max-width:160px;">
                <?php if ($isPlatformAdmin && $u['role'] !== 'superadmin'): ?>
                  <select name="role" style="max-width:150px;">
                    <option value="owner" <?= $u['role']==='owner'?'selected':'' ?>>Owner UMKM</option>
                    <option value="staff" <?= $u['role']==='staff'?'selected':'' ?>>Staff</option>
                  </select>
                  <select name="store_id" style="max-width:190px;">
                    <?php foreach ($stores as $store): ?>
                      <option value="<?= $store['id'] ?>" <?= (int)$u['store_id']===(int)$store['id']?'selected':'' ?>><?= htmlspecialchars($store['nama_toko']) ?></option>
                    <?php endforeach; ?>
                  </select>
                <?php elseif (!$isPlatformAdmin): ?>
                  <input type="hidden" name="role" value="staff">
                  <input type="hidden" name="store_id" value="<?= (int)$currentStoreId ?>">
                <?php else: ?>
                  <input type="hidden" name="role" value="superadmin">
                  <input type="hidden" name="store_id" value="0">
                <?php endif; ?>
                <button name="simpan" class="btn btn-success" style="padding:7px 12px;font-size:.82rem;">Simpan</button>
              </form>
            </td>
            <td>
              <?php if ($u['role'] === 'superadmin'): ?>
                <span style="color:#94a3b8;font-size:.82rem;">Dikunci</span>
              <?php else: ?>
                <a href="?hapus=<?= $u['id'] ?>" class="btn btn-danger" style="padding:7px 12px;font-size:.82rem;" onclick="return confirm('Hapus user <?= htmlspecialchars($u['username']) ?>?')">Hapus</a>
              <?php endif; ?>
            </td>
          </tr>
          <?php endwhile; endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <?php if ($isPlatformAdmin): ?>
  <div class="card">
    <h3>🏪 Daftar Toko</h3>
    <div class="tabel-wrap">
      <table>
        <thead>
          <tr>
            <th style="width:70px">ID</th>
            <th>Nama Toko</th>
            <th>Pemilik</th>
            <th>Dibuat</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($stores as $store): ?>
            <tr>
              <td><span class="badge badge-blue">#<?= $store['id'] ?></span></td>
              <td><?= htmlspecialchars($store['nama_toko']) ?></td>
              <td><?= htmlspecialchars($store['owner_name'] ?? '-') ?></td>
              <td><?= date('d/m/Y H:i', strtotime($store['created_at'])) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
  <?php endif; ?>
</div>
<?php include __DIR__ . '/../app/includes/footer.php'; ?>
