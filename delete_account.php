<?php
require __DIR__ . '/includes/auth.php';
$user = require_user();
$errors = [];
$stmt = $pdo->prepare('SELECT password_hash FROM credentials WHERE user_id=?');
$stmt->execute([$user['user_id']]);
$hasPassword = (bool) $stmt->fetchColumn();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!valid_csrf_token() || ($_POST['confirm'] ?? '') !== 'yes') {
        $errors[] = 'Confirm deletion and submit the form again.';
    } else {
        $pdo->beginTransaction();
        // Serialize administrator deletions before deciding who may leave.
        $admins = $pdo->query("SELECT u.user_id FROM users u JOIN roles r ON r.role_id=u.role_id
            WHERE r.role_type='admin' ORDER BY u.user_id FOR UPDATE")->fetchAll(PDO::FETCH_COLUMN);
        $stmt = $pdo->prepare('SELECT u.contact_id, cr.password_hash FROM users u LEFT JOIN credentials cr
            ON cr.user_id=u.user_id WHERE u.user_id=? FOR UPDATE');
        $stmt->execute([$user['user_id']]);
        $account = $stmt->fetch();
        $password = $_POST['password'] ?? '';
        if (!$account) {
            $errors[] = 'This account no longer exists.';
        } elseif (count($admins) === 1 && (int) $admins[0] === (int) $user['user_id']) {
            $errors[] = 'Another administrator is required before deleting this account.';
        } elseif ($account['password_hash'] !== null && (!is_string($password) || !password_verify($password, $account['password_hash']))) {
            $errors[] = 'The current password did not match.';
        } elseif ($account['password_hash'] === null && ($_SESSION['google_login_at'] ?? 0) < time() - 300) {
            $errors[] = 'Log out and sign in with Google again before deleting your account.';
        } else {
            $pdo->prepare('DELETE FROM users WHERE user_id=?')->execute([$user['user_id']]);
            $pdo->prepare('DELETE FROM contacts WHERE contact_id=?')->execute([$account['contact_id']]);
            $pdo->commit();
            $_SESSION = [];
            session_destroy();
            redirect_to('login.php?deleted=1');
        }
        $pdo->rollBack();
    }
}
$pageTitle = 'Delete my account';
require __DIR__ . '/includes/header.php';
?>
<h1 class="h2">Delete my account</h1>
<p>Your profile, playlists, favorites, and history will be permanently removed. Shared songs stay in the catalog.</p>
<?php require __DIR__ . '/includes/errors.php'; ?>
<form method="post" class="col-md-6">
    <input type="hidden" name="csrf_token" value="<?= escape(csrf_token()) ?>">
    <?php if ($hasPassword): ?>
        <label class="form-label" for="password">Current password</label>
        <input class="form-control mb-3" id="password" type="password" name="password" autocomplete="current-password" required>
    <?php else: ?>
        <p>Confirm within five minutes of signing in with Google.</p>
    <?php endif; ?>
    <label class="d-block mb-3"><input type="checkbox" name="confirm" value="yes" required> Permanently delete my account</label>
    <button class="btn btn-danger">Delete account</button>
    <a class="btn btn-link" href="profile.php">Cancel</a>
</form>
<?php require __DIR__ . '/includes/footer.php'; ?>
