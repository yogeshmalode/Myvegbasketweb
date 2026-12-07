<?php
function farmer_page_start(string $title): void
{
    $language = $_SESSION['farmer_language'] ?? 'mr';
    ?>
    <!doctype html>
    <html lang="<?= h($language === 'mr' ? 'mr-IN' : 'en') ?>">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="theme-color" content="#166534">
        <title><?= h($title) ?> | MyVegBasket Farmer Portal</title>
        <link rel="stylesheet" href="<?= h(BASE_URL) ?>/assets/css/style.css">
        <link rel="manifest" href="<?= h(farmer_url('manifest.webmanifest')) ?>">
        <style>
            .farmer-app{max-width:980px;margin:26px auto 60px;padding:0 16px;font-size:1.05rem}
            .farmer-bar{background:#166534;color:#fff;padding:14px 18px;display:flex;align-items:center;justify-content:space-between;gap:12px}
            .farmer-bar a{color:inherit;text-decoration:none}
            .farmer-brand{font-size:1.05rem;font-weight:800}
            .farmer-nav{display:flex;gap:14px;align-items:center;flex-wrap:wrap}
            .farmer-panel,.farmer-card{background:#fff;border:1px solid #dfe8df;border-radius:14px;padding:18px;margin:14px 0}
            .farmer-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:14px}
            .farmer-card h2{margin:0 0 8px}
            .farmer-actions{display:flex;gap:9px;flex-wrap:wrap;margin-top:12px}
            .farmer-actions form{display:flex;gap:8px;align-items:center;flex-wrap:wrap}
            .farmer-card input,.farmer-card select,.farmer-panel input,.farmer-panel select{min-height:44px;padding:8px 10px}
            .farmer-status{font-weight:700;color:#166534}
            .farmer-notice{padding:12px 14px;border-radius:9px;margin:12px 0;background:#eef7eb}
            .farmer-error{background:#fff0ed;color:#8f2f25}
            .farmer-form{display:grid;gap:12px}
            .farmer-form label{display:grid;gap:5px;font-weight:600}
            .farmer-app button,.farmer-app .btn{min-height:48px;font-size:1rem}
            .farmer-countdown{color:#785200;font-weight:700}
            @media(max-width:560px){.farmer-bar{align-items:flex-start;flex-direction:column}.farmer-nav{gap:10px}.farmer-actions form{width:100%}.farmer-actions button{flex:1}}
        </style>
    </head>
    <body>
    <header class="farmer-bar">
        <a class="farmer-brand" href="<?= h(farmer_url('dashboard.php')) ?>">🌱 MyVegBasket Farmer Portal</a>
        <nav class="farmer-nav" aria-label="Farmer portal">
            <?php if (!empty($_SESSION['farmer_id'])): ?>
                <a href="<?= h(farmer_url('dashboard.php')) ?>"><?= $language === 'mr' ? 'उद्याची मागणी' : 'Requests' ?></a>
                <a href="<?= h(farmer_url('history.php')) ?>"><?= $language === 'mr' ? 'इतिहास' : 'History' ?></a>
                <a href="<?= h(farmer_url('profile.php')) ?>"><?= $language === 'mr' ? 'माझी माहिती' : 'Profile' ?></a>
                <a href="<?= h(farmer_url('logout.php')) ?>"><?= $language === 'mr' ? 'बाहेर पडा' : 'Sign out' ?></a>
            <?php endif; ?>
            <a href="?lang=mr">मराठी</a>
            <a href="?lang=en">English</a>
        </nav>
    </header>
    <main class="farmer-app">
        <h1><?= h($title) ?></h1>
    <?php
}

function farmer_page_end(): void
{
    ?>
    </main>
    <script>
    if ('serviceWorker' in navigator && location.protocol === 'https:') {
        navigator.serviceWorker.register('<?= h(farmer_url('sw.js')) ?>').catch(function (error) {
            console.error('Farmer portal offline support failed.', error);
        });
    }
    </script>
    </body>
    </html>
    <?php
}
