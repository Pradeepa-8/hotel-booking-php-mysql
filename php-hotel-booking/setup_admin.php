<?php
/**
 * Grandview House — Safe Admin Auth Setup / Migration Tool
 * 1. Safely adds `username` and `password_hash` columns to `admins` if missing (keeps all existing data).
 * 2. Lets you set/create an admin username & password saved using password_hash().
 * 3. Locks itself once an admin password exists (requires login to add/update more admins).
 *
 * NOTE: Do NOT hardcode real passwords in this file before pushing to GitHub.
 */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

$migrationNotes = [];
$errorMessage = '';
$successMessage = '';

// Step 1: Automatically add missing columns without losing existing rows
try {
    $colCheck = $conn->query(
        "SELECT COLUMN_NAME
         FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = 'admins'"
    );
    $existingCols = [];
    while ($row = $colCheck->fetch_assoc()) {
        $existingCols[] = $row['COLUMN_NAME'];
    }

    if (!in_array('username', $existingCols, true)) {
        $conn->query("ALTER TABLE `admins` ADD COLUMN `username` VARCHAR(60) DEFAULT NULL AFTER `email`");
        $conn->query("ALTER TABLE `admins` ADD UNIQUE KEY `uq_admins_username` (`username`)");
        $migrationNotes[] = 'Added `username` column to `admins` table.';
    }

    if (!in_array('password_hash', $existingCols, true)) {
        $conn->query("ALTER TABLE `admins` ADD COLUMN `password_hash` VARCHAR(255) DEFAULT NULL AFTER `username`");
        $migrationNotes[] = 'Added `password_hash` column to `admins` table.';
    }
} catch (mysqli_sql_exception $ex) {
    $errorMessage = 'Schema check error: ' . $ex->getMessage();
}

$hasAdminPassword = has_configured_admin($conn);
$isLocked = $hasAdminPassword && !is_logged_in();

$admins = $conn->query(
    "SELECT id, full_name, email, role, status, username,
            CASE WHEN password_hash IS NOT NULL AND password_hash <> '' THEN 1 ELSE 0 END AS has_pw
     FROM admins
     ORDER BY id ASC"
)->fetch_all(MYSQLI_ASSOC);

