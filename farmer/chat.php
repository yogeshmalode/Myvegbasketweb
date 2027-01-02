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

function farmer_chat_membership(PDO $pdo, int $conversationId, int $farmerId): bool
{
    $stmt = $pdo->prepare('SELECT 1 FROM farmer_app_conversation_members WHERE conversation_id = ? AND farmer_id = ?');
    $stmt->execute([$conversationId, $farmerId]);
    return (bool) $stmt->fetchColumn();
}

if (isset($_GET['poll']) && $_GET['poll'] === '1') {
    header('Content-Type: application/json; charset=utf-8');
    $conversationId = filter_var($_GET['conversation_id'] ?? null, FILTER_VALIDATE_INT);
    $since = filter_var($_GET['since'] ?? 0, FILTER_VALIDATE_INT);
    if (!$conversationId || $since === false || !farmer_chat_membership($pdo, (int) $conversationId, $farmerId)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'messages' => []]);
        exit;
    }
    $stmt = $pdo->prepare(
        'SELECT m.id, m.sender_farmer_id, m.body, m.created_at, f.name AS sender_name,
                mm.id AS media_id, mm.mime_type AS media_mime, mm.duration_seconds
         FROM farmer_app_messages m JOIN farmers f ON f.id = m.sender_farmer_id
         LEFT JOIN farmer_app_message_media mm ON mm.message_id = m.id
         WHERE m.conversation_id = ? AND m.id > ? ORDER BY m.id LIMIT 100'
    );
    $stmt->execute([(int) $conversationId, (int) $since]);
    echo json_encode(['success' => true, 'messages' => $stmt->fetchAll()], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        farmer_post_csrf();
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'start_chat') {
            $listingId = filter_var($_POST['listing_id'] ?? null, FILTER_VALIDATE_INT);
            if (!$listingId) {
                throw new InvalidArgumentException('जाहिरात निवडा. / Select a listing.');
            }
            $stmt = $pdo->prepare(
                "SELECT id, farmer_id, title FROM farmer_app_listings
                 WHERE id = ? AND status = 'published' AND farmer_id <> ?"
            );
            $stmt->execute([(int) $listingId, $farmerId]);
            $listing = $stmt->fetch();
            if (!$listing) {
                throw new InvalidArgumentException('ही जाहिरात आता उपलब्ध नाही. / Listing is no longer available.');
            }
            $stmt = $pdo->prepare(
                "SELECT c.id
                 FROM farmer_app_conversations c
                 JOIN farmer_app_conversation_members mine ON mine.conversation_id = c.id AND mine.farmer_id = ?
                 JOIN farmer_app_conversation_members theirs ON theirs.conversation_id = c.id AND theirs.farmer_id = ?
                 WHERE c.listing_id = ?
                 LIMIT 1"
            );
            $stmt->execute([$farmerId, (int) $listing['farmer_id'], (int) $listingId]);
            $conversationId = (int) ($stmt->fetchColumn() ?: 0);
            if (!$conversationId) {
                $pdo->beginTransaction();
                $pdo->prepare('INSERT INTO farmer_app_conversations (listing_id, created_by) VALUES (?, ?)')
                    ->execute([(int) $listingId, $farmerId]);
                $conversationId = (int) $pdo->lastInsertId();
                $member = $pdo->prepare('INSERT INTO farmer_app_conversation_members (conversation_id, farmer_id) VALUES (?, ?)');
                $member->execute([$conversationId, $farmerId]);
                $member->execute([$conversationId, (int) $listing['farmer_id']]);
                $pdo->commit();
            }
            header('Location: ' . farmer_url('chat.php?conversation_id=' . $conversationId), true, 303);
            exit;
        }
        if ($action === 'send_message') {
            $conversationId = filter_var($_POST['conversation_id'] ?? null, FILTER_VALIDATE_INT);
            $body = trim((string) ($_POST['body'] ?? ''));
            if (!$conversationId || strlen($body) > 4000
                || !farmer_chat_membership($pdo, (int) $conversationId, $farmerId)) {
                throw new InvalidArgumentException('संदेश तपासा. / Check your message.');
            }
            $pendingMedia = farmer_media_store($_FILES['attachment'] ?? [], 'message');
            if ($body === '' && !$pendingMedia) {
                throw new InvalidArgumentException('संदेश किंवा फोटो / आवाज निवडा. / Add text or an attachment.');
            }
            $durationRaw = trim((string) ($_POST['duration_seconds'] ?? ''));
            $duration = $durationRaw === '' ? null : filter_var($durationRaw, FILTER_VALIDATE_INT);
            $messageType = !$pendingMedia ? 'text' : (strpos($pendingMedia['mime'], 'image/') === 0 ? 'image' : 'voice');
            if ($messageType === 'voice' && $durationRaw !== '' && ($duration === false || $duration < 1 || $duration > 120)) {
                throw new InvalidArgumentException('Voice note must be 1–120 seconds.');
            }
            $pdo->beginTransaction();
            $pdo->prepare(
                'INSERT INTO farmer_app_messages (conversation_id, sender_farmer_id, message_type, body)
                 VALUES (?, ?, ?, NULLIF(?, \'\'))'
            )->execute([(int) $conversationId, $farmerId, $messageType, $body]);
            $messageId = (int) $pdo->lastInsertId();
            if ($pendingMedia) {
                $pdo->prepare(
                    'INSERT INTO farmer_app_message_media (message_id, file_path, mime_type, duration_seconds)
                     VALUES (?, ?, ?, ?)'
                )->execute([$messageId, $pendingMedia['path'], $pendingMedia['mime'], $messageType === 'voice' ? $duration : null]);
            }
            $pdo->commit();
            $pendingMedia = null;
            header('Location: ' . farmer_url('chat.php?conversation_id=' . (int) $conversationId), true, 303);
            exit;
        }
        throw new InvalidArgumentException('Invalid action.');
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($exception instanceof PDOException) {
            error_log('Farmer chat action failed: ' . $exception->getMessage());
            $errors[] = 'चॅट सुरू करता आली नाही. / Could not start the chat.';
        } else {
            $errors[] = $exception->getMessage();
        }
        farmer_media_delete($pendingMedia);
        $pendingMedia = null;
    }
}

