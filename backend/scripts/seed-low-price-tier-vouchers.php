<?php
/**
 * Idempotent seed script:
 * Thêm các voucher mệnh giá thấp (3K, 5K, 10K), voucher % theo mức giá sản phẩm,
 * và các mã Free Ship áp dụng cho đơn hàng nhỏ.
 */
require_once dirname(__DIR__, 2) . '/config/config.php';
require_once ROOT_PATH . '/helpers/voucher.php';

$vouchersToAdd = [
    [
        'code'                => 'GIAM3K',
        'title'               => 'Giảm 3.000đ cho món lẻ & đồ uống từ 15.000đ',
        'description'         => 'Voucher mệnh giá nhỏ dành cho các món nước, trà sữa và ăn vặt giá nhẹ',
        'voucher_type'        => 'fixed',
        'discount_value'      => 3000,
        'min_order_value'     => 15000,
        'max_discount_amount' => 3000,
        'usage_limit'         => 3000,
        'user_limit'          => 1,
        'min_member_tier'     => 'ALL',
        'days'                => 120,
    ],
    [
        'code'                    => 'DEAL10P3K',
        'title'                   => 'Giảm 10% tối đa 3.000đ - Đồ Uống & Ăn Vặt',
        'description'             => 'Nhận ngay ưu đãi 10% (tối đa 3K) theo mức giá món đồ uống, trà sữa và ăn vặt từ 15.000đ',
        'voucher_type'            => 'percentage',
        'discount_value'          => 10,
        'min_order_value'         => 15000,
        'max_discount_amount'     => 3000,
        'usage_limit'             => 2500,
        'user_limit'              => 1,
        'min_member_tier'         => 'ALL',
        'applicable_scope'        => 'specific',
        'applicable_category_ids' => '32,34,36',
        'applicable_label'        => 'Đồ Uống, Trà Sữa & Ăn Vặt',
        'days'                    => 120,
    ],
    [
        'code'                => 'GIAM5K',
        'title'               => 'Giảm 5.000đ cho phần ăn từ 35.000đ',
        'description'         => 'Voucher mệnh giá thấp 5K phù hợp các món cơm, salad, burger tầm trung',
        'voucher_type'        => 'fixed',
        'discount_value'      => 5000,
        'min_order_value'     => 35000,
        'max_discount_amount' => 5000,
        'usage_limit'         => 2500,
        'user_limit'          => 1,
        'min_member_tier'     => 'ALL',
        'days'                => 120,
    ],
    [
        'code'                    => 'MEAL12P5K',
        'title'                   => 'Giảm 12% tối đa 5.000đ - Cơm, Salad & Burger',
        'description'             => 'Nhận ưu đãi 12% (tối đa 5K) cho nhóm món chính tầm trung từ 35.000đ',
        'voucher_type'            => 'percentage',
        'discount_value'          => 12,
        'min_order_value'         => 35000,
        'max_discount_amount'     => 5000,
        'usage_limit'             => 2500,
        'user_limit'              => 1,
        'min_member_tier'         => 'ALL',
        'applicable_scope'        => 'specific',
        'applicable_category_ids' => '30,31,35',
        'applicable_label'        => 'Cơm, Salad & Burger',
        'days'                    => 120,
    ],
    [
        'code'                => 'GIAM10K',
        'title'               => 'Giảm 10.000đ cho món cao cấp & đơn từ 65.000đ',
        'description'         => 'Voucher mệnh giá 10K dành cho các phần ăn cao cấp hoặc combo từ 65.000đ',
        'voucher_type'        => 'fixed',
        'discount_value'      => 10000,
        'min_order_value'     => 65000,
        'max_discount_amount' => 10000,
        'usage_limit'         => 2000,
        'user_limit'          => 1,
        'min_member_tier'     => 'ALL',
        'days'                => 120,
    ],
    [
        'code'                    => 'TOP15P10K',
        'title'                   => 'Giảm 15% tối đa 10.000đ - Pizza, Sushi & Burger Lớn',
        'description'             => 'Nhận ưu đãi 15% (tối đa 10K) dựa theo mức giá món cao cấp từ 70.000đ',
        'voucher_type'            => 'percentage',
        'discount_value'          => 15,
        'min_order_value'         => 70000,
        'max_discount_amount'     => 10000,
        'usage_limit'             => 2000,
        'user_limit'              => 1,
        'min_member_tier'         => 'ALL',
        'applicable_scope'        => 'specific',
        'applicable_category_ids' => '31,33,37',
        'applicable_label'        => 'Pizza, Sushi & Burger Lớn',
        'days'                    => 120,
    ],
    [
        'code'                => 'SANPHAM10P',
        'title'               => 'Giảm 10% theo giá món (Tối đa 10.000đ)',
        'description'         => 'Áp dụng linh hoạt từ 25.000đ: đơn ~30K giảm 3K, ~50K giảm 5K, từ 100K giảm 10K',
        'voucher_type'        => 'percentage',
        'discount_value'      => 10,
        'min_order_value'     => 25000,
        'max_discount_amount' => 10000,
        'usage_limit'         => 2500,
        'user_limit'          => 1,
        'min_member_tier'     => 'ALL',
        'days'                => 120,
    ],
    [
        'code'                => 'FREESHIP0D',
        'title'               => 'Freeship 0đ Mọi Đơn (Hỗ trợ đến 18.000đ)',
        'description'         => 'Miễn phí vận chuyển cho cả đơn nhỏ dưới 100.000đ, không yêu cầu giá trị tối thiểu',
        'voucher_type'        => 'free_shipping',
        'discount_value'      => 18000,
        'min_order_value'     => 0,
        'max_discount_amount' => 18000,
        'usage_limit'         => 2000,
        'user_limit'          => 1,
        'min_member_tier'     => 'ALL',
        'days'                => 120,
    ],
    [
        'code'                => 'FREESHIP30K',
        'title'               => 'Freeship 18.000đ cho đơn nhỏ từ 30.000đ',
        'description'         => 'Đặt 1 phần cơm, trà sữa hoặc burger từ 30.000đ được miễn phí giao hàng 18.000đ',
        'voucher_type'        => 'free_shipping',
        'discount_value'      => 18000,
        'min_order_value'     => 30000,
        'max_discount_amount' => 18000,
        'usage_limit'         => 2500,
        'user_limit'          => 1,
        'min_member_tier'     => 'ALL',
        'days'                => 120,
    ],
    [
        'code'                => 'SHIP10K',
        'title'               => 'Trợ giá Ship 10.000đ cho đơn từ 15.000đ',
        'description'         => 'Giảm ngay 10.000đ phí vận chuyển cho đơn ăn vặt, đồ uống từ 15.000đ',
        'voucher_type'        => 'free_shipping',
        'discount_value'      => 10000,
        'min_order_value'     => 15000,
        'max_discount_amount' => 10000,
        'usage_limit'         => 3000,
        'user_limit'          => 1,
        'min_member_tier'     => 'ALL',
        'days'                => 120,
    ],
];

