<?php
/**
 * tests/auth_flow.php - an automatic end-to-end check of the login system.
 *
 * WHAT IT DOES
 * It behaves like a robot visitor: it starts a temporary copy of the site,
 * registers accounts, logs in and out, and tries things that should be
 * blocked. If every check passes it prints PASS; otherwise FAIL plus the reason.
 *
 * HOW TO RUN IT (MySQL/MariaDB must be running, e.g. via XAMPP)
 * php tests/auth_flow.php
 *
 * IS IT SAFE?
 * Yes. It creates its own throw-away database called decibel_test_<random>
 * and deletes it at the end. It never touches the real music_player database.
 *
 * It runs everything twice: once with the app at the site root ("/") and once
 * inside a sub-folder, to prove links work wherever the project is installed.
 * Run it after changing anything in login, register, logout or includes/.
 */

// Run with: php tests/auth_flow.php (MariaDB must be running).
// Uses a fresh test database, never the application's database.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Tiny assertion helper: if $condition is false, stop the test with $message.
function check($condition, $message)
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

// A pretend web browser. It can request a page (GET) or submit a form (POST)
// and, like a real browser, remembers cookies between requests so the site
// sees it as the same logged-in visitor.
class Browser
{
    public $cookies = [];
    private $base;

    public function __construct($base)
    {
        $this->base = $base;
    }

    // $data === null -> GET the page.  $data is an array -> POST it as a form.
    // Returns ['status' => 200/302/403..., 'body' => the HTML, 'location' => redirect target or null].
    // Redirects are NOT followed automatically, so tests can check where they point.
    public function request($path, $data = null)
    {
        $headers = ['Connection: close'];
        if ($this->cookies) {
            $pairs = [];
            foreach ($this->cookies as $name => $value) {
                $pairs[] = "$name=$value";
            }
            $headers[] = 'Cookie: ' . implode('; ', $pairs);
        }
        if ($data !== null) {
            $headers[] = 'Content-Type: application/x-www-form-urlencoded';
        }
        $context = stream_context_create(['http' => [
            'method' => $data === null ? 'GET' : 'POST',
            'header' => implode("\r\n", $headers),
            'content' => $data === null ? '' : http_build_query($data),
            'follow_location' => 0, 'ignore_errors' => true, 'timeout' => 5,
        ]]);
        $stream = fopen($this->base . $path, 'r', false, $context);
        check($stream !== false, "Could not request $path");
        $body = stream_get_contents($stream);
        $responseHeaders = stream_get_meta_data($stream)['wrapper_data'];
        fclose($stream);
        preg_match('/\s(\d{3})\s/', $responseHeaders[0], $match);
        $result = ['status' => (int) $match[1], 'body' => $body, 'location' => null];
        foreach ($responseHeaders as $header) {
            if (stripos($header, 'Set-Cookie: ') === 0) {
                preg_match('/^Set-Cookie: ([^=]+)=([^;]*)/i', $header, $cookie);
                $this->cookies[$cookie[1]] = $cookie[2];
            }
            if (stripos($header, 'Location: ') === 0) {
                $result['location'] = substr($header, 10);
            }
        }

        // Any PHP error text in a page fails the test, even if the page "worked".
        check(!preg_match('/(?:Fatal error|Warning:|Deprecated:)/', $body), "PHP error on $path: $body");
        return $result;
    }

    public function upload($path, $data, $files)
    {
        foreach ($files as $field => $file) {
            $data[$field] = new CURLFile($file[0], $file[1], $file[2]);
        }
        $curl = curl_init($this->base . $path);
        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $data,
            CURLOPT_COOKIE => implode('; ', array_map(
                fn($name, $value) => "$name=$value", array_keys($this->cookies), $this->cookies)),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => 10,
        ]);
        $response = curl_exec($curl);
        check($response !== false, 'Could not upload to ' . $path . ': ' . curl_error($curl));
        $headerSize = curl_getinfo($curl, CURLINFO_HEADER_SIZE);
        $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        curl_close($curl);
        $headers = substr($response, 0, $headerSize);
        $body = substr($response, $headerSize);
        preg_match('/^Location: (.+)$/mi', $headers, $location);
        check(!preg_match('/(?:Fatal error|Warning:|Deprecated:)/', $body), "PHP error on $path: $body");
        return ['status' => $status, 'body' => $body, 'location' => trim($location[1] ?? '')];
    }
}

// Pull the hidden CSRF token out of a page's HTML so the robot can send it
// back with the form, exactly like a real browser would.
function token($response)
{
    check(preg_match('/name="csrf_token" value="([a-f0-9]+)"/', $response['body'], $match) === 1,
        'Form is missing CSRF token');
    return $match[1];
}

// Check that a response is a redirect (status 302) to the expected page.
function redirected($response, $location)
{
    check($response['status'] === 302 && $response['location'] === $location,
        'Unexpected redirect: ' . json_encode($response) . ', expected ' . $location);
}

