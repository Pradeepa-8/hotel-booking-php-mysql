<?php
/**
 * Grandview House — Room Photo Upload Form (Protected by auth.php)
 * Accepts only JPG and PNG files under 2 MB with strict server-side validation.
 */

declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_login();

const MAX_UPLOAD_BYTES = 2097152; // 2 MB

$allowedMimeToExt = [
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
];
$allowedExtensions = ['jpg', 'jpeg', 'png'];
$allowedImageTypes = [IMAGETYPE_JPEG, IMAGETYPE_PNG];

// Load all rooms for selector dropdown
$rooms = $conn->query("SELECT id, room_number, name, category, floor, nightly_rate, status, image_file FROM rooms ORDER BY room_number ASC")->fetch_all(MYSQLI_ASSOC);
$roomMap = [];
foreach ($rooms as $r) {
    $roomMap[(int) $r['id']] = $r;
}

$selectedRoomId = (int) ($_POST['room_id'] ?? $_GET['room_id'] ?? ($rooms[0]['id'] ?? 0));
if (!isset($roomMap[$selectedRoomId]) && !empty($rooms)) {
    $selectedRoomId = (int) $rooms[0]['id'];
}

$successMessage = '';
$errorMessage = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errorMessage = 'Invalid or expired form token. Please reload the page and try again.';
    } elseif (!isset($roomMap[$selectedRoomId])) {
        $errorMessage = 'Please select a valid room from the list.';
    } elseif (!isset($_FILES['room_image']) || !is_array($_FILES['room_image'])) {
        $errorMessage = 'Please choose a JPG or PNG image file to upload.';
    } else {
        $file = $_FILES['room_image'];
        $errCode = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);

        if ($errCode === UPLOAD_ERR_NO_FILE) {
            $errorMessage = 'No file selected. Please choose a JPG or PNG image under 2 MB.';
        } elseif ($errCode === UPLOAD_ERR_INI_SIZE || $errCode === UPLOAD_ERR_FORM_SIZE) {
            $errorMessage = 'File is too large. Only JPG and PNG images under 2 MB are allowed.';
        } elseif ($errCode !== UPLOAD_ERR_OK) {
            $errorMessage = 'Upload failed (error code ' . $errCode . '). Please try again.';
        } else {
            $tmpPath = (string) ($file['tmp_name'] ?? '');
            $origName = (string) ($file['name'] ?? '');
            $fileSize = (int) ($file['size'] ?? 0);
            $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));

            if ($fileSize <= 0 || $fileSize > MAX_UPLOAD_BYTES) {
                $errorMessage = 'File size must be greater than 0 and strictly under 2 MB.';
            } elseif (!in_array($ext, $allowedExtensions, true)) {
                $errorMessage = 'Invalid file format. Only JPG (.jpg, .jpeg) and PNG (.png) images are allowed.';
            } elseif (!is_uploaded_file($tmpPath)) {
                $errorMessage = 'Upload verification failed. Please select the file again.';
            } else {
                // Inspect actual file bytes with finfo
                $detectedMime = '';
                if (class_exists('finfo')) {
                    $finfo = new finfo(FILEINFO_MIME_TYPE);
                    $detectedMime = (string) $finfo->file($tmpPath);
                } elseif (function_exists('mime_content_type')) {
                    $detectedMime = (string) mime_content_type($tmpPath);
                }

                // Verify genuine image header & dimensions
                $imageInfo = @getimagesize($tmpPath);
                $imageType = is_array($imageInfo) ? (int) ($imageInfo[2] ?? 0) : 0;

                if (
                    !isset($allowedMimeToExt[$detectedMime]) ||
                    !in_array($imageType, $allowedImageTypes, true)
                ) {
                    $errorMessage = 'The selected file is not a valid JPG or PNG image.';
                } else {
                    $safeExt = $allowedMimeToExt[$detectedMime];
                    $uploadsDir = __DIR__ . '/uploads';

                    if (!is_dir($uploadsDir)) {
                        @mkdir($uploadsDir, 0755, true);
                    }

                    // Ensure script execution protection exists inside uploads/
                    $htaccessPath = $uploadsDir . '/.htaccess';
                    if (!file_exists($htaccessPath)) {
                        $rules = "Options -Indexes\n<IfModule mod_php.c>\nphp_flag engine off\n</IfModule>\n<IfModule mod_php8.c>\nphp_flag engine off\n</IfModule>\n<FilesMatch \"\\.(php|phtml|phar|cgi|pl|py|sh)$\">\nRequire all denied\n</FilesMatch>\n";
                        @file_put_contents($htaccessPath, $rules);
                    }

                    $realUploadsDir = realpath($uploadsDir);
                    if ($realUploadsDir === false || !is_writable($realUploadsDir)) {
                        $errorMessage = 'The uploads folder is not writable. Please check folder permissions.';
                    } else {
                        $newFilename = 'room_' . $selectedRoomId . '_' . bin2hex(random_bytes(8)) . '.' . $safeExt;
                        $targetPath = $realUploadsDir . DIRECTORY_SEPARATOR . $newFilename;
                        $relativePath = 'uploads/' . $newFilename;

                        // Confirm resolved path stays strictly inside uploads/
                        if (!str_starts_with($targetPath, $realUploadsDir . DIRECTORY_SEPARATOR)) {
                            $errorMessage = 'Invalid upload destination path.';
                        } elseif (!move_uploaded_file($tmpPath, $targetPath)) {
                            $errorMessage = 'Could not save the uploaded image to the server.';
                        } else {
                            @chmod($targetPath, 0644);
                            $oldImage = (string) ($roomMap[$selectedRoomId]['image_file'] ?? '');

                            // Persist new photo path using prepared UPDATE
                            $uStmt = $conn->prepare("UPDATE rooms SET image_file = ? WHERE id = ?");
                            $uStmt->bind_param('si', $relativePath, $selectedRoomId);
                            $uStmt->execute();
                            $uStmt->close();

                            // Clean up previous user-uploaded file only (never delete bundled images/)
                            if (str_starts_with($oldImage, 'uploads/')) {
                                $oldSafe = $realUploadsDir . DIRECTORY_SEPARATOR . basename($oldImage);
                                $oldReal = realpath($oldSafe);
                                if (
                                    $oldReal !== false &&
                                    $oldReal !== $targetPath &&
                                    is_file($oldReal) &&
                                    str_starts_with($oldReal, $realUploadsDir . DIRECTORY_SEPARATOR)
                                ) {
                                    @unlink($oldReal);
                                }
                            }

                            $roomMap[$selectedRoomId]['image_file'] = $relativePath;
                            $kb = number_format($fileSize / 1024, 1);
                            $dims = (int) $imageInfo[0] . ' × ' . (int) $imageInfo[1] . ' px';
                            $successMessage = "Photo updated for Room {$roomMap[$selectedRoomId]['room_number']} — {$roomMap[$selectedRoomId]['name']} ({$safeExt}, {$kb} KB, {$dims}).";
                        }
                    }
                }
            }
        }
    }
}

