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
        <a class="farmer-brand" href="<?= h(farmer_url(!empty($_SESSION['farmer_id']) ? 'index.php' : 'login.php')) ?>">
            <span class="farmer-brand-mark" aria-hidden="true"><img src="<?= h(BASE_URL) ?>/assets/images/logo-icon.png" alt="" width="34" height="34"></span>
            <span><strong>MyVegBasket</strong><small>FARMER PORTAL</small></span>
        </a>
        <nav class="farmer-nav" aria-label="Farmer portal">
            <?php if (!empty($_SESSION['farmer_id'])): ?>
                <a class="farmer-nav-link<?= $currentPage === 'index.php' ? ' is-active' : '' ?>" href="<?= h(farmer_url('index.php')) ?>"<?= $currentPage === 'index.php' ? ' aria-current="page"' : '' ?>><?= $language === 'mr' ? 'होम' : 'Home' ?></a>
                <a class="farmer-nav-link<?= $currentPage === 'farm_management.php' ? ' is-active' : '' ?>" href="<?= h(farmer_url('farm_management.php')) ?>"><?= $language === 'mr' ? 'शेती हिशोब' : 'Farm Khata' ?></a>
                <a class="farmer-nav-link<?= $currentPage === 'marketplace.php' ? ' is-active' : '' ?>" href="<?= h(farmer_url('marketplace.php')) ?>"><?= $language === 'mr' ? 'बाजार' : 'Market' ?></a>
                <a class="farmer-nav-link<?= $currentPage === 'feed.php' ? ' is-active' : '' ?>" href="<?= h(farmer_url('feed.php')) ?>"><?= $language === 'mr' ? 'फीड' : 'Feed' ?></a>
                <a class="farmer-nav-link<?= $currentPage === 'chat.php' ? ' is-active' : '' ?>" href="<?= h(farmer_url('chat.php')) ?>"><?= $language === 'mr' ? 'चॅट' : 'Chat' ?></a>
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
            <button class="farmer-install-button" type="button" data-farmer-install hidden><?= $language === 'mr' ? '📲 App Install करा' : '📲 Install app' ?></button>
        </nav>
    </header>
    <main class="farmer-app">
        <h1><?= h($title) ?></h1>
    <?php
}

function farmer_page_end(): void
{
    $language = $_SESSION['farmer_language'] ?? 'mr';
    ?>
    </main>
    <dialog class="farmer-install-dialog" id="farmerInstallDialog" aria-labelledby="farmerInstallTitle">
        <div class="farmer-install-dialog-content">
            <button class="farmer-install-close" type="button" data-farmer-install-close aria-label="<?= $language === 'mr' ? 'बंद करा' : 'Close' ?>">×</button>
            <p class="farmer-eyebrow"><?= $language === 'mr' ? 'फोनवर स्वतंत्र App म्हणून वापरा' : 'Use as an app on your phone' ?></p>
            <h2 id="farmerInstallTitle"><?= $language === 'mr' ? 'Farmer Portal Install करा' : 'Install Farmer Portal' ?></h2>
            <p><?= $language === 'mr' ? 'Android Chrome: ⋮ मेनू उघडा आणि “Install app” किंवा “Add to Home screen” निवडा. iPhone Safari: Share बटण दाबा आणि “Add to Home Screen” निवडा.' : 'Android Chrome: open the ⋮ menu and choose “Install app” or “Add to Home screen”. iPhone Safari: tap Share, then choose “Add to Home Screen”.' ?></p>
            <p><?= $language === 'mr' ? 'Install पर्याय दिसत नसेल तर वेबसाइट HTTPS वर उघडा आणि browser चे menu तपासा.' : 'If installation is unavailable, open the website over HTTPS and check your browser menu.' ?></p>
        </div>
    </dialog>
    <script>
    if ('serviceWorker' in navigator && location.protocol === 'https:') {
        navigator.serviceWorker.register('<?= h(farmer_url('sw.js')) ?>').catch(function (error) {
            console.error('Farmer portal offline support failed.', error);
        });
    }
    (function () {
        const installButtons = document.querySelectorAll('[data-farmer-install]');
        const installDialog = document.getElementById('farmerInstallDialog');
        const closeButton = document.querySelector('[data-farmer-install-close]');
        const isStandalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
        if (isStandalone) return;
        installButtons.forEach(function (button) { button.hidden = false; });

        let installPrompt = null;
        window.addEventListener('beforeinstallprompt', function (event) {
            event.preventDefault();
            installPrompt = event;
        });
        window.addEventListener('appinstalled', function () {
            installButtons.forEach(function (button) { button.hidden = true; });
            installPrompt = null;
        });
        installButtons.forEach(function (button) {
            button.addEventListener('click', async function () {
                if (!installPrompt) {
                    if (installDialog && typeof installDialog.showModal === 'function') {
                        installDialog.showModal();
                    } else if (installDialog) {
                        installDialog.hidden = false;
                    }
                    return;
                }
                try {
                    installPrompt.prompt();
                    const choice = await installPrompt.userChoice;
                    installPrompt = null;
                    if (choice && choice.outcome === 'accepted') {
                        installButtons.forEach(function (installButton) { installButton.hidden = true; });
                    }
                } catch (error) {
                    console.error('Farmer portal installation prompt failed.', error);
                    if (installDialog && typeof installDialog.showModal === 'function') installDialog.showModal();
                }
            });
        });
        if (closeButton && installDialog) {
            closeButton.addEventListener('click', function () {
                if (typeof installDialog.close === 'function') installDialog.close();
                else installDialog.hidden = true;
            });
        }
    })();
    </script>
    </body>
    </html>
    <?php
}
