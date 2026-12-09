<?php
/**
 * FASTFOOD - Script tự động khởi tạo & cập nhật Database
 * Cách dùng:
 *   php database/setup_db.php          -> Tạo DB nếu chưa có & chạy tất cả migration còn thiếu (an toàn, giữ dữ liệu)
 *   php database/setup_db.php --fresh  -> Xóa DB cũ, import lại fastfood_db.sql và toàn bộ migration
 */

if (php_sapi_name() !== 'cli') {
    exit("Vui lòng chạy script này từ dòng lệnh (CLI) hoặc file import_db.bat\n");
}

require_once dirname(__DIR__) . '/config/database.php';

$isFresh = in_array('--fresh', $argv, true);
$dbDir   = __DIR__;

echo "====================================================\n";
echo "   FASTFOOD - DATABASE SETUP & MIGRATION TOOL\n";
echo "====================================================\n\n";

// 1. Tìm mysql.exe (ưu tiên Laragon, sau đó PATH)
function findMysqlExe(): ?string {
    $candidates = glob('D:/laragon/bin/mysql/*/bin/mysql.exe') ?: [];
    $candidates = array_merge($candidates, glob('C:/laragon/bin/mysql/*/bin/mysql.exe') ?: []);
    foreach ($candidates as $path) {
        if (is_file($path)) {
            return $path;
        }
    }
    // Kiểm tra trong PATH
    $where = trim((string)@shell_exec('where mysql 2>NUL'));
    if ($where !== '') {
        $first = strtok($where, "\r\n");
        if ($first && is_file($first)) {
            return $first;
        }
    }
    return null;
}

// 2. Kết nối MySQL Server (chưa chọn DB)
function connectServer(): array {
    $ports = array_unique(array_filter(['3306', DB_PORT, '3307', '3301']));
    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ];
    foreach ($ports as $port) {
        try {
            $dsn = "mysql:host=" . DB_HOST . ";port=" . $port . ";charset=utf8mb4";
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
            return [$pdo, $port];
        } catch (PDOException $e) {
            continue;
        }
    }
    fwrite(STDERR, "[LỖI] Không thể kết nối tới MySQL Server trên " . DB_HOST . "\n");
    exit(1);
}

// 3. Chạy file SQL qua mysql.exe
function runSqlFile(string $mysqlExe, string $port, string $dbName, string $filePath, bool $force = false): bool {
    if (!is_file($filePath)) {
        echo "  [BỎ QUA] Không tìm thấy file: " . basename($filePath) . "\n";
        return true;
    }

    $passArg = DB_PASS !== '' ? ' -p' . escapeshellarg(DB_PASS) : '';
    $forceArg = $force ? ' --force' : '';
    $cmd = sprintf(
        '"%s" -h %s -P %s -u %s%s%s --default-character-set=utf8mb4 %s < "%s" 2>&1',
        $mysqlExe,
        DB_HOST,
        $port,
        DB_USER,
        $passArg,
        $forceArg,
        $dbName,
        $filePath
    );

    exec($cmd, $output, $exitCode);
    if ($exitCode !== 0 && !$force) {
        echo "  [LỖI] Khi chạy " . basename($filePath) . ":\n";
        echo "  " . implode("\n  ", $output) . "\n";
        return false;
    }
    return true;
}

[$serverPdo, $activePort] = connectServer();
echo "[OK] Đã kết nối MySQL (" . DB_HOST . ":" . $activePort . ")\n";

$mysqlExe = findMysqlExe();
if (!$mysqlExe) {
    fwrite(STDERR, "[LỖI] Không tìm thấy mysql.exe (Laragon hoặc PATH).\n");
    exit(1);
}
echo "[OK] Sử dụng MySQL client: $mysqlExe\n\n";

// Nếu chọn --fresh thì xóa DB cũ
if ($isFresh) {
    echo "[!] Đang xóa database `" . DB_NAME . "` để cài lại từ đầu...\n";
    $serverPdo->exec("DROP DATABASE IF EXISTS `" . DB_NAME . "`");
}

