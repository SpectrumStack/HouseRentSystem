<?php
/**
 * HouseRent - Shared Helpers, Security Guards & Light Fluent Layout
 *
 * Centralizes HTML escaping, CSRF tokens, flash messages, session/RBAC auth,
 * phone normalization, category labels, relative timestamps, and page chrome.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set('Asia/Dhaka');

// Persist one-click language switch (English / Bangla) in session.
if (isset($_GET['lang']) && in_array($_GET['lang'], ['en', 'bn'], true)) {
    $_SESSION['lang'] = (string) $_GET['lang'];
}

/**
 * Returns the active UI language code ('en' or 'bn').
 */
function current_lang(): string
{
    return (isset($_SESSION['lang']) && $_SESSION['lang'] === 'bn') ? 'bn' : 'en';
}

/**
 * Returns localized UI text for English or Bangla.
 */
function t(string $en, string $bn): string
{
    return current_lang() === 'bn' ? $bn : $en;
}

/**
 * Builds a URL for switching UI language while keeping current query params.
 */
function lang_switch_url(string $targetLang): string
{
    $params = $_GET;
    $params['lang'] = $targetLang === 'bn' ? 'bn' : 'en';
    $script = basename($_SERVER['SCRIPT_NAME'] ?? 'index.php');
    $qs = http_build_query($params);
    return $script . ($qs !== '' ? '?' . $qs : '');
}

/**
 * Builds a WhatsApp chat URL for a Bangladeshi or international phone number.
 */
function whatsapp_url(string $rawPhone, string $message = ''): string
{
    $digits = preg_replace('/\D+/', '', $rawPhone) ?? '';
    if (str_starts_with($digits, '01') && strlen($digits) === 11) {
        $digits = '88' . $digits;
    } elseif (str_starts_with($digits, '1') && strlen($digits) === 10) {
        $digits = '880' . $digits;
    }

    if ($digits === '') {
        return '';
    }

    $url = 'https://wa.me/' . $digits;
    if ($message !== '') {
        $url .= '?text=' . rawurlencode($message);
    }

    return $url;
}

/**
 * Escapes output safely for HTML rendering to prevent XSS.
 */
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/**
 * Checks whether a user is currently logged in.
 */
function is_logged_in(): bool
{
    return isset($_SESSION['user_id']) && (int) $_SESSION['user_id'] > 0;
}

/**
 * Returns the logged-in user summary from the PHP session, or null if guest.
 */
function current_user(): ?array
{
    if (!is_logged_in()) {
        return null;
    }

    return [
        'id'    => (int) $_SESSION['user_id'],
        'name'  => (string) ($_SESSION['user_name'] ?? 'User'),
        'email' => (string) ($_SESSION['user_email'] ?? ''),
        'role'  => (string) ($_SESSION['user_role'] ?? 'user'),
    ];
}

/**
 * Redirects guests to login.php when a protected page requires authentication.
 */
function require_login(bool $isAdmin = false): void
{
    if (is_logged_in()) {
        return;
    }

    $prefix = $isAdmin ? '../' : '';
    flash_set('warning', 'Please sign in to continue.');
    header('Location: ' . $prefix . 'login.php');
    exit;
}

/**
 * Ensures only System Administrators can access admin/* routes.
 */
function require_admin(): void
{
    require_login(true);

    $user = current_user();
    if ($user === null || $user['role'] !== 'admin') {
        flash_set('error', 'Administrator access is required for that page.');
        header('Location: ../index.php');
        exit;
    }
}

/**
 * Returns (and lazily creates) a per-session CSRF token for HTML forms.
 */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

/**
 * Verifies a submitted CSRF token against the session token.
 */
