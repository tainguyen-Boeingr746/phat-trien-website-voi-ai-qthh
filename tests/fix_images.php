<?php
/**
 * Cập nhật image_url cho products từ website_content
 */
require_once __DIR__ . '/../config/database.php';
$db = getDB();

// Lấy dữ liệu ảnh từ website_content
$row = $db->query("SELECT content FROM website_content WHERE collection_name = 'products'")->fetch();
if (!$row) {
    die("Không tìm thấy website_content products\n");
}
$wcProducts = json_decode($row['content'], true);
echo "Tìm thấy " . count($wcProducts) . " sản phẩm trong website_content\n";

// Lấy danh sách ảnh local sẵn có
$localDir = __DIR__ . '/../assets/images/foods/';
$localImages = [];
foreach (glob($localDir . '*.jpg') as $f) {
    $localImages[] = basename($f);
}
echo "Có " . count($localImages) . " ảnh local trong assets/images/foods/\n";

// Map tên món -> ảnh local phù hợp nhất
$foodMap = [
    // Burger
    'burger' => 'banh-mi-chao.jpg', // fallback
    // Phở
    'phở bò' => 'pho-bo.jpg', 'pho bo' => 'pho-bo.jpg',
    'phở gà' => 'pho-ga.jpg', 'pho ga' => 'pho-ga.jpg',
    'phở' => 'pho-bo.jpg',
    // Bún
    'bún bò huế' => 'bun-bo-hue.jpg', 'bún bò' => 'bun-bo-hue.jpg',
    'bún riêu' => 'bun-rieu.jpg',
    'bún thang' => 'bun-thang.jpg',
    'bún thịt nướng' => 'bun-thit-nuong.jpg',
    'bún' => 'bun-bo-hue.jpg',
    // Cơm tấm
    'cơm tấm sườn bì chả' => 'com-tam-suon-bi-cha.jpg',
    'cơm tấm sườn' => 'com-tam-suon-nuong.jpg',
    'cơm tấm đặc biệt' => 'com-tam-dac-biet.jpg',
    'cơm tấm đùi gà' => 'dui-ga-nuong.jpg',
    'cơm tấm bò' => 'bo-xao.jpg',
    'cơm tấm thịt kho' => 'thit-kho-tau.jpg',
    'cơm tấm cá' => 'ca-kho-to.jpg',
    'cơm tấm' => 'com-tam-suon-nuong.jpg',
    'cơm gạo lứt ức gà' => 'healthy-chicken-bowl.jpg',
    'cơm gạo lứt cá hồi' => 'salmon-teriyaki.jpg',
    'cơm gạo lứt' => 'healthy-chicken-bowl.jpg',
    'cơm bò' => 'gyudon-beef-bowl.jpg',
    'cơm lươn' => 'unadon-eel-bowl.jpg',
    'cơm gà' => 'teriyaki-chicken-rice.jpg',
    'cơm cuộn' => 'gyudon-beef-bowl.jpg',
    // Pizza
    'calzone' => 'calzone-pizza.jpg',
    'pizza' => 'calzone-pizza.jpg',
    // Mì Ý
    'spaghetti bò' => 'spaghetti-bolognese.jpg',
    'spaghetti hải sản' => 'spaghetti-seafood.jpg',
    'mì ý spaghetti bò' => 'spaghetti-bolognese.jpg',
    'mì ý hải sản' => 'spaghetti-seafood.jpg',
    'mì ý sốt kem' => 'spaghetti-seafood.jpg',
    'mì ý cua' => 'spaghetti-seafood.jpg',
    'mì ý' => 'spaghetti-bolognese.jpg',
    'mì dẹt' => 'spaghetti-seafood.jpg',
    'lasagna' => 'spaghetti-bolognese.jpg',
    'nui' => 'spaghetti-bolognese.jpg',
    'ravioli' => 'spaghetti-seafood.jpg',
    'fettuccine' => 'spaghetti-seafood.jpg',
    'fusilli' => 'spaghetti-bolognese.jpg',
    // Mì Nhật
    'udon' => 'udon-noodles.jpg',
    'ramen' => 'udon-noodles.jpg',
    // Sushi & Nhật
    'sushi' => 'gyudon-beef-bowl.jpg',
    'sashimi' => 'salmon-teriyaki.jpg',
    'nigiri' => 'gyudon-beef-bowl.jpg',
    'gunkan' => 'gyudon-beef-bowl.jpg',
    'maki' => 'gyudon-beef-bowl.jpg',
    'gyudon' => 'gyudon-beef-bowl.jpg',
    'unadon' => 'unadon-eel-bowl.jpg',
    'okonomiyaki' => 'okonomiyaki.jpg',
    'edamame' => 'edamame-beans.jpg',
    'teriyaki' => 'teriyaki-chicken-rice.jpg',
    // Gà
    'gà rán' => 'fried-chicken-pieces.jpg',
    'cánh gà' => 'chicken-wings.jpg',
    'đùi gà' => 'dui-ga-nuong.jpg',
    'gà popcorn' => 'popcorn-chicken.jpg',
    'gà viên' => 'popcorn-chicken.jpg',
    'gà miếng' => 'fried-chicken-pieces.jpg',
    'nuggets' => 'fried-chicken-pieces.jpg',
    'da gà' => 'fried-chicken-pieces.jpg',
    // Đồ ăn Việt
    'bánh mì chảo' => 'banh-mi-chao.jpg',
    'bánh mì' => 'banh-mi-chao.jpg',
    'bánh cuốn' => 'banh-cuon.jpg',
    'bánh bao' => 'banh-bao.jpg',
    'bánh giò' => 'banh-gio.jpg',
    'bánh canh' => 'bun-rieu.jpg',
    'bánh tráng nướng' => 'banh-trang-nuong.jpg',
    'bánh tráng cuộn' => 'banh-trang-nuong.jpg',
    'nem chua' => 'nem-ran.jpg',
    'nem rán' => 'nem-ran.jpg',
    'gỏi cuốn' => 'goi-cuon.jpg',
    'phở cuốn' => 'goi-cuon.jpg',
    'xôi xéo' => 'xoi-xeo.jpg',
    'xôi gà' => 'xoi-ga.jpg',
    'xôi khúc' => 'xoi-khuc.jpg',
    'xôi thập cẩm' => 'xoi-thap-cam.jpg',
    'xôi mặn' => 'xoi-thap-cam.jpg',
    'xôi' => 'xoi-ga.jpg',
    'cháo sườn' => 'chao-suon.jpg',
    'cháo gà' => 'chao-suon.jpg',
    'cháo' => 'chao-suon.jpg',
    'hủ tiếu' => 'hu-tieu.jpg',
    'há cảo' => 'ha-cao.jpg',
    'bắp xào' => 'bap-xao.jpg',
    'xúc xích' => 'grilled-sausage.jpg',
    'tàu hũ' => 'tau-hu-tran-chau.jpg',
    'xíu mại' => 'meatballs-tomato.jpg',
    'chả cua' => 'suon-nuong-dia.jpg',
    'chả cá' => 'nem-ran.jpg',
    'heo quay' => 'heo-quay.jpg',
    'bò xào' => 'bo-xao.jpg',
    'thịt kho' => 'thit-kho-tau.jpg',
    'cá kho' => 'ca-kho-to.jpg',
    'sườn nướng' => 'suon-nuong-dia.jpg',
    'sườn non' => 'suon-nuong-dia.jpg',
    'tôm rim' => 'com-tam-dac-biet.jpg',
    'mực nhồi' => 'spaghetti-seafood.jpg',
    'mực viên' => 'nem-ran.jpg',
    'mực vòng' => 'nem-ran.jpg',
    'calamari' => 'nem-ran.jpg',
    'tiết hầm' => 'chao-suon.jpg',
    'tủy bò' => 'pho-bo.jpg',
    'quẩy' => 'banh-mi-chao.jpg',
    'trứng gà' => 'pho-bo.jpg',
    // Canh
    'canh khổ qua' => 'canh-kho-qua.jpg',
    'canh rong biển' => 'canh-rong-bien.jpg',
    'canh chua' => 'canh-chua.jpg',
    'canh bí' => 'canh-chua.jpg',
    'canh cải' => 'canh-chua.jpg',
    'canh' => 'canh-chua.jpg',
    'súp gà' => 'chicken-soup.jpg',
    'soup nấm' => 'chicken-soup.jpg',
    'súp' => 'chicken-soup.jpg',
    'soup' => 'chicken-soup.jpg',
    'miso' => 'canh-rong-bien.jpg',
    // Bánh ngọt
    'croissant' => 'cream-puff.jpg',
    'pain au chocolat' => 'chocolate-cupcake.jpg',
    'sừng bò' => 'cream-puff.jpg',
    'mousse' => 'tiramisu.jpg',
    'tiramisu' => 'tiramisu.jpg',
    'cheesecake' => 'tiramisu.jpg',
    'su kem' => 'cream-puff.jpg',
    'tart trứng' => 'egg-tart.jpg',
    'cheese tart' => 'egg-tart.jpg',
    'tart phô mai' => 'egg-tart.jpg',
    'donut' => 'chocolate-cupcake.jpg',
    'red velvet' => 'chocolate-cupcake.jpg',
    'cupcake' => 'chocolate-cupcake.jpg',
    'bánh quy' => 'cream-puff.jpg',
    'macaron' => 'macarons.jpg',
    'bông lan trứng muối' => 'banh-bong-lan-trung-muoi.jpg',
    'danish' => 'cream-puff.jpg',
    'baguette' => 'baguette-bread.jpg',
    'pancake' => 'cream-puff.jpg',
    'panna cotta' => 'tiramisu.jpg',
    'lava socola' => 'chocolate-cupcake.jpg',
    'bánh táo' => 'egg-tart.jpg',
    'croffle' => 'croffle-matcha.jpg',
    // Trà sữa & thức uống
    'trà sữa' => 'brown-sugar-boba.jpg',
    'trà đen' => 'brown-sugar-boba.jpg',
    'trà oolong' => 'peach-iced-tea.jpg',
    'trà xanh đào' => 'peach-iced-tea.jpg',
    'trà xoài' => 'mango-fruit-tea.jpg',
    'trà vải' => 'peach-iced-tea.jpg',
    'trà khoai môn' => 'taro-milk-tea.jpg',
    'taro milk' => 'taro-milk-tea.jpg',
    'trà thái' => 'brown-sugar-boba.jpg',
    'trà ô long' => 'peach-iced-tea.jpg',
    'trà đào' => 'peach-iced-tea.jpg',
    'trà chanh' => 'iced-lemon-tea.jpg',
    'trà hoa cúc' => 'peach-iced-tea.jpg',
    'trà bá tước' => 'peach-iced-tea.jpg',
    'earl grey' => 'peach-iced-tea.jpg',
    'trà gừng' => 'peach-iced-tea.jpg',
    'trà sâm' => 'peach-iced-tea.jpg',
    'trà tắc' => 'iced-lemon-tea.jpg',
    'trà táo' => 'peach-iced-tea.jpg',
    'trà xanh gạo lứt' => 'peach-iced-tea.jpg',
    'trà hokkaido' => 'brown-sugar-boba.jpg',
    'trà' => 'peach-iced-tea.jpg',
    'cà phê muối' => 'ca-phe-sua-da.jpg',
    'cà phê cốt dừa' => 'ca-phe-sua-da.jpg',
    'americano' => 'ca-phe-sua-da.jpg',
    'cà phê latte' => 'ca-phe-sua-da.jpg',
    'cà phê phin' => 'ca-phe-sua-da.jpg',
    'cà phê' => 'ca-phe-sua-da.jpg',
    'sữa tươi trân châu' => 'brown-sugar-boba.jpg',
    'sữa chua' => 'yogurt-granola.jpg',
    'sinh tố bơ' => 'avocado-smoothie.jpg',
    'sinh tố' => 'avocado-smoothie.jpg',
    'nước mía' => 'nuoc-mia.jpg',
    'nước cam' => 'orange-juice.jpg',
    'nước ép cần tây' => 'beetroot-juice.jpg',
    'nước ép củ dền' => 'beetroot-juice.jpg',
    'nước ép' => 'orange-juice.jpg',
    'nước ngọt' => 'cola-pepsi.jpg',
    'coca-cola' => 'cola-pepsi.jpg',
    'pepsi' => 'cola-pepsi.jpg',
    'nước khoáng' => 'cola-pepsi.jpg',
    'sữa đậu nành' => 'soy-milk.jpg',
    'sữa bắp' => 'soy-milk.jpg',
    'sữa hạt sen' => 'soy-milk.jpg',
    // Snack
    'khoai tây' => 'onion-rings.jpg',
    'khoai lang' => 'onion-rings.jpg',
    'khoai môn' => 'onion-rings.jpg',
    'phô mai que' => 'cheese-balls.jpg',
    'phô mai viên' => 'cheese-balls.jpg',
    'onion ring' => 'onion-rings.jpg',
    'hành tây chiên' => 'onion-rings.jpg',
    'khoai tây nghiền' => 'mashed-potatoes.jpg',
    // Salad
    'salad' => 'coleslaw-salad.jpg',
    'coleslaw' => 'coleslaw-salad.jpg',
    'poke bowl' => 'healthy-chicken-bowl.jpg',
    // Kem
    'kem tươi' => 'ice-cream-cone.jpg',
    'kem trà xanh' => 'matcha-ice-cream.jpg',
    'kem' => 'ice-cream-cone.jpg',
    // Nui / soup
    'nui nấu' => 'macaroni-soup.jpg',
    // Wrap
    'wrap' => 'goi-cuon.jpg',
    'twister' => 'goi-cuon.jpg',
    // Combo
    'combo' => 'fried-chicken-pieces.jpg',
    // Garlic bread
    'bơ tỏi' => 'garlic-bread.jpg',
    'garlic bread' => 'garlic-bread.jpg',
    // Sandwich
    'sandwich' => 'banh-mi-chao.jpg',
    // Yogurt
    'yogurt' => 'yogurt-granola.jpg',
    'granola' => 'yogurt-granola.jpg',
    // Phở chiên/xào
    'phở chiên' => 'bun-thit-nuong.jpg',
    'phở xào' => 'bun-thit-nuong.jpg',
    'phở trộn' => 'bun-thit-nuong.jpg',
    // Bánh gà phô mai
    'bánh gà phô mai' => 'cheese-balls.jpg',
];

