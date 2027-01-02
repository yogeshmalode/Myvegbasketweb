<?php
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/includes/media.php';
farmer_require_login();

$farmerId = (int) $_SESSION['farmer_id'];
$language = $_SESSION['farmer_language'] ?? 'mr';
$errors = [];
$pendingMedia = null;
$flash = $_SESSION['farmer_notice'] ?? '';
unset($_SESSION['farmer_notice']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        farmer_post_csrf();
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'create_listing') {
            $type = (string) ($_POST['listing_type'] ?? '');
            $title = trim((string) ($_POST['title'] ?? ''));
            $description = trim((string) ($_POST['description'] ?? ''));
            $village = trim((string) ($_POST['village'] ?? ''));
            $district = trim((string) ($_POST['district'] ?? ''));
            $contactInput = trim((string) ($_POST['contact_mobile'] ?? ''));
            $contactMobile = null;
            if ($contactInput !== '') {
                if (!preg_match('/^\+?[0-9\s().-]+$/', $contactInput)) {
                    throw new InvalidArgumentException('मोबाईल नंबर तपासा. / Check the contact mobile number.');
                }
                $contactDigits = preg_replace('/\D/', '', $contactInput);
                if (strlen($contactDigits) === 11 && $contactDigits[0] === '0') {
                    $contactDigits = substr($contactDigits, 1);
                }
                if (strlen($contactDigits) < 10 || strlen($contactDigits) > 15
                    || (strlen($contactDigits) === 10 && $contactDigits[0] === '0')) {
                    throw new InvalidArgumentException('वैध मोबाईल नंबर टाका. / Enter a valid mobile number.');
                }
                $contactMobile = $contactDigits;
            }
            if (!in_array($type, ['produce', 'labor', 'machinery'], true) || $title === '' || strlen($title) > 180
                || strlen($description) > 3000 || strlen($village) > 120 || strlen($district) > 120) {
                throw new InvalidArgumentException('विक्री / सेवा माहिती तपासा. / Check listing details.');
            }
            $pdo->beginTransaction();
            $pdo->prepare(
                'INSERT INTO farmer_app_listings
                    (farmer_id, listing_type, title, description, village, district, contact_mobile)
                 VALUES (?, ?, ?, NULLIF(?, \'\'), NULLIF(?, \'\'), NULLIF(?, \'\'), ?)'
            )->execute([$farmerId, $type, $title, $description, $village, $district, $contactMobile]);
            $listingId = (int) $pdo->lastInsertId();
            $pendingMedia = farmer_media_store($_FILES['media'] ?? [], 'listing');
            if ($pendingMedia) {
                $pdo->prepare(
                    'INSERT INTO farmer_app_listing_media (listing_id, file_path, mime_type) VALUES (?, ?, ?)'
                )->execute([$listingId, $pendingMedia['path'], $pendingMedia['mime']]);
            }
            if ($type === 'produce') {
                $crop = trim((string) ($_POST['crop_name'] ?? ''));
                $quantity = filter_var($_POST['quantity'] ?? null, FILTER_VALIDATE_FLOAT);
                $unit = trim((string) ($_POST['quantity_unit'] ?? ''));
                $rate = filter_var($_POST['rate'] ?? null, FILTER_VALIDATE_FLOAT);
                $harvest = trim((string) ($_POST['harvest_date'] ?? ''));
                if ($crop === '' || strlen($crop) > 120 || $quantity === false || $quantity <= 0
                    || $unit === '' || strlen($unit) > 30 || $rate === false || $rate < 0
                    || ($harvest !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $harvest))) {
                    throw new InvalidArgumentException('मालाचे पीक, प्रमाण आणि दर तपासा. / Check produce, quantity and rate.');
                }
                $pdo->prepare(
                    "INSERT INTO farmer_app_listing_produce (listing_id, crop_name, quantity, quantity_unit, rate_per_unit, harvest_date)
                     VALUES (?, ?, ?, ?, ?, NULLIF(?, ''))"
                )->execute([$listingId, $crop, $quantity, $unit, $rate, $harvest]);
            } elseif ($type === 'labor') {
                $laborMode = (string) ($_POST['labor_mode'] ?? 'need');
                $workType = trim((string) ($_POST['work_type'] ?? ''));
                $men = filter_var($_POST['men_count'] ?? 0, FILTER_VALIDATE_INT);
                $women = filter_var($_POST['women_count'] ?? 0, FILTER_VALIDATE_INT);
                $wage = filter_var($_POST['wage'] ?? null, FILTER_VALIDATE_FLOAT);
                $workDate = trim((string) ($_POST['work_date'] ?? ''));
                $days = filter_var($_POST['duration_days'] ?? 1, FILTER_VALIDATE_FLOAT);
                if (!in_array($laborMode, ['need', 'available'], true) || $workType === '' || strlen($workType) > 120 || $men === false || $men < 0 || $women === false || $women < 0
                    || $men + $women < 1 || $wage === false || $wage < 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $workDate)
                    || $days === false || $days <= 0) {
                    throw new InvalidArgumentException('मजुरांची गरज तपासा. / Check labor requirement details.');
                }
                $pdo->prepare(
                    'INSERT INTO farmer_app_listing_labor (listing_id, availability_type, work_type, men_count, women_count, wage_per_worker, work_date, duration_days)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
                )->execute([$listingId, $laborMode, $workType, $men, $women, $wage, $workDate, $days]);
            } else {
                $machine = trim((string) ($_POST['machine_type'] ?? ''));
                $rate = filter_var($_POST['machine_rate'] ?? null, FILTER_VALIDATE_FLOAT);
                $rateUnit = (string) ($_POST['rate_unit'] ?? '');
                $availableFrom = trim((string) ($_POST['available_from'] ?? ''));
                if ($machine === '' || strlen($machine) > 120 || $rate === false || $rate <= 0
                    || !in_array($rateUnit, ['hour', 'acre', 'day', 'job'], true)) {
                    throw new InvalidArgumentException('यंत्र आणि भाडे तपासा. / Check machinery and rental rate.');
                }
                $pdo->prepare(
                    "INSERT INTO farmer_app_listing_machinery (listing_id, machine_type, rate, rate_unit, available_from)
                     VALUES (?, ?, ?, ?, NULLIF(?, ''))"
                )->execute([$listingId, $machine, $rate, $rateUnit, $availableFrom]);
            }
            $pdo->commit();
            $_SESSION['farmer_notice'] = 'तुमची जाहिरात प्रकाशित झाली. / Your listing is published.';
        } elseif ($action === 'book_listing') {
            $listingId = filter_var($_POST['listing_id'] ?? null, FILTER_VALIDATE_INT);
            $quantityRaw = trim((string) ($_POST['quantity'] ?? ''));
            $quantity = $quantityRaw === '' ? null : filter_var($quantityRaw, FILTER_VALIDATE_FLOAT);
            $message = trim((string) ($_POST['message'] ?? ''));
            if (!$listingId || ($quantityRaw !== '' && ($quantity === false || $quantity <= 0)) || strlen($message) > 500) {
                throw new InvalidArgumentException('विनंती तपासा. / Check your request.');
            }
            $stmt = $pdo->prepare(
                "SELECT l.id, l.farmer_id, l.listing_type,
                        p.quantity AS listed_quantity, r.required_quantity
                 FROM farmer_app_listings l
                 LEFT JOIN farmer_app_listing_produce p ON p.listing_id = l.id
                 LEFT JOIN farmer_app_listing_requirements r ON r.listing_id = l.id
                 WHERE l.id = ? AND l.status = 'published'
                   AND (l.farmer_id IS NULL OR l.farmer_id <> ?) FOR UPDATE"
            );
            $pdo->beginTransaction();
            $stmt->execute([(int) $listingId, $farmerId]);
            $listing = $stmt->fetch();
            if (!$listing) {
                throw new InvalidArgumentException('ही जाहिरात उपलब्ध नाही. / Listing is no longer available.');
            }
            if (($listing['listing_type'] === 'admin_requirement' || $listing['listing_type'] === 'produce')
                && ($quantity === null || $quantity === false || $quantity <= 0)) {
                throw new InvalidArgumentException('पुरवठ्याचे प्रमाण भरा. / Enter the quantity you can supply.');
            }
            if ($listing['listing_type'] === 'admin_requirement' && $quantity > (float) $listing['required_quantity']) {
                throw new InvalidArgumentException('प्रमाण एकूण मागणीपेक्षा जास्त असू शकत नाही. / Quantity cannot exceed total demand.');
            }
            if ($listing['listing_type'] === 'produce' && $quantity > (float) $listing['listed_quantity']) {
                throw new InvalidArgumentException('प्रमाण उपलब्ध मालापेक्षा जास्त असू शकत नाही. / Quantity cannot exceed the listed amount.');
            }
            if ($listing['listing_type'] === 'produce') {
                $reservedStmt = $pdo->prepare(
                    "SELECT COALESCE(SUM(quantity), 0)
                     FROM farmer_app_listing_bookings
                     WHERE listing_id = ? AND status IN ('pending', 'accepted')"
                );
                $reservedStmt->execute([(int) $listingId]);
                if ((float) $reservedStmt->fetchColumn() + (float) $quantity > (float) $listing['listed_quantity'] + 0.0005) {
                    throw new InvalidArgumentException('इतर विनंत्यांमुळे उरलेले प्रमाण कमी आहे. / Remaining quantity is already requested by other farmers.');
                }
            }
            $pdo->prepare(
                "INSERT INTO farmer_app_listing_bookings (listing_id, farmer_id, quantity, message)
                 VALUES (?, ?, ?, NULLIF(?, ''))"
            )->execute([(int) $listingId, $farmerId, $quantity, $message]);
            $pdo->commit();
            $_SESSION['farmer_notice'] = 'विनंती पाठवली. / Request sent.';
        } elseif ($action === 'import_sale') {
            $listingId = filter_var($_POST['listing_id'] ?? null, FILTER_VALIDATE_INT);
            $cropId = filter_var($_POST['crop_batch_id'] ?? null, FILTER_VALIDATE_INT);
            $soldQty = filter_var($_POST['quantity_sold'] ?? null, FILTER_VALIDATE_FLOAT);
            $saleDate = trim((string) ($_POST['sale_date'] ?? ''));
            $received = filter_var($_POST['amount_received'] ?? null, FILTER_VALIDATE_FLOAT);
            $buyer = trim((string) ($_POST['buyer_name'] ?? ''));
            $market = trim((string) ($_POST['market_name'] ?? ''));
            if (!$listingId || !$cropId || $soldQty === false || $soldQty <= 0
                || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $saleDate) || $received === false || $received < 0
                || strlen($buyer) > 160 || strlen($market) > 160) {
                throw new InvalidArgumentException('विक्रीची माहिती तपासा. / Check sale details.');
            }
            $pdo->beginTransaction();
            $stmt = $pdo->prepare(
                "SELECT l.id, l.status, p.crop_name, p.quantity, p.quantity_unit, p.rate_per_unit
                 FROM farmer_app_listings l
                 JOIN farmer_app_listing_produce p ON p.listing_id = l.id
                 WHERE l.id = ? AND l.farmer_id = ? AND l.listing_type = 'produce'
                 FOR UPDATE"
            );
            $stmt->execute([(int) $listingId, $farmerId]);
            $listing = $stmt->fetch();
            $stmt = $pdo->prepare('SELECT id FROM farmer_app_crop_batches WHERE id = ? AND farmer_id = ?');
            $stmt->execute([(int) $cropId, $farmerId]);
            if (!$listing || $listing['status'] !== 'published' || !$stmt->fetchColumn()
                || $soldQty > (float) $listing['quantity']) {
                throw new InvalidArgumentException('माल किंवा पीक उपलब्ध नाही. / Listing or crop is unavailable.');
            }
            $reservedStmt = $pdo->prepare(
                "SELECT COALESCE(SUM(quantity), 0)
                 FROM farmer_app_listing_bookings
                 WHERE listing_id = ? AND status IN ('pending', 'accepted')"
            );
            $reservedStmt->execute([(int) $listingId]);
            if ($soldQty > (float) $listing['quantity'] - (float) $reservedStmt->fetchColumn() + 0.0005) {
                throw new InvalidArgumentException('काही मालावर इतर शेतकऱ्यांची विनंती आहे. आधी ती सोडवा. / Some produce is reserved by other farmers. Resolve those requests first.');
            }
            $total = round($soldQty * (float) $listing['rate_per_unit'], 2);
            if ($received > $total + 0.01) {
                throw new InvalidArgumentException('मिळालेली रक्कम एकूण विक्रीपेक्षा जास्त आहे. / Received payment exceeds the sale total.');
            }
            $pdo->prepare(
                "INSERT INTO farmer_app_crop_sales
                    (farmer_id, crop_batch_id, harvest_date, quantity_harvested, quantity_sold, quantity_unit,
                     buyer_name, market_name, rate_per_unit, total_amount, amount_received)
                 VALUES (?, ?, ?, ?, ?, ?, NULLIF(?, ''), NULLIF(?, ''), ?, ?, ?)"
            )->execute([
                $farmerId, (int) $cropId, $saleDate, $soldQty, $soldQty, $listing['quantity_unit'],
                $buyer, $market, $listing['rate_per_unit'], $total, $received,
            ]);
            $remaining = max((float) $listing['quantity'] - $soldQty, 0);
            if ($remaining <= 0.0005) {
                $pdo->prepare("UPDATE farmer_app_listings SET status = 'fulfilled' WHERE id = ? AND farmer_id = ?")
                    ->execute([(int) $listingId, $farmerId]);
            } else {
                $pdo->prepare('UPDATE farmer_app_listing_produce SET quantity = ? WHERE listing_id = ?')
                    ->execute([$remaining, (int) $listingId]);
            }
            $pdo->commit();
            $_SESSION['farmer_notice'] = 'विक्री शेतीच्या हिशोबात जोडली. / Sale imported to Farm Khata.';
        } elseif ($action === 'update_booking') {
            $bookingId = filter_var($_POST['booking_id'] ?? null, FILTER_VALIDATE_INT);
            $status = (string) ($_POST['status'] ?? '');
            if (!$bookingId || !in_array($status, ['accepted', 'rejected', 'completed'], true)) {
                throw new InvalidArgumentException('विनंतीची स्थिती निवडा. / Select a valid request status.');
            }
            if ($status === 'completed') {
                $pdo->beginTransaction();
                $stmt = $pdo->prepare(
                    "SELECT b.listing_id, b.quantity, l.listing_type, p.quantity AS available_quantity
                     FROM farmer_app_listing_bookings b
                     JOIN farmer_app_listings l ON l.id = b.listing_id
                     LEFT JOIN farmer_app_listing_produce p ON p.listing_id = l.id
                     WHERE b.id = ? AND l.farmer_id = ? AND l.owner_type = 'farmer'
                       AND b.status = 'accepted'
                     FOR UPDATE"
                );
                $stmt->execute([(int) $bookingId, $farmerId]);
                $booking = $stmt->fetch();
                if (!$booking) {
                    throw new InvalidArgumentException('विनंती आता पूर्ण करता येत नाही. / Booking is no longer accepted.');
                }
                if ($booking['listing_type'] === 'produce') {
                    if ($booking['quantity'] === null
                        || (float) $booking['quantity'] > (float) $booking['available_quantity'] + 0.0005) {
                        throw new InvalidArgumentException('उरलेला माल या विनंतीसाठी पुरेसा नाही. / Not enough listed produce remains for this booking.');
                    }
                    $remaining = max((float) $booking['available_quantity'] - (float) $booking['quantity'], 0);
                    $pdo->prepare('UPDATE farmer_app_listing_produce SET quantity = ? WHERE listing_id = ?')
                        ->execute([$remaining, (int) $booking['listing_id']]);
                    if ($remaining <= 0.0005) {
                        $pdo->prepare("UPDATE farmer_app_listings SET status = 'fulfilled' WHERE id = ? AND farmer_id = ?")
                            ->execute([(int) $booking['listing_id'], $farmerId]);
                    }
                }
                $stmt = $pdo->prepare(
                    "UPDATE farmer_app_listing_bookings SET status = 'completed'
                     WHERE id = ? AND status = 'accepted'"
                );
                $stmt->execute([(int) $bookingId]);
                if ($stmt->rowCount() !== 1) {
                    throw new InvalidArgumentException('विनंती आता पूर्ण करता येत नाही. / Booking is no longer accepted.');
                }
                $pdo->commit();
            } else {
                $stmt = $pdo->prepare(
                    "UPDATE farmer_app_listing_bookings b
                     JOIN farmer_app_listings l ON l.id = b.listing_id
                     SET b.status = ?
                     WHERE b.id = ? AND l.farmer_id = ? AND l.owner_type = 'farmer'
                       AND l.status = 'published' AND b.status = 'pending'"
                );
                $stmt->execute([$status, (int) $bookingId, $farmerId]);
                if ($stmt->rowCount() !== 1) {
                    throw new InvalidArgumentException('विनंती आता बदलता येत नाही. / Booking is no longer pending.');
                }
            }
            $_SESSION['farmer_notice'] = 'विनंतीची स्थिती बदलली. / Booking status updated.';
        } elseif ($action === 'close_listing') {
            $listingId = filter_var($_POST['listing_id'] ?? null, FILTER_VALIDATE_INT);
            if (!$listingId) {
                throw new InvalidArgumentException('Invalid listing.');
            }
            $stmt = $pdo->prepare(
                "UPDATE farmer_app_listings SET status = 'closed'
                 WHERE id = ? AND farmer_id = ? AND status IN ('published','paused')"
            );
            $stmt->execute([(int) $listingId, $farmerId]);
            if ($stmt->rowCount() !== 1) {
                throw new InvalidArgumentException('जाहिरात बंद करता आली नाही. / Could not close listing.');
            }
            $_SESSION['farmer_notice'] = 'जाहिरात बंद झाली. / Listing closed.';
        } else {
            throw new InvalidArgumentException('Invalid action.');
        }
        header('Location: ' . farmer_url('marketplace.php'), true, 303);
        exit;
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($exception instanceof PDOException) {
            error_log('Farmer marketplace action failed: ' . $exception->getMessage());
            $errors[] = 'विनंती जतन झाली नाही. / Could not save your request.';
        } else {
            $errors[] = $exception->getMessage();
        }
        farmer_media_delete($pendingMedia);
        $pendingMedia = null;
    }
}

