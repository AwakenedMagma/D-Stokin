<?php
/**
 * koneksi.php
 * Konfigurasi database + auto-migration D-Stokin.
 * Mendukung multi-tenant: 1 toko/client hanya melihat data tokonya sendiri.
 */

mysqli_report(MYSQLI_REPORT_OFF);

define('APP_NAME', 'D-Stokin');

/**
 * Memuat file .env di root proyek tanpa dependency Composer.
 * Environment variable dari OS/server selalu diprioritaskan dan tidak ditimpa.
 */
function loadProjectEnv(string $path): void {
    if (!is_file($path) || !is_readable($path)) return;

    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) return;

    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) continue;

        if (str_starts_with($line, 'export ')) {
            $line = trim(substr($line, 7));
        }

        $separator = strpos($line, '=');
        if ($separator === false) continue;

        $key = trim(substr($line, 0, $separator));
        $value = trim(substr($line, $separator + 1));

        if ($key === '' || !preg_match('/^[A-Z_][A-Z0-9_]*$/i', $key)) continue;
        if (getenv($key) !== false) continue;

        if (strlen($value) >= 2) {
            $first = $value[0];
            $last = $value[strlen($value) - 1];
            if (($first === '"' && $last === '"') || ($first === "'" && $last === "'")) {
                $value = substr($value, 1, -1);
            }
        }

        putenv($key . '=' . $value);
        $_ENV[$key] = $value;
        $_SERVER[$key] = $value;
    }
}

loadProjectEnv(dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . '.env');

function envValue(string $key, $default = null) {
    $value = getenv($key);
    return ($value === false || $value === '') ? $default : $value;
}

$dbName = envValue('DB_NAME', 'inventaris');

$candidates = [
    [
        'host' => envValue('DB_HOST', 'localhost'),
        'port' => (int)envValue('DB_PORT', '3306'),
        'user' => envValue('DB_USER', 'root'),
        'pass' => envValue('DB_PASS', ''),
    ],
    ['host' => 'localhost', 'port' => 3306, 'user' => 'root', 'pass' => ''],
    ['host' => '127.0.0.1', 'port' => 3306, 'user' => 'root', 'pass' => ''],
    ['host' => 'localhost', 'port' => 8889, 'user' => 'root', 'pass' => 'root'],
    ['host' => '127.0.0.1', 'port' => 8889, 'user' => 'root', 'pass' => 'root'],
];

$unique = [];
foreach ($candidates as $candidate) {
    $key = implode('|', $candidate);
    $unique[$key] = $candidate;
}
$candidates = array_values($unique);

$conn = null;
$lastError = '';

foreach ($candidates as $cfg) {
    $tmp = mysqli_init();
    if (!$tmp) {
        $lastError = 'Gagal inisialisasi mysqli.';
        continue;
    }

    $ok = @mysqli_real_connect($tmp, $cfg['host'], $cfg['user'], $cfg['pass'], null, $cfg['port']);
    if (!$ok) {
        $lastError = mysqli_connect_error();
        continue;
    }

    @mysqli_query($tmp, "CREATE DATABASE IF NOT EXISTS `$dbName` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    if (!@mysqli_select_db($tmp, $dbName)) {
        $lastError = mysqli_error($tmp);
        @mysqli_close($tmp);
        continue;
    }

    $conn = $tmp;
    break;
}

