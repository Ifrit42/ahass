<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/partmen.php';   // workshop_name()
require_login();

$user = current_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    if (switch_role((string)($_POST['role'] ?? ''))) {
        redirect('home.php');
    }
    flash('danger', 'Role tidak valid.');
    redirect('roles.php');
}

// Satu role saja: tidak perlu memilih
if (count($user['roles']) === 1) {
    switch_role($user['roles'][0]);
    redirect('home.php');
}

$icons = ['sa' => 'bi-person-vcard', 'mechanic' => 'bi-tools', 'final_inspector' => 'bi-clipboard-check', 'partmen' => 'bi-boxes'];
$pageTitle = 'Pilih Role';
require __DIR__ . '/includes/header.php';
?>
<div class="row g-4 align-items-stretch">
  <div class="col-12 col-lg-5">
    <div class="role-hero center h-100">
      <div class="hero-avatar" style="width:104px;height:104px;font-size:3.8rem"><i class="bi bi-person-fill"></i></div>
      <div class="hero-line"></div>
      <h1 class="role-title">Hello, <?= e($user['full_name']) ?></h1>
      <div class="opacity-75"><?= e(workshop_name()) ?></div>
    </div>
  </div>
  <div class="col-12 col-lg-7 d-flex flex-column justify-content-center">
    <h2 class="page-title mb-3" style="font-size:1.9rem">Pilih Role Anda</h2>
    <?php foreach ($user['roles'] as $r): ?>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="role" value="<?= e($r) ?>">
        <button class="menu-row card w-100 text-start">
          <span class="menu-icon"><i class="bi <?= e($icons[$r] ?? 'bi-person') ?>"></i></span>
          <span class="flex-grow-1 fw-bold fs-5"><?= e(role_label($r)) ?></span>
          <?php if (active_role() === $r): ?><span class="badge text-bg-primary">Aktif</span><?php endif; ?>
          <span class="arrow-circle"><i class="bi bi-arrow-right"></i></span>
        </button>
      </form>
    <?php endforeach; ?>
  </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