$conversationId = filter_var($_GET['conversation_id'] ?? null, FILTER_VALIDATE_INT);
$contextListingId = filter_var($_GET['listing_id'] ?? null, FILTER_VALIDATE_INT);
$contextListing = null;
if ($contextListingId) {
    $stmt = $pdo->prepare(
        "SELECT id, title, listing_type, description
         FROM farmer_app_listings
         WHERE id = ? AND farmer_id <> ? AND status = 'published'"
    );
    $stmt->execute([(int) $contextListingId, $farmerId]);
    $contextListing = $stmt->fetch() ?: null;
}
$activeConversation = null;
$messages = [];
if ($conversationId) {
    $stmt = $pdo->prepare(
        'SELECT c.id, c.listing_id, l.title, other.name AS other_name, other.phone AS other_phone
         FROM farmer_app_conversations c
         JOIN farmer_app_conversation_members mine ON mine.conversation_id = c.id AND mine.farmer_id = ?
         JOIN farmer_app_conversation_members theirs ON theirs.conversation_id = c.id AND theirs.farmer_id <> ?
         JOIN farmers other ON other.id = theirs.farmer_id
         LEFT JOIN farmer_app_listings l ON l.id = c.listing_id
         WHERE c.id = ? LIMIT 1'
    );
    $stmt->execute([$farmerId, $farmerId, (int) $conversationId]);
    $activeConversation = $stmt->fetch();
    if ($activeConversation) {
        $stmt = $pdo->prepare(
            'SELECT m.id, m.sender_farmer_id, m.body, m.created_at, f.name AS sender_name,
                    mm.id AS media_id, mm.mime_type AS media_mime, mm.duration_seconds
             FROM farmer_app_messages m JOIN farmers f ON f.id = m.sender_farmer_id
             LEFT JOIN farmer_app_message_media mm ON mm.message_id = m.id
             WHERE m.conversation_id = ? ORDER BY m.id DESC LIMIT 100'
        );
        $stmt->execute([(int) $conversationId]);
        $messages = array_reverse($stmt->fetchAll());
    }
}
$stmt = $pdo->prepare(
    'SELECT c.id, c.listing_id, l.title, other.name AS other_name,
            (SELECT m.body FROM farmer_app_messages m WHERE m.conversation_id = c.id ORDER BY m.id DESC LIMIT 1) AS last_message
     FROM farmer_app_conversation_members mine
     JOIN farmer_app_conversations c ON c.id = mine.conversation_id
     JOIN farmer_app_conversation_members theirs ON theirs.conversation_id = c.id AND theirs.farmer_id <> mine.farmer_id
     JOIN farmers other ON other.id = theirs.farmer_id
     LEFT JOIN farmer_app_listings l ON l.id = c.listing_id
     WHERE mine.farmer_id = ? ORDER BY c.created_at DESC LIMIT 100'
);
$stmt->execute([$farmerId]);
$conversations = $stmt->fetchAll();
$contactDigits = $activeConversation ? preg_replace('/\D/', '', (string) ($activeConversation['other_phone'] ?? '')) : '';
if (strlen($contactDigits) === 10) {
    $contactDigits = '91' . $contactDigits;
}
$token = csrf_token();
require_once __DIR__ . '/layout.php';
farmer_page_start($language === 'mr' ? 'मेसेज आणि चॅट' : 'Messages & chat');
?>
<?php foreach ($errors as $error): ?><div class="farmer-notice farmer-error" role="alert"><?= h($error) ?></div><?php endforeach; ?>
<?php if ($flash): ?><div class="farmer-notice" role="status"><?= h($flash) ?></div><?php endif; ?>
<div class="farmer-grid">
    <section class="farmer-panel">
        <h2>💬 <?= $language === 'mr' ? 'तुमच्या चर्चा' : 'Your conversations' ?></h2>
        <?php if (!$conversations): ?><p><?= $language === 'mr' ? 'Marketplace मधील जाहिरातीवर चॅट सुरू करा.' : 'Start a chat from a marketplace listing.' ?></p><?php endif; ?>
        <?php foreach ($conversations as $conversation): ?>
            <a class="farmer-chat-list-item" href="<?= h(farmer_url('chat.php?conversation_id=' . (int) $conversation['id'])) ?>">
                <strong><?= h($conversation['other_name']) ?></strong>
                <span><?= h($conversation['title'] ?: 'Farmer chat') ?></span>
                <small><?= h($conversation['last_message'] ?: ($language === 'mr' ? 'नवीन चर्चा' : 'New conversation')) ?></small>
            </a>
        <?php endforeach; ?>
    </section>
    <section class="farmer-panel">
        <?php if (!$activeConversation): ?>
            <?php if ($contextListing): ?>
                <h2><?= $language === 'mr' ? 'जाहिरातीबद्दल चर्चा सुरू करा' : 'Start a listing conversation' ?></h2>
                <p><strong><?= h($contextListing['title']) ?></strong></p>
                <?php if ($contextListing['description']): ?><p><?= nl2br(h($contextListing['description'])) ?></p><?php endif; ?>
                <form method="post">
                    <input type="hidden" name="csrf_token" value="<?= h($token) ?>"><input type="hidden" name="action" value="start_chat"><input type="hidden" name="listing_id" value="<?= (int) $contextListing['id'] ?>">
                    <button class="btn btn-primary" type="submit"><?= $language === 'mr' ? 'चॅट सुरू करा' : 'Start chat' ?></button>
                </form>
            <?php else: ?>
                <h2><?= $language === 'mr' ? 'चर्चा निवडा' : 'Choose a conversation' ?></h2>
                <p><?= $language === 'mr' ? 'Marketplace मध्ये माल किंवा सेवेवर “चॅट” दाबून चर्चा सुरू करा.' : 'Open a marketplace listing and tap “Chat” to start a conversation.' ?></p>
            <?php endif; ?>
        <?php else: ?>
            <h2><?= h($activeConversation['other_name']) ?></h2>
            <p class="farmer-eyebrow"><?= h($activeConversation['title'] ?: ($language === 'mr' ? 'सामान्य चर्चा' : 'General conversation')) ?></p>
            <?php if ($contactDigits && strlen($contactDigits) >= 11 && strlen($contactDigits) <= 15): ?>
                <div class="farmer-actions">
                    <a class="btn btn-secondary" href="tel:+<?= h($contactDigits) ?>"><?= $language === 'mr' ? '📞 कॉल करा' : '📞 Call' ?></a>
                    <a class="btn btn-secondary" href="https://wa.me/<?= h($contactDigits) ?>" target="_blank" rel="noopener"><?= $language === 'mr' ? 'WhatsApp' : 'WhatsApp' ?></a>
                </div>
            <?php endif; ?>
            <div class="farmer-chat-window" id="farmerChatWindow" data-conversation="<?= (int) $activeConversation['id'] ?>" data-current-farmer="<?= $farmerId ?>">
                <?php foreach ($messages as $message): ?>
                    <article class="farmer-chat-message<?= (int) $message['sender_farmer_id'] === $farmerId ? ' mine' : '' ?>" data-message-id="<?= (int) $message['id'] ?>">
                        <strong><?= h($message['sender_name']) ?></strong>
                        <p><?= nl2br(h($message['body'])) ?></p>
                        <?php if ($message['media_id']): ?>
                            <?php if (strpos($message['media_mime'], 'image/') === 0): ?><img class="farmer-chat-media" src="<?= h(farmer_url('media.php?type=message&id=' . (int) $message['media_id'])) ?>" alt="" loading="lazy">
                            <?php else: ?><audio controls preload="none" src="<?= h(farmer_url('media.php?type=message&id=' . (int) $message['media_id'])) ?>"></audio><?php endif; ?>
                        <?php endif; ?>
                        <small><?= h(date('d M, g:i a', strtotime($message['created_at']))) ?></small>
                    </article>
                <?php endforeach; ?>
            </div>
            <form method="post" enctype="multipart/form-data" class="farmer-form" id="farmerChatForm">
                <input type="hidden" name="csrf_token" value="<?= h($token) ?>"><input type="hidden" name="action" value="send_message"><input type="hidden" name="conversation_id" value="<?= (int) $activeConversation['id'] ?>">
                <label><?= $language === 'mr' ? 'संदेश लिहा (ऐच्छिक)' : 'Write a message (optional)' ?><textarea name="body" rows="3" maxlength="4000"></textarea></label>
                <label><?= $language === 'mr' ? 'फोटो किंवा आवाज संदेश' : 'Photo or voice note' ?><input id="chatAttachment" name="attachment" type="file" accept="image/jpeg,image/png,image/webp,audio/webm,audio/ogg,audio/mp4"></label>
                <input type="hidden" name="duration_seconds" id="voiceDuration" value="">
                <div class="farmer-actions"><button class="btn btn-secondary" type="button" id="recordVoice"><?= $language === 'mr' ? '🎙️ आवाज रेकॉर्ड करा' : '🎙️ Record voice note' ?></button><span id="voiceStatus" role="status"></span></div>
                <button class="btn btn-primary" type="submit"><?= $language === 'mr' ? 'संदेश पाठवा' : 'Send message' ?></button>
            </form>
        <?php endif; ?>
    </section>
