<?php
ob_start();
session_start();
require_once '../config/database.php';
require_once '../config/helpers.php';

$isLoggedIn = isset($_SESSION['user_id']);
$userName   = $isLoggedIn ? $_SESSION['user_name'] : '';

// ── Query params ──────────────────────────────────────────
$search   = trim($_GET['q'] ?? '');
$kategori = trim($_GET['kategori'] ?? '');
$sort     = $_GET['sort'] ?? 'terbaru';
$page     = max(1,(int)($_GET['page']??1));
$per_page = 9;

$where_parts = ["status_produk='aktif'"];
if ($search)   $where_parts[] = "(nama_produk LIKE '%".mysqli_real_escape_string($koneksi,$search)."%' OR deskripsi LIKE '%".mysqli_real_escape_string($koneksi,$search)."%' OR kategori_produk LIKE '%".mysqli_real_escape_string($koneksi,$search)."%')";
if ($kategori) $where_parts[] = "kategori_produk='".mysqli_real_escape_string($koneksi,$kategori)."'";
$where = 'WHERE '.implode(' AND ',$where_parts);

$order = match($sort) {
    'harga_asc'  => 'harga ASC',
    'harga_desc' => 'harga DESC',
    'nama_az'    => 'nama_produk ASC',
    default      => 'created_at DESC',
};

$total_produk   = $koneksi->query("SELECT COUNT(*) as c FROM produk $where")->fetch_assoc()['c'];
$total_pages    = max(1, ceil($total_produk / $per_page));
$page           = min($page, $total_pages);
$offset         = ($page - 1) * $per_page;

$produk_list    = $koneksi->query("SELECT * FROM produk $where ORDER BY $order LIMIT $per_page OFFSET $offset")->fetch_all(MYSQLI_ASSOC);
$kategori_list  = $koneksi->query("SELECT DISTINCT kategori_produk FROM produk WHERE status_produk='aktif' ORDER BY kategori_produk")->fetch_all(MYSQLI_ASSOC);

