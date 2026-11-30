<?php
require dirname(__DIR__) . '/includes/auth.php';
require dirname(__DIR__) . '/includes/playlist_changes.php';
$user = require_user('admin');
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: 0;
$post = $_SERVER['REQUEST_METHOD'] === 'POST';
if ($post) {
    if (!valid_csrf_token()) {
        http_response_code(403);
        exit('Refresh the page and try again.');
    }
    $pdo->beginTransaction();
    // Use the same lock order as account deletion, including for simultaneous demotions.
    $admins = $pdo->query("SELECT u.user_id FROM users u JOIN roles r ON r.role_id=u.role_id
        WHERE r.role_type='admin' ORDER BY u.user_id FOR UPDATE")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array($user['user_id'], $admins)) {
        http_response_code(403);
        exit('Administrator access required.');
    }
}
$lookup = $pdo->prepare('SELECT u.user_id, ct.first_name, ct.last_name, ct.email, cr.username, r.role_type
    FROM users u JOIN contacts ct ON ct.contact_id=u.contact_id JOIN roles r ON r.role_id=u.role_id
    LEFT JOIN credentials cr ON cr.user_id=u.user_id WHERE u.user_id=?' . ($post ? ' FOR UPDATE' : ''));
$lookup->execute([$id]);
$account = $lookup->fetch();
if (!$account) {
    http_response_code(404);
    exit('Account not found.');
}
$playlistId = filter_input(INPUT_GET, 'playlist', FILTER_VALIDATE_INT) ?: 0;
if ($post) {
    $action = $_POST['action'] ?? '';
    if ($action === 'role') {
        $role = $_POST['role'] ?? '';
        if (!in_array($role, ['admin', 'listener'], true)) {
            http_response_code(400);
            exit('Choose a valid role.');
        }
        if (($_POST['previous_role'] ?? '') !== $account['role_type']) {
            http_response_code(409);
            exit('The role changed. Reload the account before saving.');
        }
        if ($role === 'listener' && $account['role_type'] === 'admin' && count($admins) === 1) {
            http_response_code(409);
            exit('The last administrator must keep admin access.');
        }
        $pdo->prepare('UPDATE users SET role_id=(SELECT role_id FROM roles WHERE role_type=?) WHERE user_id=?')
            ->execute([$role, $id]);
    } elseif ($action === 'save_favorite' || $action === 'remove_favorite') {
        $song = filter_input(INPUT_POST, 'song_id', FILTER_VALIDATE_INT) ?: 0;
        if ($action === 'save_favorite') {
            $check = $pdo->prepare('SELECT song_id FROM songs WHERE song_id=? AND audio_file IS NOT NULL FOR UPDATE');
            $check->execute([$song]);
            if (!$check->fetchColumn()) {
                http_response_code(404);
                exit('Playable song not found.');
            }
            $sql = 'INSERT INTO favorites (user_id,song_id) VALUES (?,?) ON DUPLICATE KEY UPDATE song_id=VALUES(song_id)';
        } else {
            $sql = 'DELETE FROM favorites WHERE user_id=? AND song_id=?';
        }
        $pdo->prepare($sql)->execute([$id, $song]);
    } else {
        if ($action === 'delete' && ($_POST['confirm'] ?? '') !== 'yes') {
            http_response_code(400);
            exit('Confirm playlist deletion first.');
        }
        $playlistId = change_playlist($pdo, $id);
    }
    $pdo->commit();
    if ($id == $user['user_id'] && $action === 'role' && $role === 'listener') {
        redirect_to('listener/index.php');
    }
    redirect_to('admin/user.php?id=' . $id . ($playlistId ? '&playlist=' . $playlistId : '') . '&saved=1');
}

$stmt = $pdo->prepare('SELECT playlist_id, playlist_name FROM playlists WHERE user_id=? ORDER BY playlist_name, playlist_id');
$stmt->execute([$id]);
$playlists = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
if ($playlistId && !isset($playlists[$playlistId])) {
    http_response_code(404);
    exit('Playlist not found.');
}
$catalog = $pdo->query('SELECT s.song_id, CONCAT(s.song_title, " — ", a.artist_name)
    FROM songs s JOIN artists a ON a.artist_id=s.artist_id WHERE s.audio_file IS NOT NULL
    ORDER BY s.song_title, a.artist_name, s.song_id')->fetchAll(PDO::FETCH_KEY_PAIR);
$stmt = $pdo->prepare('SELECT s.song_id, CONCAT(s.song_title, " — ", a.artist_name)
    FROM favorites f JOIN songs s ON s.song_id=f.song_id JOIN artists a ON a.artist_id=s.artist_id
    WHERE f.user_id=? ORDER BY f.date_added DESC, f.favorite_id DESC');
$stmt->execute([$id]);
$favorites = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

function song_action_form(array $songs, string $action, string $label, int $playlistId = 0): void
{
    if (!$songs) {
        return;
    }
    ?>
    <form method="post" class="input-group mb-2">
        <input type="hidden" name="csrf_token" value="<?= escape(csrf_token()) ?>">
        <input type="hidden" name="action" value="<?= escape($action) ?>">
        <input type="hidden" name="playlist_id" value="<?= $playlistId ?>">
        <select class="form-select" aria-label="<?= escape($label) ?>" name="song_id" required>
            <option value="">Choose a song</option>
            <?php foreach ($songs as $key => $title): ?>
                <option value="<?= (int) $key ?>"><?= escape($title) ?> (#<?= (int) $key ?>)</option>
            <?php endforeach; ?>
        </select>
        <button class="btn btn-outline-secondary"><?= escape($label) ?></button>
    </form>
    <?php
}

$pageTitle = 'Manage account';
require dirname(__DIR__) . '/includes/header.php';
?>
<p><a href="index.php#accounts">&larr; Account directory</a></p>
<h1 class="h2">Manage <?= escape($account['first_name'] . ' ' . $account['last_name']) ?></h1>
<p><?= escape($account['email']) ?> · <?= escape($account['username'] ?? 'Google account') ?> · ID <?= $id ?></p>
<?php if (isset($_GET['saved'])): ?><p class="alert alert-success" role="status">Changes saved.</p><?php endif; ?>
<h2 class="h4">Account access</h2>
<form method="post" class="input-group mb-4">
    <input type="hidden" name="csrf_token" value="<?= escape(csrf_token()) ?>">
    <input type="hidden" name="action" value="role">
    <input type="hidden" name="previous_role" value="<?= escape($account['role_type']) ?>">
    <select name="role" aria-label="Account role" class="form-select">
        <?php foreach (['listener', 'admin'] as $role): ?>
            <option value="<?= $role ?>" <?= $account['role_type'] === $role ? 'selected' : '' ?>><?= ucfirst($role) ?></option>
        <?php endforeach; ?>
    </select>
    <button class="btn btn-outline-secondary">Save role</button>
</form>
<h2 class="h4">Favorites (<?= count($favorites) ?>)</h2>
<?php if (!$favorites): ?><p>No favorites yet.</p><?php endif; ?>
<?php song_action_form($favorites, 'remove_favorite', 'Remove favorite'); ?>
<?php song_action_form(array_diff_key($catalog, $favorites), 'save_favorite', 'Add favorite'); ?>
<h2 class="h4 mt-4">Playlists (<?= count($playlists) ?>)</h2>
<ul>
    <?php foreach ($playlists as $key => $name): ?>
        <li><a href="?id=<?= $id ?>&amp;playlist=<?= (int) $key ?>"><?= escape($name) ?></a></li>
    <?php endforeach; ?>
</ul>
<form method="post" class="input-group mb-4">
    <input type="hidden" name="csrf_token" value="<?= escape(csrf_token()) ?>">
    <input type="hidden" name="action" value="create">
    <input class="form-control" aria-label="New playlist name" name="playlist_name" placeholder="New playlist name" maxlength="100" required>
    <button class="btn btn-outline-secondary">Create playlist</button>
</form>
<?php if ($playlistId):
    $stmt = $pdo->prepare('SELECT s.song_id, CONCAT(s.song_title, " — ", a.artist_name) FROM playlist_songs ps
        JOIN songs s ON s.song_id=ps.song_id JOIN artists a ON a.artist_id=s.artist_id
        WHERE ps.playlist_id=? ORDER BY ps.position, s.song_id');
    $stmt->execute([$playlistId]);
    $tracks = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
?>
    <h3 class="h5"><?= escape($playlists[$playlistId]) ?> (<?= count($tracks) ?> tracks)</h3>
    <?php song_action_form($tracks, 'remove_song', 'Remove from playlist', $playlistId); ?>
    <?php song_action_form(array_diff_key($catalog, $tracks), 'add_song', 'Add to playlist', $playlistId); ?>
    <form method="post" class="input-group my-3">
        <input type="hidden" name="csrf_token" value="<?= escape(csrf_token()) ?>">
        <input type="hidden" name="playlist_id" value="<?= $playlistId ?>">
        <input type="hidden" name="action" value="rename">
        <input class="form-control" name="playlist_name" aria-label="Playlist name" value="<?= escape($playlists[$playlistId]) ?>" maxlength="100" required>
        <button class="btn btn-outline-secondary">Rename playlist</button>
    </form>
    <form method="post" class="mb-4">
        <input type="hidden" name="csrf_token" value="<?= escape(csrf_token()) ?>">
        <input type="hidden" name="playlist_id" value="<?= $playlistId ?>">
        <input type="hidden" name="action" value="delete">
        <label><input type="checkbox" name="confirm" value="yes" required> Permanently delete this playlist</label>
        <button class="btn btn-outline-danger">Delete playlist</button>
    </form>
<?php endif; ?>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
