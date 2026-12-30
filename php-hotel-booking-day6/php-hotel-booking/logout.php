<?php
/**
 * Grandview House — Logout Handler
 * Destroys the current PHP session safely and redirects to login.php.
 */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

$errorMessage = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errorMessage = 'Invalid request token. Please click the button below to sign out.';
    } else {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                (bool) $params['secure'],
                (bool) $params['httponly']
            );
        }
        session_destroy();
        header('Location: login.php?logged_out=1');
        exit;
    }
}

if (!is_logged_in()) {
    header('Location: login.php');
    exit;
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Grandview House — Sign Out</title>
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600&family=Fraunces:opsz,wght@9..144,500&family=IBM+Plex+Mono:wght@400;500&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="style.css?v=2" />
</head>
<body class="auth-page">
  <main class="auth-wrap">
    <div class="auth-card panel">
      <div class="auth-header">
        <a class="brand" href="index.php">Grandview House</a>
        <h1>Sign out</h1>
        <p>End your current admin session for <strong><?= e((string) (current_admin()['name'] ?? 'Admin')) ?></strong>.</p>
      </div>

      <?php if ($errorMessage !== ''): ?>
        <div class="alert alert-error" role="alert"><?= e($errorMessage) ?></div>
      <?php endif; ?>

      <form method="POST" action="logout.php" style="display:flex;gap:10px;justify-content:flex-end;">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>" />
        <a href="index.php" class="btn btn-secondary">Cancel</a>
        <button type="submit" class="btn btn-primary">Confirm sign out</button>
      </form>
    </div>
  </main>
</body>
</html>