$db = getDB();
$now = date('Y-m-d H:i:s');
$created = 0;
$updated = 0;

foreach ($vouchersToAdd as $item) {
    $days = (int)$item['days'];
    $payload = [
        'code'                    => $item['code'],
        'title'                   => $item['title'],
        'description'             => $item['description'],
        'voucher_type'            => $item['voucher_type'],
        'discount_value'          => $item['discount_value'],
        'min_order_value'         => $item['min_order_value'],
        'max_discount_amount'     => $item['max_discount_amount'],
        'usage_limit'             => $item['usage_limit'],
        'user_limit'              => $item['user_limit'],
        'min_member_tier'         => $item['min_member_tier'],
        'applicable_scope'        => $item['applicable_scope'] ?? 'all',
        'applicable_category_ids' => $item['applicable_category_ids'] ?? null,
        'applicable_keywords'     => $item['applicable_keywords'] ?? null,
        'applicable_label'        => $item['applicable_label'] ?? null,
        'is_public'               => 1,
        'is_active'               => 1,
        'start_date'              => $now,
        'end_date'                => date('Y-m-d H:i:s', strtotime("+{$days} days")),
    ];

    $chk = $db->prepare("SELECT id FROM vouchers WHERE UPPER(code) = UPPER(?) LIMIT 1");
    $chk->execute([$item['code']]);
    $existingId = $chk->fetchColumn();

    $res = saveAdminVoucher($payload, $existingId ? (int)$existingId : null);
    if (empty($res['success'])) {
        fwrite(STDERR, "FAILED {$item['code']}: " . ($res['error'] ?? 'unknown') . "\n");
        exit(1);
    }

    if ($existingId) {
        $updated++;
    } else {
        $created++;
    }
    echo "[OK] {$item['code']} (id={$res['voucher_id']}, type={$item['voucher_type']}, min={$item['min_order_value']})\n";
}

echo "SUMMARY: created={$created}, updated={$updated}, total_public=" .
    (int)$db->query("SELECT COUNT(*) FROM vouchers WHERE is_public = 1 AND is_active = 1")->fetchColumn() . "\n";
