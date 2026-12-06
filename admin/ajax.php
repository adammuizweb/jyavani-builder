<?php
// /plugins/jyavani-builder/admin/ajax.php — served via frontend route /jvb-builder/
// Clean JSON API (no dashboard HTML) + iframe canvas frame renderer.
declare(strict_types=1);

$pdo = $GLOBALS['pdo'] ?? null;
if (!($pdo instanceof PDO)) {
    jvb_json(['success' => false, 'message' => 'Database not available'], 500);
}
$action = (string)($_GET['action'] ?? '');

// ---------------- iframe canvas frame (GET, HTML document) ----------------
if ($action === 'frame') {
    if (!function_exists('is_logged_in') || !is_logged_in()) {
        http_response_code(401);
        exit('Not logged in');
    }
    $frameUid = function_exists('current_user_id') ? (int)current_user_id() : 0;
    if ($frameUid <= 0 || !function_exists('user_can') || !user_can($pdo, $frameUid, 'plugin.jyavani-builder.workspace.access')) {
        http_response_code(403);
        exit('Insufficient permissions');
    }
    $manageAny = user_can($pdo, $frameUid, 'plugin.jyavani-builder.content.manage-any');
    $postId = (int)($_GET['post_id'] ?? 0);
    $device = in_array($_GET['device'] ?? '', ['desktop', 'tablet', 'mobile'], true) ? $_GET['device'] : 'desktop';

    $post = null;
    if ($postId > 0) {
        $st = $pdo->prepare('SELECT id, title, slug, type, status, content, meta, thumbnail, created_by FROM `posts` WHERE id = ? AND is_deleted = 0 LIMIT 1');
        $st->execute([$postId]);
        $post = $st->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!is_array($post)) {
            http_response_code(404);
            exit('Post not found');
        }
        if (!$manageAny && (int)($post['created_by'] ?? 0) !== $frameUid) {
            http_response_code(403);
            exit('Access denied: you can only edit your own posts');
        }
        if (!jvb_user_can_content_action($pdo, $frameUid, $post, 'update')) {
            http_response_code(403);
            exit('Core content permission denied');
        }
    }
    $layout = $postId > 0 ? (jvb_get_layout($pdo, $postId, 'draft') ?? jvb_empty_layout()) : jvb_empty_layout();
    $layout = jvb_normalize_layout($layout);
    // Unsaved preview payload (posted by this user for this exact post).
    if (isset($_GET['preview_key'])) {
        $previewKey = is_scalar($_GET['preview_key']) ? (string)$_GET['preview_key'] : '';
        $record = preg_match('/\A[a-f0-9]{32}\z/', $previewKey) === 1
            ? ($_SESSION['jvb_frame'][$previewKey] ?? null)
            : null;
        unset($_SESSION['jvb_frame'][$previewKey]);
        if (!is_array($record) || ($record['schema'] ?? null) !== 1
            || (int)($record['uid'] ?? 0) !== $frameUid
            || (int)($record['post_id'] ?? 0) !== $postId
            || (int)($record['created_at'] ?? 0) < time() - 300) {
            http_response_code(404);
            exit('Preview expired');
        }
        $layout = jvb_normalize_layout($record['layout'] ?? null);
    }

    $html = jvb_render_layout($pdo, $layout, is_array($post) ? $post : [], ['canvas' => true]);
    $tokens = jvb_get_tokens($pdo);
    $tokensJson = json_encode($tokens, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('X-Robots-Tag: noindex, nofollow');

    $postType = (string)($post['type'] ?? 'theme');
    $context_for_layout = match ($postType) {
        'article' => 'single.post',
        'page' => 'single.page',
        default => 'theme',
    };
    $layout_full_width = $postType === 'theme';
    $enable_sidebar = in_array($postType, ['article', 'page'], true);
    $meta = is_array($post['meta'] ?? null) ? $post['meta'] : json_decode((string)($post['meta'] ?? ''), true);
    if (is_array($meta)) {
        if (array_key_exists('layout_full_width', $meta)) $layout_full_width = (bool)$meta['layout_full_width'];
        if (array_key_exists('enable_sidebar', $meta)) $enable_sidebar = (bool)$meta['enable_sidebar'];
    }
    $page_title = (string)($post['title'] ?? 'Jy Builder Preview');
    $layout_data = ['jvb_frame_preview' => true];
    $GLOBALS['robots_meta'] = 'noindex,nofollow';
    $frameSlot = str_contains($context_for_layout, '.') ? $context_for_layout : 'main.' . $context_for_layout;
    $frameIcons = json_encode(jvb_ui_icons_js(['settings', 'arrow-up', 'arrow-down', 'copy', 'bookmark', 'x', 'rows-3', 'plus', 'chevron-left', 'chevron-right']), JSON_UNESCAPED_SLASHES);

    add_filter('layout_slot_html', static function (string $slotHtml, string $slot) use ($html, $frameSlot): string {
        return $slot === $frameSlot ? $html : $slotHtml;
    }, PHP_INT_MAX);
    add_action('jy_head', static function () use ($device): void { ?>
<link rel="stylesheet" href="<?= htmlspecialchars(jvb_asset_url('frontend.css'), ENT_QUOTES) ?>">
<link rel="stylesheet" href="<?= htmlspecialchars(jvb_asset_url('frame.css'), ENT_QUOTES) ?>">
<link rel="stylesheet" href="/static/vendor/swiper/swiper-bundle.min.css">
<script src="/static/vendor/swiper/swiper-bundle.min.js"></script>
<style>
html.jvb-frame-document body > :not(#site-main):not(script) {
  opacity: .34 !important; filter: grayscale(.72) saturate(.24) !important;
  pointer-events: none !important; user-select: none !important; cursor: default !important;
}
html.jvb-frame-document body > :not(#site-main):not(script) * {
  pointer-events: none !important; cursor: default !important;
}
</style>
<script>
document.documentElement.classList.add('jvb-frame-document');
document.addEventListener('DOMContentLoaded', function () {
  Array.from(document.body.children).forEach(function (element) {
    if (element.id !== 'site-main' && element.tagName !== 'SCRIPT') element.inert = true;
  });
});
document.addEventListener('click', function (event) { if (!event.target.closest('#site-main')) { event.preventDefault(); event.stopImmediatePropagation(); } }, true);
document.addEventListener('auxclick', function (event) { if (!event.target.closest('#site-main')) { event.preventDefault(); event.stopImmediatePropagation(); } }, true);
document.addEventListener('submit', function (event) { event.preventDefault(); event.stopImmediatePropagation(); }, true);
</script>
<?php }, PHP_INT_MAX);
    add_action('jy_footer', static function () use ($postId, $device, $tokensJson, $frameIcons): void { ?>
<script>window.JVB_FRAME = { postId: <?= $postId ?>, device: <?= json_encode($device) ?>, tokens: <?= $tokensJson ?>, icons: <?= $frameIcons ?> };</script>
<script src="<?= htmlspecialchars(jvb_asset_url('frontend.js'), ENT_QUOTES) ?>"></script>
<script src="<?= htmlspecialchars(jvb_asset_url('frame.js'), ENT_QUOTES) ?>"></script>
<?php }, PHP_INT_MAX);

    $layoutPath = dirname(PLUGIN_PATH) . '/app/layout.php';
    if (!is_file($layoutPath)) {
        http_response_code(500);
        exit('Public layout unavailable');
    }
    require $layoutPath;
    exit;
}

