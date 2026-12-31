<?php
require_once __DIR__ . '/includes/bootstrap.php';

if (is_logged_in()) {
    redirect(active_role() ? 'home.php' : 'roles.php');
}

$error = null;
$username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    if ($username === '' || $password === '') {
        $error = 'Username dan password wajib diisi.';
    } elseif (attempt_login($username, $password)) {
        redirect(active_role() ? 'home.php' : 'roles.php');
    } else {
        $error = 'Username atau password salah!';
    }
}
$logoFile = null;
foreach (['logo.svg', 'logo.png'] as $__logo) if (is_file(APP_ROOT . '/assets/img/' . $__logo)) { $logoFile = 'assets/img/' . $__logo; break; }
?><!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Login · <?= e(brand_name()) ?></title>
  <link rel="stylesheet" href="<?= url('assets/vendor/bootstrap/css/bootstrap.min.css') ?>">
  <link rel="stylesheet" href="<?= url('assets/vendor/bootstrap-icons/bootstrap-icons.min.css') ?>">
  <link rel="stylesheet" href="<?= url('assets/css/app.css') ?>">
</head>
<body>
<div class="login-shell">
  <div class="login-card">
    <div class="text-center mb-4">
      <?php if ($logoFile): ?><img src="<?= url($logoFile) ?>" alt="" style="height:76px" class="mb-3"><?php else: ?><div class="login-mark"><i class="bi bi-wrench-adjustable-circle-fill"></i></div><?php endif; ?>
      <div class="text-secondary small fw-semibold">Sistem Manajemen Bengkel</div>
      <h1 class="h3 fw-bold mb-0" style="color:var(--brand)"><?= e(brand_name()) ?></h1>
    </div>

    <?php if ($error): ?>
      <div class="alert alert-danger d-flex align-items-center gap-2 py-2"><i class="bi bi-exclamation-circle-fill"></i><span><?= e($error) ?></span></div>
    <?php endif; ?>

    <form method="post" data-once novalidate>
      <?= csrf_field() ?>
      <div class="mb-3">
        <label class="form-label fw-semibold" for="username">Username</label>
        <div class="input-group">
          <span class="input-group-text bg-white"><i class="bi bi-person"></i></span>
          <input class="form-control" id="username" name="username" value="<?= e($username) ?>" autocomplete="username" autofocus required>
        </div>
      </div>
      <div class="mb-4">
        <label class="form-label fw-semibold" for="password">Password</label>
        <div class="input-group">
          <span class="input-group-text bg-white"><i class="bi bi-lock"></i></span>
          <input class="form-control" type="password" id="password" name="password" autocomplete="current-password" required>
          <button class="btn btn-outline-secondary" type="button" data-toggle-password="#password" aria-label="Tampilkan password"><i class="bi bi-eye"></i></button>
        </div>
      </div>
      <button class="btn btn-primary w-100 py-2 fw-bold" type="submit">Login</button>
    </form>
  </div>
</div>
<script src="<?= url('assets/vendor/bootstrap/js/bootstrap.bundle.min.js') ?>"></script>
<script src="<?= url('assets/js/app.js') ?>"></script>
</body>
</html>
