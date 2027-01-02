<?php
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/includes/media.php';
farmer_require_login();

$farmerId = (int) $_SESSION['farmer_id'];
$language = $_SESSION['farmer_language'] ?? 'mr';
$errors = [];
$pendingMedia = null;
$openCommentsPostId = filter_var($_GET['open_comments'] ?? null, FILTER_VALIDATE_INT);
$openCommentsPostId = $openCommentsPostId === false ? 0 : (int) $openCommentsPostId;
$flash = $_SESSION['farmer_notice'] ?? '';
unset($_SESSION['farmer_notice']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        farmer_post_csrf();
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'create_post') {
            $body = trim((string) ($_POST['body'] ?? ''));
            $category = (string) ($_POST['category'] ?? 'general');
            if ($body === '' || strlen($body) > 5000
                || !in_array($category, ['crop_disease', 'spray_schedule', 'market_rates', 'success_story', 'general'], true)) {
                throw new InvalidArgumentException('पोस्ट तपासा. / Check your post.');
            }
            $pendingMedia = farmer_media_store($_FILES['media'] ?? [], 'post');
            $pdo->beginTransaction();
            $pdo->prepare('INSERT INTO farmer_app_posts (farmer_id, category, body) VALUES (?, ?, ?)')
                ->execute([$farmerId, $category, $body]);
            $postId = (int) $pdo->lastInsertId();
            if ($pendingMedia) {
                $mediaType = strpos($pendingMedia['mime'], 'video/') === 0 ? 'video' : 'image';
                $pdo->prepare(
                    'INSERT INTO farmer_app_post_media (post_id, media_type, file_path, mime_type) VALUES (?, ?, ?, ?)'
                )->execute([$postId, $mediaType, $pendingMedia['path'], $pendingMedia['mime']]);
            }
            $pdo->commit();
            $pendingMedia = null;
            $_SESSION['farmer_notice'] = 'पोस्ट शेअर झाली. / Post shared.';
        } elseif ($action === 'add_comment') {
            $postId = filter_var($_POST['post_id'] ?? null, FILTER_VALIDATE_INT);
            $openCommentsPostId = $postId === false ? 0 : (int) $postId;
            $body = trim((string) ($_POST['body'] ?? ''));
            $parentId = filter_var($_POST['parent_comment_id'] ?? null, FILTER_VALIDATE_INT);
            if (!$postId || $body === '' || strlen($body) > 2000) {
                throw new InvalidArgumentException('टिप्पणी तपासा. / Check your comment.');
            }
            $stmt = $pdo->prepare('SELECT id FROM farmer_app_posts WHERE id = ?');
            $stmt->execute([(int) $postId]);
            if (!$stmt->fetchColumn()) {
                throw new InvalidArgumentException('पोस्ट उपलब्ध नाही. / Post not found.');
            }
            if ($parentId) {
                $stmt = $pdo->prepare('SELECT id FROM farmer_app_post_comments WHERE id = ? AND post_id = ?');
                $stmt->execute([(int) $parentId, (int) $postId]);
                if (!$stmt->fetchColumn()) {
                    throw new InvalidArgumentException('मूळ टिप्पणी उपलब्ध नाही. / Parent comment not found.');
                }
            }
            $pendingMedia = farmer_media_store($_FILES['media'] ?? [], 'image');
            $pdo->beginTransaction();
            $pdo->prepare(
                'INSERT INTO farmer_app_post_comments (post_id, farmer_id, parent_comment_id, body)
                 VALUES (?, ?, ?, ?)'
            )->execute([(int) $postId, $farmerId, $parentId ?: null, $body]);
            $commentId = (int) $pdo->lastInsertId();
            if ($pendingMedia) {
                $pdo->prepare(
                    'INSERT INTO farmer_app_comment_media (comment_id, file_path, mime_type) VALUES (?, ?, ?)'
                )->execute([$commentId, $pendingMedia['path'], $pendingMedia['mime']]);
            }
            $pdo->commit();
            $pendingMedia = null;
            $_SESSION['farmer_notice'] = 'टिप्पणी जोडली. / Comment added.';
        } elseif ($action === 'toggle_reaction') {
            $postId = filter_var($_POST['post_id'] ?? null, FILTER_VALIDATE_INT);
            $reaction = (string) ($_POST['reaction'] ?? '');
            if (!$postId || !in_array($reaction, ['like', 'helpful'], true)) {
                throw new InvalidArgumentException('Invalid reaction.');
            }
            $stmt = $pdo->prepare('SELECT id FROM farmer_app_posts WHERE id = ?');
            $stmt->execute([(int) $postId]);
            if (!$stmt->fetchColumn()) {
                throw new InvalidArgumentException('Post not found.');
            }
            $stmt = $pdo->prepare('SELECT 1 FROM farmer_app_post_reactions WHERE post_id = ? AND farmer_id = ? AND reaction = ?');
            $stmt->execute([(int) $postId, $farmerId, $reaction]);
            if ($stmt->fetchColumn()) {
                $pdo->prepare('DELETE FROM farmer_app_post_reactions WHERE post_id = ? AND farmer_id = ? AND reaction = ?')
                    ->execute([(int) $postId, $farmerId, $reaction]);
            } else {
                $pdo->prepare('INSERT INTO farmer_app_post_reactions (post_id, farmer_id, reaction) VALUES (?, ?, ?)')
                    ->execute([(int) $postId, $farmerId, $reaction]);
            }
            $_SESSION['farmer_notice'] = 'प्रतिक्रिया जतन झाली. / Reaction saved.';
        } else {
            throw new InvalidArgumentException('Invalid action.');
        }
        $redirectUrl = farmer_url('feed.php');
        if ($action === 'add_comment' && !empty($postId)) {
            $redirectUrl .= '?open_comments=' . (int) $postId . '#post-' . (int) $postId;
        }
        header('Location: ' . $redirectUrl, true, 303);
        exit;
    } catch (Throwable $exception) {
        if ($exception instanceof PDOException) {
            error_log('Farmer social-feed action failed: ' . $exception->getMessage());
            $errors[] = 'पोस्ट जतन झाली नाही. / Could not save your post.';
        } else {
            $errors[] = $exception->getMessage();
        }
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        farmer_media_delete($pendingMedia);
        $pendingMedia = null;
    }
}