$stmt = $pdo->prepare(
    "SELECT l.id, l.farmer_id, l.owner_type, l.listing_type, l.title, l.description, l.village, l.district,
            l.contact_mobile, l.created_at,
            f.name AS farmer_name, p.crop_name,
            (p.quantity - COALESCE((SELECT SUM(reserved.quantity)
                FROM farmer_app_listing_bookings reserved
                WHERE reserved.listing_id = l.id AND reserved.status IN ('pending', 'accepted')), 0)) AS quantity,
            p.quantity_unit, p.rate_per_unit, p.harvest_date,
            lb.availability_type, lb.work_type, lb.men_count, lb.women_count, lb.wage_per_worker, lb.work_date,
            m.machine_type, m.rate AS machine_rate, m.rate_unit, lm.id AS media_id, lm.mime_type AS media_mime,
            req.crop_name AS requested_crop, req.required_quantity, req.quantity_unit AS requirement_unit,
            req.offered_rate_per_unit, req.delivery_by
     FROM farmer_app_listings l
     LEFT JOIN farmers f ON f.id = l.farmer_id
     LEFT JOIN farmer_app_listing_produce p ON p.listing_id = l.id
     LEFT JOIN farmer_app_listing_labor lb ON lb.listing_id = l.id
     LEFT JOIN farmer_app_listing_machinery m ON m.listing_id = l.id
     LEFT JOIN farmer_app_listing_media lm ON lm.listing_id = l.id
     LEFT JOIN farmer_app_listing_requirements req ON req.listing_id = l.id
     WHERE l.status = 'published'
     ORDER BY (l.farmer_id = ?) DESC, l.created_at DESC LIMIT 100"
);
$stmt->execute([$farmerId]);
$listings = $stmt->fetchAll();
$requirementsQuery = $pdo->prepare(
    "SELECT r.id, r.required_qty, r.request_date, r.pickup_location, p.name_en, p.name_mr, p.unit
     FROM farmer_portal_requirements r
     JOIN farmer_portal_products p ON p.id = r.product_id
     JOIN farmer_portal_farmer_products fp ON fp.product_id = p.id AND fp.farmer_id = ?
     WHERE r.status = 'open' AND r.request_date >= CURDATE()
     ORDER BY r.request_date, r.id DESC LIMIT 50"
);
$requirementsQuery->execute([$farmerId]);
$requirements = $requirementsQuery->fetchAll();
$cropOptionsStmt = $pdo->prepare(
    "SELECT id, crop_name, plot_name
     FROM farmer_app_crop_batches WHERE farmer_id = ? AND status IN ('planned','active','harvested')
     ORDER BY created_at DESC"
);
$cropOptionsStmt->execute([$farmerId]);
$cropOptions = $cropOptionsStmt->fetchAll();
$bookingStmt = $pdo->prepare(
    'SELECT b.id, b.quantity, b.message, b.status, b.created_at,
            l.title, f.name AS requester_name, f.village
     FROM farmer_app_listing_bookings b
     JOIN farmer_app_listings l ON l.id = b.listing_id AND l.farmer_id = ?
     JOIN farmers f ON f.id = b.farmer_id
     ORDER BY b.created_at DESC LIMIT 100'
);
$bookingStmt->execute([$farmerId]);
$incomingBookings = $bookingStmt->fetchAll();
$token = csrf_token();
require_once __DIR__ . '/layout.php';
farmer_page_start($language === 'mr' ? 'बाजार व सेवा' : 'Marketplace & services');
?>
<?php foreach ($errors as $error): ?><div class="farmer-notice farmer-error" role="alert"><?= h($error) ?></div><?php endforeach; ?>
<?php if ($flash): ?><div class="farmer-notice" role="status"><?= h($flash) ?></div><?php endif; ?>
<section class="farmer-panel">
    <h2>📣 <?= $language === 'mr' ? 'माल किंवा सेवा पोस्ट करा' : 'Post produce or a service' ?></h2>
    <form method="post" enctype="multipart/form-data" class="farmer-form" id="marketListingForm">
        <input type="hidden" name="csrf_token" value="<?= h($token) ?>"><input type="hidden" name="action" value="create_listing">
        <label><?= $language === 'mr' ? 'पोस्टचा प्रकार' : 'Listing type' ?><select name="listing_type" id="marketListingType"><option value="produce">शेतमाल विक्री / Produce</option><option value="labor">मजूर / Labor</option><option value="machinery">यंत्र भाडे / Machinery rental</option></select></label>
        <label><?= $language === 'mr' ? 'शीर्षक' : 'Title' ?><input name="title" maxlength="180" required></label>
        <div class="market-extra" data-kind="produce">
            <label><?= $language === 'mr' ? 'पीक / माल' : 'Crop / produce' ?><input name="crop_name" maxlength="120"></label>
            <div class="farmer-form-row"><label><?= $language === 'mr' ? 'प्रमाण' : 'Quantity' ?><input name="quantity" type="number" min="0.001" step="0.001"></label><label><?= $language === 'mr' ? 'एकक' : 'Unit' ?><input name="quantity_unit" maxlength="30" value="kg"></label></div>
            <div class="farmer-form-row"><label><?= $language === 'mr' ? 'दर (₹)' : 'Rate (₹)' ?><input name="rate" type="number" min="0" step="0.01"></label><label><?= $language === 'mr' ? 'काढणी तारीख' : 'Harvest date' ?><input name="harvest_date" type="date"></label></div>
        </div>
        <div class="market-extra" data-kind="labor" hidden>
            <label><?= $language === 'mr' ? 'मजूर पोस्ट' : 'Labor post' ?><select name="labor_mode"><option value="need"><?= $language === 'mr' ? 'मजूर हवे आहेत' : 'Workers needed' ?></option><option value="available"><?= $language === 'mr' ? 'आमचा गट उपलब्ध आहे' : 'Worker group available' ?></option></select></label>
            <label><?= $language === 'mr' ? 'कामाचा प्रकार' : 'Work type' ?><input name="work_type" maxlength="120"></label>
            <div class="farmer-form-row"><label><?= $language === 'mr' ? 'पुरुष मजूर' : 'Men' ?><input name="men_count" type="number" min="0" step="1" value="0"></label><label><?= $language === 'mr' ? 'महिला मजूर' : 'Women' ?><input name="women_count" type="number" min="0" step="1" value="0"></label></div>
            <div class="farmer-form-row"><label><?= $language === 'mr' ? 'रोजंदारी (₹)' : 'Daily wage (₹)' ?><input name="wage" type="number" min="0" step="0.01"></label><label><?= $language === 'mr' ? 'कामाची तारीख' : 'Work date' ?><input name="work_date" type="date"></label></div>
            <label><?= $language === 'mr' ? 'दिवस' : 'Duration (days)' ?><input name="duration_days" type="number" min="0.5" step="0.5" value="1"></label>
        </div>
        <div class="market-extra" data-kind="machinery" hidden>
            <label><?= $language === 'mr' ? 'यंत्राचे नाव' : 'Machine type' ?><input name="machine_type" maxlength="120"></label>
            <div class="farmer-form-row"><label><?= $language === 'mr' ? 'भाडे (₹)' : 'Rate (₹)' ?><input name="machine_rate" type="number" min="0.01" step="0.01"></label><label><?= $language === 'mr' ? 'दराचे एकक' : 'Rate unit' ?><select name="rate_unit"><option value="hour">Hour</option><option value="acre">Acre</option><option value="day">Day</option><option value="job">Job</option></select></label></div>
            <label><?= $language === 'mr' ? 'उपलब्ध वेळ' : 'Available from' ?><input name="available_from" type="datetime-local"></label>
        </div>
        <div class="farmer-form-row"><label><?= $language === 'mr' ? 'गाव' : 'Village' ?><input name="village" maxlength="120"></label><label><?= $language === 'mr' ? 'जिल्हा' : 'District' ?><input name="district" maxlength="120"></label></div>
        <label class="market-contact-field"><?= $language === 'mr' ? 'मोबाईल नंबर (ऐच्छिक — Marketplace वरील शेतकऱ्यांना दिसेल)' : 'Contact mobile (optional — visible to farmers on the marketplace)' ?><input name="contact_mobile" type="tel" inputmode="tel" autocomplete="tel" maxlength="24" placeholder="+91 98765 43210"></label>
        <label><?= $language === 'mr' ? 'माल / यंत्राचा फोटो (कमाल ५ MB)' : 'Produce / equipment photo (max 5 MB)' ?><input name="media" type="file" accept="image/jpeg,image/png,image/webp"></label>
        <label><?= $language === 'mr' ? 'अधिक माहिती' : 'Details' ?><textarea name="description" rows="3" maxlength="3000"></textarea></label>
        <button class="btn btn-primary" type="submit"><?= $language === 'mr' ? 'प्रकाशित करा' : 'Publish listing' ?></button>
    </form>