// ---------------- JSON API (POST) ----------------

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    jvb_json(['success' => false, 'message' => 'POST required'], 405);
}
$me = jvb_require_editorial($pdo);
if (!jvb_csrf_ok()) {
    jvb_json(['success' => false, 'message' => 'Invalid CSRF token'], 403);
}
$in = jvb_input();
$action = (string)($in['action'] ?? '');
$uid = $me['uid'];
$role = $me['role'] ?? 'editor';
$manageAny = ($me['manage_any'] ?? false) === true;
$normalizeInputLayout = static function ($raw): array {
    if (!jvb_layout_activity_is_valid($raw)) {
        jvb_json(['success' => false, 'message' => 'Invalid node activity value'], 400);
    }
    return jvb_normalize_layout($raw);
};

$getPost = static function (int $postId) use ($pdo, $uid, $manageAny): ?array {
    if ($postId <= 0) return null;
    $st = $pdo->prepare('SELECT id, title, slug, type, status, created_by FROM `posts` WHERE id = ? AND is_deleted = 0 LIMIT 1');
    $st->execute([$postId]);
    $r = $st->fetch(PDO::FETCH_ASSOC);
    if (!is_array($r)) return null;
    if (!$manageAny && (int)($r['created_by'] ?? 0) !== $uid) {
        jvb_json(['success' => false, 'message' => 'Access denied: you can only edit your own posts'], 403);
    }
    jvb_require_content_action($pdo, $uid, $r, 'update');
    return $r;
};

