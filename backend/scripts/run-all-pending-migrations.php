<?php
require_once __DIR__ . '/../../config/config.php';
$db = getDB();

echo "========================================================\n";
echo "VERIFYING DATABASE SCHEMA (NO MIGRATIONS ARE APPLIED)\n";
echo "========================================================\n\n";

// Verify users columns
$userCols = $db->query("DESCRIBE users")->fetchAll(PDO::FETCH_COLUMN);
$neededUserCols = ['points_balance', 'member_tier', 'total_spent', 'cccd', 'date_of_birth'];
foreach ($neededUserCols as $col) {
    $exists = in_array($col, $userCols) ? "EXISTS" : "MISSING!";
    echo "users.$col: $exists\n";
}

// Verify orders columns
$orderCols = $db->query("DESCRIBE orders")->fetchAll(PDO::FETCH_COLUMN);
$neededOrderCols = ['points_earned', 'points_used', 'points_discount'];
foreach ($neededOrderCols as $col) {
    $exists = in_array($col, $orderCols) ? "EXISTS" : "MISSING!";
    echo "orders.$col: $exists\n";
}

// Verify tables
$tables = $db->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
$neededTables = [
    'point_transactions', 
    'membership_tiers', 
    'loyalty_settings', 
    'vouchers', 
    'user_vouchers', 
    'user_saved_vouchers',
    'customer_voucher_claims', 
    'password_resets', 
    'ai_chat_sessions', 
    'ai_chat_messages'
];
foreach ($neededTables as $table) {
    $exists = in_array($table, $tables) ? "EXISTS" : "MISSING!";
    echo "table `$table`: $exists\n";
}

echo "\n========================================================\n";
echo "SCHEMA VERIFICATION COMPLETE\n";
echo "Use database/fastfood_db.sql for a fresh installation.\n";
echo "========================================================\n";