</section>
<section class="farmer-panel">
    <h2>📬 <?= $language === 'mr' ? 'माझ्या जाहिरातींवरील विनंत्या' : 'Requests on my listings' ?></h2>
    <?php if (!$incomingBookings): ?><p><?= $language === 'mr' ? 'अजून विनंत्या आलेल्या नाहीत.' : 'No booking requests yet.' ?></p><?php else: ?>
        <div class="proc-table-wrap"><table class="proc-table"><thead><tr><th><?= $language === 'mr' ? 'शेतकरी' : 'Farmer' ?></th><th><?= $language === 'mr' ? 'जाहिरात' : 'Listing' ?></th><th><?= $language === 'mr' ? 'प्रमाण / संदेश' : 'Quantity / message' ?></th><th><?= $language === 'mr' ? 'स्थिती' : 'Status' ?></th><th><?= $language === 'mr' ? 'कृती' : 'Action' ?></th></tr></thead><tbody>
        <?php foreach ($incomingBookings as $booking): ?><tr><td><?= h($booking['requester_name']) ?><br><?= h($booking['village'] ?: '—') ?></td><td><?= h($booking['title']) ?></td><td><?= $booking['quantity'] === null ? '—' : h($booking['quantity']) ?><br><?= h($booking['message'] ?: '—') ?></td><td><?= h(ucfirst($booking['status'])) ?></td><td><?php if (in_array($booking['status'], ['pending', 'accepted'], true)): ?><form method="post" class="farmer-actions">
            <input type="hidden" name="csrf_token" value="<?= h($token) ?>"><input type="hidden" name="action" value="update_booking"><input type="hidden" name="booking_id" value="<?= (int) $booking['id'] ?>">
            <?php if ($booking['status'] === 'pending'): ?><button class="btn btn-primary" type="submit" name="status" value="accepted"><?= $language === 'mr' ? 'मान्य' : 'Accept' ?></button><button class="btn btn-secondary" type="submit" name="status" value="rejected"><?= $language === 'mr' ? 'नकार' : 'Decline' ?></button><?php else: ?><button class="btn btn-primary" type="submit" name="status" value="completed"><?= $language === 'mr' ? 'पूर्ण झाले' : 'Mark completed' ?></button><?php endif; ?>
        </form><?php else: ?>—<?php endif; ?></td></tr><?php endforeach; ?>
        </tbody></table></div>
    <?php endif; ?>
