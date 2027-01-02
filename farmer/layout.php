<?php
function farmer_page_start(string $title): void
{
    $language = $_SESSION['farmer_language'] ?? 'mr';
    $currentPage = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    $pageSlug = preg_replace('/[^a-z0-9_-]/i', '', pathinfo($currentPage, PATHINFO_FILENAME));
    $hasFarmerSession = !empty($_SESSION['farmer_id'])
        && (int) ($_SESSION['farmer_auth_expires'] ?? 0) > time();
    $farmerNavItems = [
        ['page' => 'index.php', 'url' => 'index.php', 'icon' => '⌂', 'mr' => 'होम', 'en' => 'Home'],
        ['page' => 'farm_management.php', 'url' => 'farm_management.php', 'icon' => '🌱', 'mr' => 'शेती हिशोब', 'en' => 'Farm Khata'],
        ['page' => 'marketplace.php', 'url' => 'marketplace.php', 'icon' => '🧺', 'mr' => 'बाजार व सेवा', 'en' => 'Marketplace'],
        ['page' => 'feed.php', 'url' => 'feed.php', 'icon' => '◉', 'mr' => 'शेतकरी फीड', 'en' => 'Farmer feed'],
        ['page' => 'chat.php', 'url' => 'chat.php', 'icon' => '💬', 'mr' => 'चॅट', 'en' => 'Messages'],
        ['page' => 'requirements.php', 'url' => 'requirements.php', 'icon' => '📦', 'mr' => 'उद्याची गरज', 'en' => 'Requirements'],
        ['page' => 'dashboard.php', 'url' => 'dashboard.php', 'icon' => '✓', 'mr' => 'मंजूर ऑर्डर', 'en' => 'My orders'],
        ['page' => 'history.php', 'url' => 'history.php', 'icon' => '◷', 'mr' => 'इतिहास', 'en' => 'History'],
        ['page' => 'profile.php', 'url' => 'profile.php', 'icon' => '♙', 'mr' => 'माझी माहिती', 'en' => 'Profile'],
    ];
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
    <body class="farmer-body farmer-page-<?= h($pageSlug) ?><?= $hasFarmerSession ? ' has-farmer-sidebar' : '' ?>">
    <header class="farmer-bar">
        <?php if ($hasFarmerSession): ?>
            <button class="farmer-sidebar-toggle" id="farmerSidebarToggle" type="button" aria-controls="farmerSidebar" aria-expanded="true" aria-label="<?= $language === 'mr' ? 'मेनू दाखवा किंवा लपवा' : 'Show or hide menu' ?>">
                <span aria-hidden="true">☰</span>
            </button>
        <?php endif; ?>
        <a class="farmer-brand" href="<?= h(farmer_url($hasFarmerSession ? 'index.php' : 'login.php')) ?>">
            <span class="farmer-brand-mark" aria-hidden="true"><img src="<?= h(BASE_URL) ?>/assets/images/logo-icon.png" alt="" width="34" height="34"></span>
            <span><strong>MyVegBasket</strong><small>FARMER PORTAL</small></span>
        </a>
        <div class="farmer-header-actions">
            <span class="farmer-language-switch" aria-label="<?= $language === 'mr' ? 'भाषा निवडा' : 'Choose language' ?>">
                <a href="?lang=mr"<?= $language === 'mr' ? ' aria-current="true"' : '' ?>>मराठी</a>
                <a href="?lang=en"<?= $language === 'en' ? ' aria-current="true"' : '' ?>>EN</a>
            </span>
            <button class="farmer-install-button" type="button" data-farmer-install hidden><?= $language === 'mr' ? '📲 App Install करा' : '📲 Install app' ?></button>
        </div>
    </header>
    <?php if ($hasFarmerSession): ?>
        <aside class="farmer-sidebar" id="farmerSidebar" aria-label="<?= $language === 'mr' ? 'शेतकरी मेनू' : 'Farmer menu' ?>">
            <p class="farmer-sidebar-heading"><?= $language === 'mr' ? 'तुमचे खाते' : 'YOUR SPACE' ?></p>
            <nav class="farmer-sidebar-nav" aria-label="<?= $language === 'mr' ? 'मुख्य नेव्हिगेशन' : 'Main navigation' ?>">
                <?php foreach ($farmerNavItems as $item): $itemLabel = $language === 'mr' ? $item['mr'] : $item['en']; ?>
                    <a class="farmer-sidebar-link<?= $currentPage === $item['page'] ? ' is-active' : '' ?>"
                       href="<?= h(farmer_url($item['url'])) ?>"
                       title="<?= h($itemLabel) ?>"
                       aria-label="<?= h($itemLabel) ?>"
                       <?= $currentPage === $item['page'] ? 'aria-current="page"' : '' ?>>
                        <span class="farmer-sidebar-icon" aria-hidden="true"><?= $item['icon'] ?></span>
                        <span class="farmer-sidebar-label"><?= h($itemLabel) ?></span>
                    </a>
                <?php endforeach; ?>
            </nav>
            <a class="farmer-sidebar-link farmer-sidebar-logout" href="<?= h(farmer_url('logout.php')) ?>" title="<?= $language === 'mr' ? 'बाहेर पडा' : 'Sign out' ?>" aria-label="<?= $language === 'mr' ? 'बाहेर पडा' : 'Sign out' ?>">
                <span class="farmer-sidebar-icon" aria-hidden="true">↪</span>
                <span class="farmer-sidebar-label"><?= $language === 'mr' ? 'बाहेर पडा' : 'Sign out' ?></span>
            </a>
        </aside>
        <button class="farmer-sidebar-overlay" id="farmerSidebarOverlay" type="button" aria-label="<?= $language === 'mr' ? 'मेनू बंद करा' : 'Close menu' ?>" hidden></button>
    <?php endif; ?>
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
        const toggle = document.getElementById('farmerSidebarToggle');
        const sidebar = document.getElementById('farmerSidebar');
        const overlay = document.getElementById('farmerSidebarOverlay');
        if (!toggle || !sidebar || !overlay) return;

        const mobileMenu = window.matchMedia('(max-width: 760px)');
        const collapsedKey = 'myvegbasketFarmerSidebarCollapsed';
        function getCollapsedPreference() {
            try {
                return window.localStorage.getItem(collapsedKey) === '1';
            } catch (error) {
                console.warn('Farmer sidebar preference could not be read.', error);
                return false;
            }
        }
        function setMobileOpen(open) {
            document.body.classList.toggle('farmer-sidebar-open', open);
            overlay.hidden = !open;
            toggle.setAttribute('aria-expanded', String(open));
            sidebar.setAttribute('aria-hidden', String(!open));
            sidebar.inert = !open;
        }
        function syncDesktopState() {
            if (mobileMenu.matches) {
                document.body.classList.remove('farmer-sidebar-collapsed');
                setMobileOpen(false);
                return;
            }
            document.body.classList.remove('farmer-sidebar-open');
            overlay.hidden = true;
            sidebar.setAttribute('aria-hidden', 'false');
            sidebar.inert = false;
            const collapsed = getCollapsedPreference();
            document.body.classList.toggle('farmer-sidebar-collapsed', collapsed);
            toggle.setAttribute('aria-expanded', String(!collapsed));
        }
        toggle.addEventListener('click', function () {
            if (mobileMenu.matches) {
                setMobileOpen(!document.body.classList.contains('farmer-sidebar-open'));
            } else {
                const collapsed = document.body.classList.toggle('farmer-sidebar-collapsed');
                try {
                    window.localStorage.setItem(collapsedKey, collapsed ? '1' : '0');
                } catch (error) {
                    console.warn('Farmer sidebar preference could not be saved.', error);
                }
                toggle.setAttribute('aria-expanded', String(!collapsed));
            }
        });
        overlay.addEventListener('click', function () { setMobileOpen(false); });
        sidebar.querySelectorAll('a').forEach(function (link) {
            link.addEventListener('click', function () {
                if (mobileMenu.matches) setMobileOpen(false);
            });
        });
        window.addEventListener('resize', syncDesktopState, {passive: true});
        window.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && document.body.classList.contains('farmer-sidebar-open')) {
                setMobileOpen(false);
                toggle.focus();
            }
        });
        syncDesktopState();
    })();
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
