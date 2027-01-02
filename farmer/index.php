<?php
require_once __DIR__ . '/bootstrap.php';
farmer_require_login();

$farmerId = (int) $_SESSION['farmer_id'];
$language = $_SESSION['farmer_language'] ?? 'mr';
$stmt = $pdo->prepare('SELECT name FROM farmers WHERE id = ? AND status = \'active\'');
$stmt->execute([$farmerId]);
$farmerName = (string) $stmt->fetchColumn();
$stmt = $pdo->prepare(
    'SELECT
        (SELECT COUNT(*) FROM farmer_app_crop_batches WHERE farmer_id = ?) AS crop_count,
        (SELECT COUNT(*) FROM farmer_app_listings WHERE farmer_id = ? AND status = \'published\') AS listing_count,
        (SELECT COUNT(*) FROM farmer_app_posts WHERE farmer_id = ?) AS post_count,
        (SELECT COUNT(*) FROM farmer_app_conversation_members WHERE farmer_id = ?) AS conversation_count'
);
$stmt->execute([$farmerId, $farmerId, $farmerId, $farmerId]);
$summary = $stmt->fetch();
$cards = [
    [
        'url' => farmer_url('farm_management.php'),
        'icon' => '🌱',
        'mr' => 'शेतीचा हिशोब',
        'en' => 'Farm Khata & crops',
        'detail_mr' => 'पीक नोंद, फवारणी, खर्च, विक्री आणि नफा-तोटा',
        'detail_en' => 'Crops, sprays, expenses, sales and profit/loss',
        'count' => (int) $summary['crop_count'],
    ],
    [
        'url' => farmer_url('marketplace.php'),
        'icon' => '🧺',
        'mr' => 'बाजार व सेवा',
        'en' => 'Marketplace & services',
        'detail_mr' => 'माल विक्री, मागणी, मजूर आणि यंत्र भाडे',
        'detail_en' => 'Produce, buyer needs, labor and machinery',
        'count' => (int) $summary['listing_count'],
    ],
    [
        'url' => farmer_url('feed.php'),
        'icon' => '📰',
        'mr' => 'शेतकरी फीड',
        'en' => 'Farmer feed',
        'detail_mr' => 'अनुभव, बाजारभाव आणि पिकांच्या समस्या शेअर करा',
        'detail_en' => 'Share crop questions, market updates and experience',
        'count' => (int) $summary['post_count'],
    ],
    [
        'url' => farmer_url('chat.php'),
        'icon' => '💬',
        'mr' => 'मेसेज आणि चॅट',
        'en' => 'Messages & chat',
        'detail_mr' => 'माल किंवा सेवेबद्दल थेट चर्चा करा',
        'detail_en' => 'Talk directly about a listing or service',
        'count' => (int) $summary['conversation_count'],
    ],
];

require_once __DIR__ . '/layout.php';
farmer_page_start($language === 'mr' ? 'शेतकरी होम' : 'Farmer home');
?>
<section class="farmer-hero">
    <div class="farmer-hero-copy">
        <p class="farmer-eyebrow"><?= $language === 'mr' ? 'तुमचे शेती साथी' : 'YOUR FARM COMPANION' ?></p>
        <h2><?= $language === 'mr' ? 'नमस्कार, ' . h($farmerName) . '!' : 'Welcome, ' . h($farmerName) . '!' ?></h2>
        <p><?= $language === 'mr' ? 'तुमच्या शेतीची माहिती, व्यवहार आणि चर्चा एका ठिकाणी.' : 'Your farm records, marketplace and farmer conversations in one place.' ?></p>
    </div>
    <div class="farmer-hero-art" aria-hidden="true"><span class="farmer-hero-symbol">🌾</span></div>
</section>
<?php include __DIR__ . '/home_rates_widget.php'; ?>
<div class="farmer-grid farmer-app-module-grid">
    <?php foreach ($cards as $card): ?>
        <a class="farmer-card farmer-app-module-card" href="<?= h($card['url']) ?>">
            <span class="farmer-app-module-icon" aria-hidden="true"><?= $card['icon'] ?></span>
            <h2><?= h($language === 'mr' ? $card['mr'] : $card['en']) ?></h2>
            <p><?= h($language === 'mr' ? $card['detail_mr'] : $card['detail_en']) ?></p>
            <span class="farmer-app-module-count"><?= $card['count'] ?> · <?= $language === 'mr' ? 'नोंदी' : 'records' ?></span>
            <span class="farmer-app-module-open"><?= $language === 'mr' ? 'उघडा →' : 'Open →' ?></span>
        </a>
    <?php endforeach; ?>
</div>
<section class="farmer-panel">
    <h2><?= $language === 'mr' ? 'खरेदी आणि ऑर्डर' : 'Procurement orders' ?></h2>
    <p><?= $language === 'mr' ? 'MyVegBasket कडून आलेल्या मालाच्या गरजा, तुमच्या ऑफर्स आणि मंजूर ऑर्डर इथे पाहा.' : 'View MyVegBasket requirements, your offers and approved orders.' ?></p>
    <div class="farmer-actions">
        <a class="btn btn-primary" href="<?= h(farmer_url('requirements.php')) ?>"><?= $language === 'mr' ? 'उद्याची गरज' : 'Tomorrow’s requirements' ?></a>
        <a class="btn btn-secondary" href="<?= h(farmer_url('dashboard.php')) ?>"><?= $language === 'mr' ? 'मंजूर ऑर्डर' : 'Approved orders' ?></a>
        <a class="btn btn-secondary" href="<?= h(farmer_url('history.php')) ?>"><?= $language === 'mr' ? 'जुना इतिहास' : 'Order history' ?></a>
    </div>
</section>
<?php farmer_page_end(); ?>