// Tạo DB nếu chưa tồn tại
$serverPdo->exec("CREATE DATABASE IF NOT EXISTS `" . DB_NAME . "` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$serverPdo->exec("USE `" . DB_NAME . "`");
echo "[OK] Database `" . DB_NAME . "` đã sẵn sàng.\n";

// Kiểm tra xem đã có bảng products chưa
$hasProducts = (bool)$serverPdo->query("SHOW TABLES LIKE 'products'")->fetchColumn();

if (!$hasProducts) {
    echo "\n[1/3] Đang import dữ liệu gốc (fastfood_db.sql)... Vui lòng chờ...\n";
    $mainSql = $dbDir . DIRECTORY_SEPARATOR . 'fastfood_db.sql';
    if (!runSqlFile($mysqlExe, $activePort, DB_NAME, $mainSql, false)) {
        exit(1);
    }
    echo "  [OK] Import fastfood_db.sql thành công!\n";
} else {
    echo "\n[1/3] Bỏ qua fastfood_db.sql (database đã có dữ liệu sẵn).\n";
}

// Chạy các file migration theo thứ tự
echo "\n[2/3] Đang chạy các file migration bổ sung...\n";
$migrations = [
    'chat_tables.sql',
    'migrate_membership_loyalty.sql',
    'migrate_product_status_and_chat.sql',
    'migrate_unread_chat_badge.sql',
    'migrate_welcome_voucher.sql',
    'migrate_voucher_shop_system.sql',
    'migrate_customer_vouchers.sql',
    'migrate_password_resets.sql',
    'migrate_product_reviews.sql',
    'migrate_sepay_transactions.sql',
    'migrate_shipper_earnings.sql',
    'migrate_shipper_reviews.sql',
];

foreach ($migrations as $file) {
    $path = $dbDir . DIRECTORY_SEPARATOR . $file;
    echo "  -> $file ... ";
    // Dùng --force để các ALTER TABLE đã chạy trước đó không làm dừng script
    runSqlFile($mysqlExe, $activePort, DB_NAME, $path, true);
    echo "Xong\n";
}

// Chuẩn hóa cấu trúc bổ sung (Idempotent)
echo "\n[3/3] Đang kiểm tra & chuẩn hóa cấu trúc bảng...\n";

// 3.1 Cột products.options
$hasOptions = (bool)$serverPdo->query("SHOW COLUMNS FROM `products` LIKE 'options'")->fetchColumn();
if (!$hasOptions) {
    $serverPdo->exec("ALTER TABLE `products` ADD COLUMN `options` LONGTEXT NULL AFTER `prep_time_minutes`");
    echo "  [+] Đã thêm cột products.options\n";
}

// 3.2 Đồng bộ ENUM cho orders và realtime_payments
$serverPdo->exec("
    ALTER TABLE `orders`
        MODIFY COLUMN `payment_method` ENUM('cod','momo','banking','vnpay','vietqr') NOT NULL DEFAULT 'cod',
        MODIFY COLUMN `payment_status` ENUM('pending','paid','completed','failed','refunded') NOT NULL DEFAULT 'pending',
        MODIFY COLUMN `order_status` ENUM('placed','pending','awaiting_payment','confirmed','preparing','delivering','delivered','completed','cancelled') NOT NULL DEFAULT 'placed'
");
$serverPdo->exec("
    ALTER TABLE `realtime_payments`
        MODIFY COLUMN `payment_method` ENUM('banking','momo','vnpay','vietqr') NOT NULL,
        MODIFY COLUMN `request_id` VARCHAR(64) NOT NULL DEFAULT ''
");
echo "  [+] Đã đồng bộ ENUM trạng thái đơn hàng & thanh toán\n";

// 3.3 Đồng bộ ảnh products.image_url nếu còn NULL
$serverPdo->exec("
    UPDATE `products` p
    JOIN `product_images` pi ON p.id = pi.product_id AND pi.is_primary = 1
    SET p.image_url = pi.image_url
    WHERE p.image_url IS NULL OR p.image_url = ''
");
echo "  [+] Đã đồng bộ ảnh sản phẩm\n";

// 3.4 Backfill finalized shipper earnings for previously delivered orders
require_once dirname(__DIR__) . '/helpers/shipper_earnings.php';
$shipperRatePerKm = getShipperRatePerKm($serverPdo);
$legacyEarnings = $serverPdo->query(
    "SELECT o.id, o.restaurant_id, o.delivery_address, o.delivery_latitude, o.delivery_longitude,
            o.delivery_distance_km, o.shipper_rate_per_km, o.shipper_earning
     FROM orders o
     WHERE o.shipper_id IS NOT NULL
       AND o.order_status IN ('completed', 'delivered')
       AND (o.delivery_distance_km IS NULL OR o.shipper_rate_per_km IS NULL OR o.shipper_earning IS NULL)"
)->fetchAll(PDO::FETCH_ASSOC);
$backfillStmt = $serverPdo->prepare(
    'UPDATE orders
     SET delivery_distance_km = COALESCE(delivery_distance_km, ?),
         shipper_rate_per_km = COALESCE(shipper_rate_per_km, ?),
         shipper_earning = COALESCE(shipper_earning, ?)
     WHERE id = ? AND shipper_id IS NOT NULL'
);
$backfilledEarnings = 0;
foreach ($legacyEarnings as $legacyOrder) {
    $distanceKm = estimateOrderDeliveryDistanceKm($serverPdo, $legacyOrder);
    if ($distanceKm === null) {
        fwrite(STDERR, "  [CẢNH BÁO] Không thể tính quãng đường đơn đã giao #" . (int)$legacyOrder['id'] . "\n");
        continue;
    }
    $ratePerKm = $legacyOrder['shipper_rate_per_km'] !== null
        ? (int)$legacyOrder['shipper_rate_per_km']
        : $shipperRatePerKm;
    $backfillStmt->execute([
        $distanceKm,
        $ratePerKm,
        round($distanceKm * $ratePerKm),
        (int)$legacyOrder['id'],
    ]);
    $backfilledEarnings += $backfillStmt->rowCount();
}
echo "  [+] Đã tính bù thu nhập cho $backfilledEarnings đơn giao cũ\n";

// Thống kê nhanh
$tablesCount   = $serverPdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '" . DB_NAME . "'")->fetchColumn();
$productsCount = $serverPdo->query("SELECT COUNT(*) FROM `products`")->fetchColumn();
$vouchersCount = $serverPdo->query("SELECT COUNT(*) FROM `vouchers`")->fetchColumn();

echo "\n====================================================\n";
echo "   HOÀN TẤT! Database `" . DB_NAME . "` đã sẵn sàng:\n";
echo "   - Số bảng  : $tablesCount\n";
echo "   - Sản phẩm : $productsCount\n";
echo "   - Vouchers : $vouchersCount\n";
echo "====================================================\n";
