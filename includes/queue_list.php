<?php
/**
 * Halaman daftar antrian bergaya desain (Daftar Antrian Service / Inspeksi / Serah Terima / Daftar Antrian SA).
 * $cfg: pageTitle, backText, backHref, title, subtitle, listTitle, search, empty, custLabel, actions[], rows[], side[], below
 * baris: code, title, sub, cust, time, badge[label,css], btn[label,href|post[action,fields]], search, note
 */
function render_queue_page(array $cfg): void
{
    $rows = $cfg['rows'];
    $pageTitle = $cfg['pageTitle'];
    require __DIR__ . '/header.php';
    page_top($cfg['backText'], $cfg['backHref']);
    ?>
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-1">
      <div><h1 class="page-title mb-1"><?= e($cfg['title']) ?></h1><p class="page-sub mb-0"><?= e($cfg['subtitle']) ?></p></div>
      <?php if (!empty($cfg['actions'])): ?>
        <div class="d-flex flex-wrap gap-2"><?php foreach ($cfg['actions'] as $a): ?>
          <a class="btn <?= e($a['class'] ?? 'btn-outline-primary') ?> fw-semibold" href="<?= e(url($a['href'])) ?>"><?php if (!empty($a['icon'])): ?><i class="bi <?= e($a['icon']) ?> me-1"></i><?php endif; ?><?= e($a['label']) ?><?php if (!empty($a['badge'])): ?> <span class="badge text-bg-danger ms-1"><?= (int)$a['badge'] ?></span><?php endif; ?></a>
        <?php endforeach; ?></div>
      <?php endif; ?>
    </div>

    <?= $cfg['notice'] ?? '' ?>
    <div class="row g-3 mt-1">
      <div class="col-12 col-xl-9">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
          <h2 class="h5 fw-bold mb-0"><?= e($cfg['listTitle'] ?? 'Antrian menunggu') ?> <span class="status-pill ms-1" id="queueCount"><?= count($rows) ?></span></h2>
          <div class="input-group search-box">
            <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
            <input type="search" class="form-control" id="queueSearch" placeholder="<?= e($cfg['search']) ?>" autocomplete="off">
          </div>
        </div>

        <?php if (!$rows): ?>
          <div class="card p-5 text-center text-secondary"><i class="bi bi-inbox display-3"></i><p class="mt-2 mb-0 fw-semibold"><?= e($cfg['empty']) ?></p></div>
        <?php endif; ?>

        <div id="queueList">
        <?php foreach ($rows as $i => $r): $first = $i === 0; ?>
          <div class="hq-row <?= $first ? 'is-next' : '' ?>" data-search="<?= e(strtolower($r['search'] ?? '')) ?>">
            <div class="hq-chip <?= $first ? 'on' : '' ?>"><small>ANTRIAN</small><b><?= e($r['code']) ?></b></div>
            <div class="hq-main">
              <div class="hq-title"><?= e($r['title']) ?><?php if (!empty($r['title_extra'])): ?> <span class="text-secondary fw-normal fs-6"><?= e($r['title_extra']) ?></span><?php endif; ?></div>
              <div class="hq-sub"><?= e($r['sub'] ?? '') ?><?php if (!empty($r['note'])): ?> · <span class="text-warning-emphasis"><?= e($r['note']) ?></span><?php endif; ?></div>
            </div>
            <div class="hq-col"><small><?= e($cfg['custLabel'] ?? 'Pelanggan') ?></small><b><?= e($r['cust']) ?></b></div>
            <div class="hq-col"><small><?= e($cfg['timeLabel'] ?? 'Waktu daftar') ?></small><b><i class="bi bi-clock me-1"></i><?= e($r['time']) ?></b></div>
            <span class="st-pill <?= e($r['badge'][1] ?? 'st-wait') ?>"><i class="dot"></i><?= e($r['badge'][0] ?? 'Menunggu') ?></span>
            <?php if (!empty($r['btn']['post'])): ?>
              <form method="post" action="<?= e(url($r['btn']['post']['action'])) ?>" data-once class="m-0"><?= csrf_field() ?>
                <?php foreach ($r['btn']['post']['fields'] as $k => $v): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>"><?php endforeach; ?>
                <button class="btn btn-sm hq-btn <?= $first ? 'btn-primary' : '' ?>"><?= e($r['btn']['label']) ?> <i class="bi bi-chevron-right ms-1"></i></button></form>
            <?php else: ?>
              <a class="btn btn-sm hq-btn <?= $first ? 'btn-primary' : '' ?>" href="<?= e(url($r['btn']['href'])) ?>"><?= e($r['btn']['label']) ?> <i class="bi bi-chevron-right ms-1"></i></a>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
        </div>
        <div class="small text-secondary mt-2" id="queueFooter">Menampilkan <?= count($rows) ?> dari <?= count($rows) ?> antrian</div>
        <?= $cfg['below'] ?? '' ?>
      </div>

      <div class="col-12 col-xl-3">
        <?php $next = $rows[0] ?? null; ?>
        <div class="queue-side">
          <i class="bi bi-list-ul fs-3"></i>
          <div class="fw-bold fs-5 mt-2"><?= e($cfg['side']['title'] ?? 'Antrian hari ini') ?></div>
          <div class="d-flex align-items-baseline gap-2"><span class="display-3 fw-bold"><?= count($rows) ?></span><span><?= e($cfg['side']['unit'] ?? 'pelanggan menunggu') ?></span></div>
          <hr class="border-light opacity-25">
          <div class="small opacity-75"><?= e($cfg['side']['next'] ?? 'Antrian berikutnya') ?></div>
          <?php if ($next): ?>
            <div class="d-flex justify-content-between align-items-baseline gap-2"><span class="fw-bold fs-5"><?= e($next['title']) ?></span><span class="fw-bold">#<?= e($next['code']) ?></span></div>
            <div class="small opacity-75 mt-1"><?= e($cfg['side']['at'] ?? 'Terdaftar pukul') ?> <?= e($next['time']) ?></div>
          <?php else: ?>
            <div class="fw-semibold">Tidak ada antrian</div>
          <?php endif; ?>
        </div>
      </div>
    </div>
    <?php
    require __DIR__ . '/footer.php';
}