</div>
<?php if ($activeConversation): ?>
<script>
(function () {
    const windowEl = document.getElementById('farmerChatWindow');
    if (!windowEl) return;
    let lastId = Math.max(0, ...Array.from(windowEl.querySelectorAll('[data-message-id]')).map(function (node) {
        return Number(node.dataset.messageId) || 0;
    }));
    async function poll() {
        try {
            const response = await fetch('<?= h(farmer_url('chat.php')) ?>?poll=1&conversation_id=' + encodeURIComponent(windowEl.dataset.conversation) + '&since=' + lastId, {credentials: 'same-origin'});
            if (!response.ok) return;
            const result = await response.json();
            if (!result.success) return;
            result.messages.forEach(function (message) {
                lastId = Math.max(lastId, Number(message.id));
                const article = document.createElement('article');
                article.className = 'farmer-chat-message';
                article.dataset.messageId = message.id;
                const name = document.createElement('strong');
                name.textContent = message.sender_name;
                const body = document.createElement('p');
                body.textContent = message.body || '';
                if (message.media_id) {
                    const mediaUrl = '<?= h(farmer_url('media.php')) ?>?type=message&id=' + encodeURIComponent(message.media_id);
                    let attachment;
                    if (String(message.media_mime).indexOf('image/') === 0) {
                        attachment = document.createElement('img');
                        attachment.className = 'farmer-chat-media';
                        attachment.alt = '';
                        attachment.loading = 'lazy';
                    } else {
                        attachment = document.createElement('audio');
                        attachment.controls = true;
                        attachment.preload = 'none';
                    }
                    attachment.src = mediaUrl;
                    article.appendChild(attachment);
                }
                const time = document.createElement('small');
                time.textContent = new Date(String(message.created_at).replace(' ', 'T')).toLocaleString();
                article.append(name, body, time);
                windowEl.appendChild(article);
                windowEl.scrollTop = windowEl.scrollHeight;
            });
        } catch (error) {
            console.error('Farmer chat refresh failed.', error);
        }
    }
    window.setInterval(poll, 5000);
    const form = document.getElementById('farmerChatForm');
    const recordButton = document.getElementById('recordVoice');
    const voiceStatus = document.getElementById('voiceStatus');
    let recorder = null;
    let voiceStream = null;
    if (form && recordButton && navigator.mediaDevices && navigator.mediaDevices.getUserMedia && window.MediaRecorder) {
        recordButton.addEventListener('click', async function () {
            if (recorder && recorder.state === 'recording') {
                recorder.stop();
                recordButton.disabled = true;
                voiceStatus.textContent = <?= json_encode($language === 'mr' ? 'आवाज जतन होत आहे…' : 'Saving recording…') ?>;
                return;
            }
            try {
                voiceStream = await navigator.mediaDevices.getUserMedia({audio: true});
                const preferredType = ['audio/webm;codecs=opus', 'audio/ogg;codecs=opus', 'audio/mp4'].find(function (type) {
                    return MediaRecorder.isTypeSupported(type);
                });
                recorder = preferredType ? new MediaRecorder(voiceStream, {mimeType: preferredType}) : new MediaRecorder(voiceStream);
                const chunks = [];
                const startedAt = Date.now();
                recorder.addEventListener('dataavailable', function (event) {
                    if (event.data.size) chunks.push(event.data);
                });
                recorder.addEventListener('stop', function () {
                    const blob = new Blob(chunks, {type: recorder.mimeType || 'audio/webm'});
                    const extension = blob.type.indexOf('audio/ogg') === 0 ? 'ogg' : (blob.type.indexOf('audio/mp4') === 0 ? 'm4a' : 'webm');
                    const transfer = new DataTransfer();
                    transfer.items.add(new File([blob], 'farmer-voice.' + extension, {type: blob.type}));
                    document.getElementById('chatAttachment').files = transfer.files;
                    document.getElementById('voiceDuration').value = String(Math.max(1, Math.round((Date.now() - startedAt) / 1000)));
                    voiceStatus.textContent = <?= json_encode($language === 'mr' ? 'आवाज तयार आहे. संदेश पाठवा.' : 'Recording ready. Send the message.') ?>;
                    recordButton.disabled = false;
                    recordButton.textContent = <?= json_encode($language === 'mr' ? '🎙️ आवाज रेकॉर्ड करा' : '🎙️ Record voice note') ?>;
                    voiceStream.getTracks().forEach(function (track) { track.stop(); });
                }, {once: true});
                recorder.start();
                recordButton.textContent = <?= json_encode($language === 'mr' ? '⏹️ रेकॉर्डिंग थांबवा' : '⏹️ Stop recording') ?>;
                voiceStatus.textContent = <?= json_encode($language === 'mr' ? 'रेकॉर्डिंग सुरू आहे (कमाल २ मिनिटे)' : 'Recording (maximum 2 minutes)') ?>;
                window.setTimeout(function () {
                    if (recorder && recorder.state === 'recording') recorder.stop();
                }, 120000);
            } catch (error) {
                voiceStatus.textContent = <?= json_encode($language === 'mr' ? 'मायक्रोफोन उपलब्ध नाही. फाइल निवडा.' : 'Microphone unavailable. Choose an audio file instead.') ?>;
                console.error('Farmer voice recording failed.', error);
            }
        });
        form.addEventListener('submit', function (event) {
            if (recorder && recorder.state === 'recording') {
                event.preventDefault();
                recorder.stop();
                voiceStatus.textContent = <?= json_encode($language === 'mr' ? 'रेकॉर्डिंग थांबले. आता संदेश पुन्हा पाठवा.' : 'Recording stopped. Submit the message again when ready.') ?>;
            }
        });
    } else if (recordButton) {
        recordButton.disabled = true;
        voiceStatus.textContent = <?= json_encode($language === 'mr' ? 'या ब्राउझरमध्ये आवाज रेकॉर्डिंग उपलब्ध नाही.' : 'Voice recording is not supported in this browser.') ?>;
    }
})();
</script>
<?php endif; ?>
<?php farmer_page_end(); ?>