function verify_csrf(?string $token): bool
{
    if (empty($_SESSION['csrf_token']) || $token === null || $token === '') {
        return false;
    }

    return hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Stores a one-time flash banner message in the session.
 */
function flash_set(string $type, string $message): void
{
    $_SESSION['flash'] = [
        'type'    => $type,
        'message' => $message,
    ];
}

/**
 * Retrieves and clears the pending flash banner message, if any.
 */
function flash_get(): ?array
{
    if (empty($_SESSION['flash']) || !is_array($_SESSION['flash'])) {
        return null;
    }

    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

/**
 * Normalizes phone numbers (e.g. +880 1711-000001 -> 01711000001) for matching.
 */
function normalize_phone(string $raw): string
{
    $digits = preg_replace('/\D+/', '', $raw) ?? '';

    if (str_starts_with($digits, '8801') && strlen($digits) === 13) {
        return '0' . substr($digits, 3);
    }

    if (str_starts_with($digits, '1') && strlen($digits) === 10) {
        return '0' . $digits;
    }

    return $digits;
}

/**
 * Converts a database category code into a clean human-readable label.
 */
function category_label(string $code): string
{
    $labels = [
        'flat'          => t('Family Flat', 'ফ্যামিলি ফ্ল্যাট'),
        'bachelor'      => t('Bachelor', 'ব্যাচেলর'),
        'office'        => t('Office', 'অফিস'),
        'room_sublet'   => t('Room / Seat Sublet', 'রুম / সিট সাবলেট'),
        'godown_sublet' => t('Godown (Gudam) Sublet', 'গোডাউন (গুদাম) সাবলেট'),
    ];

    return $labels[$code] ?? ucfirst(str_replace('_', ' ', $code));
}

/**
 * Formats a MySQL datetime string as a relative age badge (e.g. "4 months ago").
 */
function time_ago(?string $datetime): string
{
    if ($datetime === null || trim($datetime) === '') {
        return 'Recently';
    }

    try {
        $then = new DateTimeImmutable($datetime);
        $now  = new DateTimeImmutable('now');
        if ($then >= $now) {
            return 'Just now';
        }
        $diff = $now->diff($then);

        if ($diff->y > 0) {
            return $diff->y . ($diff->y === 1 ? ' year ago' : ' years ago');
        }
        if ($diff->m > 0) {
            return $diff->m . ($diff->m === 1 ? ' month ago' : ' months ago');
        }
        if ($diff->d >= 7) {
            $weeks = (int) floor($diff->d / 7);
            return $weeks . ($weeks === 1 ? ' week ago' : ' weeks ago');
        }
        if ($diff->d > 0) {
            return $diff->d . ($diff->d === 1 ? ' day ago' : ' days ago');
        }
        if ($diff->h > 0) {
            return $diff->h . ($diff->h === 1 ? ' hour ago' : ' hours ago');
        }
        if ($diff->i > 0) {
            return $diff->i . ($diff->i === 1 ? ' minute ago' : ' minutes ago');
        }

        return 'Just now';
    } catch (Exception $ex) {
        return 'Recently';
    }
}

/**
 * Renders the shared HTML head, Microsoft 365 Light Fluent navbar, and flash banner.
 */
function render_header(string $title, bool $isAdmin = false): void
{
    $prefix   = $isAdmin ? '../' : '';
    $user     = current_user();
    $flash    = flash_get();
    $page     = basename($_SERVER['SCRIPT_NAME'] ?? 'index.php');
    $cssPath  = dirname(__DIR__) . '/assets/style.css';
    $cssVer   = file_exists($cssPath) ? (string) filemtime($cssPath) : '1';
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($title) ?> - HouseRent</title>
    <link rel="icon" type="image/svg+xml" href="<?= e($prefix) ?>assets/favicon.svg">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e($prefix) ?>assets/style.css?v=<?= e($cssVer) ?>">
</head>
<body class="<?= $isAdmin ? 'is-admin-shell' : '' ?>">
    <header class="site-header">
        <div class="container header-inner">
            <a href="<?= e($prefix) ?>index.php" class="brand">
                <span class="brand-mark" aria-hidden="true">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="m3 10.5 9-7.5 9 7.5"/>
                        <path d="M5 9.5V20a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V9.5"/>
                        <path d="M9.5 21v-6a1 1 0 0 1 1-1h3a1 1 0 0 1 1 1v6"/>
                    </svg>
                </span>
                <span class="brand-text">House<span>Rent</span></span>
            </a>

            <nav class="nav-links" aria-label="Main navigation">
                <a href="<?= e($prefix) ?>index.php" class="nav-link<?= (!$isAdmin && $page === 'index.php') ? ' is-active' : '' ?>"><?= e(t('Browse', 'খুঁজুন')) ?></a>
                <a href="<?= e($prefix) ?>post_tolet.php" class="nav-link<?= ($page === 'post_tolet.php') ? ' is-active' : '' ?>"><?= e(t('Post To-Let', 'টু-লেট দিন')) ?></a>
                <a href="<?= e($prefix) ?>wallet.php" class="nav-link<?= ($page === 'wallet.php') ? ' is-active' : '' ?>"><?= e(t('Wallet', 'ওয়ালেট')) ?></a>
                <?php if ($user !== null && $user['role'] === 'admin'): ?>
                    <a href="<?= e($prefix) ?>admin/index.php" class="nav-link<?= $isAdmin ? ' is-active' : '' ?>"><?= e(t('Admin', 'অ্যাডমিন')) ?></a>
                <?php endif; ?>
            </nav>

            <div class="nav-actions">
                <a
                    href="<?= e(lang_switch_url(current_lang() === 'bn' ? 'en' : 'bn')) ?>"
                    class="btn btn-ghost btn-sm"
                    title="Switch language"
                ><?= current_lang() === 'bn' ? 'EN' : 'বাংলা' ?></a>
                <?php if ($user !== null): ?>
                    <span class="nav-user">
                        <span class="nav-user-dot" data-role="<?= e($user['role']) ?>" aria-hidden="true"></span>
                        <span class="nav-user-name"><?= e($user['name']) ?></span>
                        <span class="role-badge" data-role="<?= e($user['role']) ?>"><?= e(ucfirst($user['role'])) ?></span>
                    </span>
                    <a href="<?= e($prefix) ?>logout.php" class="btn btn-ghost btn-sm"><?= e(t('Logout', 'লগআউট')) ?></a>
                <?php else: ?>
                    <a href="<?= e($prefix) ?>login.php" class="btn btn-ghost btn-sm"><?= e(t('Sign In', 'সাইন ইন')) ?></a>
                    <a href="<?= e($prefix) ?>register.php" class="btn btn-primary btn-sm"><?= e(t('Get Started', 'নিবন্ধন')) ?></a>
                <?php endif; ?>
            </div>
        </div>
    </header>

    <main class="container page-main">
        <?php if ($flash !== null): ?>
            <?php
            $allowedTypes = ['success', 'error', 'info', 'warning'];
            $alertType = in_array($flash['type'], $allowedTypes, true) ? $flash['type'] : 'info';
            ?>
            <div class="alert alert-<?= e($alertType) ?>" role="alert">
                <?= e($flash['message']) ?>
            </div>
        <?php endif; ?>
    <?php
}

/**
 * Renders the shared rich dark-slate multi-column footer and includes assets/script.js.
 */
function render_footer(bool $isAdmin = false): void
{
    $prefix = $isAdmin ? '../' : '';
    $jsPath = dirname(__DIR__) . '/assets/script.js';
    $jsVer  = file_exists($jsPath) ? (string) filemtime($jsPath) : '1';
    ?>
    </main>

    <footer class="site-footer">
        <div class="container">
            <div class="footer-grid">
                <div class="footer-brand-col">
                    <a href="<?= e($prefix) ?>index.php" class="brand footer-brand">
                        <span class="brand-mark" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="m3 10.5 9-7.5 9 7.5"/>
                                <path d="M5 9.5V20a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V9.5"/>
                                <path d="M9.5 21v-6a1 1 0 0 1 1-1h3a1 1 0 0 1 1 1v6"/>
                            </svg>
                        </span>
                        <span class="brand-text">House<span>Rent</span></span>
                    </a>
                    <p class="footer-tagline">
                        Digitizing offline To-Let signboards across Bangladesh with crowdsourced photos, OCR phone extraction, grayed-out vacancy history, and co-tenant team-ups.
                    </p>
                </div>

                <div class="footer-col">
                    <h3>Explore</h3>
                    <a href="<?= e($prefix) ?>index.php">Browse Rentals</a>
                    <a href="<?= e($prefix) ?>index.php?show_archived=1">Archived Past Listings</a>
                    <a href="<?= e($prefix) ?>post_tolet.php">Post a To-Let Board</a>
                    <a href="<?= e($prefix) ?>wallet.php">Scout Points Wallet</a>
                </div>

                <div class="footer-col">
                    <h3>Categories</h3>
                    <a href="<?= e($prefix) ?>index.php?category=flat">Family Flats</a>
                    <a href="<?= e($prefix) ?>index.php?category=bachelor">Bachelor Mess</a>
                    <a href="<?= e($prefix) ?>index.php?category=room_sublet">Room Sublets</a>
                    <a href="<?= e($prefix) ?>index.php?category=godown_sublet">Godown / Gudam</a>
                    <a href="<?= e($prefix) ?>index.php?category=office">Office Spaces</a>
                </div>

                <div class="footer-col">
                    <h3>Platform</h3>
                    <a href="<?= e($prefix) ?>login.php">Sign In</a>
                    <a href="<?= e($prefix) ?>register.php">Create Account</a>
                    <span class="footer-meta">8 Divisions &bull; 64 Districts</span>
                    <span class="footer-meta">Map-Free Cascading Search</span>
                </div>
            </div>

            <div class="footer-bottom">
                <span>&copy; <?= date('Y') ?> HouseRent (<code>houserent.app</code>). Crowdsourced To-Let Directory.</span>
                <span>Built for fast, broker-free home hunting</span>
            </div>
        </div>
    </footer>

    <script src="<?= e($prefix) ?>assets/script.js?v=<?= e($jsVer) ?>"></script>
</body>
</html>
    <?php
}

/**
 * Validates an uploaded image file (MIME type, extension, max 5 MB) without saving it yet.
 *
 * @return array{ok: bool, ext?: string, error?: string}
 */
function validate_uploaded_image(array $file): array
{
    $errorCode = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($errorCode !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'File upload failed or no file was selected.'];
    }

    $size = (int) ($file['size'] ?? 0);
    if ($size <= 0 || $size > 5 * 1024 * 1024) {
        return ['ok' => false, 'error' => 'Image size must be between 1 byte and 5 MB.'];
    }

    $tmpPath = (string) ($file['tmp_name'] ?? '');
    if ($tmpPath === '' || !file_exists($tmpPath)) {
        return ['ok' => false, 'error' => 'Temporary upload file is missing.'];
    }

    $origExt     = strtolower((string) pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
    $allowedExts = ['jpg', 'jpeg', 'png', 'webp'];
    if (!in_array($origExt, $allowedExts, true)) {
        return ['ok' => false, 'error' => 'Only JPG, PNG, and WebP images are allowed.'];
    }

    $imgInfo = @getimagesize($tmpPath);
    $mime    = is_array($imgInfo) ? (string) ($imgInfo['mime'] ?? '') : '';

    if ($mime === '' && function_exists('finfo_open')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo !== false) {
            $mime = (string) finfo_file($finfo, $tmpPath);
            finfo_close($finfo);
        }
    }

    $mimeMap = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];

    if (!isset($mimeMap[$mime])) {
        return ['ok' => false, 'error' => 'Uploaded file is not a valid JPG, PNG, or WebP image.'];
    }

    return ['ok' => true, 'ext' => $mimeMap[$mime]];
}

