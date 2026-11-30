<?php
// Search the full catalog, including entries without a playable file.
require dirname(__DIR__) . '/includes/auth.php';
$user = require_user('admin');
require_once dirname(__DIR__) . '/includes/song_search.php';
$q = song_search_term($_GET['q'] ?? '');
[$songs, $page, $totalPages] = catalog_page($pdo, $q, false);
$pageTitle = 'Manage songs';
$searchPage = 'admin/songs.php';
require dirname(__DIR__) . '/includes/header.php';
?>
<p><a href="index.php">&larr; Admin dashboard</a></p>
<div class="d-flex align-items-baseline justify-content-between mb-3">
    <h1 class="h2">Manage songs</h1>
    <a class="btn btn-success" href="add_song.php">Add song</a>
</div>
<?php require dirname(__DIR__) . '/includes/song_search_form.php'; ?>
<?php if (!$songs): ?>
    <p class="alert alert-info"><?= $q === '' ? 'No songs yet.' : 'No songs match your search.' ?></p>
<?php else: ?>
    <?php require dirname(__DIR__) . '/includes/song_pages.php'; ?>
    <div class="table-responsive">
        <table class="table table-hover align-middle">
            <thead><tr><th>Title</th><th>Artist</th><th>Album</th><th>Genre</th><th>Actions</th></tr></thead>
            <tbody>
            <?php foreach ($songs as $song): ?>
                <tr>
                    <th scope="row"><?= escape($song['song_title']) ?></th>
                    <td><?= escape($song['artist_name']) ?></td>
                    <td><?= escape($song['album_name'] ?? '—') ?></td>
                    <td><?= escape($song['genre_name'] ?? '—') ?></td>
                    <td>
                        <a href="add_song.php?id=<?= (int) $song['song_id'] ?>">Edit</a>
                        <a class="ms-2 text-danger" href="remove_song.php?id=<?= (int) $song['song_id'] ?>">Remove</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
