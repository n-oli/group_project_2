<?php
require dirname(__DIR__) . '/includes/auth.php';
$user = require_user('listener');
require_once dirname(__DIR__) . '/includes/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Use a playlist form to make changes.');
}
if (!valid_csrf_token()) {
    http_response_code(403);
    exit('Your form has expired. Go back, refresh the page, and try again.');
}

require dirname(__DIR__) . '/includes/playlist_changes.php';
$pdo->beginTransaction();
$playlistId = change_playlist($pdo, $user['user_id']);
$pdo->commit();
$messages = ['create' => 'Playlist created.', 'rename' => 'Playlist renamed.', 'delete' => 'Playlist deleted.',
             'add_song' => 'Song saved to playlist.', 'remove_song' => 'Song removed from playlist.'];
$_SESSION['notice'] = $messages[$_POST['action']];
redirect_to($playlistId ? 'listener/playlist.php?id=' . $playlistId : 'listener/playlists.php');