/**
 * Saves a validated HTTP uploaded image safely into assets/uploads/.
 *
 * @return array{ok: bool, path?: string, error?: string}
 */
function save_uploaded_image(array $file, string $prefix = 'tolet'): array
{
    $check = validate_uploaded_image($file);
    if (!$check['ok']) {
        return $check;
    }

    $uploadDir = dirname(__DIR__) . '/assets/uploads';
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true)) {
        return ['ok' => false, 'error' => 'Could not prepare upload directory.'];
    }

    $safePrefix = preg_replace('/[^a-z0-9_-]/i', '', $prefix) ?: 'tolet';
    $filename   = sprintf('%s_%s_%s.%s', $safePrefix, date('Ymd_His'), bin2hex(random_bytes(4)), $check['ext']);
    $destPath   = $uploadDir . '/' . $filename;
    $tmpPath    = (string) $file['tmp_name'];

    if (PHP_SAPI === 'cli' && !is_uploaded_file($tmpPath)) {
        $moved = copy($tmpPath, $destPath);
    } else {
        if (!is_uploaded_file($tmpPath)) {
            return ['ok' => false, 'error' => 'Invalid upload source.'];
        }
        $moved = move_uploaded_file($tmpPath, $destPath);
    }

    if (!$moved) {
        return ['ok' => false, 'error' => 'Failed to save uploaded image to assets/uploads/.'];
    }

    return ['ok' => true, 'path' => 'assets/uploads/' . $filename];
}

