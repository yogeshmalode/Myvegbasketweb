<?php
if (!isset($pdo) || !$pdo instanceof PDO) {
    require_once __DIR__ . '/../config.php';
}

$mandiLanguage = ($_SESSION['farmer_language'] ?? 'mr') === 'en' ? 'en' : 'mr';
$mandiRates = [];
$mandiRatesError = false;
try {
    $mandiRates = $pdo->query(
        'SELECT market_name, crop_name, min_price, max_price, modal_price, unit, rate_date
         FROM mandi_rates
         ORDER BY rate_date DESC, market_name, crop_name
         LIMIT 100'
    )->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $exception) {
    error_log('Home mandi rates widget could not load rates: ' . $exception->getMessage());
    $mandiRatesError = true;
}
?>
<style>
.home-mandi{display:grid;gap:14px;margin:0 0 16px}
.home-mandi-card{overflow:hidden;border:1px solid #e1e9e3;border-radius:14px;background:#fff;box-shadow:0 3px 12px rgba(28,60,39,.05)}
.home-mandi-head{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;padding:15px 16px 10px}
.home-mandi-head h2{margin:0;color:#173c2c;font-size:1.04rem}
.home-mandi-head p{margin:4px 0 0;color:#68776e;font-size:.81rem}
.home-mandi-quicklinks{display:flex;flex-wrap:wrap;gap:7px;padding:0 16px 12px}
.home-mandi-link{display:inline-flex;min-height:34px;align-items:center;gap:5px;padding:6px 10px;border:1px solid #dcebe0;border-radius:999px;background:#f0f7f2;color:#17653f;font-size:.79rem;font-weight:750;text-decoration:none}
.home-mandi-frame{display:block;width:100%;height:390px;border:0;border-top:1px solid #edf1ed;background:#f7f9f7}
.home-mandi-fallback{margin:0;padding:8px 16px 12px;color:#69766e;font-size:.78rem}
.home-mandi-search{box-sizing:border-box;width:min(100%,360px);min-height:38px;padding:8px 11px;border:1px solid #dbe5dd;border-radius:9px;font:inherit;font-size:.88rem}
.home-mandi-table-wrap{overflow-x:auto;padding:0 12px 12px}
.home-mandi-table{width:100%;border-collapse:collapse;font-size:.86rem}
.home-mandi-table th,.home-mandi-table td{padding:10px 9px;border-bottom:1px solid #e9efea;text-align:left;white-space:nowrap}
.home-mandi-table th{background:#f1f7f2;color:#28583a;font-size:.77rem}
.home-mandi-table tbody tr:hover{background:#f7faf7}
.home-mandi-empty{padding:16px;color:#68776e;font-size:.88rem}
.home-mandi-rate{color:#17653f;font-weight:800}
@media(max-width:600px){.home-mandi-head{padding:13px 12px 9px}.home-mandi-quicklinks{padding:0 12px 10px}.home-mandi-frame{height:320px}.home-mandi-table-wrap{padding:0 8px 9px}.home-mandi-table th,.home-mandi-table td{padding:8px 7px;font-size:.78rem}}
</style>

<section class="home-mandi" aria-label="APMC mandi rates">
    <article class="home-mandi-card">
        <header class="home-mandi-head">
            <div>
                <h2><?= $mandiLanguage === 'mr' ? '🏛️ महाराष्ट्र APMC बाजारभाव' : '🏛️ Maharashtra APMC mandi rates' ?></h2>
                <p><?= $mandiLanguage === 'mr' ? 'MSAMB कडून उपलब्ध अधिकृत घाऊक दर' : 'Official wholesale rates available from MSAMB' ?></p>
            </div>
        </header>
        <div class="home-mandi-quicklinks">
            <a class="home-mandi-link" href="https://msamb.com/ApmcDetail/APMCPriceInformation" target="_blank" rel="noopener noreferrer">↗ <?= $mandiLanguage === 'mr' ? 'MSAMB सर्व बाजार' : 'MSAMB all markets' ?></a>
            <a class="home-mandi-link" href="https://apmcpune.com/tarkari" target="_blank" rel="noopener noreferrer">↗ <?= $mandiLanguage === 'mr' ? 'पुणे APMC भाजीपाला' : 'Pune APMC vegetables' ?></a>
        </div>
        <iframe
            class="home-mandi-frame"
            src="https://msamb.com/ApmcDetail/APMCPriceInformation"
            title="<?= $mandiLanguage === 'mr' ? 'महाराष्ट्र राज्य कृषि पणन मंडळ बाजारभाव' : 'Maharashtra State Agricultural Marketing Board rates' ?>"
            loading="lazy"
            referrerpolicy="strict-origin-when-cross-origin"></iframe>
        <p class="home-mandi-fallback"><?= $mandiLanguage === 'mr' ? 'Iframe उघडत नसेल तर वरील बटणातून अधिकृत बाजारभाव नवीन tab मध्ये उघडा.' : 'If the embedded page is blocked, open the official rates using the links above.' ?></p>
    </article>

    <article class="home-mandi-card">
        <header class="home-mandi-head">
            <div>
                <h2><?= $mandiLanguage === 'mr' ? '📊 स्थानिक बाजारभाव' : '📊 Local mandi rates' ?></h2>
                <p><?= $mandiLanguage === 'mr' ? 'Admin ने जोडलेले दर · मराठी किंवा English मध्ये शोधा' : 'Rates added by Admin · Search in Marathi or English' ?></p>
            </div>
            <input class="home-mandi-search" type="search" data-mandi-search
                   placeholder="<?= $mandiLanguage === 'mr' ? 'पीक / बाजार शोधा…' : 'Search crop / market…' ?>"
                   aria-label="<?= $mandiLanguage === 'mr' ? 'पीक किंवा बाजार शोधा' : 'Search crop or market' ?>">
        </header>
        <?php if ($mandiRatesError): ?>
            <p class="home-mandi-empty" role="status"><?= $mandiLanguage === 'mr' ? 'स्थानिक दर सध्या उपलब्ध नाहीत. Admin ने migration तपासावी.' : 'Local rates are unavailable. Ask Admin to check the database migration.' ?></p>
        <?php elseif (!$mandiRates): ?>
            <p class="home-mandi-empty"><?= $mandiLanguage === 'mr' ? 'अजून स्थानिक दर नोंदवलेले नाहीत.' : 'No local rates have been added yet.' ?></p>
        <?php else: ?>
            <div class="home-mandi-table-wrap">
                <table class="home-mandi-table">
                    <thead><tr>
                        <th><?= $mandiLanguage === 'mr' ? 'तारीख' : 'Date' ?></th>
                        <th><?= $mandiLanguage === 'mr' ? 'बाजार' : 'Market' ?></th>
                        <th><?= $mandiLanguage === 'mr' ? 'पीक' : 'Crop' ?></th>
                        <th><?= $mandiLanguage === 'mr' ? 'किमान ₹' : 'Min ₹' ?></th>
                        <th><?= $mandiLanguage === 'mr' ? 'कमाल ₹' : 'Max ₹' ?></th>
                        <th><?= $mandiLanguage === 'mr' ? 'सर्वसाधारण ₹' : 'Modal ₹' ?></th>
                        <th><?= $mandiLanguage === 'mr' ? 'एकक' : 'Unit' ?></th>
                    </tr></thead>
                    <tbody data-mandi-rows>
                    <?php foreach ($mandiRates as $rate): ?>
                        <tr data-mandi-row data-search="<?= h(strtolower($rate['market_name'] . ' ' . $rate['crop_name'] . ' ' . $rate['unit'])) ?>">
                            <td><?= h(date('d M Y', strtotime($rate['rate_date']))) ?></td>
                            <td><?= h($rate['market_name']) ?></td>
                            <td><?= h($rate['crop_name']) ?></td>
                            <td><?= h(number_format((float) $rate['min_price'], 2)) ?></td>
                            <td><?= h(number_format((float) $rate['max_price'], 2)) ?></td>
                            <td class="home-mandi-rate"><?= h(number_format((float) $rate['modal_price'], 2)) ?></td>
                            <td><?= h($rate['unit']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <tr data-mandi-no-results hidden><td colspan="7"><?= $mandiLanguage === 'mr' ? 'जुळणारे दर सापडले नाहीत.' : 'No matching rates found.' ?></td></tr>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </article>
</section>
<script>
(function () {
    const search = document.querySelector('[data-mandi-search]');
    const rows = document.querySelectorAll('[data-mandi-row]');
    const empty = document.querySelector('[data-mandi-no-results]');
    if (!search || !rows.length) return;
    search.addEventListener('input', function () {
        const query = search.value.trim().toLocaleLowerCase();
        let visibleCount = 0;
        rows.forEach(function (row) {
            const matches = row.dataset.search.toLocaleLowerCase().includes(query);
            row.hidden = !matches;
            if (matches) visibleCount++;
        });
        if (empty) empty.hidden = visibleCount > 0;
    });
})();
</script>
