<?php
// GET shows the confirmation. Only a confirmed admin POST removes a catalog entry.
require dirname(__DIR__) . '/includes/auth.php';
$user = require_user('admin');
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$deleting = $_SERVER['REQUEST_METHOD'] === 'POST';
if ($deleting && (!valid_csrf_token() || ($_POST['confirm'] ?? '') !== 'remove')) {
    http_response_code(400);
    exit('Reload the confirmation page and try again.');
}
if ($deleting) {
    $pdo->beginTransaction();
}
$stmt = $pdo->prepare('SELECT s.song_title, s.audio_file, a.artist_name FROM songs s
    JOIN artists a ON a.artist_id = s.artist_id WHERE song_id = ?' . ($deleting ? ' FOR UPDATE' : ''));
$stmt->execute([$id ?: 0]);
$song = $stmt->fetch();
if (!$song) {
    if ($deleting) {
        $pdo->rollBack();
    }
    http_response_code(404);
    exit('Song not found.');
}
$errors = [];
if ($deleting) {
    $staged = null;
    try {
        $pdo->prepare('DELETE FROM songs WHERE song_id = ?')->execute([$id]);
        $path = $song['audio_file'] ?? '';
        // Only files created by the app belong to the catalog. Some older rows use sample tracks.
        if (preg_match('~^uploads/songs/[a-f0-9]{16}\.(mp3|wav|ogg)$~D', $path)) {
            $refs = $pdo->prepare('SELECT song_id FROM songs WHERE audio_file = ? LIMIT 1 FOR UPDATE');
            $refs->execute([$path]);
            $file = dirname(__DIR__) . '/' . $path;
            if (!$refs->fetchColumn() && is_file($file)) {
                $pending = $file . '.removed-' . bin2hex(random_bytes(8));
                if (!rename($file, $pending)) {
                    throw new RuntimeException('Could not move the audio file.');
                }
                $staged = $pending;
            }
        }
        $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($staged !== null && !rename($staged, $file)) {
            error_log('Decibel could not restore audio from ' . $staged);
        }
        $errors[] = 'Could not remove the song. Check the upload directory and try again.';
    }
    if (!$errors) {
        if ($staged !== null && !unlink($staged)) {
            error_log('Decibel could not clean up removed audio at ' . $staged);
            exit('Song removed. The server administrator must finish cleaning up the audio file.');
        }
        $_SESSION['notice'] = 'Song removed.';
        redirect_to('admin/songs.php');
    }
}
$pageTitle = 'Remove song';
require dirname(__DIR__) . '/includes/header.php';
?>
<h1 class="h2">Remove song</h1>
<?php require dirname(__DIR__) . '/includes/errors.php'; ?>
<p>Remove <strong><?= escape($song['song_title']) ?></strong> by <?= escape($song['artist_name']) ?> from the catalog and every listener’s favorites and playlists?</p>
<form method="post">
    <input type="hidden" name="csrf_token" value="<?= escape(csrf_token()) ?>">
    <button class="btn btn-danger" name="confirm" value="remove">Remove song</button>
    <a class="btn btn-link" href="songs.php">Cancel</a>
</form>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