$selectedRoom = $roomMap[$selectedRoomId] ?? null;
$currentImgUrl = $selectedRoom ? room_image_url($selectedRoom['image_file'] ?? null) : null;
$roomPreviewsJson = [];
foreach ($roomMap as $rid => $r) {
    $img = room_image_url($r['image_file'] ?? null);
    if ($img !== null && str_starts_with($img, 'uploads/')) {
        $mt = @filemtime(__DIR__ . '/' . $img);
        if ($mt !== false) {
            $img .= '?v=' . $mt;
        }
    }
    $roomPreviewsJson[(string) $rid] = [
        'label' => 'Room ' . $r['room_number'] . ' — ' . $r['name'],
        'meta'  => $r['category'] . ' · Floor ' . (int) $r['floor'] . ' · ' . money((float) $r['nightly_rate']) . '/night',
        'url'   => $img ?? '',
    ];
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Grandview House — Upload Room Photo</title>
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600&family=Fraunces:opsz,wght@9..144,500&family=IBM+Plex+Mono:wght@400;500&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="style.css?v=3" />
</head>
<body>
  <header class="topbar">
    <div class="topbar-inner">
      <a class="brand" href="index.php">Grandview House</a>
      <nav class="nav" aria-label="Primary navigation">
        <a href="index.php">Rooms</a>
        <a href="room_upload.php" class="active">Upload Photo</a>
        <a href="booking_form.php">Book</a>
        <a href="bookings_list.php">Bookings</a>
        <a href="customers.php">Customers</a>
        <a href="tables.php">DB Tables</a>
      </nav>
      <?= render_user_nav() ?>
    </div>
  </header>

  <main class="container">
    <div class="page-header">
      <div>
        <h1>Upload room photo</h1>
        <p>Select a room and upload a JPG or PNG photo under 2 MB. Protected by admin login.</p>
      </div>
      <a href="index.php" class="btn btn-secondary btn-sm">← Back to rooms</a>
    </div>

    <?php if ($successMessage !== ''): ?>
      <div class="alert alert-success" role="status">
        <span><strong>Uploaded:</strong> <?= e($successMessage) ?></span>
        <a href="index.php" class="btn btn-primary btn-sm">View room cards</a>
      </div>
    <?php endif; ?>

    <?php if ($errorMessage !== ''): ?>
      <div class="alert alert-error" role="alert">
        <span><strong>Upload blocked:</strong> <?= e($errorMessage) ?></span>
      </div>
    <?php endif; ?>

    <?php if (empty($rooms)): ?>
      <section class="panel" style="text-align:center;">
        <h2>No rooms found</h2>
        <p style="color:var(--ink-muted);font-size:14px;">Import the database schema first using <code>setup.php</code>.</p>
      </section>
    <?php else: ?>
      <div class="form-layout">
        <section class="panel">
          <h2>Photo upload form</h2>
          <p class="panel-sub">Only <strong>JPG</strong> (<code>.jpg</code>, <code>.jpeg</code>) and <strong>PNG</strong> (<code>.png</code>) files strictly under <strong>2 MB</strong> are accepted.</p>

          <form method="POST" action="room_upload.php" enctype="multipart/form-data" id="uploadForm">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>" />
            <input type="hidden" name="MAX_FILE_SIZE" value="<?= MAX_UPLOAD_BYTES ?>" />

            <div class="field">
              <label for="room_id">Select room *</label>
              <select id="room_id" name="room_id" required>
                <?php foreach ($rooms as $r): ?>
                  <option value="<?= (int) $r['id'] ?>" <?= (int) $r['id'] === $selectedRoomId ? 'selected' : '' ?>>
                    Room <?= e($r['room_number']) ?> — <?= e($r['name']) ?> (<?= e($r['category']) ?>, <?= e(money((float) $r['nightly_rate'])) ?>/night)
                  </option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="field">
              <label for="room_image">Room image file (JPG / PNG, max 2 MB) *</label>
              <div class="upload-dropzone" id="dropzone">
                <input
                  type="file"
                  id="room_image"
                  name="room_image"
                  accept=".jpg,.jpeg,.png,image/jpeg,image/png"
                  required
                />
                <div class="upload-dropzone-text">
                  <strong id="fileChosenTitle">Click to choose an image file</strong>
                  <span id="fileChosenMeta">JPG or PNG only · Maximum file size 2 MB</span>
                </div>
              </div>
              <p id="clientError" class="upload-client-error" role="alert" hidden></p>
            </div>

            <ul class="upload-rules">
              <li>Allowed formats: <strong>JPG / JPEG</strong> and <strong>PNG</strong></li>
              <li>Maximum size: <strong>2 MB</strong> (checked in browser and on server)</li>
              <li>Server verifies real image bytes with <code>finfo</code> and <code>getimagesize()</code></li>
              <li>Uploaded files are saved with safe random names inside <code>uploads/</code></li>
            </ul>

            <div style="display:flex;justify-content:flex-end;gap:10px;padding-top:16px;border-top:1px solid var(--border);margin-top:20px;">
              <a href="index.php" class="btn btn-secondary">Cancel</a>
              <button type="submit" class="btn btn-primary" id="submitUploadBtn">Upload &amp; save photo</button>
            </div>
          </form>
        </section>

        <aside class="panel" style="padding:0;overflow:hidden;">
          <div class="upload-preview-frame">
            <img
              id="previewImage"
              src="<?= e($currentImgUrl ?? '') ?>"
              alt="<?= $selectedRoom ? e($selectedRoom['name']) : 'Room preview' ?>"
              <?= $currentImgUrl === null ? 'hidden' : '' ?>
            />
            <div id="previewFallback" class="room-image-fallback mono" <?= $currentImgUrl !== null ? 'hidden' : '' ?>>
              No photo yet
            </div>
          </div>
          <div style="padding:20px 22px;">
            <p class="mono" id="previewBadge" style="font-size:11.5px;color:var(--accent);margin:0 0 6px;font-weight:500;">
              Current photo
            </p>
            <h3 id="previewTitle" style="font-size:20px;margin:0 0 4px;">
              <?= $selectedRoom ? e('Room ' . $selectedRoom['room_number'] . ' — ' . $selectedRoom['name']) : '' ?>
            </h3>
            <p id="previewMeta" style="font-size:13px;color:var(--ink-muted);margin:0;">
              <?= $selectedRoom ? e($selectedRoom['category'] . ' · Floor ' . (int) $selectedRoom['floor'] . ' · ' . money((float) $selectedRoom['nightly_rate']) . '/night') : '' ?>
            </p>
          </div>
        </aside>
      </div>
    <?php endif; ?>
  </main>

  <script>
    (function () {
      const MAX_BYTES = <?= MAX_UPLOAD_BYTES ?>;
      const ALLOWED_TYPES = ['image/jpeg', 'image/png'];
      const ALLOWED_EXTS = ['jpg', 'jpeg', 'png'];
      const roomPreviews = <?= json_encode($roomPreviewsJson) ?>;

      const roomSelect = document.getElementById('room_id');
      const fileInput = document.getElementById('room_image');
      const form = document.getElementById('uploadForm');
      const dropzone = document.getElementById('dropzone');
      const fileChosenTitle = document.getElementById('fileChosenTitle');
      const fileChosenMeta = document.getElementById('fileChosenMeta');
      const clientError = document.getElementById('clientError');
      const submitBtn = document.getElementById('submitUploadBtn');

      const previewImage = document.getElementById('previewImage');
      const previewFallback = document.getElementById('previewFallback');
      const previewBadge = document.getElementById('previewBadge');
      const previewTitle = document.getElementById('previewTitle');
      const previewMeta = document.getElementById('previewMeta');

      let activeObjectUrl = null;

      function setError(message) {
        if (!message) {
          clientError.hidden = true;
          clientError.textContent = '';
          dropzone.classList.remove('has-error');
          submitBtn.disabled = false;
        } else {
          clientError.hidden = false;
          clientError.textContent = message;
          dropzone.classList.add('has-error');
          submitBtn.disabled = true;
        }
      }

      function showCurrentRoomPreview() {
        if (!roomSelect) return;
        const info = roomPreviews[roomSelect.value];
        if (!info) return;
        previewTitle.textContent = info.label;
        previewMeta.textContent = info.meta;
        previewBadge.textContent = 'Current photo';
        if (info.url) {
          previewImage.src = info.url;
          previewImage.hidden = false;
          previewFallback.hidden = true;
        } else {
          previewImage.hidden = true;
          previewFallback.hidden = false;
        }
      }

      if (roomSelect) {
        roomSelect.addEventListener('change', function () {
          if (!fileInput.files || fileInput.files.length === 0) {
            showCurrentRoomPreview();
          } else {
            const info = roomPreviews[roomSelect.value];
            if (info) {
              previewTitle.textContent = info.label;
              previewMeta.textContent = info.meta;
            }
          }
        });
      }

      function validateSelectedFile(file) {
        if (activeObjectUrl) {
          URL.revokeObjectURL(activeObjectUrl);
          activeObjectUrl = null;
        }

        if (!file) {
          fileChosenTitle.textContent = 'Click to choose an image file';
          fileChosenMeta.textContent = 'JPG or PNG only · Maximum file size 2 MB';
          setError('');
          showCurrentRoomPreview();
          return true;
        }

        const ext = (file.name.split('.').pop() || '').toLowerCase();
        const kb = (file.size / 1024).toFixed(1);
        const mb = (file.size / (1024 * 1024)).toFixed(2);
        fileChosenTitle.textContent = file.name;
        fileChosenMeta.textContent = file.size > 1048576 ? mb + ' MB' : kb + ' KB';

        if (!ALLOWED_EXTS.includes(ext) || (file.type && !ALLOWED_TYPES.includes(file.type))) {
          setError('Only JPG (.jpg, .jpeg) and PNG (.png) files are allowed.');
          showCurrentRoomPreview();
          return false;
        }

        if (file.size > MAX_BYTES) {
          setError('File is ' + mb + ' MB. Maximum allowed size is 2 MB.');
          showCurrentRoomPreview();
          return false;
        }

        if (file.size === 0) {
          setError('Selected file appears to be empty.');
          showCurrentRoomPreview();
          return false;
        }

        setError('');
        activeObjectUrl = URL.createObjectURL(file);
        previewImage.src = activeObjectUrl;
        previewImage.hidden = false;
        previewFallback.hidden = true;
        previewBadge.textContent = 'New photo preview (not saved yet)';
        return true;
      }

      if (fileInput) {
        fileInput.addEventListener('change', function () {
          validateSelectedFile(fileInput.files && fileInput.files[0]);
        });
      }

      if (form) {
        form.addEventListener('submit', function (e) {
          const file = fileInput.files && fileInput.files[0];
          if (!file) {
            e.preventDefault();
            setError('Please choose a JPG or PNG image file under 2 MB.');
            return;
          }
          if (!validateSelectedFile(file)) {
            e.preventDefault();
          }
        });
      }
    })();
  </script>
  <?php require __DIR__ . '/footer.php'; ?>
</body>
</html>
