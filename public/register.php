<?php
session_start();
if (isset($_SESSION['login'])) {
    header('Location: index.php');
    exit;
}
require_once __DIR__ . '/../app/config/koneksi.php';

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['register'])) {
    $namaToko = trim($_POST['nama_toko'] ?? '');
    $ownerName = trim($_POST['owner_name'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');
    $confirm = trim($_POST['confirm_password'] ?? '');

    if ($namaToko === '' || $ownerName === '' || $username === '' || $password === '' || $confirm === '') {
        $error = 'Semua field wajib diisi.';
    } elseif (strlen($username) < 4) {
        $error = 'Username minimal 4 karakter.';
    } elseif (strlen($password) < 6) {
        $error = 'Password minimal 6 karakter.';
    } elseif ($password !== $confirm) {
        $error = 'Konfirmasi password tidak sama.';
    } else {
        $stmtCek = mysqli_prepare($conn, "SELECT id FROM users WHERE username = ? LIMIT 1");
        mysqli_stmt_bind_param($stmtCek, 's', $username);
        mysqli_stmt_execute($stmtCek);
        $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtCek));
        mysqli_stmt_close($stmtCek);

        if ($exists) {
            $error = 'Username sudah digunakan.';
        } else {
            mysqli_begin_transaction($conn);
            try {
                $stmtStore = mysqli_prepare($conn, "INSERT INTO stores (nama_toko, owner_name) VALUES (?, ?)");
                if (!$stmtStore) throw new RuntimeException('Query toko gagal disiapkan.');
                mysqli_stmt_bind_param($stmtStore, 'ss', $namaToko, $ownerName);
                if (!mysqli_stmt_execute($stmtStore)) {
                    throw new RuntimeException('Nama toko sudah digunakan atau tidak valid.');
                }
                $storeId = mysqli_insert_id($conn);
                mysqli_stmt_close($stmtStore);

                $hash = password_hash($password, PASSWORD_DEFAULT);
                $role = 'owner';
                $stmtUser = mysqli_prepare($conn, "INSERT INTO users (username, password, role, store_id, full_name) VALUES (?, ?, ?, ?, ?)");
                if (!$stmtUser) throw new RuntimeException('Query user gagal disiapkan.');
                mysqli_stmt_bind_param($stmtUser, 'sssis', $username, $hash, $role, $storeId, $ownerName);
                if (!mysqli_stmt_execute($stmtUser)) {
                    throw new RuntimeException('User gagal dibuat.');
                }
                mysqli_stmt_close($stmtUser);

                mysqli_commit($conn);
                $success = 'Akun UMKM berhasil dibuat. Silakan login.';
                $_POST = [];
            } catch (Throwable $e) {
                mysqli_rollback($conn);
                $error = $e->getMessage();
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Register – D-Stokin</title>
<style>
  *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
  body {
    min-height: 100vh;
    font-family: "Inter", "Segoe UI", Tahoma, Geneva, Verdana, sans-serif;
    background:
      radial-gradient(circle at 12% 18%, rgba(59,130,246,.08), transparent 28%),
      radial-gradient(circle at 92% 12%, rgba(37,99,235,.07), transparent 24%),
      linear-gradient(135deg, #f8fbff 0%, #edf2f8 55%, #e9eef6 100%);
    color: #1f2937;
  }
  .login-shell { min-height: 100vh; width: min(100%, 1100px); margin: 0 auto; padding: 46px 28px; display: grid; grid-template-columns: 1.05fr .95fr; align-items: center; gap: 74px; }
  .intro { padding-left: 8px; }
  .intro h1 { font-size: clamp(2rem, 4vw, 3rem); line-height: 1.08; letter-spacing: -.04em; color: #1f2937; margin-bottom: 18px; font-weight: 800; }
  .intro p { color: #5f6f84; max-width: 460px; line-height: 1.75; font-size: 1rem; margin-bottom: 26px; }
  .feature-list { list-style: none; display: grid; gap: 15px; color: #344154; font-size: .98rem; }
  .feature-list li { display: flex; align-items: center; gap: 13px; }
  .check { display: inline-grid; place-items: center; width: 18px; height: 18px; color: #16a34a; font-size: 1.1rem; font-weight: 800; }
  .login-card { width: min(100%, 420px); justify-self: center; background: rgba(255,255,255,.92); border: 1px solid rgba(226,232,240,.9); border-radius: 14px; padding: 34px 34px 32px; box-shadow: 0 24px 70px rgba(15,23,42,.09); backdrop-filter: blur(10px); }
  .brand { text-align: center; margin-bottom: 22px; }
  .brand-icon { width: 54px; height: 54px; display: inline-grid; place-items: center; border-radius: 10px; background: linear-gradient(135deg, #60a5fa, #2563eb); color: #fff; font-size: 1.6rem; box-shadow: 0 12px 25px rgba(37,99,235,.28); margin-bottom: 15px; }
  .brand h2 { font-size: 1.62rem; color: #1f2937; letter-spacing: -.03em; font-weight: 800; }
  .brand p { margin-top: 7px; color: #95a1b2; font-size: .88rem; }
  .alert-error, .alert-success { border-radius: 9px; padding: 10px 12px; font-size: .86rem; margin-bottom: 15px; }
  .alert-error { background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; }
  .alert-success { background: #dcfce7; color: #166534; border: 1px solid #bbf7d0; }
  .form-group { margin-bottom: 14px; }
  label { display: block; font-size: .78rem; font-weight: 800; letter-spacing: .08em; color: #4b5563; margin-bottom: 7px; text-transform: uppercase; }
  input { width: 100%; height: 42px; border: 1px solid #e5e7eb; border-radius: 8px; background: #f8fafc; padding: 0 15px; color: #111827; font-size: .93rem; outline: none; transition: border-color .18s, box-shadow .18s, background .18s; }
  input::placeholder { color: #b5bfcc; }
  input:focus { background:#fff; border-color: #3b82f6; box-shadow: 0 0 0 4px rgba(59,130,246,.12); }
  .btn-login { width: 100%; height: 47px; margin-top: 8px; border: 0; border-radius: 8px; color: #fff; cursor: pointer; font-size: .96rem; font-weight: 800; letter-spacing: .03em; background: linear-gradient(180deg, #3b82f6 0%, #2563eb 100%); box-shadow: 0 14px 26px rgba(37,99,235,.24); }
  .hint { text-align: center; color: #9ca3af; font-size: .78rem; margin-top: 20px; line-height: 1.8; }
  .hint a { color:#2563eb; font-weight:800; text-decoration:none; }
  .hint a:hover { text-decoration:underline; }
  @media (max-width: 860px) { .login-shell { grid-template-columns: 1fr; gap: 30px; padding: 34px 20px; } .intro { text-align: center; padding-left: 0; } .intro p { margin-left: auto; margin-right: auto; } .feature-list { width: fit-content; margin: 0 auto; text-align: left; } }
</style>
</head>
<body>
<main class="login-shell">
  <section class="intro" aria-label="Informasi aplikasi">
    <h1>Daftar Toko<br>D-Stokin</h1>
    <p>Buat akun UMKM baru dengan database stok yang terpisah dari toko lain. Setiap toko memiliki barang, transaksi, laporan, dan prediksi sendiri.</p>
    <ul class="feature-list">
      <li><span class="check">✓</span><span>Data toko/client terisolasi</span></li>
      <li><span class="check">✓</span><span>Owner UMKM berbeda dari admin platform</span></li>
      <li><span class="check">✓</span><span>Siap digunakan untuk estimasi kebutuhan stok per toko</span></li>
      <li><span class="check">✓</span><span>Toko baru dimulai dengan data kosong</span></li>
    </ul>
  </section>

  <section class="login-card" aria-label="Form register">
    <div class="brand">
      <div class="brand-icon">🏪</div>
      <h2>D-Stokin</h2>
      <p>Daftar sebagai pengguna UMKM</p>
    </div>

    <?php if ($error): ?><div class="alert-error">⚠️ <?= htmlspecialchars($error) ?></div><?php endif; ?>
    <?php if ($success): ?><div class="alert-success">✅ <?= htmlspecialchars($success) ?></div><?php endif; ?>

    <form method="POST" action="register.php" autocomplete="on">
      <div class="form-group">
        <label for="nama_toko">Nama Toko</label>
        <input type="text" id="nama_toko" name="nama_toko" placeholder="Contoh: Toko Maju Jaya" value="<?= htmlspecialchars($_POST['nama_toko'] ?? '') ?>" required>
      </div>
      <div class="form-group">
        <label for="owner_name">Nama Pemilik</label>
        <input type="text" id="owner_name" name="owner_name" placeholder="Nama pemilik UMKM" value="<?= htmlspecialchars($_POST['owner_name'] ?? '') ?>" required>
      </div>
      <div class="form-group">
        <label for="username">Username</label>
        <input type="text" id="username" name="username" placeholder="Username login" value="<?= htmlspecialchars($_POST['username'] ?? '') ?>" autocomplete="username" required>
      </div>
      <div class="form-group">
        <label for="password">Password</label>
        <input type="password" id="password" name="password" placeholder="Minimal 6 karakter" autocomplete="new-password" required>
      </div>
      <div class="form-group">
        <label for="confirm_password">Konfirmasi Password</label>
        <input type="password" id="confirm_password" name="confirm_password" placeholder="Ulangi password" autocomplete="new-password" required>
      </div>
      <button type="submit" name="register" class="btn-login">📝 DAFTAR</button>
    </form>

    <p class="hint">Sudah punya akun? <a href="login.php">Login di sini</a></p>
  </section>
</main>
</body>
</html>