if (!$conn) {
    die("<div style='color:#991b1b;background:#fee2e2;border:1px solid #fecaca;border-radius:10px;padding:20px;font-family:Arial,sans-serif;max-width:760px;margin:40px auto;'>
        <h3>❌ Koneksi Database Gagal</h3>
        <p>MySQL/MariaDB belum aktif atau konfigurasi belum sesuai.</p>
        <p><b>Error terakhir:</b> " . htmlspecialchars($lastError) . "</p>
        <p>Solusi cepat: aktifkan MySQL di XAMPP/MAMP, pastikan database <b>inventaris</b> tersedia, atau set environment variable <code>DB_HOST</code>, <code>DB_PORT</code>, <code>DB_USER</code>, <code>DB_PASS</code>, dan <code>DB_NAME</code>.</p>
    </div>");
}

mysqli_set_charset($conn, 'utf8mb4');

function tableExists(mysqli $conn, string $table): bool {
    $tableSafe = mysqli_real_escape_string($conn, $table);
    $res = mysqli_query($conn, "SHOW TABLES LIKE '$tableSafe'");
    $exists = $res && mysqli_num_rows($res) > 0;
    if ($res) mysqli_free_result($res);
    return $exists;
}

function columnExists(mysqli $conn, string $table, string $column): bool {
    if (!tableExists($conn, $table)) return false;
    $tableSafe = mysqli_real_escape_string($conn, $table);
    $columnSafe = mysqli_real_escape_string($conn, $column);
    $res = mysqli_query($conn, "SHOW COLUMNS FROM `$tableSafe` LIKE '$columnSafe'");
    $exists = $res && mysqli_num_rows($res) > 0;
    if ($res) mysqli_free_result($res);
    return $exists;
}

function ensureColumn(mysqli $conn, string $table, string $column, string $definition): void {
    if (!columnExists($conn, $table, $column)) {
        @mysqli_query($conn, "ALTER TABLE `$table` ADD COLUMN $definition");
    }
}

function indexExists(mysqli $conn, string $table, string $index): bool {
    if (!tableExists($conn, $table)) return false;
    $tableSafe = mysqli_real_escape_string($conn, $table);
    $indexSafe = mysqli_real_escape_string($conn, $index);
    $res = mysqli_query($conn, "SHOW INDEX FROM `$tableSafe` WHERE Key_name = '$indexSafe'");
    $exists = $res && mysqli_num_rows($res) > 0;
    if ($res) mysqli_free_result($res);
    return $exists;
}

function ensureIndex(mysqli $conn, string $table, string $index, string $columns): void {
    if (!indexExists($conn, $table, $index)) {
        @mysqli_query($conn, "ALTER TABLE `$table` ADD INDEX `$index` ($columns)");
    }
}

function ensureUniqueIndex(mysqli $conn, string $table, string $index, string $columns): void {
    if (!indexExists($conn, $table, $index)) {
        @mysqli_query($conn, "ALTER TABLE `$table` ADD UNIQUE INDEX `$index` ($columns)");
    }
}

function ensureDefaultStore(mysqli $conn): int {
    mysqli_query($conn, "INSERT IGNORE INTO stores (id, nama_toko, owner_name) VALUES (1, 'Toko Demo D-Stokin', 'Administrator')");
    $res = mysqli_query($conn, "SELECT id FROM stores WHERE nama_toko = 'Toko Demo D-Stokin' ORDER BY id ASC LIMIT 1");
    $row = $res ? mysqli_fetch_assoc($res) : null;
    return (int)($row['id'] ?? 1);
}

function createStoreForUsername(mysqli $conn, string $username): int {
    $namaToko = 'Toko ' . $username;
    $stmt = mysqli_prepare($conn, "INSERT INTO stores (nama_toko, owner_name) VALUES (?, ?)");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'ss', $namaToko, $username);
        mysqli_stmt_execute($stmt);
        $id = mysqli_insert_id($conn);
        mysqli_stmt_close($stmt);
        if ($id > 0) return $id;
    }
    return ensureDefaultStore($conn);
}