/**
 * Finds a matching listing by normalized phone + area; merges new photos into it
 * (auto-restoring grayed_out listings to active) or creates a brand-new listing.
 *
 * @param array<int, array{path: string, type: string}> $extraImages
 * @return array{listing_id: int, mode: string}
 */
function save_listing_or_auto_merge(
    PDO $pdo,
    int $userId,
    array $data,
    string $signboardPath,
    array $extraImages = []
): array {
    $normalizedPhone = normalize_phone((string) $data['landlord_phone']);
    $areaId          = (int) $data['area_id'];

    $pdo->beginTransaction();

    try {
        $matchStmt = $pdo->prepare(
            "SELECT id, status, description
             FROM listings
             WHERE normalized_phone = ? AND area_id = ? AND status IN ('active', 'grayed_out', 'pending')
             ORDER BY CASE status WHEN 'active' THEN 0 WHEN 'grayed_out' THEN 1 ELSE 2 END, id DESC
             LIMIT 1"
        );
        $matchStmt->execute([$normalizedPhone, $areaId]);
        $existing = $matchStmt->fetch();

        if ($existing) {
            $listingId = (int) $existing['id'];
            $wasGrayed = ($existing['status'] === 'grayed_out');

            $newDesc = trim((string) ($data['description'] ?? ''));
            $oldDesc = trim((string) ($existing['description'] ?? ''));
            $mergedDesc = $oldDesc;
            if ($newDesc !== '' && !str_contains($oldDesc, $newDesc)) {
                $mergedDesc = ($oldDesc !== '' ? $oldDesc . "\n\n" : '') . '[New sighting note]: ' . $newDesc;
            }

            if ($wasGrayed) {
                $upd = $pdo->prepare(
                    "UPDATE listings
                     SET status = 'active',
                         marked_rented_at = NULL,
                         last_seen_at = NOW(),
                         monthly_rent = ?,
                         description = ?
                     WHERE id = ?"
                );
                $upd->execute([(int) $data['monthly_rent'], $mergedDesc, $listingId]);
            } else {
                $upd = $pdo->prepare(
                    'UPDATE listings
                     SET last_seen_at = NOW(),
                         monthly_rent = ?,
                         description = ?
                     WHERE id = ?'
                );
                $upd->execute([(int) $data['monthly_rent'], $mergedDesc, $listingId]);
            }

            $imgStmt = $pdo->prepare(
                'INSERT INTO listing_images (listing_id, image_path, image_type, uploaded_by) VALUES (?, ?, ?, ?)'
            );
            $imgStmt->execute([$listingId, $signboardPath, 'signboard', $userId]);
            foreach ($extraImages as $img) {
                $imgStmt->execute([$listingId, $img['path'], $img['type'], $userId]);
            }

            if ($existing['status'] !== 'pending') {
                award_points(
                    $pdo,
                    $userId,
                    15,
                    $wasGrayed ? 'Auto-restored archived To-Let via new signboard sighting' : 'Merged new signboard sighting photo',
                    $listingId
                );
            }

            $pdo->commit();
            return [
                'listing_id' => $listingId,
                'mode'       => $wasGrayed ? 'restored' : 'merged',
                'status'     => $wasGrayed ? 'active' : (string) $existing['status'],
            ];
        }

        $roleStmt = $pdo->prepare('SELECT role FROM users WHERE id = ? LIMIT 1');
        $roleStmt->execute([$userId]);
        $uploaderRole  = (string) ($roleStmt->fetchColumn() ?: 'user');
        $initialStatus = ($uploaderRole === 'admin') ? 'active' : 'pending';

        $insStmt = $pdo->prepare(
            "INSERT INTO listings (
                user_id, country_id, division_id, city_id, area_id,
                title, category, monthly_rent, advance_deposit, bedrooms, bathrooms,
                floor_info, address_line, landlord_phone, normalized_phone,
                description, status, last_seen_at
             ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())"
        );
        $insStmt->execute([
            $userId,
            (int) $data['country_id'],
            (int) $data['division_id'],
            (int) $data['city_id'],
            $areaId,
            (string) $data['title'],
            (string) $data['category'],
            (int) $data['monthly_rent'],
            (int) ($data['advance_deposit'] ?? 0),
            (int) ($data['bedrooms'] ?? 1),
            (int) ($data['bathrooms'] ?? 1),
            (string) ($data['floor_info'] ?? ''),
            (string) $data['address_line'],
            (string) $data['landlord_phone'],
            $normalizedPhone,
            trim((string) ($data['description'] ?? '')),
            $initialStatus,
        ]);

        $newId   = (int) $pdo->lastInsertId();
        $imgStmt = $pdo->prepare(
            'INSERT INTO listing_images (listing_id, image_path, image_type, uploaded_by) VALUES (?, ?, ?, ?)'
        );
        $imgStmt->execute([$newId, $signboardPath, 'signboard', $userId]);
        foreach ($extraImages as $img) {
            $imgStmt->execute([$newId, $img['path'], $img['type'], $userId]);
        }

        if ($initialStatus === 'active') {
            award_listing_approval_points($pdo, $newId);
        }

        $pdo->commit();
        return [
            'listing_id' => $newId,
            'mode'       => 'created',
            'status'     => $initialStatus,
        ];
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $ex;
    }
}

