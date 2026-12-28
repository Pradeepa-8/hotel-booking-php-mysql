<?php
/**
 * Grandview House — Admin Login Page
 * Verifies username and password against MySQL using password_verify() and prepared statements.
 */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

$next = safe_redirect_target((string) ($_GET['next'] ?? $_POST['next'] ?? 'index.php'), 'index.php');

if (is_logged_in()) {
    header('Location: ' . $next);
    exit;
}

$authReady = has_configured_admin($conn);
$errorMessage = '';
$infoMessage = '';
$username = '';

if (isset($_GET['logged_out']) && $_GET['logged_out'] === '1') {
    $infoMessage = 'You have been signed out safely.';
}
if (isset($_GET['setup']) && $_GET['setup'] === 'done') {
    $infoMessage = 'Admin account created with password_hash(). You can sign in below.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errorMessage = 'Session expired. Please refresh the page and try again.';
    } elseif (!$authReady) {
        $errorMessage = 'No admin login is set up yet. Open setup_admin.php first to create your admin password.';
    } elseif ($username === '' || $password === '') {
        $errorMessage = 'Please enter both username and password.';
    } else {
        $stmt = $conn->prepare(
            "SELECT id, full_name, username, role, status, password_hash
             FROM admins
             WHERE username = ?
             LIMIT 1"
        );
        $stmt->bind_param('s', $username);
        $stmt->execute();
        $admin = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (
            $admin &&
            $admin['status'] === 'Active' &&
            !empty($admin['password_hash']) &&
            password_verify($password, (string) $admin['password_hash'])
        ) {
            // Prevent session fixation on login
            session_regenerate_id(true);
            $_SESSION['admin_id'] = (int) $admin['id'];
            $_SESSION['admin_username'] = (string) $admin['username'];
            $_SESSION['admin_name'] = (string) $admin['full_name'];
            $_SESSION['admin_role'] = (string) $admin['role'];
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

            header('Location: ' . $next);
            exit;
        } else {
            $errorMessage = 'Invalid username or password.';
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Grandview House — Admin Sign In</title>
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600&family=Fraunces:opsz,wght@9..144,500&family=IBM+Plex+Mono:wght@400;500&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="style.css" />
</head>
<body class="auth-page">
  <main class="auth-wrap">
    <div class="auth-card panel">
      <div class="auth-header">
        <a class="brand" href="login.php">Grandview House</a>
        <h1>Admin sign in</h1>
        <p>Sign in with your admin username and password to manage bookings, customers, and rooms.</p>
      </div>

      <?php if (!$authReady): ?>
        <div class="alert alert-error" style="display:block;">
          <strong>First-time setup required:</strong>
          No admin username/password is configured yet.
          <div style="margin-top:10px;">
            <a href="setup_admin.php" class="btn btn-primary btn-sm">Set up admin account →</a>
          </div>
        </div>
      <?php endif; ?>

      <?php if ($infoMessage !== ''): ?>
        <div class="alert alert-success" role="status"><?= e($infoMessage) ?></div>
      <?php endif; ?>

      <?php if ($errorMessage !== ''): ?>
        <div class="alert alert-error" role="alert"><?= e($errorMessage) ?></div>
      <?php endif; ?>

      <form method="POST" action="login.php" autocomplete="on">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>" />
        <input type="hidden" name="next" value="<?= e($next) ?>" />

        <div class="field">
          <label for="username">Username</label>
          <input
            type="text"
            id="username"
            name="username"
            value="<?= e($username) ?>"
            placeholder="Enter your admin username"
            autocomplete="username"
            required
            autofocus
          />
        </div>

        <div class="field">
          <label for="password">Password</label>
          <input
            type="password"
            id="password"
            name="password"
            placeholder="Enter your password"
            autocomplete="current-password"
            required
          />
        </div>

        <button type="submit" class="btn btn-primary" style="width:100%;padding:11px 16px;font-size:14px;margin-top:4px;">
          Sign in
        </button>
      </form>

      <div class="auth-footer">
        <span>Secured with PHP sessions &amp; <code>password_verify()</code>.</span>
        <a href="setup_admin.php">Admin setup</a>
      </div>
    </div>
  </main>
</body>
</html>