</section>
<section class="farmer-panel">
    <h2>🛒 <?= $language === 'mr' ? 'शेतकऱ्यांच्या जाहिराती' : 'Farmer listings' ?></h2>
    <?php if (!$listings): ?><p><?= $language === 'mr' ? 'अजून जाहिराती नाहीत.' : 'No listings yet.' ?></p><?php else: ?>
        <div class="farmer-grid"><?php foreach ($listings as $listing): ?>
            <?php
            $listingContactDigits = preg_replace('/\D/', '', (string) ($listing['contact_mobile'] ?? ''));
            $listingContactWhatsapp = strlen($listingContactDigits) === 10
                ? '91' . $listingContactDigits
                : $listingContactDigits;
            ?>
            <article class="farmer-card">
                <p class="farmer-eyebrow"><?= h(str_replace('_', ' ', $listing['listing_type'])) ?> · <?= h($listing['farmer_name'] ?: 'MyVegBasket') ?></p>
                <h2><?= h($listing['title']) ?></h2>
                <?php if ($listing['media_id']): ?><img class="farmer-market-image" src="<?= h(farmer_url('media.php?type=listing&id=' . (int) $listing['media_id'])) ?>" alt="<?= h($listing['title']) ?>" loading="lazy"><?php endif; ?>
                <?php if ($listing['crop_name']): ?><p><?= h($listing['crop_name']) ?> · <?= h($listing['quantity']) ?> <?= h($listing['quantity_unit']) ?> · ₹<?= h(number_format((float) $listing['rate_per_unit'], 2)) ?>/<?= h($listing['quantity_unit']) ?></p><?php endif; ?>
                <?php if ($listing['requested_crop']): ?><p><?= h($listing['requested_crop']) ?> · <?= h($listing['required_quantity']) ?> <?= h($listing['requirement_unit']) ?><?php if ($listing['offered_rate_per_unit'] !== null): ?> · ₹<?= h(number_format((float) $listing['offered_rate_per_unit'], 2)) ?>/<?= h($listing['requirement_unit']) ?><?php endif; ?></p><?php endif; ?>
                <?php if ($listing['work_type']): ?><p><?= $listing['availability_type'] === 'available' ? ($language === 'mr' ? 'कामगार गट उपलब्ध' : 'Workers available') : ($language === 'mr' ? 'मजूर आवश्यक' : 'Workers needed') ?> · <?= h($listing['work_type']) ?> · <?= (int) $listing['men_count'] ?> पुरुष / <?= (int) $listing['women_count'] ?> महिला · ₹<?= h(number_format((float) $listing['wage_per_worker'], 2)) ?>/व्यक्ती</p><?php endif; ?>
                <?php if ($listing['machine_type']): ?><p><?= h($listing['machine_type']) ?> · ₹<?= h(number_format((float) $listing['machine_rate'], 2)) ?>/<?= h($listing['rate_unit']) ?></p><?php endif; ?>
                <?php if ($listing['description']): ?><p><?= nl2br(h($listing['description'])) ?></p><?php endif; ?>
                <p><?= h($listing['village'] ?: '—') ?><?= $listing['district'] ? ' · ' . h($listing['district']) : '' ?></p>
                <?php if ($listingContactDigits !== ''): ?><div class="farmer-listing-contact"><a class="farmer-contact-link" href="tel:+<?= h($listingContactWhatsapp) ?>">📞 <?= $language === 'mr' ? 'कॉल करा' : 'Call' ?></a><a class="farmer-contact-link" href="https://wa.me/<?= h($listingContactWhatsapp) ?>" target="_blank" rel="noopener">WhatsApp</a></div><?php endif; ?>
                <?php if ($listing['owner_type'] === 'farmer' && (int) $listing['farmer_id'] === $farmerId): ?>
                    <?php if ($listing['listing_type'] === 'produce' && $cropOptions): ?>
                        <form method="post" class="farmer-form farmer-print-hide">
                            <input type="hidden" name="csrf_token" value="<?= h($token) ?>"><input type="hidden" name="action" value="import_sale"><input type="hidden" name="listing_id" value="<?= (int) $listing['id'] ?>">
                            <label><?= $language === 'mr' ? 'विक्री कोणत्या पिकात नोंदवायची?' : 'Add sale to crop' ?><select name="crop_batch_id" required><?php foreach ($cropOptions as $cropOption): ?><option value="<?= (int) $cropOption['id'] ?>"><?= h($cropOption['crop_name'] . ' · ' . $cropOption['plot_name']) ?></option><?php endforeach; ?></select></label>
                            <div class="farmer-form-row"><label><?= $language === 'mr' ? 'विकलेले प्रमाण' : 'Quantity sold' ?><input name="quantity_sold" type="number" min="0.001" max="<?= h($listing['quantity']) ?>" step="0.001" required></label><label><?= $language === 'mr' ? 'विक्री तारीख' : 'Sale date' ?><input name="sale_date" type="date" value="<?= h(date('Y-m-d')) ?>" required></label></div>
                            <div class="farmer-form-row"><label><?= $language === 'mr' ? 'मिळालेले पैसे (₹)' : 'Payment received (₹)' ?><input name="amount_received" type="number" min="0" step="0.01" value="0" required></label><label><?= $language === 'mr' ? 'खरेदीदार' : 'Buyer' ?><input name="buyer_name" maxlength="160"></label></div>
                            <label><?= $language === 'mr' ? 'बाजार' : 'Market' ?><input name="market_name" maxlength="160"></label>
                            <button class="btn btn-primary" type="submit"><?= $language === 'mr' ? 'विक्री हिशोबात जोडा' : 'Import sale to Farm Khata' ?></button>
                        </form>
                    <?php endif; ?>
                    <form method="post"><input type="hidden" name="csrf_token" value="<?= h($token) ?>"><input type="hidden" name="action" value="close_listing"><input type="hidden" name="listing_id" value="<?= (int) $listing['id'] ?>"><button class="btn btn-secondary" type="submit"><?= $language === 'mr' ? 'जाहिरात बंद करा' : 'Close listing' ?></button></form>
                <?php else: ?>
                    <form method="post" class="farmer-form"><input type="hidden" name="csrf_token" value="<?= h($token) ?>"><input type="hidden" name="action" value="book_listing"><input type="hidden" name="listing_id" value="<?= (int) $listing['id'] ?>"><label><?= $language === 'mr' ? 'तुम्ही देऊ शकणारे प्रमाण' : 'Quantity you can supply' ?><input name="quantity" type="number" min="0.001" max="<?= h($listing['listing_type'] === 'admin_requirement' ? $listing['required_quantity'] : ($listing['listing_type'] === 'produce' ? $listing['quantity'] : '')) ?>" step="0.001"<?= in_array($listing['listing_type'], ['admin_requirement', 'produce'], true) ? ' required' : '' ?>></label><label><?= $language === 'mr' ? 'संदेश' : 'Message' ?><input name="message" maxlength="500"></label><div class="farmer-actions"><button class="btn btn-primary" type="submit"><?= $listing['listing_type'] === 'admin_requirement' ? ($language === 'mr' ? 'माल देऊ शकतो' : 'Supply now') : ($language === 'mr' ? 'विनंती पाठवा' : 'Send request') ?></button><?php if ($listing['owner_type'] === 'farmer'): ?><a class="btn btn-secondary" href="<?= h(farmer_url('chat.php?listing_id=' . (int) $listing['id'])) ?>"><?= $language === 'mr' ? 'चॅट' : 'Chat' ?></a><?php endif; ?></div></form>
                <?php endif; ?>
            </article>
        <?php endforeach; ?></div>
    <?php endif; ?>
