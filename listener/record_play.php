<?php
/**
 * listener/record_play.php - saves one row in listening_history each time a
 * song starts playing. It has no page of its own: assets/player.js posts here
 * in the background. Answers: 204 = saved, 400 = bad form, 404 = no such song.
 */
require dirname(__DIR__) . '/includes/auth.php';
$user = require_user('listener');
require_once dirname(__DIR__) . '/includes/db.php';

// Only POST with our CSRF token may change data.
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !valid_csrf_token()) {
    http_response_code(400);
    exit('Bad request');
}

// The user id comes from the session, never from the form, so nobody can add
// plays to someone else's history. INSERT ... SELECT only adds a row when the
// song exists and has an audio file.
$songId = filter_var($_POST['song_id'] ?? '', FILTER_VALIDATE_INT);
$stmt = $pdo->prepare(
    'INSERT INTO listening_history (user_id, song_id)
     SELECT ?, song_id FROM songs WHERE song_id = ? AND audio_file IS NOT NULL'
);
$stmt->execute([$user['user_id'], $songId ?: 0]);

// 204 means "it worked, and there is nothing to send back".
http_response_code($stmt->rowCount() === 1 ? 204 : 404);