function ensureSchema(mysqli $conn): void {
    mysqli_query($conn, "CREATE TABLE IF NOT EXISTS stores (
        id INT AUTO_INCREMENT PRIMARY KEY,
        nama_toko VARCHAR(160) NOT NULL,
        owner_name VARCHAR(160) NULL,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_store_name (nama_toko)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    mysqli_query($conn, "CREATE TABLE IF NOT EXISTS users (
        id INT AUTO_INCREMENT PRIMARY KEY,
        username VARCHAR(100) NOT NULL UNIQUE,
        password VARCHAR(255) NOT NULL,
        role ENUM('superadmin','owner','staff') NOT NULL DEFAULT 'staff',
        store_id INT NULL,
        full_name VARCHAR(160) NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_users_role (role),
        INDEX idx_users_store (store_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    ensureColumn($conn, 'users', 'role', "role ENUM('superadmin','owner','staff') NOT NULL DEFAULT 'staff' AFTER password");
    ensureColumn($conn, 'users', 'store_id', "store_id INT NULL AFTER role");
    ensureColumn($conn, 'users', 'full_name', "full_name VARCHAR(160) NULL AFTER store_id");
    ensureIndex($conn, 'users', 'idx_users_role', 'role');
    ensureIndex($conn, 'users', 'idx_users_store', 'store_id');

    $demoStoreId = ensureDefaultStore($conn);

    mysqli_query($conn, "CREATE TABLE IF NOT EXISTS barang (
        id INT AUTO_INCREMENT PRIMARY KEY,
        store_id INT NOT NULL,
        sku VARCHAR(100) NOT NULL,
        nama_barang VARCHAR(200) NOT NULL,
        kategori VARCHAR(120) NOT NULL DEFAULT 'Lainnya',
        stok INT NOT NULL DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_barang_store (store_id),
        INDEX idx_barang_store_nama (store_id, nama_barang),
        INDEX idx_barang_store_kategori (store_id, kategori),
        UNIQUE KEY uniq_barang_store_sku (store_id, sku)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    ensureColumn($conn, 'barang', 'store_id', "store_id INT NULL AFTER id");
    ensureColumn($conn, 'barang', 'sku', "sku VARCHAR(100) NULL AFTER store_id");
    ensureColumn($conn, 'barang', 'kategori', "kategori VARCHAR(120) NOT NULL DEFAULT 'Lainnya' AFTER nama_barang");
    ensureColumn($conn, 'barang', 'updated_at', "updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP");
    mysqli_query($conn, "UPDATE barang SET store_id = $demoStoreId WHERE store_id IS NULL OR store_id = 0");
    mysqli_query($conn, "UPDATE barang SET sku = CONCAT('SKU-', LPAD(id, 6, '0')) WHERE sku IS NULL OR TRIM(sku) = ''");
    @mysqli_query($conn, "ALTER TABLE barang MODIFY sku VARCHAR(100) NOT NULL");
    ensureIndex($conn, 'barang', 'idx_barang_store', 'store_id');
    ensureIndex($conn, 'barang', 'idx_barang_store_nama', 'store_id, nama_barang');
    ensureIndex($conn, 'barang', 'idx_barang_store_kategori', 'store_id, kategori');
    ensureUniqueIndex($conn, 'barang', 'uniq_barang_store_sku', 'store_id, sku');

    mysqli_query($conn, "CREATE TABLE IF NOT EXISTS barang_masuk (
        id INT AUTO_INCREMENT PRIMARY KEY,
        store_id INT NOT NULL,
        id_barang INT NOT NULL,
        tanggal DATE NOT NULL,
        jumlah INT NOT NULL,
        import_hash VARCHAR(64) NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_barang_masuk_store_tanggal (store_id, tanggal),
        INDEX idx_barang_masuk_barang_tanggal (id_barang, tanggal),
        UNIQUE KEY uniq_barang_masuk_import_hash (import_hash)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    ensureColumn($conn, 'barang_masuk', 'store_id', "store_id INT NULL AFTER id");
    ensureColumn($conn, 'barang_masuk', 'import_hash', "import_hash VARCHAR(64) NULL AFTER jumlah");
    ensureIndex($conn, 'barang_masuk', 'idx_barang_masuk_store_tanggal', 'store_id, tanggal');
    ensureUniqueIndex($conn, 'barang_masuk', 'uniq_barang_masuk_import_hash', 'import_hash');
    ensureIndex($conn, 'barang_masuk', 'idx_barang_masuk_barang_tanggal', 'id_barang, tanggal');
    mysqli_query($conn, "UPDATE barang_masuk bm JOIN barang b ON bm.id_barang = b.id SET bm.store_id = b.store_id WHERE bm.store_id IS NULL OR bm.store_id = 0");

    mysqli_query($conn, "CREATE TABLE IF NOT EXISTS barang_keluar (
        id INT AUTO_INCREMENT PRIMARY KEY,
        store_id INT NOT NULL,
        id_barang INT NOT NULL,
        tanggal DATE NOT NULL,
        jumlah INT NOT NULL,
        import_hash VARCHAR(64) NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_barang_keluar_store_tanggal (store_id, tanggal),
        INDEX idx_barang_keluar_barang_tanggal (id_barang, tanggal),
        UNIQUE KEY uniq_barang_keluar_import_hash (import_hash)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    ensureColumn($conn, 'barang_keluar', 'store_id', "store_id INT NULL AFTER id");
    ensureColumn($conn, 'barang_keluar', 'import_hash', "import_hash VARCHAR(64) NULL AFTER jumlah");
    ensureIndex($conn, 'barang_keluar', 'idx_barang_keluar_store_tanggal', 'store_id, tanggal');
    ensureUniqueIndex($conn, 'barang_keluar', 'uniq_barang_keluar_import_hash', 'import_hash');
    ensureIndex($conn, 'barang_keluar', 'idx_barang_keluar_barang_tanggal', 'id_barang, tanggal');
    mysqli_query($conn, "UPDATE barang_keluar bk JOIN barang b ON bk.id_barang = b.id SET bk.store_id = b.store_id WHERE bk.store_id IS NULL OR bk.store_id = 0");

    $userCount = 0;
    $resUserCount = mysqli_query($conn, "SELECT COUNT(*) AS total FROM users");
    if ($resUserCount) {
        $row = mysqli_fetch_assoc($resUserCount);
        $userCount = (int)($row['total'] ?? 0);
    }

    if ($userCount === 0) {
        $hash = password_hash('password', PASSWORD_DEFAULT);
        $username = 'admin';
        $role = 'superadmin';
        $fullName = 'Administrator D-Stokin';
        $stmt = mysqli_prepare($conn, "INSERT INTO users (username, password, role, store_id, full_name) VALUES (?, ?, ?, NULL, ?)");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 'ssss', $username, $hash, $role, $fullName);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        }
    }

    mysqli_query($conn, "UPDATE users SET role = 'superadmin', store_id = NULL WHERE username = 'admin'");
    mysqli_query($conn, "UPDATE users SET role = 'staff' WHERE role IS NULL OR role = ''");

    $res = mysqli_query($conn, "SELECT id, username FROM users WHERE role <> 'superadmin' AND (store_id IS NULL OR store_id = 0)");
    if ($res) {
        while ($u = mysqli_fetch_assoc($res)) {
            $sid = createStoreForUsername($conn, $u['username']);
            $uid = (int)$u['id'];
            mysqli_query($conn, "UPDATE users SET store_id = $sid, role = 'owner' WHERE id = $uid");
        }
    }

    $barangCount = 0;
    $resBarangCount = mysqli_query($conn, "SELECT COUNT(*) AS total FROM barang");
    if ($resBarangCount) {
        $row = mysqli_fetch_assoc($resBarangCount);
        $barangCount = (int)($row['total'] ?? 0);
    }

    if ($barangCount === 0) {
        $seedBarang = [
            ['ATK-001', 'Pensil 2B', 'Alat Tulis', 150],
            ['ATK-002', 'Pulpen Hitam', 'Alat Tulis', 200],
            ['BKU-001', 'Buku Tulis A4', 'Kertas & Buku', 80],
            ['ATK-003', 'Penghapus', 'Alat Tulis', 120],
            ['ATK-004', 'Penggaris 30cm', 'Alat Tulis', 60],
            ['AKK-001', 'Staples', 'Aksesoris Kantor', 45],
            ['AKK-002', 'Isi Staples', 'Aksesoris Kantor', 300],
            ['KRT-001', 'Kertas HVS A4 (rim)', 'Kertas & Buku', 50],
            ['ATK-005', 'Spidol Marker', 'Alat Tulis', 75],
            ['ATK-006', 'Tip-Ex', 'Alat Tulis', 90],
        ];
        $stmt = mysqli_prepare($conn, "INSERT INTO barang (store_id, sku, nama_barang, kategori, stok) VALUES (?, ?, ?, ?, ?)");
        if ($stmt) {
            foreach ($seedBarang as $row) {
                $skuSeed = $row[0];
                $namaSeed = $row[1];
                $kategoriSeed = $row[2];
                $stokSeed = (int)$row[3];
                mysqli_stmt_bind_param($stmt, 'isssi', $demoStoreId, $skuSeed, $namaSeed, $kategoriSeed, $stokSeed);
                mysqli_stmt_execute($stmt);
            }
            mysqli_stmt_close($stmt);
        }

        mysqli_query($conn, "INSERT INTO barang_masuk (store_id, id_barang, tanggal, jumlah) VALUES
            ($demoStoreId, 1, DATE_SUB(CURDATE(), INTERVAL 14 DAY), 80),
            ($demoStoreId, 2, DATE_SUB(CURDATE(), INTERVAL 12 DAY), 50),
            ($demoStoreId, 6, DATE_SUB(CURDATE(), INTERVAL 10 DAY), 20),
            ($demoStoreId, 7, DATE_SUB(CURDATE(), INTERVAL 8 DAY), 150),
            ($demoStoreId, 8, DATE_SUB(CURDATE(), INTERVAL 6 DAY), 25),
            ($demoStoreId, 3, DATE_SUB(CURDATE(), INTERVAL 5 DAY), 30),
            ($demoStoreId, 9, DATE_SUB(CURDATE(), INTERVAL 4 DAY), 40),
            ($demoStoreId, 10, DATE_SUB(CURDATE(), INTERVAL 3 DAY), 50),
            ($demoStoreId, 1, DATE_SUB(CURDATE(), INTERVAL 2 DAY), 60),
            ($demoStoreId, 2, DATE_SUB(CURDATE(), INTERVAL 1 DAY), 70),
            ($demoStoreId, 4, CURDATE(), 30)");

        mysqli_query($conn, "INSERT INTO barang_keluar (store_id, id_barang, tanggal, jumlah) VALUES
            ($demoStoreId, 1, DATE_SUB(CURDATE(), INTERVAL 15 DAY), 15),
            ($demoStoreId, 2, DATE_SUB(CURDATE(), INTERVAL 14 DAY), 22),
            ($demoStoreId, 3, DATE_SUB(CURDATE(), INTERVAL 13 DAY), 7),
            ($demoStoreId, 4, DATE_SUB(CURDATE(), INTERVAL 12 DAY), 10),
            ($demoStoreId, 5, DATE_SUB(CURDATE(), INTERVAL 11 DAY), 4),
            ($demoStoreId, 1, DATE_SUB(CURDATE(), INTERVAL 10 DAY), 18),
            ($demoStoreId, 2, DATE_SUB(CURDATE(), INTERVAL 9 DAY), 25),
            ($demoStoreId, 6, DATE_SUB(CURDATE(), INTERVAL 8 DAY), 6),
            ($demoStoreId, 7, DATE_SUB(CURDATE(), INTERVAL 7 DAY), 30),
            ($demoStoreId, 1, DATE_SUB(CURDATE(), INTERVAL 6 DAY), 20),
            ($demoStoreId, 2, DATE_SUB(CURDATE(), INTERVAL 5 DAY), 28),
            ($demoStoreId, 3, DATE_SUB(CURDATE(), INTERVAL 4 DAY), 9),
            ($demoStoreId, 8, DATE_SUB(CURDATE(), INTERVAL 3 DAY), 5),
            ($demoStoreId, 9, DATE_SUB(CURDATE(), INTERVAL 2 DAY), 10),
            ($demoStoreId, 10, DATE_SUB(CURDATE(), INTERVAL 1 DAY), 15),
            ($demoStoreId, 1, CURDATE(), 12),
            ($demoStoreId, 2, CURDATE(), 16)");
    }
}

ensureSchema($conn);

function hydrateSessionUser(mysqli $conn): void {
    if (session_status() === PHP_SESSION_NONE) session_start();
    if (empty($_SESSION['login']) || empty($_SESSION['user_id'])) return;

    $uid = (int)$_SESSION['user_id'];
    $stmt = mysqli_prepare($conn, "SELECT u.id, u.username, u.role, u.store_id, COALESCE(s.nama_toko, '') AS nama_toko
                                  FROM users u
                                  LEFT JOIN stores s ON s.id = u.store_id
                                  WHERE u.id = ? LIMIT 1");
    if (!$stmt) return;
    mysqli_stmt_bind_param($stmt, 'i', $uid);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $user = mysqli_fetch_assoc($result);
    mysqli_stmt_close($stmt);

    if (!$user) {
        session_destroy();
        header('Location: login.php');
        exit;
    }

    $_SESSION['username'] = $user['username'];
    $_SESSION['role'] = $user['role'] ?: 'staff';
    $_SESSION['store_id'] = $user['store_id'] ? (int)$user['store_id'] : null;
    $_SESSION['store_name'] = $user['nama_toko'] ?: 'Platform Admin';
}

function currentRole(): string {
    return $_SESSION['role'] ?? 'staff';
}

function isSuperAdmin(): bool {
    return currentRole() === 'superadmin';
}

function roleLabel(?string $role = null): string {
    $role = $role ?: currentRole();
    return [
        'superadmin' => 'Platform Admin',
        'owner' => 'Owner UMKM',
        'staff' => 'Staff',
    ][$role] ?? 'Staff';
}


function isOwner(): bool {
    return currentRole() === 'owner';
}

function canManageStaff(): bool {
    return isSuperAdmin() || isOwner();
}

function canViewReports(): bool {
    return isSuperAdmin() || isOwner();
}

function canViewPrediksi(): bool {
    return isSuperAdmin() || isOwner();
}

function canUseAiAssistant(): bool {
    return isSuperAdmin() || isOwner();
}

function canManageMasterBarang(): bool {
    return isSuperAdmin() || isOwner();
}

function requireStaffManager(): void {
    if (!canManageStaff()) {
        header('Location: index.php?forbidden=1');
        exit;
    }
}

function requireReportsAccess(): void {
    if (!canViewReports()) {
        header('Location: index.php?forbidden=1');
        exit;
    }
}

function requirePrediksiAccess(): void {
    if (!canViewPrediksi()) {
        header('Location: index.php?forbidden=1');
        exit;
    }
}

function requireAiAssistantAccess(): void {
    if (!canUseAiAssistant()) {
        header('Location: index.php?forbidden=1');
        exit;
    }
}

function getCurrentStore(mysqli $conn): ?array {
    $sid = currentStoreId();
    if (!$sid) return null;
    $stmt = mysqli_prepare($conn, "SELECT id, nama_toko, owner_name, is_active, created_at FROM stores WHERE id = ? LIMIT 1");
    if (!$stmt) return null;
    mysqli_stmt_bind_param($stmt, 'i', $sid);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    return $row ?: null;
}

function currentStoreId(): ?int {
    if (empty($_SESSION['store_id'])) return null;
    return (int)$_SESSION['store_id'];
}

function currentStoreName(): string {
    return $_SESSION['store_name'] ?? 'Platform Admin';
}

function tenantCondition(string $alias = ''): string {
    if (isSuperAdmin()) return '1=1';
    $sid = currentStoreId();
    if (!$sid) return '0=1';
    $prefix = $alias !== '' ? $alias . '.' : '';
    return $prefix . 'store_id = ' . (int)$sid;
}

function getAllStores(mysqli $conn): array {
    $stores = [];
    $res = mysqli_query($conn, "SELECT id, nama_toko, owner_name, is_active, created_at FROM stores ORDER BY nama_toko ASC");
    if ($res) {
        while ($row = mysqli_fetch_assoc($res)) {
            $stores[] = $row;
        }
    }
    return $stores;
}
?>
