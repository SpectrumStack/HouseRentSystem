<?php
/**
 * HouseRent - User Login Page
 *
 * Authenticates House Hunters, Contributors/Scouts, and Administrators using
 * email or phone number with password_verify() and PHP session regeneration.
 */

require_once __DIR__ . '/core/db.php';
require_once __DIR__ . '/core/functions.php';

if (is_logged_in()) {
    $user = current_user();
    $target = ($user !== null && $user['role'] === 'admin') ? 'admin/index.php' : 'index.php';
    header('Location: ' . $target);
    exit;
}

$errors     = [];
$identifier = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $identifier = trim((string) ($_POST['identifier'] ?? ''));
    $password   = (string) ($_POST['password'] ?? '');

    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Security token expired. Please reload the page and try again.';
    }
    if ($identifier === '' || $password === '') {
        $errors[] = 'Please enter both your email/phone and password.';
    }

    if (empty($errors)) {
        $pdo             = get_db();
        $normalizedPhone = normalize_phone($identifier);

        $stmt = $pdo->prepare(
            'SELECT id, name, email, phone, password_hash, role
             FROM users
             WHERE email = ? OR phone = ? OR phone = ?
             LIMIT 1'
        );
        $stmt->execute([strtolower($identifier), $identifier, $normalizedPhone]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password_hash'])) {
            $errors[] = 'Invalid email/phone or password.';
        } else {
            session_regenerate_id(true);
            $_SESSION['user_id']    = (int) $user['id'];
            $_SESSION['user_name']  = (string) $user['name'];
            $_SESSION['user_email'] = (string) $user['email'];
            $_SESSION['user_role']  = (string) $user['role'];

            flash_set('success', 'Welcome back, ' . $user['name'] . '!');
            $destination = ($user['role'] === 'admin') ? 'admin/index.php' : 'index.php';
            header('Location: ' . $destination);
            exit;
        }
    }
}

render_header('Sign In');
?>

<div class="auth-wrap">
    <div class="card auth-card">
        <div class="auth-header">
            <div class="auth-brand-row">
                <span class="auth-brand-mark" aria-hidden="true">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="m3 10.5 9-7.5 9 7.5"/>
                        <path d="M5 9.5V20a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V9.5"/>
                        <path d="M9.5 21v-6a1 1 0 0 1 1-1h3a1 1 0 0 1 1 1v6"/>
                    </svg>
                </span>
                <span class="auth-brand-name">HouseRent</span>
            </div>
            <h1>Sign in to your account</h1>
            <p>Access saved team-ups, scout wallet, or admin moderation.</p>
        </div>

        <?php if (!empty($errors)): ?>
            <div class="alert alert-error" role="alert">
                <?php foreach ($errors as $error): ?>
                    <div><?= e($error) ?></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <form method="post" action="login.php" novalidate class="auth-form">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

            <div class="form-group">
                <label class="label" for="identifier">Email or Phone Number</label>
                <input class="input" type="text" id="identifier" name="identifier" value="<?= e($identifier) ?>" required autocomplete="username" placeholder="e.g. scout@houserent.app or 01711000002">
            </div>

            <div class="form-group">
                <label class="label" for="password">Password</label>
                <div class="password-field">
                    <input class="input" type="password" id="password" name="password" required autocomplete="current-password" placeholder="Enter your password">
                    <button type="button" class="password-toggle" data-password-toggle aria-label="Show password" aria-controls="password" aria-pressed="false">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"/>
                            <circle cx="12" cy="12" r="3"/>
                        </svg>
                    </button>
                </div>
            </div>

            <button type="submit" class="btn btn-primary btn-block auth-submit">Sign In</button>
        </form>

        <div class="auth-divider" role="separator" aria-label="Quick demo login">
            <span>Or continue with a demo role</span>
        </div>

        <div class="demo-role-list" data-demo-login-group>
            <button type="button" class="demo-role-card is-admin" data-demo-email="admin@houserent.app" data-demo-password="password123">
                <span class="demo-role-icon" aria-hidden="true">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10Z"/>
                        <path d="m9 12 2 2 4-4"/>
                    </svg>
                </span>
                <span class="demo-role-body">
                    <span class="demo-role-title-row">
                        <span class="demo-role-name">Admin</span>
                        <span class="demo-role-tag">System</span>
                    </span>
                    <span class="demo-role-desc">Moderation, locations &amp; payouts</span>
                </span>
                <span class="demo-role-arrow" aria-hidden="true">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M5 12h14"/>
                        <path d="m12 5 7 7-7 7"/>
                    </svg>
                </span>
            </button>

            <button type="button" class="demo-role-card is-scout" data-demo-email="scout@houserent.app" data-demo-password="password123">
                <span class="demo-role-icon" aria-hidden="true">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M14.5 4h-5L7 7H4a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2h-3l-2.5-3Z"/>
                        <circle cx="12" cy="13" r="3"/>
                    </svg>
                </span>
                <span class="demo-role-body">
                    <span class="demo-role-title-row">
                        <span class="demo-role-name">Scout</span>
                        <span class="demo-role-tag">Contributor</span>
                    </span>
                    <span class="demo-role-desc">Upload To-Let boards &amp; earn points</span>
                </span>
                <span class="demo-role-arrow" aria-hidden="true">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M5 12h14"/>
                        <path d="m12 5 7 7-7 7"/>
                    </svg>
                </span>
            </button>

            <button type="button" class="demo-role-card is-hunter" data-demo-email="hunter@houserent.app" data-demo-password="password123">
                <span class="demo-role-icon" aria-hidden="true">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        <path d="m3 10 9-7 9 7"/>
                        <path d="M5 10v10h14V10"/>
                        <path d="M9 20v-6h6v6"/>
                    </svg>
                </span>
                <span class="demo-role-body">
                    <span class="demo-role-title-row">
                        <span class="demo-role-name">Hunter</span>
                        <span class="demo-role-tag">Tenant</span>
                    </span>
                    <span class="demo-role-desc">Browse homes &amp; join team-ups</span>
                </span>
                <span class="demo-role-arrow" aria-hidden="true">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M5 12h14"/>
                        <path d="m12 5 7 7-7 7"/>
                    </svg>
                </span>
            </button>
        </div>

        <p class="demo-role-note">
            Demo password: <code>password123</code> (uses standard login verification)
        </p>

        <div class="auth-footer">
            New to HouseRent? <a href="register.php">Create an account</a>
        </div>
    </div>
</div>

<?php render_footer(); ?>