$pesan = '';
if (isset($_SESSION['pesan'])) { $pesan=$_SESSION['pesan']; unset($_SESSION['pesan']); }
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8"/>
  <link rel="icon" type="image/png" href="../assets/img/favicon.png"/><meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>Produk Herbalife — HH-FIT</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"/>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet"/>
  <link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet"/>
  <link rel="stylesheet" href="../assets/css/user-style.css"/>
  <style>
    .produk-card { background:var(--green-card); border:1px solid var(--border); border-radius:16px; overflow:hidden; transition:.25s; height:100%; display:flex; flex-direction:column; }
    .produk-card:hover { transform:translateY(-4px); border-color:rgba(201,168,76,.4); box-shadow:0 12px 36px rgba(0,0,0,.25); }
    .produk-img-wrap { height:200px; overflow:hidden; background:#0d1a0f; position:relative; }
    .produk-img-wrap img { width:100%; height:100%; object-fit:cover; transition:.35s; }
    .produk-card:hover .produk-img-wrap img { transform:scale(1.06); }
    .produk-img-placeholder { height:100%; display:flex; align-items:center; justify-content:center; font-size:4rem; color:rgba(201,168,76,.2); }
    .produk-badge-cat { position:absolute; top:10px; left:10px; background:rgba(13,26,15,.85); color:var(--gold); border:1px solid rgba(201,168,76,.3); padding:3px 10px; border-radius:20px; font-size:.7rem; font-weight:700; }
    .produk-badge-stok { position:absolute; top:10px; right:10px; background:rgba(220,38,38,.85); color:#fff; padding:3px 10px; border-radius:20px; font-size:.7rem; font-weight:700; }
    .produk-body { padding:1.1rem; flex:1; display:flex; flex-direction:column; }
    .produk-nama { font-weight:700; font-size:.95rem; color:var(--text-main); margin-bottom:.35rem; line-height:1.3; }
    .produk-desc { font-size:.78rem; color:var(--text-muted); flex:1; line-height:1.5; margin-bottom:.75rem; }
    .produk-harga { font-size:1.1rem; font-weight:800; color:var(--gold); margin-bottom:.75rem; }
    .produk-stok-info { font-size:.75rem; color:var(--text-muted); margin-bottom:.75rem; }
    .filter-bar { background:var(--green-card); border:1px solid var(--border); border-radius:14px; padding:1rem 1.2rem; margin-bottom:1.5rem; }
    .pagination-hhfit { display:flex; gap:.4rem; justify-content:center; margin-top:2rem; flex-wrap:wrap; }
    .pagination-hhfit a, .pagination-hhfit span { padding:.45rem .9rem; border-radius:8px; font-size:.83rem; font-weight:600; text-decoration:none; }
    .pagination-hhfit .active { background:var(--gold); color:#0d1a0f; }
    .pagination-hhfit a:not(.active) { background:var(--green-card); color:var(--text-muted-light); border:1px solid var(--border); }
    .pagination-hhfit a:hover:not(.active) { border-color:var(--gold); color:var(--gold); }
    /* Modal detail */
    .modal-dark .modal-content { background:#0f2415; border:1px solid rgba(201,168,76,.2); border-radius:18px; color:var(--text-main); }
    .modal-dark .modal-header { border-color:var(--border); }
    .modal-dark label { color:var(--text-muted); font-size:.72rem; font-weight:700; text-transform:uppercase; }
    .modal-dark .modal-footer { border-color:var(--border); }
    .toast-hhfit{position:fixed;top:80px;right:20px;z-index:9999;min-width:300px;border-radius:12px;padding:14px 18px;font-size:.88rem;animation:slideIn .3s ease;}
    .toast-success{background:#0f2415;border:1px solid rgba(129,199,132,.4);color:#81c784;}
    .toast-error{background:#1a0808;border:1px solid rgba(229,115,115,.4);color:#e57373;}
    @keyframes slideIn{from{transform:translateX(120%);opacity:0}to{transform:translateX(0);opacity:1}}
  </style>
</head>
<body>

<!-- NAVBAR -->
<nav class="navbar navbar-expand-lg hhfit-navbar fixed-top">
  <div class="container">
    <a class="navbar-brand d-flex align-items-center gap-2" href="index.php">
      <div class="brand-icon"><i class="bi bi-lightning-charge-fill"></i></div>
      <div><span class="brand-name">HH-FIT</span><span class="brand-sub d-block">FITNESS CENTER</span></div>
    </a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navMain">
      <i class="bi bi-list text-white fs-4"></i>
    </button>
    <div class="collapse navbar-collapse" id="navMain">
      <ul class="navbar-nav mx-auto gap-1">
        <li class="nav-item"><a class="nav-link" href="index.php">Home</a></li>
        <li class="nav-item"><a class="nav-link active" href="produk.php">Produk Herbalife</a></li>
        <?php if($isLoggedIn): ?>
        <li class="nav-item"><a class="nav-link" href="booking.php">Booking Kelas</a></li>
        <li class="nav-item"><a class="nav-link" href="riwayat-pembayaran.php">Pembayaran</a></li>
        <?php endif; ?>
      </ul>
      <div class="d-flex gap-2 align-items-center">
        <?php if($isLoggedIn): ?>
        <div class="dropdown">
          <button class="btn btn-outline-gold dropdown-toggle" data-bs-toggle="dropdown">
            <i class="bi bi-person-circle me-1"></i><?=htmlspecialchars($userName)?>
          </button>
          <ul class="dropdown-menu dropdown-menu-dark dropdown-menu-end">
            <li><a class="dropdown-item" href="booking.php"><i class="bi bi-calendar-check me-2"></i>Booking</a></li>
            <li><a class="dropdown-item" href="riwayat-pembayaran.php"><i class="bi bi-credit-card me-2"></i>Pembayaran</a></li>
            <li><a class="dropdown-item" href="konsultasi.php"><i class="bi bi-chat-dots me-2"></i>Konsultasi</a></li>
            <li><a class="dropdown-item" href="progres.php"><i class="bi bi-graph-up me-2"></i>Progress</a></li>
            <li><hr class="dropdown-divider"></li>
            <li><a class="dropdown-item text-danger" href="../auth/user/logout.php"><i class="bi bi-box-arrow-right me-2"></i>Logout</a></li>
          </ul>
        </div>
        <?php else: ?>
        <a href="keranjang.php" class="btn btn-outline-gold btn-sm position-relative" id="cartNavBtn">
          <i class="bi bi-cart me-1"></i>Keranjang
          <?php
            $cart_total = array_sum(array_column($_SESSION['cart'] ?? [], 'qty'))
                        + count($_SESSION['cart_booking'] ?? []);
          ?>
          <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill"
                id="cartBadge"
                style="background:var(--gold);color:#0d1a0f;font-size:.55rem;<?=$cart_total>0?'':('display:none;')?>"
          ><?=$cart_total?></span>
        </a>
        <a href="../auth/user/login.php" class="btn btn-outline-gold btn-sm">Masuk</a>
        <a href="../auth/user/register.php" class="btn btn-gold btn-sm">Daftar</a>
        <?php endif; ?>
      </div>
    </div>
  </div>
</nav>

<?= render_toast() ?>

<div class="inner-page">
  <div class="page-header">
    <div class="container">
      <h1 class="page-title"><i class="bi bi-box-seam me-2"></i>Produk Herbalife</h1>
      <p style="color:var(--text-muted);font-size:.82rem;margin:4px 0 0;">Suplemen & nutrisi premium untuk mendukung perjalanan fitness kamu.</p>
    </div>
  </div>

  <div class="container py-4">
    <!-- Filter Bar -->
    <div class="filter-bar">
      <form method="GET" class="d-flex flex-wrap gap-2 align-items-end">
        <div>
          <label style="font-size:.72rem;font-weight:700;color:var(--text-muted);text-transform:uppercase;display:block;margin-bottom:5px;">Cari Produk</label>
          <div class="input-group input-group-sm">
            <span class="input-group-text" style="background:rgba(0,0,0,.2);border-color:var(--border);color:var(--gold);"><i class="bi bi-search"></i></span>
            <input type="text" name="q" value="<?=htmlspecialchars($search)?>" placeholder="Nama / kategori..." class="form-control" style="background:rgba(0,0,0,.2);border-color:var(--border);color:var(--text-main);min-width:180px;">
          </div>
        </div>
        <div>
          <label style="font-size:.72rem;font-weight:700;color:var(--text-muted);text-transform:uppercase;display:block;margin-bottom:5px;">Kategori</label>
          <select name="kategori" class="form-select form-select-sm" style="background:rgba(0,0,0,.2);border-color:var(--border);color:var(--text-main);min-width:160px;">
            <option value="">Semua Kategori</option>
            <?php foreach($kategori_list as $k): ?>
            <option value="<?=htmlspecialchars($k['kategori_produk'])?>" <?=$kategori===$k['kategori_produk']?'selected':''?>><?=htmlspecialchars($k['kategori_produk'])?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label style="font-size:.72rem;font-weight:700;color:var(--text-muted);text-transform:uppercase;display:block;margin-bottom:5px;">Urutkan</label>
          <select name="sort" class="form-select form-select-sm" style="background:rgba(0,0,0,.2);border-color:var(--border);color:var(--text-main);">
            <option value="terbaru" <?=$sort==='terbaru'?'selected':''?>>Terbaru</option>
            <option value="harga_asc" <?=$sort==='harga_asc'?'selected':''?>>Harga Terendah</option>
            <option value="harga_desc" <?=$sort==='harga_desc'?'selected':''?>>Harga Tertinggi</option>
            <option value="nama_az" <?=$sort==='nama_az'?'selected':''?>>Nama A–Z</option>
          </select>
        </div>
        <button type="submit" class="btn btn-gold btn-sm align-self-end"><i class="bi bi-funnel me-1"></i>Filter</button>
        <?php if($search||$kategori||$sort!=='terbaru'): ?>
        <a href="produk.php" class="btn btn-sm align-self-end" style="background:rgba(229,115,115,.1);color:#e57373;border:1px solid rgba(229,115,115,.2);border-radius:8px;"><i class="bi bi-x me-1"></i>Reset</a>
        <?php endif; ?>
      </form>
      <?php if($search||$kategori): ?>
      <div style="font-size:.78rem;color:var(--text-muted);margin-top:.6rem;">
        Menampilkan <strong style="color:var(--gold);"><?=$total_produk?></strong> produk
        <?php if($search): ?> untuk "<strong><?=htmlspecialchars($search)?></strong>"<?php endif; ?>
        <?php if($kategori): ?> dalam kategori "<strong><?=htmlspecialchars($kategori)?></strong>"<?php endif; ?>
      </div>
      <?php endif; ?>
    </div>

    <!-- Grid Produk -->
    <?php if(empty($produk_list)): ?>
    <div class="content-card text-center py-5">
      <i class="bi bi-box-seam" style="font-size:3rem;color:var(--text-muted);display:block;margin-bottom:1rem;"></i>
      <p style="color:var(--text-muted);">Tidak ada produk ditemukan.</p>
      <a href="produk.php" class="btn btn-outline-gold btn-sm mt-1">Lihat Semua Produk</a>
    </div>
    <?php else: ?>
    <div class="row g-4">
      <?php foreach($produk_list as $p): ?>
      <div class="col-md-6 col-lg-4">
        <div class="produk-card">
          <div class="produk-img-wrap">
            <?php if($p['foto_produk'] && file_exists('../assets/uploads/produk/'.$p['foto_produk'])): ?>
            <img src="../assets/uploads/produk/<?=htmlspecialchars($p['foto_produk'])?>" alt="<?=htmlspecialchars($p['nama_produk'])?>">
            <?php else: ?>
            <div class="produk-img-placeholder"><i class="bi bi-box-seam"></i></div>
            <?php endif; ?>
            <span class="produk-badge-cat"><?=htmlspecialchars($p['kategori_produk'])?></span>
            <?php if($p['stok']==0): ?><span class="produk-badge-stok">Stok Habis</span><?php endif; ?>
          </div>
          <div class="produk-body">
            <div class="produk-nama"><?=htmlspecialchars($p['nama_produk'])?></div>
            <div class="produk-desc"><?=htmlspecialchars(mb_substr($p['deskripsi']??'',0,100))?><?=strlen($p['deskripsi']??'')>100?'...':''?></div>
            <div class="produk-harga"><?=rupiah($p['harga'])?></div>
            <div class="produk-stok-info">
              <i class="bi bi-<?=$p['stok']>0?'check-circle text-success':'x-circle text-danger'?> me-1"></i>
              <?=$p['stok']>0?"Stok: {$p['stok']} unit":"Stok habis"?>
            </div>
            <div class="d-flex gap-2">
              <button class="btn-outline-gold-sm flex-fill" onclick="lihatDetail(<?=htmlspecialchars(json_encode($p))?>, '<?=$p['foto_produk']?'../assets/uploads/produk/'.htmlspecialchars($p['foto_produk']):''?>')">
                <i class="bi bi-eye me-1"></i>Detail
              </button>
              <?php if($p['stok']>0): ?>
              <?php if($isLoggedIn): ?>
              <button type="button" class="btn-gold-sm w-100 btn-ajax-cart"
                data-id="<?=$p['id']?>"
                data-nama="<?=htmlspecialchars($p['nama_produk'],ENT_QUOTES)?>"
                onclick="ajaxAddCart(this,<?=$p['id']?>,1)">
                <i class="bi bi-cart-plus me-1"></i>Beli
              </button>
              <?php else: ?>
              <a href="../auth/user/login.php" class="btn-gold-sm flex-fill text-center">
                <i class="bi bi-box-arrow-in-right me-1"></i>Login Dulu
              </a>
              <?php endif; ?>
              <?php else: ?>
              <button class="btn-gold-sm flex-fill" disabled style="opacity:.4;cursor:not-allowed;">Habis</button>
              <?php endif; ?>
            </div>
          </div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>

    <!-- Pagination -->
    <?php if($total_pages > 1): ?>
    <div class="pagination-hhfit">
      <?php if($page>1): ?><a href="?<?=http_build_query(array_merge($_GET,['page'=>$page-1]))?>">‹ Prev</a><?php endif; ?>
      <?php for($i=max(1,$page-2); $i<=min($total_pages,$page+2); $i++): ?>
      <a href="?<?=http_build_query(array_merge($_GET,['page'=>$i]))?>" class="<?=$i===$page?'active':''?>"><?=$i?></a>
      <?php endfor; ?>
      <?php if($page<$total_pages): ?><a href="?<?=http_build_query(array_merge($_GET,['page'=>$page+1]))?>">Next ›</a><?php endif; ?>
    </div>
    <?php endif; ?>
    <?php endif; ?>
  </div>
</div>

<!-- Modal Detail Produk -->
<div class="modal fade modal-dark" id="modalDetail" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title fw-bold" id="detail_nama_title" style="color:var(--gold);"></h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="row g-3">
          <div class="col-md-5">
            <img id="detail_foto" src="" alt="" style="width:100%;border-radius:12px;object-fit:cover;max-height:280px;background:#0d1a0f;">
            <div id="detail_foto_placeholder" style="display:none;width:100%;height:200px;background:#0d1a0f;border-radius:12px;display:flex;align-items:center;justify-content:center;font-size:5rem;color:rgba(201,168,76,.15);">
              <i class="bi bi-box-seam"></i>
            </div>
          </div>
          <div class="col-md-7">
            <div class="mb-3">
              <label>Kategori</label>
              <div id="detail_kategori" style="color:var(--gold);font-weight:600;"></div>
            </div>
            <div class="mb-3">
              <label>Harga</label>
              <div id="detail_harga" style="font-size:1.4rem;font-weight:800;color:var(--gold);"></div>
            </div>
            <div class="mb-3">
              <label>Stok</label>
              <div id="detail_stok" style="font-weight:600;"></div>
            </div>
            <div>
              <label>Deskripsi</label>
              <div id="detail_desc" style="font-size:.85rem;line-height:1.7;color:var(--text-muted-light);"></div>
            </div>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Tutup</button>
        <input type="hidden" id="detail_beli_id" value="">
          <button type="button" class="btn btn-gold btn-sm" id="detail_beli_btn"
                  onclick="ajaxAddCart(this, parseInt(document.getElementById('detail_beli_id').value), 1)">
            <i class="bi bi-cart-plus me-1"></i>Masuk Keranjang
          </button>
      </div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="../assets/js/hhfit.js"></script>
<script>
/* ═══════════════════════════════════════════════════════════════
   TOAST IN-PAGE (tanpa reload)
   Dipakai oleh AJAX cart dan fungsi lain di halaman produk
═══════════════════════════════════════════════════════════════ */
function showToast(msg, type = 'success') {
  // Hapus toast lama jika ada
  document.getElementById('toastMsg')?.remove();

  const icons = {
    success : 'check-circle-fill',
    error   : 'x-circle-fill',
    warning : 'exclamation-triangle-fill',
    info    : 'info-circle-fill',
  };
  const icon = icons[type] || icons.info;

  const div = document.createElement('div');
  div.id        = 'toastMsg';
  div.className = `toast-hhfit toast-${type}`;
  div.innerHTML =
    `<i class="bi bi-${icon}" style="flex-shrink:0;margin-top:2px;"></i>` +
    `<span style="flex:1;">${msg}</span>` +
    `<button class="toast-close" onclick="this.closest('#toastMsg')?.remove()">&#x2715;</button>`;
  document.body.appendChild(div);

  // Auto-hilang setelah 4 detik
  setTimeout(() => div.remove(), 4000);
}

/* ═══════════════════════════════════════════════════════════════
   AJAX ADD TO CART — tetap di halaman produk, tidak redirect
═══════════════════════════════════════════════════════════════ */
function ajaxAddCart(btnEl, idProduk, qty) {
  if (!idProduk) return;

  // Loading state pada tombol
  const originalHTML = btnEl.innerHTML;
  btnEl.disabled  = true;
  btnEl.innerHTML = '<span class="spinner-border spinner-border-sm" style="width:.7rem;height:.7rem;"></span> Menambahkan...';

  const fd = new FormData();
  fd.append('id_produk', idProduk);
  fd.append('qty', qty || 1);

  fetch('ajax_cart.php', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(data => {
      if (data.ok) {
        // 1. Tampilkan toast sukses in-page
        showToast(data.message, 'success');

        // 2. Update badge keranjang di navbar — live tanpa reload
        updateCartBadge(data.total_cart);

        // 3. Feedback visual pada tombol: tampilkan "✓ Ditambahkan" sebentar
        btnEl.innerHTML = '<i class="bi bi-check-lg me-1"></i>Ditambahkan!';
        btnEl.style.background = 'rgba(129,199,132,.25)';
        setTimeout(() => {
          btnEl.innerHTML   = originalHTML;
          btnEl.style.background = '';
          btnEl.disabled    = false;
        }, 1800);

        // 4. Tutup modal detail jika sedang terbuka
        const mdl = bootstrap.Modal.getInstance(document.getElementById('modalDetail'));
        if (mdl) setTimeout(() => mdl.hide(), 600);

      } else {
        showToast(data.message || 'Gagal menambahkan ke keranjang.', 'error');
        btnEl.innerHTML = originalHTML;
        btnEl.disabled  = false;
        // Redirect ke login jika session expired
        if (data.redirect) setTimeout(() => window.location.href = data.redirect, 1500);
      }
    })
    .catch(() => {
      showToast('Koneksi gagal. Coba lagi.', 'error');
      btnEl.innerHTML = originalHTML;
      btnEl.disabled  = false;
    });
}

/* ═══════════════════════════════════════════════════════════════
   UPDATE BADGE KERANJANG (navbar) via JS
═══════════════════════════════════════════════════════════════ */
function updateCartBadge(count) {
  const badge = document.getElementById('cartBadge');
  if (!badge) return;
  if (count > 0) {
    badge.textContent    = count;
    badge.style.display  = '';
    // Animasi bounce kecil
    badge.style.transform = 'scale(1.4)';
    setTimeout(() => badge.style.transform = '', 300);
  } else {
    badge.style.display = 'none';
  }
}

/* ═══════════════════════════════════════════════════════════════
   MODAL DETAIL PRODUK
═══════════════════════════════════════════════════════════════ */
function lihatDetail(p, fotoUrl) {
  document.getElementById('detail_nama_title').textContent = p.nama_produk;
  document.getElementById('detail_kategori').textContent   = p.kategori_produk;
  document.getElementById('detail_harga').textContent      = 'Rp ' + parseInt(p.harga).toLocaleString('id-ID');
  document.getElementById('detail_stok').innerHTML         = p.stok > 0
    ? `<span style="color:#81c784;"><i class="bi bi-check-circle-fill me-1"></i>${p.stok} unit tersedia</span>`
    : `<span style="color:#e57373;"><i class="bi bi-x-circle-fill me-1"></i>Stok habis</span>`;
  document.getElementById('detail_desc').textContent = p.deskripsi || 'Tidak ada deskripsi.';
  document.getElementById('detail_beli_id').value    = p.id;

  const foto        = document.getElementById('detail_foto');
  const placeholder = document.getElementById('detail_foto_placeholder');
  if (fotoUrl) {
    foto.src = fotoUrl; foto.style.display = 'block'; placeholder.style.display = 'none';
  } else {
    foto.style.display = 'none'; placeholder.style.display = 'flex';
  }

  const beliBtn    = document.getElementById('detail_beli_btn');
  beliBtn.disabled = p.stok <= 0;

  new bootstrap.Modal(document.getElementById('modalDetail')).show();
}

/* ═══════════════════════════════════════════════════════════════
   SCROLL REVEAL ANIMASI KARTU PRODUK
═══════════════════════════════════════════════════════════════ */
const revealObserver = new IntersectionObserver(entries => {
  entries.forEach(e => {
    if (e.isIntersecting) {
      e.target.style.opacity   = '1';
      e.target.style.transform = 'translateY(0)';
    }
  });
}, { threshold: .1 });

document.querySelectorAll('.produk-card').forEach(c => {
  c.style.opacity    = '0';
  c.style.transform  = 'translateY(20px)';
  c.style.transition = 'opacity .4s ease, transform .4s ease';
  revealObserver.observe(c);
});
</script>

<?php ob_end_flush(); ?>
</body>
</html>