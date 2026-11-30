<?php
/**
 * listener/browse.php - lists playable songs in pages, with a Play
 * button on each row. The player bar at the bottom (includes/player.php)
 * plays them. Only listeners can open this page.
 *
 * SEARCH
 * browse.php?q=burna shows only songs whose title, artist, album or genre
 * contains "burna". Each search is saved in the searches table, and the
 * listener's last 5 different searches are shown as buttons.
 */
require dirname(__DIR__) . '/includes/auth.php';
$user = require_user('listener');
require_once dirname(__DIR__) . '/includes/db.php';

// --- Clear recent searches (POST form at the bottom of the search card) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && valid_csrf_token()
    && ($_POST['action'] ?? '') === 'clear_searches') {
    $stmt = $pdo->prepare('DELETE FROM searches WHERE user_id = ?');
    $stmt->execute([$user['user_id']]);
    redirect_to('listener/browse.php');   // Post/Redirect/Get
}

// --- What did they search for? -----------------------------------------
// GET is right for search: the URL can be bookmarked and refreshed.
// mb_substr keeps it inside the VARCHAR(255) column.
require_once dirname(__DIR__) . '/includes/song_search.php';
$q = song_search_term($_GET['q'] ?? '');

// --- Find the songs ---------------------------------------------------------
// LIKE '%burna%' means "contains burna" (not case-sensitive in our database).
[$songs, $page, $totalPages, $totalSongs] = catalog_page($pdo, $q, true);

// --- Save the search -------------------------------------------------------
// Skip it when it is the same as their last search, so refreshing the page
// does not save the same thing again and again.
if ($q !== '') {
    $stmt = $pdo->prepare('SELECT search_query FROM searches WHERE user_id = ? ORDER BY search_id DESC LIMIT 1');
    $stmt->execute([$user['user_id']]);
    if ($stmt->fetchColumn() !== $q) {
        $stmt = $pdo->prepare('INSERT INTO searches (user_id, search_query) VALUES (?, ?)');
        $stmt->execute([$user['user_id'], $q]);
    }
}

// --- Recent searches: last 5 different ones, newest first ----------------
// GROUP BY merges repeats; MAX(search_id) is when each was last searched.
$stmt = $pdo->prepare('SELECT search_query FROM searches WHERE user_id = ?
                       GROUP BY search_query ORDER BY MAX(search_id) DESC LIMIT 5');
$stmt->execute([$user['user_id']]);
$recent = $stmt->fetchAll(PDO::FETCH_COLUMN);

// --- Which songs has this listener hearted? ---------------------------------
// array_flip turns [3, 7] into [3 => 0, 7 => 1], so includes/song_table.php can
// check isset($favoriteIds[$id]) instead of searching the whole list each row.
$stmt = $pdo->prepare('SELECT song_id FROM favorites WHERE user_id = ?');
$stmt->execute([$user['user_id']]);
$favoriteIds = array_flip($stmt->fetchAll(PDO::FETCH_COLUMN));
$returnTo = 'browse';

$pageTitle = 'Browse';
require dirname(__DIR__) . '/includes/header.php';
?>
<h1 class="h2 mb-4"><i class="bi bi-collection-play"></i> Browse music</h1>

<?php // Search box. method="get" puts the search in the URL: browse.php?q=... ?>
<?php $searchPage = 'listener/browse.php'; require dirname(__DIR__) . '/includes/song_search_form.php'; ?>

<?php if ($recent): ?>
    <div class="d-flex flex-wrap align-items-center gap-2 mb-4">
        <span class="small text-body-secondary">Recent:</span>
        <?php foreach ($recent as $term): ?>
            <?php // http_build_query makes a safe link like ?q=burna+boy ?>
            <a href="<?= escape(app_url('listener/browse.php') . '?' . http_build_query(['q' => $term])) ?>"
               class="badge rounded-pill text-bg-secondary text-decoration-none"><?= escape($term) ?></a>
        <?php endforeach; ?>
        <form method="post" action="<?= escape(app_url('listener/browse.php')) ?>" class="d-inline">
            <input type="hidden" name="csrf_token" value="<?= escape(csrf_token()) ?>">
            <input type="hidden" name="action" value="clear_searches">
            <button type="submit" class="btn btn-link btn-sm p-0 text-body-secondary">Clear history</button>
        </form>
    </div>
<?php endif; ?>

<?php if (!$songs && $q !== ''): ?>
    <div class="alert alert-warning">No songs match "<?= escape($q) ?>".</div>
<?php elseif (!$songs): ?>
    <div class="alert alert-info">No songs yet. Ask an admin to add some.</div>
<?php else: ?>
    <?php if ($q !== ''): ?>
        <p class="text-body-secondary"><?= $totalSongs ?> result<?= $totalSongs === 1 ? '' : 's' ?> for "<?= escape($q) ?>"</p>
    <?php endif; ?>
    <?php require dirname(__DIR__) . '/includes/song_pages.php'; ?>
    <?php require dirname(__DIR__) . '/includes/song_table.php'; ?>
<?php endif; ?>

<?php require dirname(__DIR__) . '/includes/player.php'; ?>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