/**
 * Credits or debits contributor points and appends an entry in point_transactions.
 * Must be called within an active transaction when paired with other writes.
 */
function award_points(PDO $pdo, int $userId, int $points, string $reason, ?int $listingId = null): void
{
    if ($userId <= 0 || $points === 0) {
        return;
    }

    $txStmt = $pdo->prepare(
        'INSERT INTO point_transactions (user_id, listing_id, points, reason) VALUES (?, ?, ?, ?)'
    );
    $txStmt->execute([$userId, $listingId, $points, mb_substr($reason, 0, 120)]);

    $userStmt = $pdo->prepare('UPDATE users SET points_balance = GREATEST(0, points_balance + ?) WHERE id = ?');
    $userStmt->execute([$points, $userId]);
}

/**
 * Computes and awards points for an approved To-Let upload (base + bonus photos + details).
 * Prevents duplicate approval rewards on the same listing.
 */
function award_listing_approval_points(PDO $pdo, int $listingId): int
{
    $listingStmt = $pdo->prepare(
        'SELECT id, user_id, advance_deposit, description FROM listings WHERE id = ? LIMIT 1'
    );
    $listingStmt->execute([$listingId]);
    $listing = $listingStmt->fetch();
    if (!$listing) {
        return 0;
    }

    $dupStmt = $pdo->prepare(
        "SELECT id FROM point_transactions WHERE listing_id = ? AND reason LIKE 'Approved To-Let%' LIMIT 1"
    );
    $dupStmt->execute([$listingId]);
    if ($dupStmt->fetch()) {
        return 0;
    }

    $imgStmt = $pdo->prepare('SELECT COUNT(*) FROM listing_images WHERE listing_id = ?');
    $imgStmt->execute([$listingId]);
    $imageCount = (int) $imgStmt->fetchColumn();

    $points = 50; // Base reward for verified To-Let signboard photo
    $parts  = ['Approved To-Let signboard upload'];

    if ($imageCount > 1) {
        $points += 20;
        $parts[] = 'extra photos';
    }

    $hasDetails = ((int) $listing['advance_deposit'] > 0) || (mb_strlen(trim((string) $listing['description'])) >= 20);
    if ($hasDetails) {
        $points += 15;
        $parts[] = 'complete details';
    }

    award_points($pdo, (int) $listing['user_id'], $points, implode(' + ', $parts), $listingId);
    return $points;
}