$categoryFilter = (string) ($_GET['category'] ?? '');
$allowedCategories = ['crop_disease', 'spray_schedule', 'market_rates', 'success_story', 'general'];
if ($categoryFilter !== '' && !in_array($categoryFilter, $allowedCategories, true)) {
    $categoryFilter = '';
}
$sql = "SELECT p.id, p.farmer_id, p.category, p.body, p.created_at, f.name AS farmer_name,
               pm.id AS media_id, pm.media_type, pm.mime_type AS media_mime,
               (SELECT COUNT(*) FROM farmer_app_post_reactions r WHERE r.post_id = p.id AND r.reaction = 'like') AS likes,
               (SELECT COUNT(*) FROM farmer_app_post_reactions r WHERE r.post_id = p.id AND r.reaction = 'helpful') AS helpful,
               (SELECT COUNT(*) FROM farmer_app_post_comments c WHERE c.post_id = p.id) AS comment_count,
               EXISTS(SELECT 1 FROM farmer_app_post_reactions r WHERE r.post_id = p.id AND r.farmer_id = ? AND r.reaction = 'like') AS liked,
               EXISTS(SELECT 1 FROM farmer_app_post_reactions r WHERE r.post_id = p.id AND r.farmer_id = ? AND r.reaction = 'helpful') AS marked_helpful
        FROM farmer_app_posts p JOIN farmers f ON f.id = p.farmer_id
        LEFT JOIN farmer_app_post_media pm ON pm.post_id = p.id";
