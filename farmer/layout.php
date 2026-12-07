<?php
function farmer_page_start(string $title): void
{
    $language = $_SESSION['farmer_language'] ?? 'mr';
    $currentPage = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    ?>
    <!doctype html>
    <html lang="<?= h($language === 'mr' ? 'mr-IN' : 'en') ?>">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="theme-color" content="#155d3b">
        <title><?= h($title) ?> | MyVegBasket Farmer Portal</title>
        <link rel="stylesheet" href="<?= h(BASE_URL) ?>/assets/css/style.css">
        <link rel="stylesheet" href="<?= h(BASE_URL) ?>/assets/css/farmer-portal.css?v=<?= h((string) filemtime(__DIR__ . '/../assets/css/farmer-portal.css')) ?>">
        <link rel="manifest" href="<?= h(farmer_url('manifest.webmanifest')) ?>">
    </head>
    <body class="farmer-body">
    <header class="farmer-bar">
        <a class="farmer-brand" href="<?= h(farmer_url('requirements.php')) ?>">
            <span class="farmer-brand-mark" aria-hidden="true"><img src="<?= h(BASE_URL) ?>/assets/images/logo-icon.png" alt="" width="34" height="34"></span>
            <span><strong>MyVegBasket</strong><small>FARMER PORTAL</small></span>
        </a>
        <nav class="farmer-nav" aria-label="Farmer portal">
            <?php if (!empty($_SESSION['farmer_id'])): ?>
                <a class="farmer-nav-link<?= $currentPage === 'requirements.php' ? ' is-active' : '' ?>" href="<?= h(farmer_url('requirements.php')) ?>"<?= $currentPage === 'requirements.php' ? ' aria-current="page"' : '' ?>><?= $language === 'mr' ? 'उद्याची गरज' : 'Offers' ?></a>
                <a class="farmer-nav-link<?= $currentPage === 'dashboard.php' ? ' is-active' : '' ?>" href="<?= h(farmer_url('dashboard.php')) ?>"<?= $currentPage === 'dashboard.php' ? ' aria-current="page"' : '' ?>><?= $language === 'mr' ? 'मंजूर ऑर्डर' : 'My orders' ?></a>
                <a class="farmer-nav-link<?= $currentPage === 'history.php' ? ' is-active' : '' ?>" href="<?= h(farmer_url('history.php')) ?>"<?= $currentPage === 'history.php' ? ' aria-current="page"' : '' ?>><?= $language === 'mr' ? 'इतिहास' : 'History' ?></a>
                <a class="farmer-nav-link<?= $currentPage === 'profile.php' ? ' is-active' : '' ?>" href="<?= h(farmer_url('profile.php')) ?>"<?= $currentPage === 'profile.php' ? ' aria-current="page"' : '' ?>><?= $language === 'mr' ? 'माझी माहिती' : 'Profile' ?></a>
                <a class="farmer-nav-link farmer-signout-link" href="<?= h(farmer_url('logout.php')) ?>"><?= $language === 'mr' ? 'बाहेर पडा' : 'Sign out' ?></a>
            <?php endif; ?>
            <span class="farmer-language-switch" aria-label="<?= $language === 'mr' ? 'भाषा निवडा' : 'Choose language' ?>">
                <a href="?lang=mr"<?= $language === 'mr' ? ' aria-current="true"' : '' ?>>मराठी</a>
                <a href="?lang=en"<?= $language === 'en' ? ' aria-current="true"' : '' ?>>EN</a>
            </span>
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
