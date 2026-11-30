<?php
// Shared by catalog and library pages. Call with the existing ownership parameters first.
function song_search_term($value): string
{
    return is_string($value) ? trim(mb_substr($value, 0, 100)) : '';
}

function song_search_condition(string $q, array &$params, bool $allowSelection = true): string
{
    $selected = $allowSelection ? filter_input(INPUT_GET, 'track', FILTER_VALIDATE_INT) : null;
    if ($selected) {
        $params[] = $selected;
        return ' AND s.song_id = ?';
    }
    if ($q === '') {
        return '';
    }
    $pattern = '%' . addcslashes($q, '\\%_') . '%';
    array_push($params, $pattern, $pattern, $pattern, $pattern);
    return ' AND (s.song_title LIKE ? OR a.artist_name LIKE ? OR al.album_name LIKE ? OR g.genre_name LIKE ?)';
}

function catalog_page(PDO $pdo, string $q, bool $playableOnly): array
{
    $fromSql = 'FROM songs s
            JOIN artists a      ON a.artist_id = s.artist_id
            LEFT JOIN albums al ON al.album_id = s.album_id
            LEFT JOIN genres g  ON g.genre_id  = s.genre_id
            WHERE ' . ($playableOnly ? 's.audio_file IS NOT NULL' : '1=1');
    $params = [];

    $fromSql .= song_search_condition($q, $params);

    $count = $pdo->prepare('SELECT COUNT(*) ' . $fromSql);
    $count->execute($params);
    $totalSongs = (int) $count->fetchColumn();
    $perPage = 25;
    $totalPages = max(1, (int) ceil($totalSongs / $perPage));
    $requestedPage = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $page = min($requestedPage ?: 1, $totalPages);

    $sql = 'SELECT s.song_id, s.song_title, s.song_duration, s.audio_file,
                   a.artist_name, al.album_name, g.genre_name ' . $fromSql .
           ' ORDER BY a.artist_name, s.song_title, s.song_id LIMIT ? OFFSET ?';
    $stmt = $pdo->prepare($sql);
    $position = 1;
    foreach ($params as $param) {
        $stmt->bindValue($position++, $param);
    }
    $stmt->bindValue($position++, $perPage, PDO::PARAM_INT);
    $stmt->bindValue($position, ($page - 1) * $perPage, PDO::PARAM_INT);
    $stmt->execute();
    $songs = $stmt->fetchAll();
    return [$songs, $page, $totalPages, $totalSongs];
}