function exercise_account_management($browser, $base, $path, $db, $data, $suffix, $songId, $otherPlaylistId)
{
    $member = new Browser($base);
    $data['username'] = "managed$suffix";
    $data['email'] = "managed$suffix@example.test";
    $data['csrf_token'] = token($member->request($path('register.php')));
    redirected($member->request($path('register.php'), $data), $path('login.php?registered=1'));
    $login = ['username' => $data['username'], 'password' => $data['password'],
              'csrf_token' => token($member->request($path('login.php')))];
    redirected($member->request($path('login.php'), $login), $path('listener/index.php'));
    $lookup = $db->prepare('SELECT user_id FROM credentials WHERE username=?');
    $lookup->execute([$data['username']]);
    $id = $lookup->fetchColumn();
    $page = $path("admin/user.php?id=$id");
    $directory = $browser->request($path('admin/index.php?account=' . urlencode($data['email'])));
    check(str_contains($directory['body'], "user.php?id=$id") && !str_contains($directory['body'], "listener$suffix@example.test"),
        'Account lookup returned the wrong accounts');
    check($member->request($page)['status'] === 403, 'Listener opened account management');
    $csrf = token($browser->request($page));
    $post = fn($action, $extra = []) => $browser->request($page, ['csrf_token' => $csrf, 'action' => $action] + $extra);
    check($browser->request($page, ['action' => 'create'])['status'] === 403, 'Missing account form token accepted');
    check($post('rename', ['playlist_id' => $otherPlaylistId, 'playlist_name' => 'Wrong owner'])['status'] === 404,
        'Account management changed another owner’s playlist');
    check($browser->request($page . '&playlist=' . $otherPlaylistId)['status'] === 404, 'Wrong owner playlist was displayed');
    foreach (['save_favorite', 'save_favorite', 'remove_favorite', 'save_favorite'] as $action) {
        redirected($post($action, ['song_id' => $songId]), $page . '&saved=1');
        $favorites = $member->request($path('listener/favorites.php'));
        check(str_contains($favorites['body'], 'data-title=') === ($action === 'save_favorite'), 'Managed favorites out of sync');
    }
    $libraryPage = $path('admin/libraries.php?q=Playlist');
    check($member->request($libraryPage)['status'] === 403, 'Listener opened global library search');
    $matches = $browser->request($libraryPage);
    check(str_contains($matches['body'], $data['email']) && str_contains($matches['body'], 'Favorites</a>'),
        'Global library search missed the selected user');
    $created = $post('create', ['playlist_name' => 'Managed mix']);
    check($created['status'] === 302 && preg_match('/playlist=(\d+)/', $created['location'], $match), 'Admin playlist creation failed');
    $pid = (int) $match[1];
    $fields = ['playlist_id' => $pid, 'song_id' => $songId];
    foreach (['add_song', 'remove_song', 'add_song'] as $action) {
        redirected($post($action, $fields), $page . "&playlist=$pid&saved=1");
        $detail = $member->request($path("listener/playlist.php?id=$pid"));
        check(str_contains($detail['body'], 'data-title=') === ($action === 'add_song'), 'Playlist membership out of sync');
    }
    redirected($post('rename', $fields + ['playlist_name' => 'Admin rename']), $page . "&playlist=$pid&saved=1");
    check(str_contains($member->request($path('listener/playlists.php'))['body'], 'Admin rename'), 'New name missing');
    check(str_contains($browser->request($libraryPage)['body'], 'Admin rename</a>'), 'Library search omitted playlist location');
    check($post('delete', $fields)['status'] === 400, 'Unchecked deletion accepted');
    redirected($post('delete', $fields + ['confirm' => 'yes']), $page . '&saved=1');
    check($member->request($path("listener/playlist.php?id=$pid"))['status'] === 404, 'Removed playlist still exists');
    $promote = ['previous_role' => 'listener', 'role' => 'admin'];
    redirected($post('role', $promote), $page . '&saved=1');
    check($member->request($path('admin/index.php'))['status'] === 200, 'Promotion did not take effect');
    check($post('role', $promote)['status'] === 409, 'Stale role form accepted');
    redirected($post('role', ['previous_role' => 'admin', 'role' => 'listener']), $page . '&saved=1');
    check($member->request($page)['status'] === 403, 'Demoted session retained management access');
    $lookup->execute(["listener$suffix"]);
    $self = $path('admin/user.php?id=' . $lookup->fetchColumn());
    check($browser->request($self, ['csrf_token' => $csrf, 'action' => 'role', 'role' => 'listener',
        'previous_role' => 'admin'])['status'] === 409, 'Last administrator could demote themselves');
}

