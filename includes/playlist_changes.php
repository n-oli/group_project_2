<?php
// The caller authorizes the owner and starts a transaction before changing membership.
function change_playlist(PDO $pdo, int $ownerId): ?int
{
    $action = $_POST['action'] ?? '';
    if (!in_array($action, ['create', 'rename', 'delete', 'add_song', 'remove_song'], true)) {
        http_response_code(400);
        exit('Invalid playlist request.');
    }

    if ($action === 'create' || $action === 'rename') {
        $name = $_POST['playlist_name'] ?? '';
        $name = is_string($name) ? trim($name) : '';
        if ($name === '' || mb_strlen($name) > 100) {
            http_response_code(400);
            exit('Playlist name must be 1 to 100 characters.');
        }
    }

    if ($action === 'create') {
        $save = $pdo->prepare('INSERT INTO playlists (playlist_name, user_id) VALUES (?, ?)');
        $save->execute([$name, $ownerId]);
        return (int) $pdo->lastInsertId();
    }

    $playlistId = filter_input(INPUT_POST, 'playlist_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $owned = $pdo->prepare('SELECT playlist_id FROM playlists WHERE playlist_id = ? AND user_id = ? FOR UPDATE');
    $owned->execute([$playlistId ?: 0, $ownerId]);
    if (!$owned->fetch()) {
        http_response_code(404);
        exit('Playlist not found.');
    }

    if ($action === 'rename') {
        $save = $pdo->prepare('UPDATE playlists SET playlist_name = ? WHERE playlist_id = ? AND user_id = ?');
        $save->execute([$name, $playlistId, $ownerId]);
    } elseif ($action === 'delete') {
        $remove = $pdo->prepare('DELETE FROM playlists WHERE playlist_id = ? AND user_id = ?');
        $remove->execute([$playlistId, $ownerId]);
        return null;
    } else {
        $songId = filter_input(INPUT_POST, 'song_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$songId) {
            http_response_code(400);
            exit('Choose a valid song.');
        }
        if ($action === 'add_song') {
            $song = $pdo->prepare('SELECT song_id FROM songs WHERE song_id = ? AND audio_file IS NOT NULL FOR UPDATE');
            $song->execute([$songId]);
            if (!$song->fetch()) {
                http_response_code(404);
                exit('Song not found.');
            }
            // Existing membership stays unchanged if the Add form is submitted twice.
            $next = $pdo->prepare('SELECT COALESCE(MAX(position), 0) + 1 FROM playlist_songs WHERE playlist_id = ?');
            $next->execute([$playlistId]);
            $save = $pdo->prepare('INSERT IGNORE INTO playlist_songs (playlist_id, song_id, position) VALUES (?, ?, ?)');
            $save->execute([$playlistId, $songId, $next->fetchColumn()]);
        } else {
            $remove = $pdo->prepare('DELETE FROM playlist_songs WHERE playlist_id = ? AND song_id = ?');
            $remove->execute([$playlistId, $songId]);
        }
    }

    return $playlistId;
}