// Lấy tất cả products
$products = $db->query("SELECT id, name FROM products ORDER BY id")->fetchAll();
$updated = 0;
$stmt = $db->prepare("UPDATE products SET image_url = ? WHERE id = ?");

foreach ($products as $p) {
    $name = mb_strtolower($p['name'], 'UTF-8');
    $imageFile = null;

    // Tìm ảnh từ website_content trước
    foreach ($wcProducts as $wc) {
        if (isset($wc['id']) && (int)$wc['id'] === (int)$p['id'] && !empty($wc['image'])) {
            $img = $wc['image'];
            // Chỉ dùng nếu là ảnh local (không phải unsplash)
            if (strpos($img, 'assets/') !== false) {
                $imageFile = $img;
                break;
            }
        }
    }

    // Nếu không có ảnh local từ website_content, dùng map
    if (!$imageFile) {
        foreach ($foodMap as $keyword => $file) {
            if (mb_strpos($name, $keyword) !== false) {
                $imageFile = 'assets/images/foods/' . $file;
                break;
            }
        }
    }

    // Fallback
    if (!$imageFile) {
        $imageFile = 'assets/images/foods/banh-mi-chao.jpg';
    }

    // Đảm bảo path bắt đầu bằng /
    if ($imageFile[0] !== '/') {
        $imageFile = '/' . $imageFile;
    }

    $stmt->execute([$imageFile, $p['id']]);
    $updated++;

    if ($updated <= 10 || $updated % 50 === 0) {
        echo sprintf("[%03d] %-50s -> %s\n", $p['id'], mb_substr($p['name'], 0, 48, 'UTF-8'), $imageFile);
    }
}

echo "\n✅ Đã cập nhật $updated sản phẩm!\n";

// Kiểm tra kết quả
$nullCount = $db->query("SELECT COUNT(*) FROM products WHERE image_url IS NULL")->fetchColumn();
echo "Sản phẩm còn NULL image: $nullCount\n";

$sample = $db->query("SELECT id, name, image_url FROM products ORDER BY RAND() LIMIT 5")->fetchAll();
echo "\nMẫu ngẫu nhiên:\n";
foreach ($sample as $s) {
    echo sprintf("  [%03d] %s -> %s\n", $s['id'], $s['name'], $s['image_url']);
}