</section>
<section class="farmer-panel">
    <h2>🧾 <?= $language === 'mr' ? 'MyVegBasket कडून मागणी' : 'MyVegBasket requirements' ?></h2>
    <?php if (!$requirements): ?><p><?= $language === 'mr' ? 'सध्या नवीन मागणी नाही.' : 'No active requirements right now.' ?></p><?php else: ?><div class="proc-table-wrap"><table class="proc-table"><thead><tr><th><?= $language === 'mr' ? 'पीक' : 'Crop' ?></th><th><?= $language === 'mr' ? 'आवश्यक प्रमाण' : 'Required quantity' ?></th><th><?= $language === 'mr' ? 'तारीख / ठिकाण' : 'Date / pickup' ?></th><th><?= $language === 'mr' ? 'कृती' : 'Action' ?></th></tr></thead><tbody><?php foreach ($requirements as $requirement): ?><tr><td><?= h($language === 'mr' ? $requirement['name_mr'] : $requirement['name_en']) ?></td><td><?= h($requirement['required_qty']) ?> <?= h($requirement['unit']) ?></td><td><?= h(date('d M Y', strtotime($requirement['request_date']))) ?><br><?= h($requirement['pickup_location']) ?></td><td><a class="btn btn-primary" href="<?= h(farmer_url('requirements.php')) ?>"><?= $language === 'mr' ? 'ऑफर द्या' : 'Offer' ?></a></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
</section>
<script>
const listingType = document.getElementById('marketListingType');
const listingExtras = document.querySelectorAll('.market-extra');
function syncListingFields() {
    listingExtras.forEach(function (section) {
        const active = section.dataset.kind === listingType.value;
        section.hidden = !active;
        section.querySelectorAll('input,select').forEach(function (input) {
            input.disabled = !active;
        });
    });
}
listingType.addEventListener('change', syncListingFields);
syncListingFields();
</script>
<?php farmer_page_end(); ?>
