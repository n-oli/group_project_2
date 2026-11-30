<?php
/**
 * admin/delete.php - deletes one song, album or artist.
 *
 * It has no page of its own. The Delete buttons on admin/manage.php send a
 * small POST form here with three fields: type (song/album/artist), id, and
 * the CSRF token. After deleting, it goes back to manage.php with a message.
 *
 * Rules:
 * - Song:   the row and its audio file are deleted. Its entries in playlists,
 *           favorites and listening history disappear with it (ON DELETE CASCADE).
 * - Album:  refused while songs still belong to it.
 * - Artist: refused while they still have albums or songs.
 * Refusing is safer than silently deleting a whole discography by mistake.
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/upload.php';
$user = require_user('admin');

// Save a message for manage.php to show, then go back to the right tab.
function back_to_manage(string $tab, string $type, string $message): never
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];  // $type: Bootstrap alert colour
    redirect_to('admin/manage.php?tab=' . $tab);
}

// Deleting must never happen from a plain link, only from our own form.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect_to('admin/manage.php');
}
if (!valid_csrf_token()) {
    back_to_manage('songs', 'danger', 'Your form has expired. Please try again.');
}

$type = $_POST['type'] ?? '';
$id   = (int) ($_POST['id'] ?? 0);

// ---------- Song ----------
if ($type === 'song') {
    $stmt = $pdo->prepare('SELECT song_title, audio_file FROM songs WHERE song_id = ?');
    $stmt->execute([$id]);
    $song = $stmt->fetch();
    if (!$song) {
        back_to_manage('songs', 'warning', 'That song no longer exists.');
    }

    $pdo->prepare('DELETE FROM songs WHERE song_id = ?')->execute([$id]);
    delete_upload($song['audio_file']);   // remove the MP3 only after the row is gone
    back_to_manage('songs', 'success', 'Deleted "' . $song['song_title'] . '".');
}

// ---------- Album ----------
if ($type === 'album') {
    $stmt = $pdo->prepare(
        'SELECT al.album_name, al.cover_art,
                (SELECT COUNT(*) FROM songs s WHERE s.album_id = al.album_id) AS song_count
         FROM albums al WHERE al.album_id = ?'
    );
    $stmt->execute([$id]);
    $album = $stmt->fetch();
    if (!$album) {
        back_to_manage('albums', 'warning', 'That album no longer exists.');
    }
    if ($album['song_count'] > 0) {
        back_to_manage('albums', 'danger', '"' . $album['album_name'] . '" still has '
            . $album['song_count'] . ' song(s). Delete them or move them to another album first.');
    }

    $pdo->prepare('DELETE FROM albums WHERE album_id = ?')->execute([$id]);
    delete_upload($album['cover_art']);
    back_to_manage('albums', 'success', 'Deleted "' . $album['album_name'] . '".');
}

// ---------- Artist ----------
if ($type === 'artist') {
    $stmt = $pdo->prepare(
        'SELECT ar.artist_name, ar.profile_image,
                (SELECT COUNT(*) FROM albums al WHERE al.artist_id = ar.artist_id) AS album_count,
                (SELECT COUNT(*) FROM songs s  WHERE s.artist_id  = ar.artist_id) AS song_count
         FROM artists ar WHERE ar.artist_id = ?'
    );
    $stmt->execute([$id]);
    $artist = $stmt->fetch();
    if (!$artist) {
        back_to_manage('artists', 'warning', 'That artist no longer exists.');
    }
    if ($artist['album_count'] > 0 || $artist['song_count'] > 0) {
        back_to_manage('artists', 'danger', '"' . $artist['artist_name'] . '" still has '
            . $artist['album_count'] . ' album(s) and ' . $artist['song_count'] . ' song(s). Delete those first.');
    }

    $pdo->prepare('DELETE FROM artists WHERE artist_id = ?')->execute([$id]);
    delete_upload($artist['profile_image']);
    back_to_manage('artists', 'success', 'Deleted "' . $artist['artist_name'] . '".');
}

// Anything else (an edited form, a typo in "type")
back_to_manage('songs', 'danger', 'Unknown item to delete.');
