<?php
/**
 * listener/favorite.php - adds a song to, or removes it from, the listener's
 * favorites. It has no page of its own: the heart buttons post here.
 *
 * The form sends its desired state so a retried request has the same effect.
 *
 * assets/favorites.js sends the form in the background and asks for JSON,
 * so the music keeps playing. Without JavaScript the form is sent normally
 * and we redirect back to the page it came from.
 */
require dirname(__DIR__) . '/includes/auth.php';
$user = require_user('listener');
require_once dirname(__DIR__) . '/includes/db.php';

// Did the request come from favorites.js? It sends "Accept: application/json".
$wantsJson = str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json');

// Only POST with our CSRF token may change data.
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !valid_csrf_token()) {
    http_response_code(400);
    exit($wantsJson ? json_encode(['error' => 'Your page has expired. Please reload.']) : 'Bad request');
}

// FILTER_VALIDATE_INT gives a whole number, or false for anything else.
$songId = filter_var($_POST['song_id'] ?? '', FILTER_VALIDATE_INT);
$stmt = $pdo->prepare('SELECT 1 FROM songs WHERE song_id = ?');
$stmt->execute([$songId ?: 0]);
if (!$stmt->fetch()) {
    http_response_code(404);
    exit($wantsJson ? json_encode(['error' => 'Song not found.']) : 'Song not found');
}

$saved = $_POST['saved'] ?? null;
if (!in_array($saved, ['0', '1'], true)) {
    http_response_code(400);
    exit('Choose a favorite state.');
}
$favorited = $saved === '1';
if ($favorited) {
    $sql = 'INSERT INTO favorites (user_id, song_id) VALUES (?, ?)
            ON DUPLICATE KEY UPDATE song_id = VALUES(song_id)';
} else {
    $sql = 'DELETE FROM favorites WHERE user_id = ? AND song_id = ?';
}
try {
    $pdo->prepare($sql)->execute([$user['user_id'], $songId]);
} catch (PDOException $e) {
    if (($e->errorInfo[1] ?? null) !== 1452) {
        throw $e;
    }
    http_response_code(404);
    exit('Song no longer available.');
}

if ($wantsJson) {
    header('Content-Type: application/json');
    echo json_encode(['favorited' => $favorited]);
    exit;
}

// No JavaScript: go back to the page the heart was on. Only these two known
// pages are allowed, so nobody can use this form to redirect to another site.
require_once dirname(__DIR__) . '/includes/song_search.php';
$target = ($_POST['return'] ?? '') === 'favorites' ? 'favorites' : 'browse';
$params = [];
$q = song_search_term($_POST['q'] ?? '');
if ($q !== '') {
    $params['q'] = $q;
}
if (filter_input(INPUT_POST, 'track', FILTER_VALIDATE_INT) === $songId) {
    $params['track'] = $songId;
}
$page = filter_var($_POST['page'] ?? 1, FILTER_VALIDATE_INT);
if ($target === 'browse' && $page > 1) {
    $params['page'] = $page;
}
redirect_to("listener/$target.php" . ($params ? '?' . http_build_query($params) : ''));
