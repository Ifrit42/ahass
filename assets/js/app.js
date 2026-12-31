document.addEventListener('DOMContentLoaded', () => {
  // Tampilkan/sembunyikan password
  document.querySelectorAll('[data-toggle-password]').forEach(btn => {
    btn.addEventListener('click', () => {
      const input = document.querySelector(btn.dataset.togglePassword);
      const show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      btn.innerHTML = show ? '<i class="bi bi-eye-slash"></i>' : '<i class="bi bi-eye"></i>';
    });
  });

  // Cegah klik ganda saat form dikirim
  document.querySelectorAll('form[data-once]').forEach(form => {
    form.addEventListener('submit', () => {
      const b = form.querySelector('[type=submit]');
      if (b) { b.disabled = true; b.dataset.label = b.innerHTML; b.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Memproses...'; }
    });
  });

  initRegister();
  initPkb();
  initCopyButtons();
  initMonitor();
  initBillingModal();
  initConfirmForms();
  initJobTimer();
  initInspection();
  initPartmen();
  initConfirmClicks();
  initAutoSubmit();
  initLiveElapsed();
  initPauseModal();
  focusFirstInvalid();
});

function focusFirstInvalid() {
  const el = document.querySelector('.is-invalid');
  if (el) { el.scrollIntoView({ block: 'center' }); el.focus({ preventScroll: true }); }
}

function initConfirmForms() {
  document.querySelectorAll('form[data-confirm]').forEach(f => {
    f.addEventListener('submit', ev => { if (!confirm(f.dataset.confirm)) ev.preventDefault(); });
  });
}


// ---------- Buat Antrian: cek nomor polisi & isi otomatis ----------
function initRegister() {
  const form = document.getElementById('registerForm');
  if (!form) return;
  const plat = document.getElementById('plat'), btn = document.getElementById('checkPlateBtn');
  const out = document.getElementById('plateResult'), newBox = document.getElementById('newCustFields');
  const set = (id, val) => { const el = document.getElementById(id); if (el && val !== null && val !== undefined) el.value = val; };
  const banner = (warn, title, text) => {
    out.className = 'notice-box' + (warn ? ' notice-warn' : '');
    out.innerHTML = '';
    const b = document.createElement('div'); b.className = 'fw-bold small'; b.textContent = title;
    const t = document.createElement('div'); t.className = 'small'; t.textContent = text;
    out.append(b, t);
  };
  const run = async () => {
    const value = plat.value.trim();
    if (!value) { banner(true, 'Nomor polisi kosong', 'Isi nomor polisi terlebih dahulu.'); return; }
    btn.disabled = true;
    try {
      const res = await fetch(`${window.APP.base}/api/check_plate.php?plat=${encodeURIComponent(value)}`, { credentials: 'same-origin' });
      const d = await res.json();
      if (!d.ok) throw new Error(d.error || 'Gagal memeriksa nomor polisi');
      plat.value = d.label;
      if (d.found && d.customer) {
        const c = d.customer;
        set('nama', c.nama); set('no_hp', c.no_hp); set('alamat', c.alamat); set('email', c.email || ''); set('agama', c.agama || '');
        newBox.classList.add('d-none');
        if (d.active_queue) banner(true, 'Sudah ada di antrian', `Motor ini sudah terdaftar di antrian ${d.active_queue}. Selesaikan atau batalkan dulu sebelum membuat antrian baru.`);
        else banner(false, 'Pelanggan ditemukan', 'Data pelanggan dan identitas kendaraan terisi dari catatan pelanggan paling baru. Tinjau dan sesuaikan bersama pelanggan sebelum membuat antrian.');
      } else {
        newBox.classList.remove('d-none');
        banner(true, 'Pelanggan baru', 'Plat belum terdaftar. Isi data pelanggan baru pada formulir yang sama.');
      }
    } catch (err) { banner(true, 'Gagal memeriksa', err.message); }
    finally { btn.disabled = false; }
  };
  btn.addEventListener('click', run);
  plat.addEventListener('keydown', ev => { if (ev.key === 'Enter') { ev.preventDefault(); run(); } });
}

// ---------- Form PKB: bensin, LCR, sparepart, estimasi biaya ----------
function initPkb() {
  const form = document.getElementById('pkbForm');
  if (!form || !window.PKB) return;
  const rp = n => 'Rp' + Math.round(n).toLocaleString('id-ID');

  const bensin = document.getElementById('f_bensin'), bOut = document.getElementById('bensinOut');
  if (bensin) bensin.addEventListener('input', () => { bOut.textContent = bensin.value + '%'; });

  // Cek LCR
  const lcrBtn = document.getElementById('lcrCheckBtn'), lcrBox = document.getElementById('lcrResult'), rangka = document.getElementById('f_no_rangka');
  if (lcrBtn && lcrBox && rangka) {
    const icons = { success: ['alert-success', 'bi-patch-check-fill'], info: ['alert-info', 'bi-info-circle-fill'], warning: ['alert-warning', 'bi-exclamation-triangle-fill'], danger: ['alert-danger', 'bi-x-circle-fill'] };
    const norm = () => rangka.value.toUpperCase().replace(/\s+/g, '');
    const show = (tone, headline, detail, items) => {
      const [cls, icon] = icons[tone] || icons.info;
      lcrBox.innerHTML = '';
      const box = document.createElement('div'); box.className = `alert ${cls} d-flex gap-2 py-2 mb-0`;
      const i = document.createElement('i'); i.className = `bi ${icon} mt-1`; box.appendChild(i);
      const txt = document.createElement('div');
      const h = document.createElement('div'); h.className = 'fw-semibold'; h.textContent = headline; txt.appendChild(h);
      if (detail) { const d = document.createElement('div'); d.className = 'small'; d.textContent = detail; txt.appendChild(d); }
      (items || []).forEach(it => { const d = document.createElement('div'); d.className = 'small'; d.textContent = '• ' + it.kampanye; txt.appendChild(d); });
      box.appendChild(txt); lcrBox.appendChild(box);
    };
    const run = async silent => {
      const value = norm();
      if (!/^[A-Z0-9\-]{5,30}$/.test(value)) { if (!silent) show('danger', 'Isi nomor rangka yang valid dulu (5–30 huruf/angka).'); return; }
      lcrBtn.disabled = true;
      try {
        const res = await fetch(`${window.APP.base}/api/check_lcr.php?no_rangka=${encodeURIComponent(value)}`, { credentials: 'same-origin' });
        const data = await res.json();
        if (!data.ok) throw new Error(data.error || 'Gagal memeriksa LCR');
        show(data.tone, data.headline, data.detail, data.items);
      } catch (err) { show('danger', err.message); }
      finally { lcrBtn.disabled = false; }
    };
    lcrBtn.addEventListener('click', () => run(false));
    rangka.addEventListener('input', () => { lcrBox.innerHTML = ''; });
    if (norm()) run(true);
  }

  // Sparepart: ringkasan di halaman + pemilih di modal
  const rows = [...form.querySelectorAll('.part-row')], summary = document.getElementById('partSummary');
  const qtyOf = row => Math.max(0, parseInt(row.querySelector('input[type=number]').value, 10) || 0);
  const renderSummary = () => {
    summary.innerHTML = '';
    const picked = rows.filter(r => qtyOf(r) > 0);
    if (!picked.length) { const p = document.createElement('div'); p.className = 'small text-secondary'; p.textContent = 'Belum ada suku cadang dipilih.'; summary.appendChild(p); return; }
    picked.forEach(r => {
      const info = window.PKB.parts[r.dataset.id], box = document.createElement('div'); box.className = 'part-sum';
      const left = document.createElement('div'); left.className = 'flex-grow-1';
      const n = document.createElement('div'); n.className = 'fw-semibold'; n.textContent = info.nama; left.appendChild(n);
      if (info.ket) { const k = document.createElement('div'); k.className = 'small text-secondary'; k.textContent = info.ket; left.appendChild(k); }
      const badge = document.createElement('span'); badge.className = 'status-pill'; badge.textContent = `${qtyOf(r)} ${info.satuan}`;
      const edit = document.createElement('a'); edit.href = '#'; edit.className = 'small fw-semibold text-decoration-none'; edit.textContent = 'Ubah suku cadang';
      edit.addEventListener('click', ev => { ev.preventDefault(); bootstrap.Modal.getOrCreateInstance(document.getElementById('partsModal')).show(); });
      box.append(left, badge, edit); summary.appendChild(box);
    });
  };
  rows.forEach(r => {
    const inp = r.querySelector('input[type=number]');
    r.querySelectorAll('[data-step]').forEach(b => b.addEventListener('click', () => {
      const next = Math.min(99, Math.max(0, qtyOf(r) + Number(b.dataset.step)));
      inp.value = next; inp.dispatchEvent(new Event('input', { bubbles: true }));
    }));
    inp.addEventListener('input', () => { renderSummary(); renderEstimate(); });
  });
  const ps = document.getElementById('partSearch');
  if (ps) ps.addEventListener('input', () => { const t = ps.value.trim().toLowerCase(); rows.forEach(r => r.classList.toggle('d-none', t !== '' && !r.dataset.name.includes(t))); });

  // Estimasi biaya (perhitungan akhir tetap dilakukan server saat menyimpan)
  const table = document.getElementById('estTable');
  const cell = (tag, text, cls) => { const c = document.createElement(tag); c.textContent = text; if (cls) c.className = cls; return c; };
  function renderEstimate() {
    if (!table) return;
    const body = table.tBodies[0], foot = table.tFoot;
    body.innerHTML = ''; foot.innerHTML = '';
    let sub = 0;
    const add = (kat, ur, q, total) => {
      const tr = document.createElement('tr');
      tr.append(cell('td', kat, 'fw-semibold'), cell('td', ur), cell('td', q, 'text-end'), cell('td', rp(total), 'text-end fw-semibold'));
      body.appendChild(tr); sub += total;
    };
    form.querySelectorAll('input[name="jenis[]"]:checked').forEach(c => { const j = window.PKB.jasa[c.value]; if (j) add('Jasa', 'Biaya jasa — ' + j.nama, 1, j.biaya); });
    rows.forEach(r => { const n = qtyOf(r); if (n > 0) { const p = window.PKB.parts[r.dataset.id]; add('Suku cadang', p.nama, n, n * p.harga); } });
    if (!body.rows.length) { const tr = document.createElement('tr'), td = cell('td', 'Belum ada rincian biaya.', 'text-center text-secondary py-3'); td.colSpan = 4; tr.appendChild(td); body.appendChild(tr); }
    const promo = form.querySelector('[name=promo_id]'), pct = promo && promo.value ? (window.PKB.promos[promo.value] || 0) : 0;
    const disc = Math.round(sub * pct / 100);
    if (disc > 0) {
      const tr = document.createElement('tr'), td = cell('td', `Potongan promo (${pct}%)`, 'text-end'); td.colSpan = 3;
      tr.append(td, cell('td', '-' + rp(disc), 'text-end text-success fw-semibold')); foot.appendChild(tr);
    }
    const tr = document.createElement('tr'); tr.className = 'est-total';
    const l = cell('td', ''); l.colSpan = 3; const b = document.createElement('span'); b.className = 'fw-bold'; b.textContent = 'Total estimasi sementara'; l.appendChild(b);
    const rtd = document.createElement('td'); rtd.className = 'text-end'; const g = document.createElement('span'); g.className = 'est-grand'; g.textContent = rp(sub - disc); rtd.appendChild(g);
    tr.append(l, rtd); foot.appendChild(tr);
  }
  form.querySelectorAll('input[name="jenis[]"], [name=promo_id]').forEach(el => el.addEventListener('change', renderEstimate));
  renderSummary();
}

// Tombol salin nilai: <button data-copy-to="#target" data-copy-from="#sumber"> atau data-copy-text="..."
function initCopyButtons() {
  document.querySelectorAll('[data-copy-to]').forEach(btn => btn.addEventListener('click', () => {
    const to = document.querySelector(btn.dataset.copyTo);
    const from = btn.dataset.copyFrom ? document.querySelector(btn.dataset.copyFrom) : null;
    if (to) to.value = from ? from.value : (btn.dataset.copyText || '');
  }));
}

// Tabel pemantauan: tab status + pencarian
function initMonitor() {
  const list = document.getElementById('monList');
  if (!list) return;
  const rows = [...list.querySelectorAll('.mon-row')], tabs = [...document.querySelectorAll('#monTabs .mon-tab')];
  const search = document.getElementById('monSearch'), footer = document.getElementById('monFooter');
  let group = tabs.length ? tabs[0].dataset.group : 'all';
  const apply = () => {
    const term = search.value.trim().toLowerCase();
    let shown = 0;
    rows.forEach(r => {
      const hit = (group === 'all' || r.dataset.group === group) && (term === '' || (r.dataset.search || '').includes(term));
      r.classList.toggle('d-none', !hit); if (hit) shown++;
    });
    if (footer) footer.textContent = footer.textContent.replace(/^Menampilkan \d+ dari (\d+)/, `Menampilkan ${shown} dari $1`);
  };
  tabs.forEach(t => t.addEventListener('click', () => { tabs.forEach(x => x.classList.remove('active')); t.classList.add('active'); group = t.dataset.group; apply(); }));
  search.addEventListener('input', apply);
}

// Billing: dialog "Cetak struk sekarang?"
function initBillingModal() {
  const el = document.getElementById('billingDoneModal');
  if (!el) return;
  bootstrap.Modal.getOrCreateInstance(el, { backdrop: 'static', keyboard: false }).show();
  const pr = document.getElementById('printBtn');
  if (pr) pr.addEventListener('click', () => { setTimeout(() => { window.location.href = pr.dataset.next; }, 700); });
}

function initJobTimer() {
  const box = document.getElementById('jobTimer');
  if (!box || box.dataset.state !== 'running') return;
  const target = Number(box.dataset.target), base = Number(box.dataset.elapsed), t0 = Date.now();
  const remainEl = document.getElementById('timerRemain'), elapsedEl = document.getElementById('timerElapsed');
  const bar = document.getElementById('timerBar'), cap = document.getElementById('timerCaption');
  const labelEl = document.getElementById('timerLabel'), alertEl = document.getElementById('overtimeAlert');
  const pad = n => String(n).padStart(2, '0');
  const hms = s => `${Math.floor(s / 3600)}:${pad(Math.floor(s % 3600 / 60))}:${pad(s % 60)}`;
  const render = () => {
    const el = base + Math.floor((Date.now() - t0) / 1000);
    elapsedEl.textContent = hms(el);
    bar.style.width = Math.min(100, el / target * 100) + '%';
    cap.textContent = `${Math.floor(el / 60)} dari ${Math.round(target / 60)} menit telah berjalan • Timer aktif`;
    if (el >= target) {
      remainEl.textContent = '+' + hms(el - target);
      labelEl.textContent = 'Melewati target';
      box.classList.add('is-over');
      if (alertEl) alertEl.classList.remove('d-none');
    } else {
      remainEl.textContent = hms(target - el);
    }
  };
  render();
  setInterval(render, 1000);
}

// Centang checklist / sparepart langsung tersimpan; posisi layar dipertahankan setelah muat ulang
function initAutoSubmit() {
  const y = sessionStorage.getItem('keepScroll');
  if (y !== null) {
    sessionStorage.removeItem('keepScroll');
    if (document.querySelector('main .alert-danger')) window.scrollTo(0, 0);   // ada pesan galat -> tampilkan
    else window.scrollTo(0, Number(y));
  }
  document.querySelectorAll('input[data-autosubmit]').forEach(box => {
    box.addEventListener('change', () => {
      sessionStorage.setItem('keepScroll', String(window.scrollY));
      box.form.submit();
    });
  });
}

// Penghitung durasi hidup (mis. lama sudah clock in)
function initLiveElapsed() {
  document.querySelectorAll('[data-live-elapsed]').forEach(el => {
    const base = Number(el.dataset.liveElapsed), t0 = Date.now(), pad = n => String(n).padStart(2, '0');
    const tick = () => {
      const s = base + Math.floor((Date.now() - t0) / 1000);
      el.textContent = `${pad(Math.floor(s / 3600))}:${pad(Math.floor(s % 3600 / 60))}:${pad(s % 60)}`;
    };
    setInterval(tick, 1000);
  });
}

// Tombol "Tunda" aktif setelah alasan dipilih
function initPauseModal() {
  const form = document.getElementById('pauseForm');
  if (!form) return;
  const btn = document.getElementById('pauseSubmit');
  form.querySelectorAll('[name=alasan]').forEach(r => r.addEventListener('change', () => { btn.disabled = false; }));
}


// Tombol dengan konfirmasi (mis. "Kembalikan ke Mekanik")
function initConfirmClicks() {
  document.querySelectorAll('[data-confirm-click]').forEach(btn => {
    btn.addEventListener('click', ev => { if (!confirm(btn.dataset.confirmClick)) ev.preventDefault(); });
  });
}

// Form Inspeksi: progres, status per bagian, Centang Semua, dan tombol Selesaikan Inspeksi
function initInspection() {
  const form = document.getElementById('inspectForm');
  if (!form) return;
  const boxes = [...form.querySelectorAll('input[name="item[]"]')];
  const total = boxes.length;
  const now = document.getElementById('progressNow'), msg = document.getElementById('progressMsg');
  const finish = document.getElementById('finishBtn'), hint = document.getElementById('finishHint'), all = document.getElementById('checkAll');
  const notes = form.querySelector('[name=catatan]'), nama = form.querySelector('[name=fi_nama]'), paraf = form.querySelector('[name=fi_paraf]');
  const editable = !!finish;

  const update = () => {
    const n = boxes.filter(b => b.checked).length;
    now.textContent = `${n} / ${total}`;
    if (editable) {
      msg.textContent = (n === 0 ? 'Belum ada item dikonfirmasi.' : (n === total ? 'Semua item sudah dikonfirmasi.' : `${n} dari ${total} item dikonfirmasi.`))
        + ' Centang setelah pemeriksaan aktual; jangan centang jika ditemukan masalah.';
    }
    form.querySelectorAll('[data-section]').forEach(sec => {
      const bs = [...sec.querySelectorAll('input[name="item[]"]')], c = bs.filter(b => b.checked).length;
      sec.querySelector('.sec-status').textContent = c === 0 ? 'Belum dikonfirmasi' : (c === bs.length ? 'Semua dikonfirmasi' : `${c} dari ${bs.length} dikonfirmasi`);
    });
    if (!editable) return;
    const itemsOk = n === total || (n >= 1 && notes.value.trim() !== '');
    const ok = itemsOk && nama.value.trim() !== '' && paraf.value.trim() !== '';
    finish.disabled = !ok;
    hint.classList.toggle('d-none', ok);
    if (all) all.textContent = n === total ? 'Hapus Semua' : 'Centang Semua';
  };
  boxes.forEach(b => b.addEventListener('change', update));
  [notes, nama, paraf].forEach(el => el && el.addEventListener('input', update));
  if (all) all.addEventListener('click', () => {
    const everything = boxes.every(b => b.checked);
    boxes.forEach(b => { b.checked = !everything; });
    update();
  });
  update();
}


// Halaman Partmen: pencarian langsung (antrian & stok) dan kotak unggah dokumen
function initPartmen() {
  const filter = (inputId, rowSel, footerId, label, countId) => {
    const input = document.getElementById(inputId);
    if (!input) return;
    const rows = [...document.querySelectorAll(rowSel)];
    input.addEventListener('input', () => {
      const term = input.value.trim().toLowerCase();
      let shown = 0;
      rows.forEach(r => { const hit = term === '' || (r.dataset.search || '').includes(term); r.classList.toggle('d-none', !hit); if (hit) shown++; });
      const footer = document.getElementById(footerId);
      if (footer) footer.textContent = `Menampilkan ${shown} dari ${rows.length} ${label}`;
      const cnt = document.getElementById(countId || '');
      if (cnt) cnt.textContent = shown;
    });
  };
  filter('queueSearch', '#queueList .hq-row', 'queueFooter', 'antrian', 'queueCount');
  filter('stockSearch', '#stockTable tbody tr[data-search]', 'stockFooter', 'sparepart');

  const zone = document.getElementById('dropzone'), file = document.getElementById('dokumen');
  if (!zone || !file) return;
  const nameEl = document.getElementById('dzName'), check = document.getElementById('checkBtn');
  const MAX = 5 * 1024 * 1024;
  const show = () => {
    const f = file.files[0];
    if (!f) { nameEl.textContent = 'Belum ada dokumen dipilih'; check.disabled = true; return; }
    const tooBig = f.size > MAX;
    nameEl.textContent = tooBig ? `${f.name} — terlalu besar (maks. 5 MB)` : `${f.name} (${Math.max(1, Math.round(f.size / 1024))} KB)`;
    nameEl.classList.toggle('text-danger', tooBig);
    check.disabled = tooBig;
  };
  document.getElementById('pickFile').addEventListener('click', () => file.click());
  file.addEventListener('change', show);
  ['dragenter', 'dragover'].forEach(ev => zone.addEventListener(ev, e => { e.preventDefault(); zone.classList.add('is-over'); }));
  ['dragleave', 'drop'].forEach(ev => zone.addEventListener(ev, e => { e.preventDefault(); zone.classList.remove('is-over'); }));
  zone.addEventListener('drop', e => {
    if (e.dataTransfer && e.dataTransfer.files.length) {
      const dt = new DataTransfer(); dt.items.add(e.dataTransfer.files[0]); file.files = dt.files; show();
    }
  });
}

