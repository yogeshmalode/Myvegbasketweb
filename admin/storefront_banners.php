<?php
require_once __DIR__ . '/includes/auth.php';
require_role(['admin']);
$page_title = 'Storefront Offer Banners';

$error = '';
$editingId = (int)($_GET['edit'] ?? 0);
$editingBanner = null;
if ($editingId > 0) {
    $editStmt = $pdo->prepare('SELECT * FROM storefront_banners WHERE id = ?');
    $editStmt->execute([$editingId]);
    $editingBanner = $editStmt->fetch();
    if (!$editingBanner) {
        $_SESSION['flash'] = ['type' => 'error', 'message' => 'Banner not found.'];
        redirect('storefront_banners.php');
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'save_banner') {
        $id = (int)($_POST['banner_id'] ?? 0);
        $existing = null;
        if ($id > 0) {
            $existingStmt = $pdo->prepare('SELECT * FROM storefront_banners WHERE id = ?');
            $existingStmt->execute([$id]);
            $existing = $existingStmt->fetch();
        }

        $eyebrow = trim($_POST['eyebrow'] ?? '');
        $title = trim($_POST['title'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $buttonText = trim($_POST['button_text'] ?? '');
        $buttonUrl = trim($_POST['button_url'] ?? '');
        $imageAlt = trim($_POST['image_alt'] ?? '');
        $sortOrder = filter_var($_POST['sort_order'] ?? 0, FILTER_VALIDATE_INT);
        $isActive = isset($_POST['is_active']) ? 1 : 0;
        $urlParts = parse_url($buttonUrl);
        $validButtonUrl = $buttonUrl !== ''
            && !preg_match('/[\r\n\\\\]/', $buttonUrl)
            && (
                preg_match('/\A\/(?!\/)/', $buttonUrl)
                || preg_match('/\A#[A-Za-z0-9_-]+\z/', $buttonUrl)
                || (filter_var($buttonUrl, FILTER_VALIDATE_URL)
                    && is_array($urlParts)
                    && in_array(strtolower($urlParts['scheme'] ?? ''), ['http', 'https'], true))
            );

        if ($id > 0 && !$existing) {
            $error = 'Banner not found. Refresh the page and try again.';
        } elseif ($title === '' || $buttonText === '') {
            $error = 'Add a banner title and button text.';
        } elseif (!$validButtonUrl) {
            $error = 'Use a site path such as /offers.php, a #section link, or an http/https URL.';
        } elseif ($sortOrder === false || $sortOrder < 0) {
            $error = 'Display order must be zero or a positive whole number.';
        } else {
            $upload = handle_vegetable_image_upload('banner_image');
            if ($upload['error']) {
                $error = $upload['error'];
            } elseif (empty($upload['path']) && !$existing) {
                $error = 'Choose a banner image to upload.';
            } else {
                $imagePath = $upload['path'] ?: $existing['image_path'];
                try {
                    if ($existing) {
                        $saveStmt = $pdo->prepare(
                            'UPDATE storefront_banners
                             SET eyebrow = ?, title = ?, description = ?, button_text = ?, button_url = ?,
                                 image_path = ?, image_alt = ?, sort_order = ?, is_active = ?
                             WHERE id = ?'
                        );
                        $saveStmt->execute([
                            $eyebrow, $title, $description, $buttonText, $buttonUrl,
                            $imagePath, $imageAlt, $sortOrder, $isActive, $id,
                        ]);
                    } else {
                        $saveStmt = $pdo->prepare(
                            'INSERT INTO storefront_banners
                             (eyebrow, title, description, button_text, button_url, image_path, image_alt, sort_order, is_active)
                             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
                        );
                        $saveStmt->execute([
                            $eyebrow, $title, $description, $buttonText, $buttonUrl,
                            $imagePath, $imageAlt, $sortOrder, $isActive,
                        ]);
                    }

                    if (!empty($upload['path']) && !empty($existing['image_path'])) {
                        delete_vegetable_image_file($existing['image_path']);
                    }
                    $_SESSION['flash'] = ['type' => 'success', 'message' => 'Storefront banner saved.'];
                    redirect('storefront_banners.php');
                } catch (Throwable $e) {
                    if (!empty($upload['path'])) {
                        delete_vegetable_image_file($upload['path']);
                    }
                    error_log('Could not save storefront banner: ' . $e->getMessage());
                    $error = 'Could not save the banner. Please try again.';
                }
            }
        }

        $editingId = $id;
        $formBanner = array_merge($existing ?: [], [
            'id' => $id,
            'eyebrow' => $eyebrow,
            'title' => $title,
            'description' => $description,
            'button_text' => $buttonText,
            'button_url' => $buttonUrl,
            'image_alt' => $imageAlt,
            'sort_order' => $sortOrder === false ? 0 : $sortOrder,
            'is_active' => $isActive,
            'image_path' => $existing['image_path'] ?? '',
        ]);
        $editingBanner = $id > 0 ? $formBanner : null;
    } elseif ($action === 'toggle_banner') {
        $id = (int)($_POST['banner_id'] ?? 0);
        $toggleStmt = $pdo->prepare('UPDATE storefront_banners SET is_active = 1 - is_active WHERE id = ?');
        $toggleStmt->execute([$id]);
        $_SESSION['flash'] = ['type' => 'success', 'message' => 'Banner visibility updated.'];
        redirect('storefront_banners.php');
    } elseif ($action === 'delete_banner') {
        $id = (int)($_POST['banner_id'] ?? 0);
        $deleteStmt = $pdo->prepare('SELECT image_path FROM storefront_banners WHERE id = ?');
        $deleteStmt->execute([$id]);
        $imagePath = $deleteStmt->fetchColumn();
        if ($imagePath === false) {
            $_SESSION['flash'] = ['type' => 'error', 'message' => 'Banner not found.'];
        } else {
            $pdo->prepare('DELETE FROM storefront_banners WHERE id = ?')->execute([$id]);
            delete_vegetable_image_file($imagePath);
            $_SESSION['flash'] = ['type' => 'success', 'message' => 'Banner deleted.'];
        }
        redirect('storefront_banners.php');
    }
}

$banners = $pdo->query('SELECT * FROM storefront_banners ORDER BY sort_order ASC, id DESC')->fetchAll();
$formBanner = $formBanner ?? ($editingBanner ?: []);
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

include __DIR__ . '/includes/admin_header.php';
?>

<div class="section-head" style="text-align:left;margin-top:0;">
  <h2 style="display:block;">Storefront offer banners</h2>
  <p>Manage the offer carousel shown below the storefront navigation. Active banners appear in display-order sequence.</p>
</div>

<?php if ($flash): ?><div class="alert alert-<?= h($flash['type']) ?>"><?= h($flash['message']) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-error"><?= h($error) ?></div><?php endif; ?>

<style>@media(max-width:600px){.storefront-banner-fields{grid-template-columns:1fr!important}}</style>
<div class="form-card" style="max-width:760px;margin-bottom:26px;">
  <h3 style="margin-top:0;"><?= $editingBanner ? 'Edit banner' : 'Add a banner' ?></h3>
  <form method="post" enctype="multipart/form-data">
    <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
    <input type="hidden" name="action" value="save_banner">
    <input type="hidden" name="banner_id" value="<?= (int)($formBanner['id'] ?? 0) ?>">
    <div class="storefront-banner-fields" style="display:grid;grid-template-columns:1fr 1fr;gap:14px;">
      <div class="form-group">
        <label for="bannerEyebrow">Small heading (optional)</label>
        <input id="bannerEyebrow" name="eyebrow" maxlength="80" value="<?= h($formBanner['eyebrow'] ?? '') ?>" placeholder="e.g. THIS WEEK'S OFFER">
      </div>
      <div class="form-group">
        <label for="bannerTitle">Main heading</label>
        <input id="bannerTitle" name="title" maxlength="180" value="<?= h($formBanner['title'] ?? '') ?>" required>
      </div>
    </div>
    <div class="form-group">
      <label for="bannerDescription">Offer description</label>
      <textarea id="bannerDescription" name="description" maxlength="255" rows="3" style="width:100%;padding:10px;border:1px solid #D9E0CD;border-radius:8px;font:inherit;"><?= h($formBanner['description'] ?? '') ?></textarea>
    </div>
    <div class="storefront-banner-fields" style="display:grid;grid-template-columns:1fr 1fr;gap:14px;">
      <div class="form-group">
        <label for="bannerButtonText">Button text</label>
        <input id="bannerButtonText" name="button_text" maxlength="60" value="<?= h($formBanner['button_text'] ?? 'Shop now') ?>" required>
      </div>
      <div class="form-group">
        <label for="bannerButtonUrl">Button destination</label>
        <input id="bannerButtonUrl" name="button_url" maxlength="500" value="<?= h($formBanner['button_url'] ?? '/offers.php') ?>" placeholder="/offers.php" required>
        <small style="color:#5B6656;">Use a site path, #section, or a full http/https link.</small>
      </div>
    </div>
    <div class="form-group">
      <label for="bannerImage">Banner image <?= $editingBanner ? '(optional; leave empty to keep current)' : '' ?></label>
      <input id="bannerImage" type="file" name="banner_image" accept="image/jpeg,image/png,image/webp" <?= $editingBanner ? '' : 'required' ?>>
      <small style="color:#5B6656;">JPG, PNG, or WEBP; up to 5 MB. A wide image works best.</small>
    </div>
    <?php if (!empty($formBanner['image_path'])): ?>
      <?php $currentImageUrl = vegetable_image_url($formBanner['image_path']); ?>
      <?php if ($currentImageUrl): ?><img src="<?= h($currentImageUrl) ?>" alt="Current banner preview" style="display:block;max-width:260px;max-height:130px;object-fit:cover;border-radius:10px;margin:8px 0 16px;"><?php endif; ?>
    <?php endif; ?>
    <div class="storefront-banner-fields" style="display:grid;grid-template-columns:1fr 1fr;gap:14px;">
      <div class="form-group">
        <label for="bannerImageAlt">Image description (accessibility)</label>
        <input id="bannerImageAlt" name="image_alt" maxlength="180" value="<?= h($formBanner['image_alt'] ?? '') ?>" placeholder="Describe the banner image">
      </div>
      <div class="form-group">
        <label for="bannerSortOrder">Display order</label>
        <input id="bannerSortOrder" type="number" name="sort_order" min="0" step="1" value="<?= h((string)($formBanner['sort_order'] ?? count($banners))) ?>">
      </div>
    </div>
    <div class="form-group">
      <label style="display:flex;align-items:center;gap:8px;">
        <input type="checkbox" name="is_active" value="1" <?= !isset($formBanner['is_active']) || !empty($formBanner['is_active']) ? 'checked' : '' ?>>
        Show this banner on the storefront
      </label>
    </div>
    <button type="submit" class="btn btn-primary"><?= $editingBanner ? 'Save banner' : 'Add banner' ?></button>
    <?php if ($editingBanner): ?> <a href="storefront_banners.php" style="margin-left:10px;">Cancel edit</a><?php endif; ?>
  </form>
</div>

<div class="table-wrap">
  <table>
    <thead><tr><th>Order</th><th>Preview</th><th>Banner</th><th>Status</th><th>Actions</th></tr></thead>
    <tbody>
      <?php foreach ($banners as $banner): ?>
        <tr>
          <td><?= (int)$banner['sort_order'] ?></td>
          <td>
            <?php $bannerImageUrl = vegetable_image_url($banner['image_path']); ?>
            <?php if ($bannerImageUrl): ?><img src="<?= h($bannerImageUrl) ?>" alt="" style="width:100px;height:58px;object-fit:cover;border-radius:8px;"><?php endif; ?>
          </td>
          <td><strong><?= h($banner['title']) ?></strong><br><small><?= h($banner['button_text']) ?> → <?= h($banner['button_url']) ?></small></td>
          <td><span class="badge <?= $banner['is_active'] ? 'badge-green' : 'badge-red' ?>"><?= $banner['is_active'] ? 'Active' : 'Hidden' ?></span></td>
          <td style="white-space:nowrap;">
            <a href="storefront_banners.php?edit=<?= (int)$banner['id'] ?>">Edit</a>
            <form method="post" style="display:inline;">
              <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
              <input type="hidden" name="banner_id" value="<?= (int)$banner['id'] ?>">
              <button type="submit" name="action" value="toggle_banner" class="btn" style="padding:5px 8px;"><?= $banner['is_active'] ? 'Hide' : 'Show' ?></button>
            </form>
            <form method="post" style="display:inline;" onsubmit="return confirm('Delete this banner?');">
              <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
              <input type="hidden" name="banner_id" value="<?= (int)$banner['id'] ?>">
              <button type="submit" name="action" value="delete_banner" class="btn" style="padding:5px 8px;color:#9A2E24;">Delete</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$banners): ?><tr><td colspan="5" style="text-align:center;color:#5B6656;">No banners added yet.</td></tr><?php endif; ?>
    </tbody>
  </table>
</div>

<?php include __DIR__ . '/includes/admin_footer.php'; ?>
