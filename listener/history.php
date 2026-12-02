<?php
/**
 * listener/history.php - "Recently played": the last 20 different songs this
 * listener played, newest first. Plays are saved by listener/record_play.php.
 */
require dirname(__DIR__) . '/includes/auth.php';
$user = require_user('listener');
require_once dirname(__DIR__) . '/includes/db.php';

// listening_history has one row per play, so a song can be in it many times.
// The inner query (h) keeps one row per song, with its newest play.
// history_id always goes up, so the biggest one is the latest play.
$stmt = $pdo->prepare(
    'SELECT s.song_id, s.song_title, s.song_duration, s.audio_file,
            a.artist_name, al.album_name
     FROM (SELECT song_id, MAX(history_id) AS last_play
           FROM listening_history
           WHERE user_id = ?
           GROUP BY song_id) h
     JOIN songs s        ON s.song_id   = h.song_id
     JOIN artists a      ON a.artist_id = s.artist_id
     LEFT JOIN albums al ON al.album_id = s.album_id
     WHERE s.audio_file IS NOT NULL
     ORDER BY h.last_play DESC
     LIMIT 20'
);
$stmt->execute([$user['user_id']]);
$songs = $stmt->fetchAll();

// includes/song_table.php needs these two for the heart buttons.
// Without JavaScript, pressing a heart here goes to the Browse page.
$stmt = $pdo->prepare('SELECT song_id FROM favorites WHERE user_id = ?');
$stmt->execute([$user['user_id']]);
$favoriteIds = array_flip($stmt->fetchAll(PDO::FETCH_COLUMN));
$returnTo = 'browse';

$pageTitle = 'Recently played';
require dirname(__DIR__) . '/includes/header.php';
?>
<h1 class="h2 mb-4"><i class="bi bi-clock-history"></i> Recently played</h1>

<?php if (!$songs): ?>
    <div class="alert alert-info">
        Nothing played yet. Pick a song on the
        <a href="<?= escape(app_url('listener/browse.php')) ?>" class="alert-link">Browse</a> page.
    </div>
<?php else: ?>
    <?php require dirname(__DIR__) . '/includes/song_table.php'; ?>
<?php endif; ?>

<?php require dirname(__DIR__) . '/includes/player.php'; ?>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
