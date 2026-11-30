<?php
require __DIR__ . '/includes/app.php';
require __DIR__ . '/includes/db.php';
$base = rtrim(getenv('MUSIC_PUBLIC_URL') ?: '', '/');
$available = (bool) filter_var($base, FILTER_VALIDATE_URL)
    && in_array(parse_url($base, PHP_URL_SCHEME), ['https', 'http'], true);
$sent = false;
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $available) {
    $email = filter_input(INPUT_POST, 'email', FILTER_VALIDATE_EMAIL);
    if (!valid_csrf_token() || !$email) {
        $errors[] = 'Refresh the form and enter a valid email address.';
    } else {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare('SELECT cr.user_id, ct.email FROM credentials cr JOIN users u ON u.user_id=cr.user_id
            JOIN contacts ct ON ct.contact_id=u.contact_id WHERE ct.email=? FOR UPDATE');
        $stmt->execute([$email]);
        $account = $stmt->fetch();
        $token = null;
        if ($account) {
            $recent = $pdo->prepare('SELECT 1 FROM password_resets WHERE user_id=? AND requested_at > NOW() - INTERVAL 1 MINUTE');
            $recent->execute([$account['user_id']]);
            if (!$recent->fetchColumn()) {
                $token = bin2hex(random_bytes(32));
                $pdo->prepare('INSERT INTO password_resets VALUES (?, ?, NOW(), NOW() + INTERVAL 30 MINUTE)
                    ON DUPLICATE KEY UPDATE token_hash=VALUES(token_hash), requested_at=NOW(), expires_at=VALUES(expires_at)')
                    ->execute([$account['user_id'], hash('sha256', $token)]);
            }
        }
        $pdo->commit();
        if ($token !== null) {
            $link = $base . '/reset_password.php?token=' . $token;
            if (!mail($account['email'], 'Reset your Decibel password', "Use this link within 30 minutes to choose a new password.\n\n$link\n")) {
                error_log('Decibel password reset mail could not be handed to the mail service.');
            }
        }
        $sent = true;
    }
}
$pageTitle = 'Forgot password';
require __DIR__ . '/includes/header.php';
?>
<h1 class="h2">Forgot password</h1>
<?php require __DIR__ . '/includes/errors.php'; ?>
<?php if (!$available): ?>
    <p>Password reset email is unavailable. Contact your administrator.</p>
<?php elseif ($sent): ?>
    <p role="status">If this email belongs to a password account, check your inbox for a reset link.</p>
<?php else: ?>
    <form method="post" class="col-md-6">
        <input type="hidden" name="csrf_token" value="<?= escape(csrf_token()) ?>">
        <label class="form-label" for="email">Account email</label>
        <input class="form-control mb-3" id="email" name="email" type="email" autocomplete="email" required>
        <button class="btn btn-success">Send reset link</button>
    </form>
<?php endif; ?>
<p class="mt-3"><a href="login.php">Back to login</a></p>
<?php require __DIR__ . '/includes/footer.php'; ?>