// Frame preview stash: parent posts layout, gets a key, then loads frame with it (avoids long URLs)
if ($action === 'frame_stash') {
    $layout = $normalizeInputLayout($in['layout'] ?? null);
    $postId = (int)($in['post_id'] ?? 0);
    $post = $postId > 0 ? $getPost($postId) : ['type' => (string)($in['post_type'] ?? 'theme'), 'created_by' => $uid];
    if (jvb_layout_has_restricted_elements($layout) && !jvb_user_can_restricted_elements($pdo, $uid, $post)) jvb_json(['success' => false, 'message' => 'Restricted builder element'], 403);
    $key = bin2hex(random_bytes(16));
    if (!isset($_SESSION['jvb_frame']) || !is_array($_SESSION['jvb_frame'])) $_SESSION['jvb_frame'] = [];
    foreach ($_SESSION['jvb_frame'] as $storedKey => $record) {
        if (!is_array($record) || (int)($record['created_at'] ?? 0) < time() - 300) unset($_SESSION['jvb_frame'][$storedKey]);
    }
    while (count($_SESSION['jvb_frame']) >= 8) array_shift($_SESSION['jvb_frame']);
    $_SESSION['jvb_frame'][$key] = [
        'schema' => 1,
        'uid' => $uid,
        'post_id' => $postId,
        'created_at' => time(),
        'layout' => json_encode($layout, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    ];
    jvb_json(['success' => true, 'key' => $key]);
}

switch ($action) {
    case 'load': {
        $post = $getPost((int)($in['post_id'] ?? 0));
        if ($post === null) jvb_json(['success' => false, 'message' => 'Post not found'], 404);
        $row = jvb_get_layout_row($pdo, (int)$post['id']);
        $layout = jvb_empty_layout();
        $status = 'none';
        $dirty = false;
        $imported = false;
        if ($row !== null) {
            $status = (string)$row['status'];
            if (!empty($row['draft_json'])) {
                $layout = jvb_normalize_layout($row['draft_json']);
                $dirty = true;
            } elseif (!empty($row['published_json'])) {
                $layout = jvb_normalize_layout($row['published_json']);
            }
        } else {
            // No builder layout — import from existing post content
            $st = $pdo->prepare('SELECT content FROM `posts` WHERE id = ? AND is_deleted = 0 LIMIT 1');
            $st->execute([(int)$post['id']]);
            $content = (string)$st->fetchColumn();
            if (trim($content) !== '') {
                $layout = jvb_html_to_layout($content);
                if (!empty($layout['sections'])) { $imported = true; $dirty = true; }
            }
        }
        jvb_json([
            'success' => true,
            'post' => $post,
            'layout' => $layout,
            'status' => $status,
            'has_draft' => $dirty,
            'imported' => $imported,
            'published_at' => $row['published_at'] ?? null,
            'revisions' => count(jvb_get_revisions($pdo, (int)$post['id'])),
        ]);
    }

    case 'save_draft': {
        $postId = (int)($in['post_id'] ?? 0);
        $layout = $normalizeInputLayout($in['layout'] ?? null);
        $newPost = $postId <= 0;
        $ownsTransaction = $newPost && !$pdo->inTransaction();
        // Standalone mode: create post on first save
        if ($newPost) {
            $postType = in_array($in['post_type'] ?? '', ['page', 'article', 'theme'], true) ? $in['post_type'] : 'theme';
            $title = trim((string)($in['title'] ?? ''));
            if ($title === '') $title = 'Untitled ' . ucfirst($postType);
            jvb_require_content_action($pdo, $uid, ['type' => $postType, 'created_by' => $uid], 'create');
            if (jvb_layout_has_restricted_elements($layout) && !jvb_user_can_restricted_elements($pdo, $uid, ['type' => $postType, 'created_by' => $uid])) jvb_json(['success' => false, 'message' => 'Restricted builder element'], 403);
        }
        try {
            if ($ownsTransaction) $pdo->beginTransaction();
            if ($newPost) {
                $slug = strtolower(preg_replace('/[^a-z0-9]+/i', '-', $title));
                $slug = trim($slug, '-') ?: 'untitled-' . bin2hex(random_bytes(3));
                $baseSlug = $slug; $si = 1;
                while (true) {
                    $chk = $pdo->prepare('SELECT id FROM posts WHERE slug = ? AND is_deleted = 0 LIMIT 1');
                    $chk->execute([$slug]);
                    if (!$chk->fetchColumn()) break;
                    $slug = $baseSlug . '-' . (++$si);
                }
                $pdo->prepare('INSERT INTO posts (title, slug, type, status, content, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())')
                    ->execute([$title, $slug, $postType, 'draft', '', $uid]);
                $postId = (int)$pdo->lastInsertId();
                $post = ['id' => $postId, 'title' => $title, 'slug' => $slug, 'type' => $postType, 'status' => 'draft', 'created_by' => $uid];
            } else {
                $post = $getPost($postId);
                if ($post === null) jvb_json(['success' => false, 'message' => 'Post not found'], 404);
            }
            if (jvb_layout_has_restricted_elements($layout) && !jvb_user_can_restricted_elements($pdo, $uid, $post)) jvb_json(['success' => false, 'message' => 'Restricted builder element'], 403);
            jvb_save_draft($pdo, (int)$post['id'], $layout, $uid);
            if ($ownsTransaction) $pdo->commit();
            jvb_json(['success' => true, 'post_id' => (int)$post['id'], 'saved_at' => date('Y-m-d H:i:s')]);
        } catch (Throwable $error) {
            if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
            error_log('[jyavani-builder] Draft save failed: ' . $error->getMessage());
            $validationError = $error instanceof RuntimeException
                && str_starts_with($error->getMessage(), 'A selected Content Preset');
            jvb_json([
                'success' => false,
                'message' => $validationError ? $error->getMessage() : 'Draft save failed',
            ], $validationError ? 422 : 500);
        }
    }

    case 'publish': {
        $postId = (int)($in['post_id'] ?? 0);
        $newPost = $postId <= 0;
        $ownsTransaction = $newPost && !$pdo->inTransaction();
        // Standalone mode: create post first if needed
        if ($newPost) {
            $postType = in_array($in['post_type'] ?? '', ['page', 'article', 'theme'], true) ? $in['post_type'] : 'theme';
            $title = trim((string)($in['title'] ?? ''));
            if ($title === '') $title = 'Untitled ' . ucfirst($postType);
            jvb_require_content_action($pdo, $uid, ['type' => $postType, 'created_by' => $uid], 'create');
            jvb_require_content_action($pdo, $uid, ['type' => $postType, 'created_by' => $uid], 'publish');
            if (!isset($in['layout'])) jvb_json(['success' => false, 'message' => 'Layout required'], 400);
            $newLayout = $normalizeInputLayout($in['layout']);
            if (jvb_layout_has_restricted_elements($newLayout) && !jvb_user_can_restricted_elements($pdo, $uid, ['type' => $postType, 'created_by' => $uid])) jvb_json(['success' => false, 'message' => 'Restricted builder element'], 403);
        } else {
            $post = $getPost($postId);
            if ($post === null) jvb_json(['success' => false, 'message' => 'Post not found'], 404);
            jvb_require_content_action($pdo, $uid, $post, 'publish');
        }
        try {
            if ($ownsTransaction) $pdo->beginTransaction();
            if ($newPost) {
                $slug = strtolower(preg_replace('/[^a-z0-9]+/i', '-', $title));
                $slug = trim($slug, '-') ?: 'untitled-' . bin2hex(random_bytes(3));
                $baseSlug = $slug; $si = 1;
                while (true) {
                    $chk = $pdo->prepare('SELECT id FROM posts WHERE slug = ? AND is_deleted = 0 LIMIT 1');
                    $chk->execute([$slug]);
                    if (!$chk->fetchColumn()) break;
                    $slug = $baseSlug . '-' . (++$si);
                }
                $pdo->prepare('INSERT INTO posts (title, slug, type, status, content, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())')
                    ->execute([$title, $slug, $postType, 'draft', '', $uid]);
                $postId = (int)$pdo->lastInsertId();
                $post = ['id' => $postId, 'title' => $title, 'slug' => $slug, 'type' => $postType, 'status' => 'draft', 'created_by' => $uid];
            }
            // Publish current editor state if provided, else stored draft.
            if (isset($in['layout'])) {
                $layout = $normalizeInputLayout($in['layout']);
                if (jvb_layout_has_restricted_elements($layout) && !jvb_user_can_restricted_elements($pdo, $uid, $post)) jvb_json(['success' => false, 'message' => 'Restricted builder element'], 403);
                jvb_save_draft($pdo, (int)$post['id'], $layout, $uid);
            }
            $storedDraft = jvb_get_layout($pdo, (int)$post['id'], 'draft');
            if ($storedDraft !== null && jvb_layout_has_restricted_elements($storedDraft)
                && !jvb_user_can_restricted_elements($pdo, $uid, $post)) {
                jvb_json(['success' => false, 'message' => 'Restricted builder element'], 403);
            }
            if (!jvb_publish($pdo, (int)$post['id'], $uid)) {
                throw new UnexpectedValueException('Nothing to publish (empty draft)');
            }
            // Sync rendered HTML to posts.content for fallback (plugin uninstalled).
            $pubLayout = jvb_get_layout($pdo, (int)$post['id'], 'published');
            if ($pubLayout !== null) {
                $rendered = jvb_render_layout($pdo, $pubLayout, $post, ['inline_css' => true]);
                $jsFile = dirname(__DIR__) . '/assets/frontend.js';
                if (is_file($jsFile)) $rendered .= '<script>' . file_get_contents($jsFile) . '</script>';
                $pdo->prepare('UPDATE `posts` SET content = ? WHERE id = ?')->execute([$rendered, (int)$post['id']]);
            }
            if ($ownsTransaction) $pdo->commit();
            jvb_json(['success' => true, 'post_id' => (int)$post['id'], 'published_at' => date('Y-m-d H:i:s')]);
        } catch (Throwable $error) {
            if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
            error_log('[jyavani-builder] Publish failed: ' . $error->getMessage());
            $emptyDraft = $error instanceof UnexpectedValueException && $error->getMessage() === 'Nothing to publish (empty draft)';
            $validationError = $error instanceof RuntimeException
                && str_starts_with($error->getMessage(), 'A selected Content Preset');
            $message = ($emptyDraft || $validationError) ? $error->getMessage() : 'Publish failed';
            jvb_json(['success' => false, 'message' => $message], $emptyDraft ? 400 : ($validationError ? 422 : 500));
        }
    }

    case 'post_settings': {
        $post = $getPost((int)($in['post_id'] ?? 0));
        if ($post === null) jvb_json(['success' => false, 'message' => 'Post not found'], 404);
        $sets = []; $vals = [];
        if (isset($in['title'])) {
            $t = trim((string)$in['title']);
            if ($t !== '') { $sets[] = 'title = ?'; $vals[] = $t; }
        }
        if (isset($in['type']) && in_array($in['type'], ['page', 'article', 'theme'], true)) {
            $targetPost = ['type' => $in['type'], 'created_by' => (int)$post['created_by']];
            jvb_require_content_action($pdo, $uid, $targetPost, 'create');
            $storedLayout = jvb_get_layout($pdo, (int)$post['id'], 'draft') ?? jvb_get_layout($pdo, (int)$post['id'], 'published');
            if ($storedLayout !== null && jvb_layout_has_restricted_elements($storedLayout)
                && !jvb_user_can_restricted_elements($pdo, $uid, $targetPost)) {
                jvb_json(['success' => false, 'message' => 'Restricted builder element'], 403);
            }
            $sets[] = 'type = ?'; $vals[] = $in['type'];
        }
        if (isset($in['status']) && in_array($in['status'], ['draft', 'published', 'private'], true)) {
            if ($in['status'] !== 'draft') jvb_require_content_action($pdo, $uid, $post, 'publish');
            $sets[] = 'status = ?'; $vals[] = $in['status'];
        }
        if (isset($in['created_by']) && $manageAny) {
            jvb_require_content_action($pdo, $uid, $post, 'change_owner');
            $cb = (int)$in['created_by'];
            if ($cb > 0) { $sets[] = 'created_by = ?'; $vals[] = $cb; }
        }
        if (!$sets) jvb_json(['success' => false, 'message' => 'Nothing to update'], 400);
        $vals[] = (int)$post['id'];
        $pdo->prepare('UPDATE `posts` SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute($vals);
        jvb_json(['success' => true]);
    }

    case 'unpublish': {
        $post = $getPost((int)($in['post_id'] ?? 0));
        if ($post === null) jvb_json(['success' => false, 'message' => 'Post not found'], 404);
        jvb_require_content_action($pdo, $uid, $post, 'publish');
        jvb_unpublish($pdo, (int)$post['id']);
        jvb_json(['success' => true]);
    }

    case 'discard_draft': {
        $post = $getPost((int)($in['post_id'] ?? 0));
        if ($post === null) jvb_json(['success' => false, 'message' => 'Post not found'], 404);
        $row = jvb_get_layout_row($pdo, (int)$post['id']);
        if ($row !== null && !empty($row['published_json'])) {
            $pdo->prepare('UPDATE `jvb_layouts` SET draft_json = published_json WHERE post_id = ?')->execute([(int)$post['id']]);
        }
        jvb_json(['success' => true]);
    }

    case 'revisions': {
        $post = $getPost((int)($in['post_id'] ?? 0));
        if ($post === null) jvb_json(['success' => false, 'message' => 'Post not found'], 404);
        $revs = jvb_get_revisions($pdo, (int)$post['id']);
        $out = array_map(static function ($r) {
            $layout = jvb_normalize_layout($r['layout_json']);
            $n = 0;
            foreach ($layout['sections'] as $sec) foreach ((array)($sec['columns'] ?? []) as $c) $n += count((array)($c['elements'] ?? []));
            return [
                'id' => (int)$r['id'],
                'note' => $r['note'],
                'author' => $r['author_name'] ?? '',
                'created_at' => $r['created_at'],
                'sections' => count($layout['sections']),
                'elements' => $n,
            ];
        }, $revs);
        jvb_json(['success' => true, 'revisions' => $out]);
    }

    case 'restore_revision': {
        $revisionId = (int)($in['revision_id'] ?? 0);
        $revisionStmt = $pdo->prepare('SELECT post_id FROM jvb_revisions WHERE id = ? LIMIT 1');
        $revisionStmt->execute([$revisionId]);
        $revisionPostId = (int)$revisionStmt->fetchColumn();
        if ($revisionPostId <= 0 || $getPost($revisionPostId) === null) jvb_json(['success' => false, 'message' => 'Revision not found'], 404);
        $revisionLayoutStmt = $pdo->prepare('SELECT layout_json FROM jvb_revisions WHERE id = ? LIMIT 1');
        $revisionLayoutStmt->execute([$revisionId]);
        $revisionLayout = jvb_normalize_layout((string)$revisionLayoutStmt->fetchColumn());
        $revisionPost = $getPost($revisionPostId);
        if (jvb_layout_has_restricted_elements($revisionLayout) && !jvb_user_can_restricted_elements($pdo, $uid, $revisionPost)) {
            jvb_json(['success' => false, 'message' => 'Restricted builder element'], 403);
        }
        try {
            $postId = jvb_restore_revision($pdo, $revisionId, $uid);
        } catch (RuntimeException $error) {
            if (!str_starts_with($error->getMessage(), 'A selected Content Preset')) throw $error;
            jvb_json(['success' => false, 'message' => $error->getMessage()], 422);
        }
        if ($postId === null) jvb_json(['success' => false, 'message' => 'Revision not found'], 404);
        $layout = jvb_get_layout($pdo, $postId, 'draft') ?? jvb_empty_layout();
        jvb_json(['success' => true, 'layout' => $layout]);
    }

    case 'render': {
        // Server-render an arbitrary layout (used for canvas refresh & template preview)
        $layout = $normalizeInputLayout($in['layout'] ?? null);
        if (jvb_layout_has_restricted_elements($layout) && !jvb_user_can_restricted_elements($pdo, $uid)) jvb_json(['success' => false, 'message' => 'Restricted builder element'], 403);
        $html = jvb_render_layout($pdo, $layout, [], ['canvas' => true]);
        jvb_json(['success' => true, 'html' => $html]);
    }

    case 'presets_search': {
        $query = is_string($in['query'] ?? null) ? $in['query'] : '';
        $currentId = filter_var($in['current_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $includeIds = $currentId === false ? [] : [(int)$currentId];
        jvb_json(['success' => true, 'presets' => jvb_published_presets($pdo, $query, 100, $includeIds)]);
    }

    case 'presets_resolve': {
        $slugs = $in['slugs'] ?? [];
        if (!is_array($slugs) || count($slugs) > 200) jvb_json(['success' => false, 'message' => 'Invalid Content Preset list'], 400);
        try {
            $presets = jvb_published_presets_by_slugs($pdo, $slugs);
        } catch (InvalidArgumentException $error) {
            jvb_json(['success' => false, 'message' => $error->getMessage()], 400);
        }
        jvb_json(['success' => true, 'presets' => $presets]);
    }

    case 'elements': {
        $types = jvb_element_types();
        $out = [];
        foreach ($types as $typeKey => $def) {
            if (!empty($def['admin']) && !jvb_user_can_restricted_elements($pdo, $uid)) continue;
            $def['type'] = $typeKey;
            $out[] = $def;
        }
        // Forms for the form picker (if Form Builder active)
        $forms = [];
        if (function_exists('fb_accessible_forms')) {
            foreach (fb_accessible_forms($pdo, "status = 'active'") as $f) {
                $forms[] = ['id' => (int)$f['id'], 'title' => $f['title'], 'slug' => $f['slug']];
            }
        }
        // Categories for posts element
        $cats = [];
        try {
            $cats = $pdo->query("SELECT slug, name FROM `categories` WHERE is_deleted = 0 ORDER BY name")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {}
        $currentPresetIds = [];
        $elementsPostId = filter_var($in['post_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($elementsPostId !== false) {
            $elementsPost = $getPost((int)$elementsPostId);
            if ($elementsPost !== null) {
                $currentLayout = jvb_get_layout($pdo, (int)$elementsPost['id'], 'draft')
                    ?? jvb_get_layout($pdo, (int)$elementsPost['id'], 'published');
                if ($currentLayout !== null) $currentPresetIds = jvb_layout_preset_ids($currentLayout);
            }
        }
        $presets = jvb_published_presets($pdo, '', 100, $currentPresetIds);
        // Icon SVG bodies for palette + icon picker
        $iconSvgs = [];
        foreach (jvb_available_icons() as $iconName) {
            $iconSvgs[$iconName] = jvb_lucide($iconName, 20);
        }
        jvb_json([
            'success' => true,
            'elements' => $out,
            'icons' => jvb_available_icons(),
            'icon_svgs' => $iconSvgs,
            'icon_packs' => jvb_icon_pack_catalog(),
            'ui_icons' => jvb_ui_icons_js(['x', 'trash-2', 'copy', 'pen', 'plus', 'grip-vertical', 'chevron-left', 'chevron-right', 'rows-3', 'align-left', 'align-center', 'align-right', 'align-justify', 'monitor', 'tablet', 'smartphone']),
            'tokens' => jvb_get_tokens($pdo),
            'forms' => $forms,
            'categories' => $cats,
            'presets' => $presets,
            'role' => $me['role'],
        ]);
    }

    case 'tokens_save': {
        $canManageSite = user_can($pdo, $uid, 'plugin.jyavani-builder.site-settings.manage');
        if (!$canManageSite) jvb_json(['success' => false, 'message' => 'Access denied'], 403);
        $tokens = $in['tokens'] ?? null;
        if (!is_array($tokens)) jvb_json(['success' => false, 'message' => 'Invalid tokens'], 400);
        jvb_save_tokens($pdo, $tokens);
        jvb_json(['success' => true, 'tokens' => jvb_get_tokens($pdo)]);
    }

    case 'templates_list': {
        jvb_json(['success' => true, 'templates' => jvb_list_templates($pdo)]);
    }

    case 'template_get': {
        $tpl = jvb_get_template($pdo, (int)($in['template_id'] ?? 0));
        if ($tpl === null) jvb_json(['success' => false, 'message' => 'Template not found'], 404);
        $templateLayout = jvb_normalize_template_layout((string)$tpl['layout_json'], (string)$tpl['type']);
        if (jvb_layout_has_restricted_elements($templateLayout) && !jvb_user_can_restricted_elements($pdo, $uid)) jvb_json(['success' => false, 'message' => 'Template not found'], 404);
        jvb_json(['success' => true, 'template' => [
            'id' => (int)$tpl['id'],
            'title' => $tpl['title'],
            'type' => $tpl['type'],
            'layout' => $templateLayout,
        ]]);
    }

    case 'template_save': {
        $title = trim((string)($in['title'] ?? ''));
        $type = in_array($in['type'] ?? '', ['section', 'page'], true) ? $in['type'] : 'section';
        $layout = $in['layout'] ?? null;
        if ($title === '' || !is_array($layout)) jvb_json(['success' => false, 'message' => 'Title and layout required'], 400);
        if (!jvb_layout_activity_is_valid($layout)) jvb_json(['success' => false, 'message' => 'Invalid node activity value'], 400);
        $layout = jvb_normalize_template_layout($layout, $type);
        if (jvb_layout_has_restricted_elements($layout) && !jvb_user_can_restricted_elements($pdo, $uid)) jvb_json(['success' => false, 'message' => 'Restricted builder element'], 403);
        $templateId = isset($in['template_id']) ? (int)$in['template_id'] : null;
        if ($templateId !== null && $templateId > 0) {
            $existing = jvb_get_template($pdo, $templateId);
            if ($existing === null || !empty($existing['is_starter'])) jvb_json(['success' => false, 'message' => 'Template not found'], 404);
            if (!$manageAny && (int)($existing['created_by'] ?? 0) !== $uid) jvb_json(['success' => false, 'message' => 'Access denied'], 403);
        }
        try {
            $id = jvb_save_template($pdo, $title, $type, $layout, $uid, $templateId);
        } catch (RuntimeException $error) {
            if (!str_starts_with($error->getMessage(), 'A selected Content Preset')) throw $error;
            jvb_json(['success' => false, 'message' => $error->getMessage()], 422);
        }
        jvb_json(['success' => true, 'template_id' => $id]);
    }

    case 'template_delete': {
        $templateId = (int)($in['template_id'] ?? 0);
        $existing = jvb_get_template($pdo, $templateId);
        if ($existing === null || !empty($existing['is_starter'])) jvb_json(['success' => false, 'message' => 'Template not found'], 404);
        if (!$manageAny && (int)($existing['created_by'] ?? 0) !== $uid) jvb_json(['success' => false, 'message' => 'Access denied'], 403);
        jvb_delete_template($pdo, $templateId);
        jvb_json(['success' => true]);
    }

    default:
        jvb_json(['success' => false, 'message' => 'Unknown action'], 400);
}
