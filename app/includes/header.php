<?php
// Navigasi aplikasi D-Stokin
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/../config/koneksi.php';

if (!isset($_SESSION['login'])) {
    header('Location: login.php');
    exit;
}

hydrateSessionUser($conn);
$halaman = basename($_SERVER['PHP_SELF']);
$roleText = roleLabel();
$storeText = currentStoreName();
$kelolaLabel = isSuperAdmin() ? 'Kelola User & Toko' : 'Kelola Staff';
$usernameText = trim((string)($_SESSION['username'] ?? 'User'));
$cleanInitial = preg_replace('/[^A-Za-z0-9]/', '', $usernameText);
$userInitial = strtoupper(substr($cleanInitial ?: 'U', 0, 1));
$identityLabel = isSuperAdmin() ? 'Administrator Sistem' : $roleText;
$showStoreIdentity = !isSuperAdmin() && $storeText !== '' && strcasecmp($storeText, $identityLabel) !== 0;
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>D-Stokin</title>
<?php if ($halaman === 'index.php'): ?>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<?php endif; ?>
<link rel="stylesheet" href="assets/css/style.css">
</head>
<body>

<div class="sidebar">
  <div class="brand">
    <span class="brand-mark">📦</span>
    <span class="brand-copy">
      <strong>D-Stokin</strong>
      <small>Inventaris UMKM</small>
    </span>
  </div>
  <nav>
    <a href="index.php" class="<?= $halaman=='index.php'?'active':'' ?>">
      <span class="icon">🏠</span> Dashboard
    </a>
    <a href="stock.php" class="<?= $halaman=='stock.php'?'active':'' ?>">
      <span class="icon">📋</span> Data Barang
    </a>
    <a href="masuk.php" class="<?= $halaman=='masuk.php'?'active':'' ?>">
      <span class="icon">📥</span> Barang Masuk
    </a>
    <a href="keluar.php" class="<?= $halaman=='keluar.php'?'active':'' ?>">
      <span class="icon">📤</span> Barang Keluar
    </a>
    <?php if (canViewReports()): ?>
    <a href="laporan.php" class="<?= $halaman=='laporan.php'?'active':'' ?>">
      <span class="icon">📊</span> Laporan Harian
    </a>
    <?php endif; ?>
    <?php if (canViewPrediksi()): ?>
    <a href="prediksi.php" class="<?= $halaman=='prediksi.php'?'active':'' ?>">
      <span class="icon">🤖</span> Prediksi AI
    </a>
    <?php endif; ?>
    <?php if (canUseAiAssistant()): ?>
    <a href="ai_assistant.php" class="<?= $halaman=='ai_assistant.php'?'active':'' ?>">
      <span class="icon">💬</span> AI Assistant
    </a>
    <?php endif; ?>
    <?php if (canManageStaff()): ?>
    <a href="kelola_user.php" class="<?= $halaman=='kelola_user.php'?'active':'' ?>">
      <span class="icon">👥</span> <?= htmlspecialchars($kelolaLabel) ?>
    </a>
    <?php endif; ?>
  </nav>

  <div class="sidebar-footer">
    <div class="user-card">
      <div class="user-avatar" aria-hidden="true"><?= htmlspecialchars($userInitial) ?></div>
      <div class="user-copy">
        <strong title="<?= htmlspecialchars($usernameText) ?>"><?= htmlspecialchars($usernameText) ?></strong>
        <span><?= htmlspecialchars($identityLabel) ?></span>
        <?php if ($showStoreIdentity): ?>
          <small title="<?= htmlspecialchars($storeText) ?>">🏪 <?= htmlspecialchars($storeText) ?></small>
        <?php endif; ?>
      </div>
    </div>
    <a href="logout.php" class="btn-logout"><span>↪</span> Keluar</a>
  </div>
</div>

<div class="main">
