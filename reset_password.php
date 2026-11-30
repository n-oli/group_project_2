<?php
require __DIR__ . '/includes/app.php';
require __DIR__ . '/includes/db.php';
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');
$token = $_GET['token'] ?? '';
$hash = is_string($token) && preg_match('/^[a-f0-9]{64}$/D', $token) ? hash('sha256', $token) : '';
$stmt = $pdo->prepare('SELECT user_id FROM password_resets WHERE token_hash=? AND expires_at > NOW()');
$stmt->execute([$hash]);
$id = $stmt->fetchColumn();
$errors = [];
if ($id && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = $_POST['password'] ?? '';
    if (!valid_csrf_token()) {
        $errors[] = 'Refresh the page and try again.';
    } elseif (!is_string($password) || strlen($password) < 8 || strlen($password) > 72 || str_contains($password, "\0")
        || $password !== ($_POST['confirm_password'] ?? null)) {
        $errors[] = 'Enter matching passwords between 8 and 72 bytes long.';
    } else {
        $pdo->beginTransaction();
        $pdo->prepare('SELECT user_id FROM credentials WHERE user_id=? FOR UPDATE')->execute([$id]);
        $consume = $pdo->prepare('DELETE FROM password_resets WHERE user_id=? AND token_hash=? AND expires_at > NOW()');
        $consume->execute([$id, $hash]);
        if ($consume->rowCount()) {
            $pdo->prepare('UPDATE credentials SET password_hash=? WHERE user_id=?')->execute([password_hash($password, PASSWORD_DEFAULT), $id]);
            $pdo->commit();
            redirect_to('login.php?reset=1');
        }
        $pdo->rollBack();
        $id = false;
    }
}
$pageTitle = 'Reset password';
require __DIR__ . '/includes/header.php';
?>
<h1 class="h2">Reset password</h1>
<?php if (!$id): ?>
    <p>This link has expired or was already used. <a href="forgot_password.php">Request another link</a>.</p>
<?php else: ?>
    <?php require __DIR__ . '/includes/errors.php'; ?>
    <form method="post" class="col-md-6">
        <input type="hidden" name="csrf_token" value="<?= escape(csrf_token()) ?>">
        <label class="form-label" for="password">New password</label>
        <input class="form-control mb-3" id="password" name="password" type="password" autocomplete="new-password" minlength="8" required>
        <label class="form-label" for="confirm_password">Confirm new password</label>
        <input class="form-control mb-3" id="confirm_password" name="confirm_password" type="password" autocomplete="new-password" required>
        <button class="btn btn-success">Save new password</button>
    </form>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
