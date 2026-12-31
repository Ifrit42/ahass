<?php
// Variabel opsional sebelum include: $pageTitle
$user = current_user();
$role = active_role();
$logoFile = null;
foreach (['logo.svg', 'logo.png'] as $__logo) if (is_file(APP_ROOT . '/assets/img/' . $__logo)) { $logoFile = 'assets/img/' . $__logo; break; }
unset($__logo);
?><!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e(($pageTitle ?? 'Beranda') . ' · ' . brand_name()) ?></title>
  <link rel="stylesheet" href="<?= url('assets/vendor/bootstrap/css/bootstrap.min.css') ?>">
  <link rel="stylesheet" href="<?= url('assets/vendor/bootstrap-icons/bootstrap-icons.min.css') ?>">
  <link rel="stylesheet" href="<?= url('assets/css/app.css') ?>">
  <script>window.APP = { base: <?= json_encode(base_url()) ?> };</script>
</head>
<body data-role="<?= e($role ?? '') ?>">
<header class="app-header">
  <div class="container-xxl d-flex align-items-center">
    <a class="brand" href="<?= url($user ? 'home.php' : 'login.php') ?>">
      <?php if ($logoFile): ?><img src="<?= url($logoFile) ?>" alt="" class="brand-logo"><?php else: ?><span class="brand-mark"><i class="bi bi-wrench-adjustable-circle-fill"></i></span><?php endif; ?>
      <span class="brand-name"><?= e(brand_name()) ?></span>
    </a>
    <?php if ($user): ?>
      <div class="dropdown ms-auto">
        <button class="user-btn" data-bs-toggle="dropdown" aria-expanded="false">
          <span class="user-name"><?= e($user['full_name']) ?></span>
          <i class="bi bi-person-circle"></i>
        </button>
        <ul class="dropdown-menu dropdown-menu-end shadow">
          <li><h6 class="dropdown-header"><?= e($user['full_name']) ?><?php if ($role): ?><br><span class="fw-normal"><?= e(role_label($role)) ?></span><?php endif; ?></h6></li>
          <?php if (count($user['roles']) > 1): ?>
            <li><a class="dropdown-item" href="<?= url('roles.php') ?>"><i class="bi bi-arrow-left-right me-2"></i>Ganti Role</a></li>
          <?php endif; ?>
          <li>
            <form method="post" action="<?= url('logout.php') ?>">
              <?= csrf_field() ?>
              <button class="dropdown-item text-danger"><i class="bi bi-box-arrow-right me-2"></i>Logout</button>
            </form>
          </li>
        </ul>
      </div>
    <?php endif; ?>
  </div>
</header>
<main class="container-xxl page-wrap">
<?php foreach (take_flashes() as $__flash): ?>
  <div class="alert alert-<?= e($__flash['type']) ?> alert-dismissible fade show" role="alert">
    <?= e($__flash['message']) ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
  </div>
<?php endforeach; ?>
