<?php
/**
 * Grandview House — MySQL Connection (mysqli)
 * Default XAMPP credentials: host=localhost, user=root, password=""
 */

declare(strict_types=1);

$db_host = 'localhost';
$db_user = 'root';
$db_pass = '';
$db_name = 'hotel_booking';
$db_port = 3307;

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    $conn = new mysqli($db_host, $db_user, $db_pass, $db_name, $db_port);
    $conn->set_charset('utf8mb4');
} catch (mysqli_sql_exception $e) {
    http_response_code(500);
    die(
        '<div style="font-family:system-ui,sans-serif;max-width:600px;margin:60px auto;padding:24px;border:1px solid #fecaca;background:#fef2f2;color:#991b1b;border-radius:8px;">'
        . '<h2 style="margin:0 0 8px;">Database not ready yet</h2>'
        . '<p style="margin:0 0 14px;">Click the button below to automatically create the <code>hotel_booking</code> database, all 4 tables, and dummy data (make sure MySQL is started in XAMPP).</p>'
        . '<a href="setup.php?auto=1" style="display:inline-block;padding:10px 16px;background:#1b4d45;color:#fff;text-decoration:none;border-radius:8px;font-weight:500;font-size:14px;margin-bottom:14px;">Create database automatically</a>'
        . '<p style="margin:0;font-size:12.5px;color:#7f1d1d;">Details: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '</p>'
        . '</div>'
    );
}

/**
 * Safely escape output for HTML rendering.
 */
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/**
 * Format currency in USD.
 */
function money(float $amount): string
{
    return '$' . number_format($amount, fmod($amount, 1.0) == 0.0 ? 0 : 2);
}

/**
 * Generate a readable booking code like GVH-4821-XK.
 */
function generate_booking_code(): string
{
    $num = random_int(1100, 9999);
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
    $suffix = $chars[random_int(0, strlen($chars) - 1)] . $chars[random_int(0, strlen($chars) - 1)];
    return "GVH-{$num}-{$suffix}";
}

/**
 * Safely resolve a room image path from either bundled images/ or uploaded uploads/.
 * Prevents path traversal by keeping only basename() and allowlisting the folder prefix.
 * Returns null if the file does not exist on disk.
 */
function room_image_url(?string $imageFile): ?string
{
    $value = trim((string) $imageFile);
    if ($value === '') {
        return null;
    }

    if (str_starts_with($value, 'uploads/')) {
        $safeRel = 'uploads/' . basename($value);
        $baseDir = realpath(__DIR__ . '/uploads');
    } else {
        $safeRel = 'images/' . basename($value);
        $baseDir = realpath(__DIR__ . '/images');
    }

    if ($baseDir === false) {
        return null;
    }

    $fullPath = realpath(__DIR__ . '/' . $safeRel);
    if ($fullPath === false || !is_file($fullPath)) {
        return null;
    }

    // Strict directory confinement check
    if (!str_starts_with($fullPath, $baseDir . DIRECTORY_SEPARATOR)) {
        return null;
    }

    return $safeRel;
}

/**
 * Render room card HTML safely (reused by index.php and search.php live fetch).
 */
function render_room_cards_html(array $rooms): string
{
    ob_start();
    if (empty($rooms)) {
        ?>
        <div class="room-empty-state">
          <p style="margin:0 0 6px;font-weight:500;color:var(--ink);">No rooms matched your search.</p>
          <p style="margin:0 0 14px;font-size:13px;color:var(--ink-muted);">Try searching by room number, name, category, bed type, or amenity.</p>
          <a href="index.php" class="btn btn-secondary btn-sm" data-reset-rooms="1">Show all rooms</a>
        </div>
        <?php
    } else {
        foreach ($rooms as $room) {
            $statusClass = 'status-' . strtolower(str_replace(' ', '-', (string) $room['status']));
            $imgPath = room_image_url($room['image_file'] ?? null);
            $cacheBust = '';
            if ($imgPath !== null && str_starts_with($imgPath, 'uploads/')) {
                $mtime = @filemtime(__DIR__ . '/' . $imgPath);
                if ($mtime !== false) {
                    $cacheBust = '?v=' . $mtime;
                }
            }
            ?>
            <article class="room-card">
              <?php if ($imgPath !== null): ?>
                <img src="<?= e($imgPath . $cacheBust) ?>" alt="<?= e($room['name']) ?> — Room <?= e($room['room_number']) ?>" />
              <?php else: ?>
                <div class="room-image-fallback mono">
                  Room <?= e($room['room_number']) ?>
                </div>
              <?php endif; ?>

              <div class="room-card-body">
                <div class="room-meta">
                  <span>
                    <span class="mono">Room <?= e($room['room_number']) ?></span> ·
                    <?= e($room['category']) ?> · Floor <?= (int) $room['floor'] ?>
                  </span>
                  <span class="<?= e($statusClass) ?>"><?= e($room['status']) ?></span>
                </div>

                <h3><?= e($room['name']) ?></h3>
                <p class="room-desc"><?= e($room['description']) ?></p>

                <div class="room-specs">
                  <?= e($room['bed_type']) ?> · Up to <?= (int) $room['capacity'] ?> guests · <?= (int) $room['area_sqm'] ?> m²
                </div>
                <p class="room-amenities"><?= e($room['amenities']) ?></p>

                <div class="room-footer">
                  <div class="room-price mono">
                    <?= e(money((float) $room['nightly_rate'])) ?> <span>/ night</span>
                  </div>
                  <div class="room-card-actions">
                    <a href="room_upload.php?room_id=<?= (int) $room['id'] ?>" class="btn btn-secondary btn-sm">
                      Upload photo
                    </a>
                    <a href="booking_form.php?room_id=<?= (int) $room['id'] ?>" class="btn btn-primary btn-sm">
                      Book room
                    </a>
                  </div>
                </div>
              </div>
            </article>
            <?php
        }
    }
    return (string) ob_get_clean();
}

