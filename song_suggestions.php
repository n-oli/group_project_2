<?php
require __DIR__ . '/includes/auth.php';
require __DIR__ . '/includes/song_search.php';
$scope = $_GET['scope'] ?? '';
$user = require_user($scope === 'songs' ? 'admin' : 'listener');
header('Content-Type: application/json');
header('Cache-Control: no-store');
$q = song_search_term($_GET['q'] ?? '');
if ($q === '' || !in_array($scope, ['browse', 'favorites', 'playlist', 'songs'], true)) {
    exit('[]');
}
$sql = 'SELECT s.song_id, s.song_title, a.artist_name FROM songs s
        JOIN artists a ON a.artist_id = s.artist_id
        LEFT JOIN albums al ON al.album_id = s.album_id
        LEFT JOIN genres g ON g.genre_id = s.genre_id';
$params = [];
if ($scope === 'favorites') {
    $sql .= ' JOIN favorites f ON f.song_id = s.song_id AND f.user_id = ?';
    $params[] = $user['user_id'];
} elseif ($scope === 'playlist') {
    $sql .= ' JOIN playlist_songs ps ON ps.song_id = s.song_id
              JOIN playlists p ON p.playlist_id = ps.playlist_id AND p.playlist_id = ? AND p.user_id = ?';
    $params = [filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: 0, $user['user_id']];
}
$sql .= in_array($scope, ['browse', 'favorites'], true) ? ' WHERE s.audio_file IS NOT NULL' : ' WHERE 1=1';
$sql .= song_search_condition($q, $params, false) . ' ORDER BY s.song_title, a.artist_name, s.song_id LIMIT 8';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
echo json_encode($stmt->fetchAll());
