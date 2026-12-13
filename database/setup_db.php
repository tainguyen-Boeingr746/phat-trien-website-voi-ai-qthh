<?php
/**
 * FASTFOOD - Script khởi tạo & chuẩn hóa Database
 * Cách dùng:
 *   php database/setup_db.php          -> Import dump nếu chưa có bảng products, sau đó chuẩn hóa một số cấu trúc
 *   php database/setup_db.php --fresh  -> Xóa DB hiện tại và import lại toàn bộ fastfood_db.sql
 */

if (php_sapi_name() !== 'cli') {
    exit("Vui lòng chạy script này từ dòng lệnh (CLI) hoặc file import_db.bat\n");
}

require_once dirname(__DIR__) . '/config/database.php';

$isFresh = in_array('--fresh', $argv, true);
$dbDir   = __DIR__;

echo "====================================================\n";
echo "   FASTFOOD - DATABASE SETUP TOOL\n";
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
    echo "\n[1/2] Đang import dữ liệu gốc (fastfood_db.sql)... Vui lòng chờ...\n";
    $mainSql = $dbDir . DIRECTORY_SEPARATOR . 'fastfood_db.sql';
    if (!runSqlFile($mysqlExe, $activePort, DB_NAME, $mainSql, false)) {
        exit(1);
    }
    echo "  [OK] Import fastfood_db.sql thành công!\n";
} else {
    echo "\n[1/2] Bỏ qua fastfood_db.sql (database đã có bảng products; không chạy migrations).\n";
}

// Chỉ chuẩn hóa các cấu trúc được hỗ trợ; schema còn thiếu cần được bổ sung riêng.
echo "\n[2/2] Đang kiểm tra & chuẩn hóa cấu trúc bảng...\n";

// 3.1 Cột products.options
$hasOptions = (bool)$serverPdo->query("SHOW COLUMNS FROM `products` LIKE 'options'")->fetchColumn();
if (!$hasOptions) {
    $serverPdo->exec("ALTER TABLE `products` ADD COLUMN `options` LONGTEXT NULL AFTER `prep_time_minutes`");
    echo "  [+] Đã thêm cột products.options\n";
}

// 3.2 Đồng bộ ENUM cho orders và realtime_payments + đảm bảo bảng sepay_transactions tồn tại
$serverPdo->exec("
    ALTER TABLE `orders`
        MODIFY COLUMN `payment_method` ENUM('cod','momo','banking','vnpay','vietqr','sepay') NOT NULL DEFAULT 'cod',
        MODIFY COLUMN `payment_status` ENUM('pending','paid','completed','failed','refunded') NOT NULL DEFAULT 'pending',
        MODIFY COLUMN `order_status` ENUM('placed','pending','awaiting_payment','confirmed','preparing','delivering','delivered','completed','cancelled') NOT NULL DEFAULT 'placed'
");
$serverPdo->exec("
    ALTER TABLE `realtime_payments`
        MODIFY COLUMN `payment_method` ENUM('banking','momo','vnpay','vietqr','sepay') NOT NULL,
        MODIFY COLUMN `request_id` VARCHAR(64) NOT NULL DEFAULT ''
");
$serverPdo->exec("
    CREATE TABLE IF NOT EXISTS `sepay_transactions` (
        `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `sepay_id` BIGINT UNSIGNED NOT NULL UNIQUE COMMENT 'ID giao dịch duy nhất từ SePay',
        `gateway` VARCHAR(50) NULL COMMENT 'Ngân hàng (BIDV, Vietcombank, MBBank...)',
        `transaction_date` DATETIME NULL COMMENT 'Thời gian giao dịch phía ngân hàng',
        `account_number` VARCHAR(50) NULL COMMENT 'Số tài khoản ngân hàng',
        `sub_account` VARCHAR(50) NULL COMMENT 'Tài khoản ảo VA nếu có',
        `code` VARCHAR(50) NULL COMMENT 'Mã thanh toán SePay bóc tách',
        `content` TEXT NULL COMMENT 'Nội dung chuyển khoản',
        `transfer_type` VARCHAR(10) NOT NULL DEFAULT 'in' COMMENT 'in hoặc out',
        `description` TEXT NULL COMMENT 'Mô tả chi tiết từ ngân hàng',
        `transfer_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00 COMMENT 'Số tiền giao dịch',
        `accumulated` DECIMAL(15,2) NOT NULL DEFAULT 0.00 COMMENT 'Số dư sau giao dịch',
        `reference_code` VARCHAR(100) NULL COMMENT 'Mã tham chiếu ngân hàng',
        `order_code` VARCHAR(50) NULL COMMENT 'Mã đơn hàng đối soát được (FFxxxx)',
        `process_status` ENUM('processed', 'ignored', 'underpaid', 'order_not_found', 'error') NOT NULL DEFAULT 'processed',
        `process_note` VARCHAR(255) NULL,
        `raw_payload` LONGTEXT NULL,
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX `idx_order_code` (`order_code`),
        INDEX `idx_process_status` (`process_status`),
        INDEX `idx_transaction_date` (`transaction_date`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");
echo "  [+] Đã đồng bộ ENUM trạng thái đơn hàng, thanh toán & bảng sepay_transactions\n";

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
