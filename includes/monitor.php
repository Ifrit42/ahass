<?php
/**
 * Tabel pemantauan status (Antrian Selesai milik SA, Tugas Selesai milik Final Inspector).
 * $cfg: pageTitle, backText, backHref, title, subtitle, tabs[key=>[label,count]], cols[], rows[], guide[title,note,items[[label,css,desc]]], foot[left,right]
 * baris: group, code, pkb, dur[text,css], plat, tipe, cust, ringkas[title,sub], mech[name,sub], status[label,css,sub], action[label,href|null], css, search
 */
function render_monitor(array $cfg): void
{
    $pageTitle = $cfg['pageTitle'];
    require __DIR__ . '/header.php';
    page_top($cfg['backText'], $cfg['backHref']);
    ?>
    <h1 class="page-title mb-1"><?= e($cfg['title']) ?></h1>
    <p class="page-sub"><?= e($cfg['subtitle']) ?></p>

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
      <div class="d-flex flex-wrap gap-2" id="monTabs">
        <?php $i = 0; foreach ($cfg['tabs'] as $key => [$label, $n]): ?>
          <button type="button" class="mon-tab <?= $i++ === 0 ? 'active' : '' ?>" data-group="<?= e($key) ?>"><?= e($label) ?> <span class="mon-count"><?= (int)$n ?></span></button>
        <?php endforeach; ?>
      </div>
      <div class="input-group search-box" style="max-width:24rem">
        <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
        <input type="search" class="form-control" id="monSearch" placeholder="<?= e($cfg['search']) ?>" autocomplete="off">
      </div>
    </div>

    <div class="mon-head d-none d-lg-grid"><?php foreach ($cfg['cols'] as $c): ?><span><?= e($c) ?></span><?php endforeach; ?></div>
    <div id="monList">
    <?php foreach ($cfg['rows'] as $r): ?>
      <div class="mon-row <?= e($r['css'] ?? '') ?>" data-group="<?= e($r['group']) ?>" data-search="<?= e(strtolower($r['search'])) ?>">
        <div><span class="mon-chip"><small>ANTRIAN</small><b><?= e($r['code']) ?></b></span></div>
        <div><div class="fw-bold small"><?= e($r['pkb']) ?></div><div class="small <?= e($r['dur'][1] ?? 'text-secondary') ?>"><?= e($r['dur'][0]) ?></div></div>
        <div><div class="fw-bold fs-5 lh-sm"><?= e($r['plat']) ?></div><div class="small text-secondary"><?= e($r['tipe']) ?></div></div>
        <div class="fw-semibold"><?= e($r['cust']) ?></div>
        <div><div class="fw-semibold"><?= e($r['ringkas'][0]) ?></div><div class="small text-secondary"><?= e($r['ringkas'][1]) ?></div></div>
        <div><div class="fw-semibold"><?= e($r['mech'][0]) ?></div><div class="small text-secondary"><?= e($r['mech'][1]) ?></div></div>
        <div><span class="st-pill <?= e($r['status'][1]) ?>"><i class="dot"></i><?= e($r['status'][0]) ?></span><div class="small mt-1 <?= e($r['status'][3] ?? 'text-secondary') ?>"><?= e($r['status'][2]) ?></div></div>
        <div class="text-lg-end">
          <?php if ($r['action'][1]): ?><a class="btn btn-sm hq-btn" href="<?= e(url($r['action'][1])) ?>"><?= e($r['action'][0]) ?> <i class="bi bi-chevron-right ms-1"></i></a>
          <?php else: ?><span class="small text-secondary"><?= e($r['action'][0]) ?></span><?php endif; ?>
        </div>
      </div>
    <?php endforeach; ?>
    <?php if (!$cfg['rows']): ?><div class="card p-5 text-center text-secondary"><i class="bi bi-inbox display-3"></i><p class="mt-2 mb-0 fw-semibold">Belum ada data.</p></div><?php endif; ?>
    </div>
    <div class="d-flex flex-wrap justify-content-between small text-secondary mt-2 mb-4">
      <span id="monFooter">Menampilkan <?= count($cfg['rows']) ?> dari <?= count($cfg['rows']) ?> <?= e($cfg['unit'] ?? 'PKB') ?> • <?= e($cfg['foot'][0]) ?></span><span><?= e($cfg['foot'][1]) ?></span>
    </div>

    <div class="card p-3 p-md-4">
      <div class="d-flex flex-wrap justify-content-between gap-2 mb-2"><h2 class="h6 fw-bold mb-0"><?= e($cfg['guide']['title']) ?></h2><span class="small text-secondary"><?= e($cfg['guide']['note']) ?></span></div>
      <div class="row g-3"><?php foreach ($cfg['guide']['items'] as [$label, $color, $desc]): ?>
        <div class="col-12 col-md"><div class="guide-item" style="border-color:<?= e($color) ?>"><div class="fw-bold small" style="color:<?= e($color) ?>"><?= e($label) ?></div><div class="small text-secondary"><?= e($desc) ?></div></div></div>
      <?php endforeach; ?></div>
    </div>
    <?php
    require __DIR__ . '/footer.php';
}
