<?php
require dirname(__DIR__) . '/includes/auth.php';
require dirname(__DIR__) . '/includes/song_search.php';
$user = require_user('admin');
$q = song_search_term($_GET['q'] ?? '');
$rows = [];
$totalPages = 1;
$searchPage = 'admin/libraries.php';
if ($q !== '') {
    $params = [];
    $from = ' FROM (
        SELECT user_id, song_id, NULL AS playlist_id FROM favorites
        UNION ALL
        SELECT p.user_id, ps.song_id, p.playlist_id FROM playlists p JOIN playlist_songs ps ON ps.playlist_id=p.playlist_id
    ) m JOIN users u ON u.user_id=m.user_id JOIN contacts ct ON ct.contact_id=u.contact_id
    JOIN songs s ON s.song_id=m.song_id JOIN artists a ON a.artist_id=s.artist_id
    LEFT JOIN albums al ON al.album_id=s.album_id LEFT JOIN genres g ON g.genre_id=s.genre_id
    LEFT JOIN playlists p ON p.playlist_id=m.playlist_id WHERE 1=1' . song_search_condition($q, $params, false);
    $count = $pdo->prepare('SELECT COUNT(*)' . $from);
    $count->execute($params);
    $totalPages = max(1, (int) ceil($count->fetchColumn() / 25));
    $page = min($totalPages, max(1, (int) filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT)));
    $offset = ($page - 1) * 25;
    $stmt = $pdo->prepare('SELECT ct.email, m.user_id, m.playlist_id, p.playlist_name, s.song_title, a.artist_name'
        . $from . " ORDER BY s.song_title, s.song_id, m.user_id, m.playlist_id LIMIT 25 OFFSET $offset");
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
}
$pageTitle = 'Search user libraries';
require dirname(__DIR__) . '/includes/header.php';
?>
<p><a href="index.php#accounts">&larr; Account directory</a></p>
<h1 class="h2">Search user libraries</h1>
<form method="get" class="input-group mb-3" role="search">
    <input type="search" name="q" value="<?= escape($q) ?>" class="form-control" maxlength="100" required
           placeholder="Song, artist, album or genre" aria-label="Search all favorites and playlists">
    <button class="btn btn-success">Search</button>
</form>
<?php if ($rows): ?>
    <?php require dirname(__DIR__) . '/includes/song_pages.php'; ?>
    <div class="table-responsive">
        <table class="table"><thead><tr><th>Song</th><th>Artist</th><th>Account</th><th>Library location</th></tr></thead>
        <tbody><?php foreach ($rows as $row): ?>
            <tr><td><?= escape($row['song_title']) ?></td><td><?= escape($row['artist_name']) ?></td>
                <td><?= escape($row['email']) ?></td>
                <td><a href="user.php?id=<?= (int) $row['user_id'] ?><?= $row['playlist_id'] ? '&amp;playlist=' . (int) $row['playlist_id'] : '' ?>"><?= escape($row['playlist_name'] ?? 'Favorites') ?></a></td></tr>
        <?php endforeach; ?></tbody></table>
    </div>
<?php elseif ($q !== ''): ?><p>No matching library entries.</p><?php endif; ?>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