$selectedAdminId = (int) ($admins[0]['id'] ?? 0);
$usernameInput = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$isLocked) {
    $selectedAdminId = (int) ($_POST['admin_id'] ?? 0);
    $usernameInput = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errorMessage = 'Session expired. Please reload the page and try again.';
    } elseif ($selectedAdminId <= 0) {
        $errorMessage = 'Please choose an admin record.';
    } elseif (!preg_match('/^[a-zA-Z0-9._-]{3,40}$/', $usernameInput)) {
        $errorMessage = 'Username must be 3–40 characters (letters, numbers, dot, underscore, or hyphen).';
    } elseif (strlen($password) < 6) {
        $errorMessage = 'Password must be at least 6 characters long.';
    } elseif ($password !== $confirmPassword) {
        $errorMessage = 'Password and confirm password do not match.';
    } else {
        try {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $conn->prepare(
                "UPDATE admins
                 SET username = ?, password_hash = ?, status = 'Active'
                 WHERE id = ?"
            );
            $stmt->bind_param('ssi', $usernameInput, $hash, $selectedAdminId);
            $stmt->execute();
            $stmt->close();

            if (!is_logged_in()) {
                header('Location: login.php?setup=done');
                exit;
            }

            $successMessage = "Admin credentials saved securely using password_hash() for username \"{$usernameInput}\".";
            $hasAdminPassword = true;
            $admins = $conn->query(
                "SELECT id, full_name, email, role, status, username,
                        CASE WHEN password_hash IS NOT NULL AND password_hash <> '' THEN 1 ELSE 0 END AS has_pw
                 FROM admins
                 ORDER BY id ASC"
            )->fetch_all(MYSQLI_ASSOC);
        } catch (mysqli_sql_exception $ex) {
            if ($ex->getCode() === 1062) {
                $errorMessage = 'That username is already used by another admin.';
            } else {
                $errorMessage = 'Database error: ' . $ex->getMessage();
            }
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Grandview House — Admin Account Setup</title>
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600&family=Fraunces:opsz,wght@9..144,500&family=IBM+Plex+Mono:wght@400;500&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="style.css?v=3" />
</head>
<body class="auth-page">
  <main class="auth-wrap" style="max-width:520px;">
    <div class="auth-card panel">
      <div class="auth-header">
        <a class="brand" href="login.php">Grandview House</a>
        <h1>Admin account setup</h1>
        <p>Safely adds <code>username</code> and <code>password_hash</code> columns to <code>admins</code> and saves your password with <code>password_hash()</code>.</p>
      </div>

      <?php if (!empty($migrationNotes)): ?>
        <div class="alert alert-success" style="display:block;">
          <strong>Database updated:</strong>
          <ul style="margin:6px 0 0;padding-left:18px;font-size:13px;">
            <?php foreach ($migrationNotes as $note): ?>
              <li><?= e($note) ?></li>
            <?php endforeach; ?>
          </ul>
        </div>
      <?php endif; ?>

      <?php if ($successMessage !== ''): ?>
        <div class="alert alert-success" role="status"><?= e($successMessage) ?></div>
      <?php endif; ?>

      <?php if ($errorMessage !== ''): ?>
        <div class="alert alert-error" role="alert"><?= e($errorMessage) ?></div>
      <?php endif; ?>

      <?php if ($isLocked): ?>
        <div class="alert alert-error" style="display:block;">
          <strong>Setup locked:</strong> An admin login is already configured. Please sign in first to update or add another admin's credentials.
        </div>
        <div style="display:flex;justify-content:flex-end;gap:10px;">
          <a href="login.php" class="btn btn-primary">Go to sign in</a>
        </div>
      <?php else: ?>
        <form method="POST" action="setup_admin.php">
          <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>" />

          <div class="field">
            <label for="admin_id">Select admin record</label>
            <select id="admin_id" name="admin_id" required>
              <?php foreach ($admins as $a): ?>
                <option value="<?= (int) $a['id'] ?>" <?= $selectedAdminId === (int) $a['id'] ? 'selected' : '' ?>>
                  <?= e($a['full_name']) ?> (<?= e($a['role']) ?>)<?= (int) $a['has_pw'] === 1 ? ' — password set' : '' ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="field">
            <label for="username">Username</label>
            <input
              type="text"
              id="username"
              name="username"
              value="<?= e($usernameInput) ?>"
              placeholder="e.g. admin"
              autocomplete="username"
              required
            />
          </div>

          <div class="field">
            <label for="password">New password (stored as hash only)</label>
            <div class="password-wrap">
              <input
                type="password"
                id="password"
                name="password"
                placeholder="At least 6 characters"
                autocomplete="new-password"
                required
              />
              <button
                type="button"
                class="password-toggle"
                data-toggle-password="password"
                aria-label="Show password"
                aria-pressed="false"
              >
                <svg class="icon-eye" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                  <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z" />
                  <circle cx="12" cy="12" r="3" />
                </svg>
                <svg class="icon-eye-off" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="display:none;">
                  <path d="M10.733 5.076a10.744 10.744 0 0 1 11.205 6.575 1 1 0 0 1 0 .696 10.747 10.747 0 0 1-1.444 2.49" />
                  <path d="M14.084 14.158a3 3 0 0 1-4.242-4.242" />
                  <path d="M17.479 17.499a10.75 10.75 0 0 1-15.417-5.151 1 1 0 0 1 0-.696 10.75 10.75 0 0 1 4.446-5.143" />
                  <path d="m2 2 20 20" />
                </svg>
              </button>
            </div>
          </div>

          <div class="field">
            <label for="confirm_password">Confirm password</label>
            <div class="password-wrap">
              <input
                type="password"
                id="confirm_password"
                name="confirm_password"
                placeholder="Re-enter password"
                autocomplete="new-password"
                required
              />
              <button
                type="button"
                class="password-toggle"
                data-toggle-password="confirm_password"
                aria-label="Show confirm password"
                aria-pressed="false"
              >
                <svg class="icon-eye" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                  <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z" />
                  <circle cx="12" cy="12" r="3" />
                </svg>
                <svg class="icon-eye-off" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="display:none;">
                  <path d="M10.733 5.076a10.744 10.744 0 0 1 11.205 6.575 1 1 0 0 1 0 .696 10.747 10.747 0 0 1-1.444 2.49" />
                  <path d="M14.084 14.158a3 3 0 0 1-4.242-4.242" />
                  <path d="M17.479 17.499a10.75 10.75 0 0 1-15.417-5.151 1 1 0 0 1 0-.696 10.75 10.75 0 0 1 4.446-5.143" />
                  <path d="m2 2 20 20" />
                </svg>
              </button>
            </div>
          </div>

          <button type="submit" class="btn btn-primary" style="width:100%;padding:11px 16px;font-size:14px;">
            Save hashed admin credentials
          </button>
        </form>

        <div class="auth-footer">
          <span>Your real password is never written to code or GitHub.</span>
          <a href="<?= is_logged_in() ? 'index.php' : 'login.php' ?>"><?= is_logged_in() ? 'Back to app' : 'Back to login' ?></a>
        </div>
      <?php endif; ?>
    </div>
  </main>

  <script>
    document.querySelectorAll('[data-toggle-password]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var input = document.getElementById(btn.dataset.togglePassword);
        if (!input) return;
        var showing = input.type === 'text';
        input.type = showing ? 'password' : 'text';
        btn.setAttribute('aria-pressed', showing ? 'false' : 'true');
        btn.setAttribute('aria-label', showing ? 'Show password' : 'Hide password');
        btn.querySelector('.icon-eye').style.display = showing ? 'block' : 'none';
        btn.querySelector('.icon-eye-off').style.display = showing ? 'none' : 'block';
      });
    });
  </script>
</body>
</html>