$params = [$farmerId, $farmerId];
if ($categoryFilter !== '') {
    $sql .= ' WHERE p.category = ?';
    $params[] = $categoryFilter;
}
$sql .= ' ORDER BY p.created_at DESC, p.id DESC LIMIT 50';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$posts = $stmt->fetchAll();
$commentsByPost = [];
if ($posts) {
    $postIds = array_map(function ($post) { return (int) $post['id']; }, $posts);
    $placeholders = implode(',', array_fill(0, count($postIds), '?'));
    $stmt = $pdo->prepare(
        "SELECT c.id, c.post_id, c.parent_comment_id, c.body, c.created_at, f.name AS farmer_name,
                cm.id AS media_id, cm.mime_type AS media_mime
         FROM farmer_app_post_comments c JOIN farmers f ON f.id = c.farmer_id
         LEFT JOIN farmer_app_comment_media cm ON cm.comment_id = c.id
         WHERE c.post_id IN ({$placeholders})
         ORDER BY c.created_at, c.id"
    );
    $stmt->execute($postIds);
    foreach ($stmt->fetchAll() as $comment) {
        $commentsByPost[(int) $comment['post_id']][] = $comment;
    }
}
$token = csrf_token();
require_once __DIR__ . '/layout.php';
farmer_page_start($language === 'mr' ? 'शेतकरी फीड' : 'Farmer feed');
?>
<?php foreach ($errors as $error): ?><div class="farmer-notice farmer-error" role="alert"><?= h($error) ?></div><?php endforeach; ?>
<?php if ($flash): ?><div class="farmer-notice" role="status"><?= h($flash) ?></div><?php endif; ?>
<section class="farmer-panel">
    <h2>✍️ <?= $language === 'mr' ? 'शेतकरी मित्रांसोबत शेअर करा' : 'Share with farmer friends' ?></h2>
    <form method="post" enctype="multipart/form-data" class="farmer-form">
        <input type="hidden" name="csrf_token" value="<?= h($token) ?>"><input type="hidden" name="action" value="create_post">
        <label><?= $language === 'mr' ? 'विषय' : 'Category' ?><select name="category"><option value="general">सामान्य / General</option><option value="crop_disease">पीक समस्या / Crop disease</option><option value="spray_schedule">फवारणी / Spray schedule</option><option value="market_rates">बाजारभाव / Market rates</option><option value="success_story">यशोगाथा / Success story</option></select></label>
        <label><?= $language === 'mr' ? 'तुमचा संदेश' : 'Your post' ?><textarea name="body" rows="4" maxlength="5000" required></textarea></label>
        <label><?= $language === 'mr' ? 'फोटो / छोटा व्हिडिओ (कमाल २० MB)' : 'Photo / short video (max 20 MB)' ?><input name="media" type="file" accept="image/jpeg,image/png,image/webp,video/mp4,video/webm"></label>
        <button class="btn btn-primary" type="submit"><?= $language === 'mr' ? 'पोस्ट शेअर करा' : 'Share post' ?></button>
    </form>
