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

// Map tên món -> ảnh local phù hợp nhất (ưu tiên từ khóa cụ thể trước từ khóa chung)
$foodMap = [
    // Burger
    'burger cá' => 'burger-ca.jpg',
    'burger tôm' => 'burger-tom.jpg',
    'burger gà cay' => 'burger-ga-cay.jpg',
    'burger gà giòn cay' => 'burger-ga-cay.jpg',
    'burger' => 'banh-mi-chao.jpg', // fallback
    // Phở
    'phở bò tái lăn' => 'pho-tai-lan.jpg',
    'phở bò sốt vang' => 'pho-sot-vang.jpg',
    'phở đuôi bò' => 'pho-duoi-bo.jpg',
    'phở xào bò' => 'pho-xao-bo.jpg',
    'phở chiên phồng' => 'pho-chien-phong.jpg',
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
    'cơm tấm đùi gà chiên' => 'com-tam-duiga.jpg',
    'cơm tấm đùi gà' => 'dui-ga-nuong.jpg',
    'cơm tấm chả cua' => 'cha-cua-hap.jpg',
    'cơm tấm tôm rim' => 'com-tam-tom-rim.jpg',
    'cơm tấm mực nhồi' => 'muc-nhoi-thit.jpg',
    'cơm tấm bò' => 'bo-xao.jpg',
    'cơm tấm thịt kho' => 'thit-kho-tau.jpg',
    'cơm tấm cá' => 'ca-kho-to.jpg',
    'cơm tấm' => 'com-tam-suon-nuong.jpg',
    'cơm gạo lứt ức gà' => 'healthy-chicken-bowl.jpg',
    'cơm gạo lứt cá hồi' => 'salmon-teriyaki.jpg',
    'cơm gạo lứt thăn bò' => 'com-bo-ap-chao.jpg',
    'cơm gạo lứt' => 'healthy-chicken-bowl.jpg',
    'cơm bò' => 'gyudon-beef-bowl.jpg',
    'cơm lươn' => 'unadon-eel-bowl.jpg',
    'cơm gà rán' => 'com-ga-ca-ri.jpg',
    'cơm gà' => 'teriyaki-chicken-rice.jpg',
    'cơm cuộn da cá hồi' => 'california-roll.jpg',
    'cơm cuộn california' => 'california-roll.jpg',
    'cơm cuộn' => 'gyudon-beef-bowl.jpg',
    // Pizza
    'pizza hải sản' => 'pizza-hai-san.jpg',
    'pizza 4' => 'pizza-4-pho-mai.jpg',
    'pizza hawaiian' => 'pizza-hawaii.jpg',
    'pizza hawaii' => 'pizza-hawaii.jpg',
    'pizza nấm' => 'pizza-nam-rau.jpg',
    'calzone' => 'calzone-pizza.jpg',
    'pizza' => 'calzone-pizza.jpg',
    // Mì Ý
    'mì ý gà rán' => 'mi-y-ga-ran.jpg',
    'mì ý hải sản sốt pesto' => 'mi-y-hai-san-pesto.jpg',
    'mì ý hải sản' => 'spaghetti-seafood.jpg',
    'spaghetti hải sản' => 'spaghetti-seafood.jpg',
    'mì ý tôm tươi' => 'mi-y-tom-toi-ot.jpg',
    'spaghetti bò' => 'spaghetti-bolognese.jpg',
    'mì ý spaghetti bò' => 'spaghetti-bolognese.jpg',
    'mì ý cua' => 'spaghetti-seafood.jpg',
    'mì ý' => 'spaghetti-bolognese.jpg',
    'fettuccine' => 'fettuccine-nam.jpg',
    'nui ống xào' => 'nui-xao-bo.jpg',
    'nui ống xoắn đút lò' => 'nui-dut-lo.jpg',
    'nui đút lò' => 'nui-dut-lo.jpg',
    'nui nấu' => 'macaroni-soup.jpg',
    'nui' => 'nui-dut-lo.jpg',
    'mì dẹt' => 'fettuccine-nam.jpg',
    'lasagna' => 'spaghetti-bolognese.jpg',
    'ravioli' => 'spaghetti-seafood.jpg',
    'fusilli' => 'nui-dut-lo.jpg',
    // Mì Nhật
    'udon' => 'udon-noodles.jpg',
    'ramen' => 'tonkotsu-ramen.jpg',
    // Sushi & Nhật
    'sashimi cá hồi' => 'sashimi-ca-hoi.jpg',
    'sashimi cá ngừ' => 'sashimi-ca-ngu.jpg',
    'sashimi' => 'sashimi-ca-hoi.jpg',
    'nigiri lươn' => 'unagi-nigiri.jpg',
    'nigiri' => 'unagi-nigiri.jpg',
    'gunkan' => 'ikura-gunkan.jpg',
    'maki tôm' => 'tempura-maki.jpg',
    'maki' => 'tempura-maki.jpg',
    'sushi' => 'california-roll.jpg',
    'gyudon' => 'gyudon-beef-bowl.jpg',
    'unadon' => 'unadon-eel-bowl.jpg',
    'okonomiyaki' => 'okonomiyaki.jpg',
    'edamame' => 'edamame-beans.jpg',
    'teriyaki' => 'teriyaki-chicken-rice.jpg',
    // Gà
    'combo gia đình gà rán' => 'combo-ga-ran.jpg',
    'combo 1 người' => 'combo-1-nguoi-ga.jpg',
    'cánh gà sốt bơ tỏi cay' => 'ga-sot-cay-han.jpg',
    'gà rán' => 'fried-chicken-pieces.jpg',
    'cánh gà' => 'chicken-wings.jpg',
    'đùi gà' => 'dui-ga-nuong.jpg',
    'gà popcorn' => 'popcorn-chicken.jpg',
    'gà viên' => 'popcorn-chicken.jpg',
    'gà miếng' => 'fried-chicken-pieces.jpg',
    'nuggets' => 'fried-chicken-pieces.jpg',
    'da gà' => 'da-ga-chien-gion.jpg',
    // Đồ ăn Việt
    'bánh mì chảo' => 'banh-mi-chao.jpg',
    'bánh mì xíu mại' => 'banh-mi-xiu-mai.jpg',
    'bánh mì heo quay' => 'banh-mi-heo-quay.jpg',
    'bánh mì bơ tỏi phô mai' => 'garlic-cheese-bun.jpg',
    'bánh mì nướng bơ tỏi' => 'garlic-bread.jpg',
    'bánh mì' => 'banh-mi-chao.jpg',
    'bánh cuốn' => 'banh-cuon.jpg',
    'bánh bao' => 'banh-bao.jpg',
    'bánh giò' => 'banh-gio.jpg',
    'bánh canh' => 'banh-canh-cua.jpg',
    'bánh tráng nướng' => 'banh-trang-nuong.jpg',
    'bánh tráng cuộn' => 'banh-trang-cuon.jpg',
    'nem chua' => 'nem-chua-ran.jpg',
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
    'cháo gà' => 'chao-ga.jpg',
    'cháo' => 'chao-suon.jpg',
    'hủ tiếu' => 'hu-tieu.jpg',
    'há cảo' => 'ha-cao.jpg',
    'bắp xào' => 'bap-xao.jpg',
    'xúc xích' => 'grilled-sausage.jpg',
    'tàu hũ' => 'tau-hu-tran-chau.jpg',
    'xíu mại' => 'meatballs-tomato.jpg',
    'chả cua' => 'cha-cua-hap.jpg',
    'chả cá' => 'ca-vien-chien.jpg',
    'heo quay' => 'heo-quay.jpg',
    'bò xào' => 'bo-xao.jpg',
    'thịt kho' => 'thit-kho-tau.jpg',
    'cá kho' => 'ca-kho-to.jpg',
    'sườn nướng' => 'suon-nuong-dia.jpg',
    'sườn non' => 'suon-nuong-dia.jpg',
    'tôm rim' => 'com-tam-tom-rim.jpg',
    'mực nhồi' => 'muc-nhoi-thit.jpg',
    'mực viên' => 'muc-vien-chien.jpg',
    'mực vòng' => 'muc-vong-chien.jpg',
    'calamari' => 'muc-vong-chien.jpg',
    'tiết hầm' => 'tiet-ham.jpg',
    'tủy bò' => 'tuy-bo.jpg',
    'quẩy' => 'quay-gion.jpg',
    'trứng gà ta trần' => 'trung-tran.jpg',
    'trứng gà' => 'trung-tran.jpg',
    // Canh
    'canh khổ qua' => 'canh-kho-qua.jpg',
    'canh rong biển' => 'canh-rong-bien.jpg',
    'canh chua' => 'canh-chua.jpg',
    'canh cải' => 'canh-cai-xoong.jpg',
    'canh bí' => 'canh-chua.jpg',
    'canh' => 'canh-chua.jpg',
    'súp gà' => 'chicken-soup.jpg',
    'soup nấm' => 'soup-nam-kem.jpg',
    'súp' => 'chicken-soup.jpg',
    'soup' => 'soup-nam-kem.jpg',
    'miso' => 'miso-soup.jpg',
    // Bánh ngọt
    'croissant' => 'cream-puff.jpg',
    'pain au chocolat' => 'pain-au-chocolat.jpg',
    'sừng bò' => 'cream-puff.jpg',
    'mousse' => 'tiramisu.jpg',
    'tiramisu' => 'tiramisu.jpg',
    'cheesecake' => 'basque-cheesecake.jpg',
    'su kem' => 'cream-puff.jpg',
    'tart trứng' => 'egg-tart.jpg',
    'cheese tart' => 'cheese-tart.jpg',
    'tart phô mai' => 'cheese-tart.jpg',
    'donut' => 'donut-socola.jpg',
    'red velvet' => 'chocolate-cupcake.jpg',
    'cupcake' => 'chocolate-cupcake.jpg',
    'bánh quy' => 'banh-quy-hanh-nhan.jpg',
    'macaron' => 'macarons.jpg',
    'bông lan trứng muối' => 'banh-bong-lan-trung-muoi.jpg',
    'danish' => 'danish-dao.jpg',
    'baguette' => 'baguette-bread.jpg',
    'pancake' => 'cream-puff.jpg',
    'panna cotta' => 'panna-cotta.jpg',
    'lava socola' => 'lava-chocolate.jpg',
    'bánh táo' => 'egg-tart.jpg',
    'croffle' => 'croffle-matcha.jpg',
    // Trà sữa & thức uống
    'trà sữa trân châu đường đen' => 'tra-sua-duong-den.jpg',
    'trà sữa oolong' => 'tra-sua-oolong.jpg',
    'trà sữa matcha' => 'tra-sua-matcha.jpg',
    'trà sữa thái' => 'tra-sua-thai-do.jpg',
    'trà sữa earl grey' => 'tra-sua-earl-grey.jpg',
    'trà sữa hokkaido' => 'tra-sua-hokkaido.jpg',
    'trà sữa trân châu sợi dừa' => 'tra-sua-dua.jpg',
    'trà sữa khoai môn' => 'taro-milk-tea.jpg',
    'trà sữa' => 'brown-sugar-boba.jpg',
    'trà đen' => 'brown-sugar-boba.jpg',
    'trà oolong' => 'tra-buoi-do.jpg',
    'trà ô long' => 'tra-buoi-do.jpg',
    'trà xanh đào' => 'tra-dao-dau-tay.jpg',
    'trà xoài' => 'mango-fruit-tea.jpg',
    'trà vải' => 'tra-vai-lai.jpg',
    'taro milk' => 'taro-milk-tea.jpg',
    'trà đào' => 'peach-iced-tea.jpg',
    'trà chanh dây' => 'tra-chanh-day.jpg',
    'trà chanh' => 'iced-lemon-tea.jpg',
    'trà hoa cúc' => 'tra-hoa-cuc.jpg',
    'trà hoa nhài' => 'tra-hoa-nhai.jpg',
    'trà bá tước' => 'tra-earl-grey.jpg',
    'earl grey' => 'tra-earl-grey.jpg',
    'trà gừng' => 'tra-gung-mat-ong.jpg',
    'trà sâm' => 'tra-sam-dua.jpg',
    'trà tắc' => 'iced-lemon-tea.jpg',
    'trà táo' => 'tra-tao-que.jpg',
    'trà xanh gạo lứt' => 'tra-sua-matcha.jpg',
    'trà' => 'peach-iced-tea.jpg',
    'cà phê muối' => 'ca-phe-muoi.jpg',
    'cà phê cốt dừa' => 'ca-phe-cot-dua.jpg',
    'americano' => 'americano-cam.jpg',
    'latte' => 'ca-phe-latte.jpg',
    'cà phê phin' => 'ca-phe-sua-da.jpg',
    'cà phê' => 'ca-phe-sua-da.jpg',
    'sữa tươi trân châu' => 'brown-sugar-boba.jpg',
    'sữa chua lắc' => 'sua-chua-lac.jpg',
    'sữa chua' => 'yogurt-granola.jpg',
    'sinh tố bơ' => 'avocado-smoothie.jpg',
    'sinh tố' => 'avocado-smoothie.jpg',
    'nước mía' => 'nuoc-mia.jpg',
    'nước cam' => 'orange-juice.jpg',
    'nước ép cần tây' => 'nuoc-ep-can-tay.jpg',
    'nước ép củ dền' => 'beetroot-juice.jpg',
    'nước ép' => 'orange-juice.jpg',
    'nước khoáng' => 'nuoc-khoang-chanh.jpg',
    'nước ngọt' => 'cola-pepsi.jpg',
    'coca-cola' => 'cola-pepsi.jpg',
    'pepsi' => 'cola-pepsi.jpg',
    'sữa đậu nành' => 'soy-milk.jpg',
    'sữa bắp' => 'sua-bap.jpg',
    'sữa hạt sen' => 'sua-hat-sen.jpg',
    // Snack
    'khoai tây múi cau' => 'khoai-tay-mui-cau.jpg',
    'khoai tây nghiền đút lò' => 'khoai-tay-nghien-phomai.jpg',
    'khoai tây nghiền' => 'mashed-potatoes.jpg',
    'khoai tây chiên lắc phô mai' => 'khoai-tay-pho-mai.jpg',
    'khoai tây' => 'khoai-tay-pho-mai.jpg',
    'khoai lang kén' => 'khoai-lang-ken.jpg',
    'khoai lang' => 'khoai-lang-chien.jpg',
    'khoai môn' => 'khoai-mon-le-pho.jpg',
    'phô mai que' => 'cheese-balls.jpg',
    'phô mai viên' => 'cheese-balls.jpg',
    'onion ring' => 'onion-rings.jpg',
    'hành tây chiên' => 'onion-rings.jpg',
    // Salad
    'salad trộn dầu giấm bò' => 'salad-bo-nuong.jpg',
    'salad caesar' => 'salad-caesar.jpg',
    'salad rong biển' => 'salad-rong-bien.jpg',
    'salad ức gà' => 'salad-uc-ga.jpg',
    'salad cá hồi' => 'salad-ca-hoi.jpg',
    'salad tôm' => 'salad-tom.jpg',
    'salad' => 'coleslaw-salad.jpg',
    'coleslaw' => 'coleslaw-salad.jpg',
    'poke bowl cá hồi' => 'poke-ca-hoi.jpg',
    'poke bowl' => 'healthy-chicken-bowl.jpg',
    // Kem
    'kem tươi' => 'ice-cream-cone.jpg',
    'kem trà xanh' => 'matcha-ice-cream.jpg',
    'kem' => 'ice-cream-cone.jpg',
    // Wrap
    'wrap bò' => 'beef-wrap.jpg',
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
    // Bánh gà phô mai
    'bánh gà phô mai' => 'banh-ga.jpg',
];

// Lấy tất cả products
$products = $db->query("SELECT id, name FROM products ORDER BY id")->fetchAll();
$updated = 0;
$stmt = $db->prepare("UPDATE products SET image_url = ? WHERE id = ?");
$checkPi = $db->prepare("SELECT id FROM product_images WHERE product_id = ? AND is_primary = 1 LIMIT 1");
$updPi = $db->prepare("UPDATE product_images SET image_url = ? WHERE id = ?");
$insPi = $db->prepare("INSERT INTO product_images (product_id, image_url, is_primary, display_order) VALUES (?, ?, 1, 1)");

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
    $checkPi->execute([$p['id']]);
    $piId = $checkPi->fetchColumn();
    if ($piId) {
        $updPi->execute([$imageFile, $piId]);
    } else {
        $insPi->execute([$p['id'], $imageFile]);
    }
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
