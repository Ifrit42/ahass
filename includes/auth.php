<?php
if (session_status() === PHP_SESSION_NONE) {
    session_name('ahass_sess');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function is_logged_in(): bool
{
    return current_user() !== null;
}

function active_role(): ?string
{
    return $_SESSION['active_role'] ?? null;
}

/** Cek username+password. Berhasil => isi session & return true. */
function attempt_login(string $username, string $password): bool
{
    $stmt = db()->prepare(
        'SELECT id, username, password_hash, full_name FROM users WHERE username = ? AND is_active = 1 LIMIT 1'
    );
    $stmt->execute([trim($username)]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        usleep(400000);          // redam tebak-tebakan password
        return false;
    }

    if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
        db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
            ->execute([password_hash($password, PASSWORD_DEFAULT), $user['id']]);
    }

    $r = db()->prepare('SELECT role FROM user_roles WHERE user_id = ? ORDER BY FIELD(role,"sa","mechanic","final_inspector","partmen")');
    $r->execute([$user['id']]);
    $roles = $r->fetchAll(PDO::FETCH_COLUMN);

    session_regenerate_id(true);
    $_SESSION = [];
    $_SESSION['user'] = [
        'id'        => (int)$user['id'],
        'username'  => $user['username'],
        'full_name' => $user['full_name'],
        'roles'     => $roles,
    ];
    $_SESSION['active_role'] = count($roles) === 1 ? $roles[0] : null;
    return true;
}

function logout_user(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'] ?? '', $p['secure'] ?? false, $p['httponly'] ?? true);
    }
    session_destroy();
}

function switch_role(string $role): bool
{
    $user = current_user();
    if (!$user || !in_array($role, $user['roles'], true)) return false;
    $_SESSION['active_role'] = $role;
    return true;
}

function require_login(): void
{
    if (!is_logged_in()) {
        redirect('login.php');
    }
}

/** Halaman khusus satu role. Role aktif harus cocok DAN dimiliki user. */
function require_role(string $role): void
{
    require_login();
    if (active_role() === null) {
        redirect('roles.php');
    }
    if (active_role() !== $role || !in_array($role, current_user()['roles'], true)) {
        flash('danger', 'Anda tidak punya akses ke halaman itu dengan role ' . role_label(active_role()) . '.');
        redirect('home.php');
    }
}