</section>
<section class="farmer-panel">
    <h2>🌿 <?= $language === 'mr' ? 'शेतकरी चर्चा' : 'Farmer community' ?></h2>
    <div class="farmer-feed-filters">
        <?php $labels = ['' => 'सर्व / All', 'crop_disease' => 'पीक समस्या', 'spray_schedule' => 'फवारणी', 'market_rates' => 'बाजारभाव', 'success_story' => 'यशोगाथा', 'general' => 'सामान्य']; ?>
        <?php foreach ($labels as $key => $label): ?><a class="btn <?= $categoryFilter === $key ? 'btn-primary' : 'btn-secondary' ?>" href="<?= h(farmer_url('feed.php' . ($key !== '' ? '?category=' . rawurlencode($key) : ''))) ?>"><?= h($label) ?></a><?php endforeach; ?>
    </div>
    <?php if (!$posts): ?><p><?= $language === 'mr' ? 'अजून पोस्ट नाहीत. पहिली पोस्ट तुम्ही करा.' : 'No posts yet. Start the conversation.' ?></p><?php endif; ?>
    <?php foreach ($posts as $post): ?>
        <article class="farmer-card farmer-feed-post" id="post-<?= (int) $post['id'] ?>">
            <p class="farmer-eyebrow"><?= h(str_replace('_', ' ', $post['category'])) ?> · <?= h($post['farmer_name']) ?> · <?= h(date('d M, g:i a', strtotime($post['created_at']))) ?></p>
            <p class="farmer-feed-body"><?= nl2br(h($post['body'])) ?></p>
            <?php if ($post['media_id']): ?>
                <?php if ($post['media_type'] === 'video'): ?><video class="farmer-feed-media" controls preload="metadata" src="<?= h(farmer_url('media.php?type=post&id=' . (int) $post['media_id'])) ?>"></video>
                <?php else: ?><img class="farmer-feed-media" src="<?= h(farmer_url('media.php?type=post&id=' . (int) $post['media_id'])) ?>" alt="" loading="lazy"><?php endif; ?>
            <?php endif; ?>
            <div class="farmer-actions">
                <form method="post"><input type="hidden" name="csrf_token" value="<?= h($token) ?>"><input type="hidden" name="action" value="toggle_reaction"><input type="hidden" name="post_id" value="<?= (int) $post['id'] ?>"><input type="hidden" name="reaction" value="like"><button class="btn <?= $post['liked'] ? 'btn-primary' : 'btn-secondary' ?>" type="submit">👍 <?= h($post['likes']) ?></button></form>
                <form method="post"><input type="hidden" name="csrf_token" value="<?= h($token) ?>"><input type="hidden" name="action" value="toggle_reaction"><input type="hidden" name="post_id" value="<?= (int) $post['id'] ?>"><input type="hidden" name="reaction" value="helpful"><button class="btn <?= $post['marked_helpful'] ? 'btn-primary' : 'btn-secondary' ?>" type="submit">💡 <?= $language === 'mr' ? 'उपयुक्त' : 'Helpful' ?> <?= h($post['helpful']) ?></button></form>
            </div>
            <details class="farmer-feed-comments"<?= $openCommentsPostId === (int) $post['id'] ? ' open' : '' ?>>
                <summary>
                    <span aria-hidden="true">💬</span>
                    <span><?= (int) $post['comment_count'] ?> <?= $language === 'mr' ? 'टिप्पण्या' : 'comments' ?></span>
                    <span class="farmer-feed-comment-prompt"><?= (int) $post['comment_count'] === 0 ? ($language === 'mr' ? 'पहिली टिप्पणी करा' : 'Be the first to comment') : ($language === 'mr' ? 'टिप्पण्या पहा' : 'View comments') ?></span>
                </summary>
                <div class="farmer-feed-comments-content">
            <div class="farmer-feed-comment-list">
                <?php foreach ($commentsByPost[(int) $post['id']] ?? [] as $comment): ?>
                    <div class="farmer-feed-comment-row<?= $comment['parent_comment_id'] ? ' is-reply' : '' ?>">
                        <span class="farmer-feed-avatar" aria-hidden="true">🌱</span>
                        <div class="farmer-feed-comment-main">
                            <div class="farmer-feed-comment">
                                <div class="farmer-feed-comment-meta"><strong><?= h($comment['farmer_name']) ?></strong><small><?= h(date('d M, g:i a', strtotime($comment['created_at']))) ?></small></div>
                                <p><?= nl2br(h($comment['body'])) ?></p>
                                <?php if ($comment['media_id']): ?><img class="farmer-feed-media farmer-comment-media" src="<?= h(farmer_url('media.php?type=comment&id=' . (int) $comment['media_id'])) ?>" alt="" loading="lazy"><?php endif; ?>
                            </div>
                            <details class="farmer-feed-reply">
                                <summary><?= $language === 'mr' ? 'उत्तर द्या' : 'Reply' ?></summary>
                                <form method="post" enctype="multipart/form-data" class="farmer-feed-reply-form">
                                    <input type="hidden" name="csrf_token" value="<?= h($token) ?>"><input type="hidden" name="action" value="add_comment"><input type="hidden" name="post_id" value="<?= (int) $post['id'] ?>"><input type="hidden" name="parent_comment_id" value="<?= (int) $comment['id'] ?>">
                                    <label class="farmer-feed-comment-input"><span class="farmer-sr-only"><?= $language === 'mr' ? 'तुमचे उत्तर' : 'Your reply' ?></span><textarea name="body" rows="2" maxlength="2000" placeholder="<?= $language === 'mr' ? 'उत्तर लिहा…' : 'Write a reply…' ?>" required></textarea></label>
                                    <div class="farmer-feed-comment-tools"><label class="farmer-feed-photo-picker">📷 <?= $language === 'mr' ? 'फोटो (५ MB पर्यंत)' : 'Photo (up to 5 MB)' ?><input name="media" type="file" accept="image/jpeg,image/png,image/webp"></label><button class="btn btn-primary" type="submit"><?= $language === 'mr' ? 'उत्तर पाठवा' : 'Reply' ?></button></div>
                                </form>
                            </details>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="farmer-feed-comment-composer">
                <span class="farmer-feed-avatar farmer-feed-avatar-current" aria-hidden="true">🌱</span>
                <form method="post" enctype="multipart/form-data" class="farmer-feed-comment-form">
                    <input type="hidden" name="csrf_token" value="<?= h($token) ?>"><input type="hidden" name="action" value="add_comment"><input type="hidden" name="post_id" value="<?= (int) $post['id'] ?>">
                    <label class="farmer-feed-comment-input"><span class="farmer-sr-only"><?= $language === 'mr' ? 'टिप्पणी' : 'Comment' ?></span><textarea name="body" rows="1" maxlength="2000" placeholder="<?= $language === 'mr' ? 'टिप्पणी लिहा…' : 'Write a comment…' ?>" required></textarea></label>
                    <div class="farmer-feed-comment-tools"><label class="farmer-feed-photo-picker">📷 <?= $language === 'mr' ? 'फोटो' : 'Photo' ?><input name="media" type="file" accept="image/jpeg,image/png,image/webp"></label><button class="btn btn-primary" type="submit"><?= $language === 'mr' ? 'पाठवा' : 'Comment' ?></button></div>
                </form>
            </div>
                </div>
            </details>
        </article>
    <?php endforeach; ?>
</section>
<?php farmer_page_end(); ?>