// The actual test scenario. $prefix is '' or '/<folder>' depending on where
// the app is mounted; $suffix keeps usernames different between the two runs.
function exercise($base, $prefix, $db, $suffix)
{
    $browser = new Browser($base);
    $path = fn($page) => $prefix . '/' . $page;

    // 1. Logged-out visitors are sent to the login page from every protected page.
    foreach (['welcome.php', 'profile.php', 'admin/index.php', 'listener/index.php', 'test_db.php'] as $page) {
        redirected($browser->request($path($page)), $path('login.php'));
    }

    // 2. Registration. The first name is a <script> tag on purpose (to prove
    // output is escaped) and 'role' => 'admin' tries to sneak in an admin
    // account (it must be ignored).
    $form = $browser->request($path('register.php'));
    check($form['status'] === 200, 'Registration form failed');
    if (!is_file(dirname(__DIR__) . '/includes/oauth_config.php')) {
        check(!str_contains($form['body'], 'Sign up with Google'), 'Unconfigured Google sign-up was shown');
    }
    check(str_contains($form['body'], $path('assets/style.css')), 'Incorrect stylesheet URL');
    check($browser->request($path('assets/style.css'))['status'] === 200, 'Stylesheet unavailable');
    $data = ['first_name' => '<script>alert(1)</script>', 'last_name' => 'Tester',
        'email' => "listener$suffix@example.test", 'username' => "listener$suffix",
        'password' => 'Test-password-235', 'confirm_password' => 'Test-password-235',
        'phone' => '203-555-0100', 'state_code' => 'ct', 'post_code' => '06515',
        'role' => 'admin'];
    $countBefore = (int) $db->query('SELECT COUNT(*) FROM users')->fetchColumn();

    // 2a. A form without the CSRF token must be refused and save nothing.
    $invalid = $browser->request($path('register.php'), $data);
    check(str_contains($invalid['body'], 'form has expired'), 'Missing registration CSRF was accepted');
    check((int) $db->query('SELECT COUNT(*) FROM users')->fetchColumn() === $countBefore,
        'Invalid form inserted an account');
    $data['csrf_token'] = token($form);

    // 2b. Bad ZIP rejected; correct form succeeds; the same form again is a duplicate.
    $invalidZip = $browser->request($path('register.php'), array_replace($data, ['post_code' => '123']));
    check(str_contains($invalidZip['body'], 'five-digit ZIP'), 'Invalid ZIP was accepted');
    redirected($browser->request($path('register.php'), $data), $path('login.php?registered=1'));
    $duplicate = $browser->request($path('register.php'), $data);
    check(str_contains($duplicate['body'], 'already taken'), 'Duplicate account was accepted');

    // 2c. Look in the database: the password is hashed and the role is listener.
    $query = $db->prepare('SELECT c.password_hash, r.role_type FROM credentials c JOIN users u ON u.user_id=c.user_id JOIN roles r ON r.role_id=u.role_id WHERE c.username=?');
    $query->execute([$data['username']]);
    $account = $query->fetch(PDO::FETCH_ASSOC);
    check(password_verify($data['password'], $account['password_hash']), 'Password was not properly hashed');
    check($account['role_type'] === 'listener', 'Registration allowed role escalation');

    // 3. Login: wrong password refused, missing CSRF token refused, correct
    // login redirects to the listener dashboard with a NEW session id.
    $loginForm = $browser->request($path('login.php'));
    if (!is_file(dirname(__DIR__) . '/includes/oauth_config.php')) {
        check(!str_contains($loginForm['body'], 'Continue with Google'), 'Unconfigured Google sign-in was shown');
        redirected($browser->request($path('oauth/google_start.php')), $path('login.php'));
        check(str_contains($browser->request($path('login.php'))['body'], 'Google sign-in is not configured yet.'),
            'Direct Google sign-in did not explain missing configuration');
        redirected($browser->request($path('oauth/google_callback.php')), $path('login.php'));
    }
    $login = ['username' => $data['username'], 'password' => 'wrong', 'csrf_token' => token($loginForm)];
    $wrong = $browser->request($path('login.php'), $login);
    check(str_contains($wrong['body'], 'Invalid username or password.'), 'Incorrect password was accepted');
    $login['password'] = $data['password'];
    $missingToken = $login;
    unset($missingToken['csrf_token']);
    check(str_contains($browser->request($path('login.php'), $missingToken)['body'], 'form has expired'), 'Missing login CSRF was accepted');
    $oldSession = $browser->cookies['PHPSESSID'];
    redirected($browser->request($path('login.php'), $login), $path('listener/index.php'));
    check($oldSession !== $browser->cookies['PHPSESSID'], 'Login did not regenerate session ID');
    $dashboard = $browser->request($path('listener/index.php'));
    check($dashboard['status'] === 200 && str_contains($dashboard['body'], '&lt;script&gt;'), 'Listener dashboard or HTML escaping failed');
    check($browser->request($path('test_db.php'))['status'] === 403, 'Listener opened the database check');
    $browse = $browser->request($path('listener/browse.php?q%5B%5D=Blue'));
    check($browse['status'] === 200 && str_contains($browse['body'], 'Browse music'), 'Array query broke Browse');
    $db->exec("INSERT INTO artists (artist_name) VALUES ('Catalog test artist')");
    $catalogArtist = (int) $db->lastInsertId();
    $catalogSong = $db->prepare('INSERT INTO songs (song_title, artist_id, song_duration, audio_file) VALUES (?, ?, 60, ?)');
    for ($number = 1; $number <= 26; $number++) {
        $catalogSong->execute([sprintf('Catalog %s item %02d', $suffix, $number), $catalogArtist,
            'test_music/jonasblakewood-sport-opening-sport-opening-music-567331.mp3']);
    }
    $catalogSong->execute(["100% Real $suffix", $catalogArtist,
        'test_music/jonasblakewood-sport-opening-sport-opening-music-567331.mp3']);
    $searchPath = $path('listener/browse.php?q=' . urlencode("Catalog $suffix item"));
    $firstPage = $browser->request($searchPath);
    check($firstPage['status'] === 200 && str_contains($firstPage['body'], '26 results')
        && str_contains($firstPage['body'], 'Page 1 of 2')
        && substr_count($firstPage['body'], 'class="btn btn-sm btn-success play-btn"') === 25
        && !str_contains($firstPage['body'], "Catalog $suffix item 26"), 'First Browse page was not limited');
    $secondPage = $browser->request($searchPath . '&page=2');
    check($secondPage['status'] === 200 && str_contains($secondPage['body'], "Catalog $suffix item 26")
        && str_contains($secondPage['body'], 'Page 2 of 2')
        && substr_count($secondPage['body'], 'class="btn btn-sm btn-success play-btn"') === 1,
        'Second Browse page failed');
    check(str_contains($browser->request($searchPath . '&page%5B%5D=2')['body'], 'Page 1 of 2'),
        'Invalid page value broke Browse');
    check(str_contains($browser->request($path('listener/browse.php?q=No+matching+song'))['body'], 'No songs match'),
        'Empty search did not show its message');
    $literalPercent = $browser->request($path('listener/browse.php?q=' . urlencode("100% Real $suffix")));
    check(str_contains($literalPercent['body'], "100% Real $suffix")
        && str_contains($literalPercent['body'], '1 result'), 'Literal percent search failed');
    redirected($browser->request($path('welcome.php')), $path('listener/index.php'));
    redirected($browser->request($path('login.php')), $path('listener/index.php'));

    // 4. A listener cannot see the admin dashboard (403, and no user table leaks).
    $denied = $browser->request($path('admin/index.php'));
    check($denied['status'] === 403 && !str_contains($denied['body'], 'Account directory'), 'Listener could view administrator data');
    check($browser->request($path('admin/manage.php'))['status'] === 403, 'Listener could open the catalog manager');
    check($browser->request($path('admin/delete.php'), ['type' => 'artist', 'id' => '1'])['status'] === 403,
        'Listener could reach the delete endpoint');
    $profile = $browser->request($path('profile.php'));
    check(str_contains($profile['body'], $data['email']) && str_contains($profile['body'], '06515')
        && str_contains($profile['body'], '203-555-0100'), 'Profile details were not preserved');

    // Playlist actions use the signed-in listener and leave other accounts' lists alone.
    $list = $browser->request($path('listener/playlists.php'));
    check($list['status'] === 200 && str_contains($list['body'], 'No playlists yet.'), 'New playlist list was not empty');
    $actionPage = $path('listener/playlist_action.php');
    check($browser->request($actionPage)['status'] === 405, 'Playlist action accepted GET');
    $create = ['action' => 'create', 'playlist_name' => "Road Trip $suffix", 'csrf_token' => token($list)];
    $missingToken = $create;
    unset($missingToken['csrf_token']);
    check($browser->request($actionPage, $missingToken)['status'] === 403, 'Playlist accepted missing CSRF token');
    check($browser->request($actionPage, array_replace($create, ['playlist_name' => '']))['status'] === 400,
        'Playlist accepted an empty name');
    check((int) $db->query('SELECT COUNT(*) FROM playlists')->fetchColumn() === 0, 'Invalid form created a playlist');
    $created = $browser->request($actionPage, $create);
    $findPlaylist = $db->prepare('SELECT playlist_id FROM playlists WHERE playlist_name = ?');
    $findPlaylist->execute(["Road Trip $suffix"]);
    $playlistId = (int) $findPlaylist->fetchColumn();
    check($playlistId > 0, 'Playlist was not saved');
    $detailPage = $path('listener/playlist.php?id=' . $playlistId);
    redirected($created, $detailPage);
    $detail = $browser->request($detailPage);
    check($detail['status'] === 200 && str_contains($detail['body'], 'This playlist is empty.'), 'Empty playlist page failed');

    $db->exec("INSERT INTO artists (artist_name) VALUES ('Playlist test artist')");
    $artistId = (int) $db->lastInsertId();
    $addSong = $db->prepare('INSERT INTO songs (song_title, artist_id, song_duration, audio_file) VALUES (?, ?, ?, ?)');
    $songTitle = "Playlist test song $suffix";
    $addSong->execute([$songTitle, $artistId, 75, 'test_music/reinhold2025-open-spaces-437299.mp3']);
    $songId = (int) $db->lastInsertId();
    $songAction = ['action' => 'add_song', 'playlist_id' => $playlistId, 'song_id' => $songId,
        'csrf_token' => token($detail)];
    check($browser->request($actionPage, array_replace($songAction, ['song_id' => 999999]))['status'] === 404,
        'Playlist accepted a missing song');
    redirected($browser->request($actionPage, $songAction), $detailPage);
    redirected($browser->request($actionPage, $songAction), $detailPage);
    $countSongs = $db->prepare('SELECT COUNT(*) FROM playlist_songs WHERE playlist_id = ?');
    $countSongs->execute([$playlistId]);
    check((int) $countSongs->fetchColumn() === 1, 'Duplicate song was added to a playlist');
    $detail = $browser->request($detailPage);
    check(str_contains($detail['body'], $songTitle) && str_contains($detail['body'], 'play-btn'), 'Playlist song or player was missing');
    $removeSong = array_replace($songAction, ['action' => 'remove_song']);
    redirected($browser->request($actionPage, $removeSong), $detailPage);
    redirected($browser->request($actionPage, $removeSong), $detailPage);
    $countSongs->execute([$playlistId]);
    check((int) $countSongs->fetchColumn() === 0, 'Removing a song twice failed');
    redirected($browser->request($actionPage, $songAction), $detailPage);
    $secondTitle = "Second playlist song $suffix";
    $addSong->execute([$secondTitle, $artistId, 85, 'test_music/jonasblakewood-sport-opening-sport-opening-music-567331.mp3']);
    $secondSongId = (int) $db->lastInsertId();
    redirected($browser->request($actionPage, array_replace($songAction, ['song_id' => $secondSongId])), $detailPage);
    $ordered = $browser->request($detailPage)['body'];
    $firstPosition = strpos($ordered, $songTitle);
    $secondPosition = strpos($ordered, $secondTitle);
    check($firstPosition !== false && $secondPosition !== false && $firstPosition < $secondPosition,
        'Playlist did not keep song order');
    $favoritePage = $path('listener/favorite.php');
    $favorite = ['song_id' => $songId, 'saved' => '1', 'q' => 'Playlist', 'page' => 2,
                 'csrf_token' => token($detail)];
    $favoritesPage = $path('listener/favorites.php');
    check($browser->request($favoritePage, array_replace($favorite, ['saved' => 'bad']))['status'] === 400,
        'Invalid favorite state was accepted');
    foreach (['1', '1', '0', '0', '1'] as $saved) {
        $favorite['saved'] = $saved;
        redirected($browser->request($favoritePage, $favorite), $path('listener/browse.php?q=Playlist&page=2'));
        $body = $browser->request($favoritesPage . '?q=Playlist')['body'];
        check(str_contains($body, 'data-title="' . $songTitle . '"') === ($saved === '1'),
            'Favorite retry changed the requested state');
    }
    $suggest = $path('song_suggestions.php?scope=playlist&id=' . $playlistId . '&q=Second');
    $items = json_decode($browser->request($suggest)['body'], true);
    check(count($items) === 1 && (int) $items[0]['song_id'] === $secondSongId, 'Playlist suggestion missed its track');
    check(count(json_decode($browser->request($path('song_suggestions.php?scope=browse&q=Catalog'))['body'], true)) === 8,
        'Suggestions did not respect their limit');
    $filtered = $browser->request($detailPage . '&q=Second')['body'];
    check(str_contains($filtered, 'data-title="' . $secondTitle . '"')
        && !str_contains($filtered, 'data-title="' . $songTitle . '"'), 'Playlist queue was not filtered');
    foreach ([$favoritesPage . '?q=%25', $detailPage . '&q=%25'] as $filteredPage) {
        $empty = $browser->request($filteredPage)['body'];
        check(str_contains($empty, 'No songs match') && !str_contains($empty, 'data-title="'),
            'Library search treated a literal percent as a wildcard');
    }
    foreach (['admin/songs.php', "admin/add_song.php?id=$songId", "admin/remove_song.php?id=$songId"] as $adminPage) {
        check($browser->request($path($adminPage))['status'] === 403, 'Listener accessed catalog management');
    }

    $rename = ['action' => 'rename', 'playlist_id' => $playlistId,
        'playlist_name' => '<script>Road Trip</script>', 'csrf_token' => token($detail)];
    redirected($browser->request($actionPage, $rename), $detailPage);
    $detail = $browser->request($detailPage);
    check(str_contains($detail['body'], '&lt;script&gt;Road Trip&lt;/script&gt;'), 'Playlist name was not escaped');

    // 5. Logout: opening the URL (GET) must not log out; a POST without the token is refused.
    redirected($browser->request($path('logout.php')), $path('welcome.php'));
    check($browser->request($path('profile.php'))['status'] === 200, 'GET logged user out');
    check($browser->request($path('logout.php'), [])['status'] === 403, 'Logout accepted missing token');

    // 6. Roles are re-read from the database on every request.
    // Promote the same account, then prove existing sessions use current database roles.
    $db->exec("UPDATE users u JOIN credentials c ON c.user_id=u.user_id JOIN roles r ON r.role_type='admin' SET u.role_id=r.role_id WHERE c.username='listener$suffix'");
    redirected($browser->request($path('welcome.php')), $path('admin/index.php'));
    $admin = $browser->request($path('admin/index.php'));
    check($admin['status'] === 200 && str_contains($admin['body'], $data['email']) && str_contains($admin['body'], '&lt;script&gt;'), 'Admin directory or escaping failed');
    check($browser->request($path('test_db.php'))['status'] === 200, 'Admin database check failed');
    check(str_contains($admin['body'], 'href="songs.php"'), 'Dashboard omitted catalog management');
    $deleteAdmin = $path('delete_account.php');
    $lastAdmin = $browser->request($deleteAdmin, ['csrf_token' => token($admin), 'confirm' => 'yes', 'password' => $data['password']]);
    check(str_contains($lastAdmin['body'], 'Another administrator is required'), 'Last admin could delete their account');
    exercise_account_management($browser, $base, $path, $db, $data, $suffix, $songId, $playlistId);
    $catalog = $path('admin/songs.php');
    check(str_contains($browser->request($catalog . '?q=' . urlencode("Catalog $suffix item") . '&page=2')['body'],
        "Catalog $suffix item 26"), 'Catalog pagination lost its search');
    $createPage = $path('admin/add_song.php');
    $fields = ['song_title' => "Uploaded track $suffix", 'artist_id' => $catalogArtist,
               'minutes' => '2', 'seconds' => '5', 'csrf_token' => token($admin)];
    $sample = dirname(__DIR__) . '/test_music/jonasblakewood-sport-opening-sport-opening-music-567331.mp3';
    $upload = $browser->upload($createPage, $fields, ['audio_file' => [$sample, 'audio/mpeg', 'demo.mp3']]);
    check($upload['status'] === 302, 'Valid audio upload failed');
    $find = $db->prepare('SELECT * FROM songs WHERE song_title = ?');
    $find->execute([$fields['song_title']]);
    $track = $find->fetch(PDO::FETCH_ASSOC);
    check($track && is_file(dirname(__DIR__) . '/' . $track['audio_file']), 'Uploaded track was not stored');
    $trackId = (int) $track['song_id'];
    $editPage = $createPage . '?id=' . $trackId;
    $edit = $browser->request($editPage);
    check(str_contains($edit['body'], 'Save changes') && preg_match('/name="revision" value="([a-f0-9]+)"/', $edit['body'], $revision),
        'Edit form did not load saved metadata');
    $fields['revision'] = $revision[1];
    $fields['song_title'] = "Edited track $suffix";
    $fields['release_date'] = '2025-02-30';
    check(str_contains($browser->request($editPage, $fields)['body'], 'not a valid date'), 'Edit accepted impossible date');
    $fields['release_date'] = '2024-02-29';
    $fields['seconds'] = '15';
    $fields['genre_id'] = $db->query("SELECT genre_id FROM genres WHERE genre_name='Rock'")->fetchColumn();
    redirected($browser->request($editPage, $fields), $catalog);
    check($browser->request($editPage, $fields)['status'] === 409, 'Stale edit was accepted');
    $find->execute([$fields['song_title']]);
    $updated = $find->fetch(PDO::FETCH_ASSOC);
    check($updated && (int) $updated['song_duration'] === 135 && $updated['audio_file'] === $track['audio_file']
        && $updated['release_date'] === $fields['release_date'], 'Edit lost audio or metadata');
    check(str_contains($browser->request($catalog . '?q=Rock')['body'], $fields['song_title']), 'Genre search missed the edit');
    $db->exec("INSERT INTO favorites (user_id, song_id) SELECT user_id, $trackId FROM playlists WHERE playlist_id=$playlistId");
    $db->exec("INSERT INTO playlist_songs VALUES ($playlistId, $trackId, 3)");
    $removePage = $path("admin/remove_song.php?id=$trackId");
    $confirm = $browser->request($removePage);
    check(str_contains($confirm['body'], $fields['song_title']), 'Removal confirmation omitted song title');
    check($browser->request($removePage, ['confirm' => 'remove'])['status'] === 400, 'Removal accepted missing CSRF token');
    $confirmed = ['confirm' => 'remove', 'csrf_token' => token($confirm)];
    check($browser->request($removePage, ['csrf_token' => token($confirm)])['status'] === 400, 'Removal accepted missing confirmation');
    // A failed delete must leave both the catalog row and the playable file intact.
    $db->exec("CREATE TRIGGER reject_remove_test BEFORE DELETE ON songs
               FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Test delete failure'");
    $failed = $browser->request($removePage, $confirmed);
    check(str_contains($failed['body'], 'Could not remove the song') && is_file(dirname(__DIR__) . '/' . $track['audio_file']),
        'Failed removal lost the audio or omitted the error');
    $db->exec('DROP TRIGGER reject_remove_test');

    // Older data may contain two songs pointing to one file.
    $catalogSong->execute(["Shared upload $suffix", $catalogArtist, $track['audio_file']]);
    $sharedId = (int) $db->lastInsertId();
    $sharedPage = $path("admin/remove_song.php?id=$sharedId");
    redirected($browser->request($sharedPage, $confirmed), $catalog);
    check(is_file(dirname(__DIR__) . '/' . $track['audio_file']), 'Removing one reference deleted shared audio');
    redirected($browser->request($removePage, $confirmed), $catalog);
    foreach (['songs', 'favorites', 'playlist_songs'] as $table) {
        check((int) $db->query("SELECT COUNT(*) FROM $table WHERE song_id=$trackId")->fetchColumn() === 0,
            "Removed song remained in $table");
    }
    check(!file_exists(dirname(__DIR__) . '/' . $track['audio_file']), 'Removed track left uploaded audio');
    check($browser->request($removePage, $confirmed)['status'] === 404, 'Repeated removal did not report missing song');

    // Admin forms reject requests before inserting rows or saving uploads.
    $artistForm = $browser->request($path('admin/add_artist.php'));
    check($artistForm['status'] === 200, 'Add artist form failed');
    $artistToken = token($artistForm);
    $artistCount = (int) $db->query('SELECT COUNT(*) FROM artists')->fetchColumn();
    $invalidArtist = $browser->request($path('admin/add_artist.php'), ['artist_name' => 'CSRF test artist']);
    check(str_contains($invalidArtist['body'], 'form has expired'), 'Add artist accepted missing CSRF token');
    check((int) $db->query('SELECT COUNT(*) FROM artists')->fetchColumn() === $artistCount, 'Invalid artist form inserted a row');
    $savedArtist = $browser->request($path('admin/add_artist.php'),
        ['artist_name' => 'CSRF test artist', 'csrf_token' => $artistToken]);
    check($savedArtist['status'] === 302 && $savedArtist['location'] === 'add_artist.php?added=CSRF+test+artist',
        'Valid add artist form failed');

    foreach (['album' => 'album_name', 'song' => 'song_title'] as $kind => $field) {
        $page = $path("admin/add_$kind.php");
        $form = $browser->request($page);
        check($form['status'] === 200, "Add $kind form failed");
        token($form);
        $count = (int) $db->query("SELECT COUNT(*) FROM {$kind}s")->fetchColumn();
        $invalid = $browser->request($page, [$field => "CSRF test $kind", 'artist_id' => '1']);
        check(str_contains($invalid['body'], 'form has expired'), "Add $kind accepted missing CSRF token");
        check((int) $db->query("SELECT COUNT(*) FROM {$kind}s")->fetchColumn() === $count,
            "Invalid $kind form inserted a row");
    }

    // Reject database inserts after valid uploads to check that files are cleaned up.
    $imageFile = tempnam(sys_get_temp_dir(), 'decibel-image-');
    file_put_contents($imageFile, base64_decode(
        'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/lT8AAAAASUVORK5CYII='
    ));
    try {
        $uploadCases = [
            'artist' => ['artists', 'profile_image', $imageFile, 'image/png', 'sample.png',
                ['artist_name' => 'Rejected artist']],
            'album' => ['albums', 'cover_art', $imageFile, 'image/png', 'sample.png',
                ['album_name' => 'Rejected album', 'artist_id' => $catalogArtist]],
            'song' => ['songs', 'audio_file', dirname(__DIR__) . '/test_music/jonasblakewood-sport-opening-sport-opening-music-567331.mp3',
                'audio/mpeg', 'sample.mp3', ['song_title' => 'Rejected song', 'artist_id' => $catalogArtist,
                    'minutes' => '1', 'seconds' => '0']],
        ];
        foreach ($uploadCases as $kind => [$folder, $field, $file, $mime, $filename, $fields]) {
            $db->exec("CREATE TRIGGER reject_{$kind}_test BEFORE INSERT ON {$folder}
                       FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Test insert failure'");
            $directory = dirname(__DIR__) . '/uploads/' . $folder;
            $before = count(glob($directory . '/*') ?: []);
            $page = $path("admin/add_$kind.php");
            $fields['csrf_token'] = token($browser->request($page));
            $result = $browser->upload($page, $fields, [$field => [$file, $mime, $filename]]);
            check($result['status'] === 200 && str_contains($result['body'], "Could not save the $kind"),
                "Rejected $kind insert did not show its error");
            check(count(glob($directory . '/*') ?: []) === $before, "Rejected $kind insert left an uploaded file");
            $db->exec("DROP TRIGGER reject_{$kind}_test");
        }
    } finally {
        unlink($imageFile);
    }

    // 5b. Album and artist edit/delete (admin/manage.php, add_album.php?id=, add_artist.php?id=,
    // admin/delete.php). Songs have their own pages (admin/songs.php, remove_song.php), checked above.
    $crudAlbumPage = $path('admin/add_album.php');
    $crudAlbum = "CRUD test album $suffix";
    $crudAdd = $browser->request($crudAlbumPage,
        ['album_name' => $crudAlbum, 'artist_id' => $catalogArtist, 'csrf_token' => token($browser->request($crudAlbumPage))]);
    check($crudAdd['status'] === 302, 'Could not add an album for the edit and delete checks');
    $crudFindAlbum = $db->prepare('SELECT album_id, total_tracks FROM albums WHERE album_name = ?');
    $crudFindAlbum->execute([$crudAlbum]);
    $crudAlbumId = (int) $crudFindAlbum->fetchColumn();
    check($crudAlbumId > 0, 'Added album is missing');

    // Edit an album: the form opens filled in, and saving updates the row.
    $crudEditPage = $path("admin/add_album.php?id=$crudAlbumId");
    $crudEditForm = $browser->request($crudEditPage);
    check($crudEditForm['status'] === 200 && str_contains($crudEditForm['body'], 'value="' . $crudAlbum . '"')
        && str_contains($crudEditForm['body'], 'Save changes'), 'Edit album form was not filled in');
    check($browser->request($path('admin/add_album.php?id=999999'))['status'] === 404, 'Editing a missing album did not return 404');
    redirected($browser->request($crudEditPage, ['album_name' => "$crudAlbum renamed", 'artist_id' => $catalogArtist,
        'total_tracks' => '7', 'csrf_token' => token($crudEditForm)]), $path('admin/manage.php?tab=albums'));
    $crudFindAlbum->execute(["$crudAlbum renamed"]);
    check((int) $crudFindAlbum->fetchColumn(1) === 7, 'Editing an album did not save the changes');
    $crudManage = $browser->request($path('admin/manage.php?tab=albums'));
    check($crudManage['status'] === 200 && str_contains($crudManage['body'], 'Saved &quot;' . $crudAlbum . ' renamed&quot;'),
        'Catalog manager did not confirm the album edit');

    // Edit an artist (one with no albums or songs, so it can be deleted at the end).
    $crudArtistPage = $path('admin/add_artist.php');
    $crudArtist = "CRUD test artist $suffix";
    check($browser->request($crudArtistPage, ['artist_name' => $crudArtist,
        'csrf_token' => token($browser->request($crudArtistPage))])['status'] === 302, 'Could not add an artist for the edit checks');
    $crudFindArtist = $db->prepare('SELECT artist_id, bio FROM artists WHERE artist_name = ?');
    $crudFindArtist->execute([$crudArtist]);
    $crudArtistId = (int) $crudFindArtist->fetchColumn();
    $crudArtistEdit = $path("admin/add_artist.php?id=$crudArtistId");
    redirected($browser->request($crudArtistEdit, ['artist_name' => "$crudArtist renamed", 'bio' => 'Edited bio',
        'csrf_token' => token($browser->request($crudArtistEdit))]), $path('admin/manage.php?tab=artists'));
    $crudFindArtist->execute(["$crudArtist renamed"]);
    check($crudFindArtist->fetchColumn(1) === 'Edited bio', 'Editing an artist did not save the changes');

    // Delete: a missing token changes nothing; albums with songs and artists with
    // albums or songs are protected; an empty album and an empty artist can be deleted.
    $crudDelete = $path('admin/delete.php');
    $crudToken = token($crudManage);
    $crudCount = function ($table, $column, $id) use ($db) {
        return (int) $db->query("SELECT COUNT(*) FROM $table WHERE $column = " . (int) $id)->fetchColumn();
    };
    $browser->request($crudDelete, ['type' => 'album', 'id' => (string) $crudAlbumId]);
    check($crudCount('albums', 'album_id', $crudAlbumId) === 1, 'Delete accepted a missing CSRF token');
    $crudSong = $db->prepare('INSERT INTO songs (song_title, artist_id, album_id, song_duration) VALUES (?, ?, ?, 60)');
    $crudSong->execute(["CRUD album track $suffix", $catalogArtist, $crudAlbumId]);
    $crudSongId = (int) $db->lastInsertId();
    redirected($browser->request($crudDelete, ['type' => 'album', 'id' => (string) $crudAlbumId, 'csrf_token' => $crudToken]),
        $path('admin/manage.php?tab=albums'));
    check($crudCount('albums', 'album_id', $crudAlbumId) === 1, 'An album with songs was deleted');
    check(str_contains($browser->request($path('admin/manage.php?tab=albums'))['body'], 'still has 1 song'),
        'Blocked album delete did not explain why');
    redirected($browser->request($crudDelete, ['type' => 'artist', 'id' => (string) $catalogArtist, 'csrf_token' => $crudToken]),
        $path('admin/manage.php?tab=artists'));
    check($crudCount('artists', 'artist_id', $catalogArtist) === 1, 'An artist with songs was deleted');
    $db->exec('DELETE FROM songs WHERE song_id = ' . $crudSongId);
    redirected($browser->request($crudDelete, ['type' => 'album', 'id' => (string) $crudAlbumId, 'csrf_token' => $crudToken]),
        $path('admin/manage.php?tab=albums'));
    check($crudCount('albums', 'album_id', $crudAlbumId) === 0, 'An empty album was not deleted');
    redirected($browser->request($crudDelete, ['type' => 'artist', 'id' => (string) $crudArtistId, 'csrf_token' => $crudToken]),
        $path('admin/manage.php?tab=artists'));
    check($crudCount('artists', 'artist_id', $crudArtistId) === 0, 'An empty artist was not deleted');
    check($browser->request($path('listener/index.php'))['status'] === 403, 'Admin accessed listener-only page');
    check($browser->request($detailPage)['status'] === 403, 'Admin accessed a listener playlist');
    check($browser->request($actionPage, $removeSong)['status'] === 403, 'Admin changed a listener playlist');
    redirected($browser->request($path('logout.php'), ['csrf_token' => token($admin)]), $path('login.php'));
    redirected($browser->request($path('profile.php')), $path('login.php'));
    $login['csrf_token'] = token($browser->request($path('login.php')));
    redirected($browser->request($path('login.php'), $login), $path('admin/index.php'));

    // Demote again: admin access must disappear immediately, without logging out.
    $db->exec("UPDATE users u JOIN credentials c ON c.user_id=u.user_id JOIN roles r ON r.role_type='listener' SET u.role_id=r.role_id WHERE c.username='listener$suffix'");
    check($browser->request($path('admin/index.php'))['status'] === 403, 'Role demotion did not revoke admin access');

    // A second account must never see the first account's profile information.
    $other = new Browser($base);
    $data['username'] = "other$suffix";
    $data['email'] = "other$suffix@example.test";
    $data['first_name'] = 'Other';
    $data['csrf_token'] = token($other->request($path('register.php')));
    redirected($other->request($path('register.php'), $data), $path('login.php?registered=1'));
    $login['username'] = $data['username'];
    $login['csrf_token'] = token($other->request($path('login.php')));
    redirected($other->request($path('login.php'), $login), $path('listener/index.php'));
    $profile = $other->request($path('profile.php'));
    check(str_contains($profile['body'], $data['email']) && !str_contains($profile['body'], "listener$suffix@example.test"), 'Profile exposed another account');

    check(!str_contains($other->request($favoritesPage . '?q=Playlist')['body'], 'data-title="'),
        'Another listener saw private favorites in search');
    check($other->request($suggest)['body'] === '[]', 'Another account saw private playlist suggestions');
    $otherList = $other->request($path('listener/playlists.php'));
    check(str_contains($otherList['body'], 'No playlists yet.'), 'Another listener saw a private playlist');
    check($other->request($detailPage)['status'] === 404, 'Another listener opened a private playlist');
    $otherAction = array_replace($rename, ['csrf_token' => token($otherList), 'action' => 'delete']);
    check($other->request($actionPage, $otherAction)['status'] === 404, 'Another listener deleted a private playlist');
    check($other->request($actionPage, array_replace($otherAction, ['action' => 'rename']))['status'] === 404,
        'Another listener renamed a private playlist');
    check(str_contains($browser->request($detailPage)['body'], $songTitle), 'Another listener changed a private playlist');
    $delete = ['action' => 'delete', 'playlist_id' => $playlistId,
        'csrf_token' => token($browser->request($detailPage))];
    redirected($browser->request($actionPage, $delete), $path('listener/playlists.php'));
    $countSongs->execute([$playlistId]);
    check((int) $countSongs->fetchColumn() === 0, 'Deleting a playlist left membership rows');
    check($browser->request($detailPage)['status'] === 404, 'Deleted playlist still opened');

    $resetter = new Browser($base);
    $rawToken = bin2hex(random_bytes(32));
    $resetPage = $path('reset_password.php?token=' . $rawToken);
    $insert = $db->prepare('INSERT INTO password_resets SELECT user_id, ?, NOW(), NOW() - INTERVAL 1 MINUTE
        FROM credentials WHERE username=?');
    $insert->execute([hash('sha256', $rawToken), $login['username']]);
    check(str_contains($resetter->request($resetPage)['body'], 'Request another link'), 'Expired reset link accepted');
    $db->prepare('UPDATE password_resets SET expires_at=NOW() + INTERVAL 30 MINUTE WHERE token_hash=?')
        ->execute([hash('sha256', $rawToken)]);
    $newPassword = 'Updated-password-235';
    $reset = ['password' => $newPassword, 'confirm_password' => $newPassword, 'csrf_token' => token($resetter->request($resetPage))];
    redirected($resetter->request($resetPage, $reset), $path('login.php?reset=1'));
    check(str_contains($resetter->request($resetPage, $reset)['body'], 'Request another link'), 'Reset link worked twice');
    redirected($other->request($path('profile.php')), $path('login.php'));
    $login['csrf_token'] = token($other->request($path('login.php')));
    check(str_contains($other->request($path('login.php'), $login)['body'], 'Invalid username or password'), 'Old password still worked');
    $login['password'] = $newPassword;
    redirected($other->request($path('login.php'), $login), $path('listener/index.php'));
    $deletePage = $path('delete_account.php');
    $confirm = ['csrf_token' => token($other->request($deletePage)), 'password' => $newPassword, 'confirm' => 'yes'];
    check(str_contains($other->request($deletePage, array_replace($confirm, ['password' => 'wrong']))['body'], 'did not match'),
        'Account deletion accepted the wrong password');
    $privatePlaylist = ['action' => 'create', 'playlist_name' => 'Delete with my account', 'csrf_token' => $confirm['csrf_token']];
    check($other->request($actionPage, $privatePlaylist)['status'] === 302, 'Could not create private deletion fixture');
    $owner = $db->prepare('SELECT user_id FROM credentials WHERE username=?');
    $owner->execute([$login['username']]);
    $ownerId = $owner->fetchColumn();
    redirected($other->request($deletePage, $confirm), $path('login.php?deleted=1'));
    $owned = $db->prepare('SELECT COUNT(*) FROM playlists WHERE user_id=?');
    $owned->execute([$ownerId]);
    check(!(int) $owned->fetchColumn(), 'Deleted account left a private playlist');
    $contact = $db->prepare('SELECT COUNT(*) FROM contacts WHERE email=?');
    $contact->execute([$data['email']]);
    check(!(int) $contact->fetchColumn(), 'Deleted account left contact details');
    redirected($other->request($path('profile.php')), $path('login.php'));
    echo 'PASS: ' . ($prefix ?: '/') . " registration, login, paged search, library filters, favorite retries, playlists, catalog editing and removal, album/artist edit and delete, upload cleanup, admin database check, roles, CSRF, logout, live suggestions, password reset, deleted accounts, admin access and library management\n";
}

$root = dirname(__DIR__);

// ---------- Test setup: runs when the file is executed ----------
$dbName = 'decibel_test_' . bin2hex(random_bytes(6));
$server = null;
$db = null;
$log = tempnam(sys_get_temp_dir(), 'decibel-test-');
$exitCode = 0;
try {
    $host = getenv('MUSIC_DB_HOST') ?: '127.0.0.1';
    $port = getenv('MUSIC_DB_PORT') ?: '3306';

    // Connect without choosing a database, then create the throw-away one.
    $db = new PDO("mysql:host=$host;port=$port;charset=utf8mb4",
        getenv('MUSIC_DB_USER') !== false ? getenv('MUSIC_DB_USER') : 'root',
        getenv('MUSIC_DB_PASSWORD') !== false ? getenv('MUSIC_DB_PASSWORD') : '',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $db->exec("CREATE DATABASE `$dbName` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $db->exec("USE `$dbName`");

    // Load sql/schema.sql but skip its first lines (DROP/CREATE of the real
    // database) so only the tables and starter rows are created in the test database.
    // putenv() then tells includes/db.php to use the test database.
    $schema = file_get_contents($root . '/sql/schema.sql');
    $schema = substr($schema, strpos($schema, 'USE music_player;') + strlen('USE music_player;'));
    $db->exec($schema);
    putenv("MUSIC_DB_NAME=$dbName");

    // Start PHP's built-in web server on a free port, run the scenario against
    // it, stop it. Done once per install location.
    foreach (['root', 'subfolder'] as $mount) {
        $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
        check($socket !== false, $error);
        $address = stream_socket_get_name($socket, false);
        fclose($socket);
        $documentRoot = $mount === 'root' ? $root : dirname($root);
        $server = proc_open([PHP_BINARY, '-d', 'display_errors=1', '-d', 'error_reporting=-1', '-S', $address, '-t', $documentRoot],
            [0 => ['pipe', 'r'], 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']], $pipes);
        check(is_resource($server), 'Could not start PHP test server');
        fclose($pipes[0]);
        $ready = false;
        for ($attempt = 0; $attempt < 50; $attempt++) {
            $probe = @stream_socket_client('tcp://' . $address, $errno, $error, .1);
            if ($probe) {
                fclose($probe);
                $ready = true;
                break;
            }
            usleep(100000);
        }
        check($ready, 'PHP server did not start: ' . file_get_contents($log));
        exercise('http://' . $address, $mount === 'root' ? '' : '/' . basename($root), $db, $mount);
        proc_terminate($server);
        proc_close($server);
        $server = null;
    }
} catch (Throwable $error) {
    fwrite(STDERR, 'FAIL: ' . $error->getMessage() . "\n");
    $exitCode = 1;
} finally {
    if (is_resource($server)) {
        proc_terminate($server);
        proc_close($server);
    }

    // Always clean up the throw-away database, even when a check failed.
    if ($db) {
        $db->exec("DROP DATABASE IF EXISTS `$dbName`");
    }
    unlink($log);
}
exit($exitCode);
