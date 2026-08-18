<?php
session_start();

if (isset($_SESSION['login'])) {
    header('Location: index.php');
    exit;
}

require_once __DIR__ . '/../app/config/koneksi.php';

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login'])) {
    $username = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');

    if ($username === '' || $password === '') {
        $error = 'Username dan password tidak boleh kosong.';
    } else {
        $stmt = mysqli_prepare($conn, "SELECT u.id, u.username, u.password, u.role, u.store_id, COALESCE(s.nama_toko, '') AS nama_toko FROM users u LEFT JOIN stores s ON s.id = u.store_id WHERE u.username = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, 's', $username);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $user   = mysqli_fetch_assoc($result);
        mysqli_stmt_close($stmt);

        if ($user && password_verify($password, $user['password'])) {
            session_regenerate_id(true);
            $_SESSION['login']    = true;
            $_SESSION['user_id']  = $user['id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['role']     = $user['role'] ?: 'staff';
            $_SESSION['store_id'] = $user['store_id'] ? (int)$user['store_id'] : null;
            $_SESSION['store_name'] = $user['nama_toko'] ?: 'Platform Admin';
            header('Location: index.php');
            exit;
        }
        $error = 'Username atau password salah.';
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Login – D-Stokin</title>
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
  .login-shell {
    min-height: 100vh;
    width: min(100%, 1100px);
    margin: 0 auto;
    padding: 46px 28px;
    display: grid;
    grid-template-columns: 1.05fr .95fr;
    align-items: center;
    gap: 74px;
  }
  .intro { padding-left: 8px; }
  .intro h1 {
    font-size: clamp(2rem, 4vw, 3rem);
    line-height: 1.08;
    letter-spacing: -.04em;
    color: #1f2937;
    margin-bottom: 18px;
    font-weight: 800;
  }
  .intro p {
    color: #5f6f84;
    max-width: 460px;
    line-height: 1.75;
    font-size: 1rem;
    margin-bottom: 26px;
  }
  .feature-list { list-style: none; display: grid; gap: 15px; color: #344154; font-size: .98rem; }
  .feature-list li { display: flex; align-items: center; gap: 13px; }
  .check {
    display: inline-grid; place-items: center;
    width: 18px; height: 18px;
    color: #16a34a; font-size: 1.1rem; font-weight: 800;
  }
  .login-card {
    width: min(100%, 360px);
    justify-self: center;
    background: rgba(255,255,255,.92);
    border: 1px solid rgba(226,232,240,.9);
    border-radius: 14px;
    padding: 42px 36px 38px;
    box-shadow: 0 24px 70px rgba(15,23,42,.09);
    backdrop-filter: blur(10px);
  }
  .brand { text-align: center; margin-bottom: 27px; }
  .brand-icon {
    width: 54px; height: 54px;
    display: inline-grid; place-items: center;
    border-radius: 10px;
    background: linear-gradient(135deg, #60a5fa, #2563eb);
    color: #fff;
    font-size: 1.6rem;
    box-shadow: 0 12px 25px rgba(37,99,235,.28);
    margin-bottom: 15px;
  }
  .brand h2 { font-size: 1.62rem; color: #1f2937; letter-spacing: -.03em; font-weight: 800; }
  .brand p { margin-top: 7px; color: #95a1b2; font-size: .88rem; }
  .alert-error {
    background: #fee2e2; color: #991b1b;
    border: 1px solid #fecaca; border-radius: 9px;
    padding: 10px 12px; font-size: .86rem; margin-bottom: 15px;
  }
  .form-group { margin-bottom: 17px; }
  label {
    display: block;
    font-size: .78rem;
    font-weight: 800;
    letter-spacing: .08em;
    color: #4b5563;
    margin-bottom: 7px;
    text-transform: uppercase;
  }
  input {
    width: 100%;
    height: 42px;
    border: 1px solid #e5e7eb;
    border-radius: 8px;
    background: #f8fafc;
    padding: 0 15px;
    color: #111827;
    font-size: .93rem;
    outline: none;
    transition: border-color .18s, box-shadow .18s, background .18s;
  }
  input::placeholder { color: #b5bfcc; }
  input:focus { background:#fff; border-color: #3b82f6; box-shadow: 0 0 0 4px rgba(59,130,246,.12); }
  .btn-login {
    width: 100%;
    height: 47px;
    margin-top: 12px;
    border: 0;
    border-radius: 8px;
    color: #fff;
    cursor: pointer;
    font-size: .96rem;
    font-weight: 800;
    letter-spacing: .03em;
    background: linear-gradient(180deg, #3b82f6 0%, #2563eb 100%);
    box-shadow: 0 14px 26px rgba(37,99,235,.24);
    transition: transform .18s, box-shadow .18s, filter .18s;
  }
  .btn-login:hover { transform: translateY(-1px); filter: brightness(1.02); box-shadow: 0 17px 32px rgba(37,99,235,.30); }
  .hint { text-align: center; color: #9ca3af; font-size: .78rem; margin-top: 22px; line-height: 1.8; }
  .hint b { color: #2563eb; }
  .hint a { color:#2563eb; font-weight:800; text-decoration:none; }
  .hint a:hover { text-decoration:underline; }
  @media (max-width: 860px) {
    .login-shell { grid-template-columns: 1fr; gap: 30px; padding: 34px 20px; }
    .intro { text-align: center; padding-left: 0; }
    .intro p { margin-left: auto; margin-right: auto; }
    .feature-list { width: fit-content; margin: 0 auto; text-align: left; }
  }
</style>
</head>
<body>
<main class="login-shell">
  <section class="intro" aria-label="Informasi aplikasi">
    <h1>Sistem Manajemen<br>Inventaris</h1>
    <p>Kelola stok barang Anda dengan mudah dan efisien menggunakan platform terpadu kami.</p>
    <ul class="feature-list">
      <li><span class="check">✓</span><span>Kelola inventaris dengan real-time</span></li>
      <li><span class="check">✓</span><span>Laporan stok yang akurat</span></li>
      <li><span class="check">✓</span><span>Tracking barang masuk &amp; keluar</span></li>
      <li><span class="check">✓</span><span>Manajemen pengguna terintegrasi</span></li>
    </ul>
  </section>

  <section class="login-card" aria-label="Form login">
    <div class="brand">
      <div class="brand-icon">📦</div>
      <h2>D-Stokin</h2>
      <p>Silakan login untuk melanjutkan</p>
    </div>

    <?php if ($error): ?>
      <div class="alert-error">⚠️ <?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="POST" action="login.php" autocomplete="on">
      <div class="form-group">
        <label for="username">Username</label>
        <input type="text" id="username" name="username" placeholder="Masukkan username" value="<?= htmlspecialchars($_POST['username'] ?? '') ?>" autocomplete="username" required autofocus>
      </div>
      <div class="form-group">
        <label for="password">Password</label>
        <input type="password" id="password" name="password" placeholder="Masukkan password" autocomplete="current-password" required>
      </div>
      <button type="submit" name="login" class="btn-login">🔐 LOGIN</button>
    </form>

    <p class="hint">Belum punya akun? <a href="register.php">Daftar akun</a></p>
  </section>
</main>
</body>
</html>
