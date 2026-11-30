<?php
/**
 * admin/manage.php - the catalog manager: every song, album and artist in
 * three Bootstrap tabs, each row with an Edit button and a Delete button.
 *
 * - Edit opens the same form used for adding, in edit mode (add_album.php?id=5).
 * - Albums and artists: Delete posts a small form to admin/delete.php, after a
 *   confirmation popup.
 * - Songs: Edit and Remove use the song pages (add_song.php?id= and
 *   remove_song.php), which have their own confirmation step. The full song
 *   search with paging is on admin/songs.php.
 * - Messages from delete.php and the edit forms are shown at the top
 *   (they travel in $_SESSION['flash'] and are shown once).
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/db.php';
$user = require_user('admin');

// A message left by delete.php or an edit form: show it once, then forget it.
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

// Which tab to open first (?tab=albums). Anything unexpected falls back to songs.
$tab = in_array($_GET['tab'] ?? '', ['songs', 'albums', 'artists'], true) ? $_GET['tab'] : 'songs';

$songs = $pdo->query(
    'SELECT s.song_id, s.song_title, s.song_duration, a.artist_name, al.album_name
     FROM songs s
     JOIN artists a      ON a.artist_id = s.artist_id
     LEFT JOIN albums al ON al.album_id = s.album_id
     ORDER BY a.artist_name, s.song_title'
)->fetchAll();

// The song counts tell the admin why an album or artist can't be deleted yet.
$albums = $pdo->query(
    'SELECT al.album_id, al.album_name, al.release_date, a.artist_name,
            (SELECT COUNT(*) FROM songs s WHERE s.album_id = al.album_id) AS song_count
     FROM albums al
     JOIN artists a ON a.artist_id = al.artist_id
     ORDER BY a.artist_name, al.album_name'
)->fetchAll();

$artists = $pdo->query(
    'SELECT ar.artist_id, ar.artist_name,
            (SELECT COUNT(*) FROM albums al WHERE al.artist_id = ar.artist_id) AS album_count,
            (SELECT COUNT(*) FROM songs s  WHERE s.artist_id  = ar.artist_id) AS song_count
     FROM artists ar
     ORDER BY ar.artist_name'
)->fetchAll();

// Prints the Edit link and the Delete button for one row.
function row_actions(string $type, int $id, string $name): void
{
    $edit = app_url("admin/add_$type.php?id=$id");
    ?>
    <div class="d-flex gap-2 justify-content-end">
        <a class="btn btn-sm btn-outline-secondary" href="<?= escape($edit) ?>"><i class="bi bi-pencil"></i> Edit</a>
        <?php if ($type === 'song'): ?>
            <?php // Songs are removed on their own confirmation page, which also deletes the audio file. ?>
            <a class="btn btn-sm btn-outline-danger" href="<?= escape(app_url("admin/remove_song.php?id=$id")) ?>">
                <i class="bi bi-trash"></i> Remove
            </a>
        <?php else: ?>
        <form method="post" action="<?= escape(app_url('admin/delete.php')) ?>" class="m-0"
              onsubmit="return confirm(<?= escape(json_encode('Delete "' . $name . '"? This cannot be undone.')) ?>);">
            <input type="hidden" name="csrf_token" value="<?= escape(csrf_token()) ?>">
            <input type="hidden" name="type" value="<?= escape($type) ?>">
            <input type="hidden" name="id" value="<?= $id ?>">
            <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i> Delete</button>
        </form>
        <?php endif; ?>
    </div>
    <?php
}

$pageTitle = 'Manage catalog';
require __DIR__ . '/../includes/header.php';
?>
<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="index.php">Admin</a></li>
        <li class="breadcrumb-item active" aria-current="page">Manage catalog</li>
    </ol>
</nav>
<h1 class="h2 mb-4"><i class="bi bi-pencil-square"></i> Manage catalog</h1>

<?php if ($flash): ?>
    <div class="alert alert-<?= escape($flash['type']) ?> alert-dismissible fade show" role="alert">
        <?= escape($flash['message']) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endif; ?>

<?php // Bootstrap tabs: clicking a tab shows its panel; no page reload. ?>
<ul class="nav nav-tabs mb-3" role="tablist">
    <?php foreach (['songs' => count($songs), 'albums' => count($albums), 'artists' => count($artists)] as $name => $count): ?>
        <li class="nav-item" role="presentation">
            <button class="nav-link <?= $tab === $name ? 'active' : '' ?>" data-bs-toggle="tab"
                    data-bs-target="#tab-<?= $name ?>" type="button" role="tab">
                <?= ucfirst($name) ?> <span class="badge text-bg-secondary"><?= $count ?></span>
            </button>
        </li>
    <?php endforeach; ?>
</ul>

<div class="tab-content">
    <?php // ---------- Songs ---------- ?>
    <div class="tab-pane fade <?= $tab === 'songs' ? 'show active' : '' ?>" id="tab-songs" role="tabpanel">
        <a class="btn btn-success btn-sm mb-3" href="add_song.php"><i class="bi bi-plus-lg"></i> Add song</a>
        <a class="btn btn-outline-secondary btn-sm mb-3 ms-1" href="songs.php"><i class="bi bi-search"></i> Search songs</a>
        <?php if (!$songs): ?>
            <div class="alert alert-info">No songs yet.</div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead><tr><th>Title</th><th>Artist</th><th>Album</th><th>Length</th><th></th></tr></thead>
                    <tbody>
                        <?php foreach ($songs as $song): ?>
                            <tr>
                                <td><?= escape($song['song_title']) ?></td>
                                <td><?= escape($song['artist_name']) ?></td>
                                <td><?= escape($song['album_name'] ?? '—') ?></td>
                                <td><?= sprintf('%d:%02d', intdiv($song['song_duration'], 60), $song['song_duration'] % 60) ?></td>
                                <td><?php row_actions('song', $song['song_id'], $song['song_title']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <?php // ---------- Albums ---------- ?>
    <div class="tab-pane fade <?= $tab === 'albums' ? 'show active' : '' ?>" id="tab-albums" role="tabpanel">
        <a class="btn btn-success btn-sm mb-3" href="add_album.php"><i class="bi bi-plus-lg"></i> Add album</a>
        <?php if (!$albums): ?>
            <div class="alert alert-info">No albums yet.</div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead><tr><th>Album</th><th>Artist</th><th>Released</th><th>Songs</th><th></th></tr></thead>
                    <tbody>
                        <?php foreach ($albums as $album): ?>
                            <tr>
                                <td><?= escape($album['album_name']) ?></td>
                                <td><?= escape($album['artist_name']) ?></td>
                                <td><?= escape($album['release_date'] ?? '—') ?></td>
                                <td><?= $album['song_count'] ?></td>
                                <td><?php row_actions('album', $album['album_id'], $album['album_name']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <?php // ---------- Artists ---------- ?>
    <div class="tab-pane fade <?= $tab === 'artists' ? 'show active' : '' ?>" id="tab-artists" role="tabpanel">
        <a class="btn btn-success btn-sm mb-3" href="add_artist.php"><i class="bi bi-plus-lg"></i> Add artist</a>
        <?php if (!$artists): ?>
            <div class="alert alert-info">No artists yet.</div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead><tr><th>Artist</th><th>Albums</th><th>Songs</th><th></th></tr></thead>
                    <tbody>
                        <?php foreach ($artists as $artist): ?>
                            <tr>
                                <td><?= escape($artist['artist_name']) ?></td>
                                <td><?= $artist['album_count'] ?></td>
                                <td><?= $artist['song_count'] ?></td>
                                <td><?php row_actions('artist', $artist['artist_id'], $artist['artist_name']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
