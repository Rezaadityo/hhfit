<?php
ob_start();
session_start();
require_once '../config/database.php';

$isLoggedIn = isset($_SESSION['user_id']);
$userName   = $isLoggedIn ? $_SESSION['user_name'] : '';
$id_member  = $_SESSION['id_member'] ?? null;

// Auto-cancel booking expired
$koneksi->query("
    UPDATE booking b
    LEFT JOIN pembayaran p ON b.id_booking=p.id_booking
    SET b.status='cancel'
    WHERE b.status='booked' AND b.batas_bayar < NOW()
    AND (p.id_pembayaran IS NULL OR p.bukti_transfer IS NULL OR p.status='belum')
");

// Ambil kelas
$kelas_list = $koneksi->query("
    SELECT k.*, 
           COUNT(CASE WHEN b.status='booked' THEN 1 END) AS booked_count
    FROM kelas k
    LEFT JOIN booking b ON b.id_kelas=k.id_kelas
    GROUP BY k.id_kelas
    ORDER BY k.jadwal ASC
")->fetch_all(MYSQLI_ASSOC);

// Stats
$total_member = $koneksi->query("SELECT COUNT(*) as c FROM member WHERE status='aktif'")->fetch_assoc()['c'];
$total_kelas  = count($kelas_list);

// Icons & colors
$icons  = ['bi-person-arms-up','bi-activity','bi-trophy','bi-heart-pulse','bi-people','bi-lightning','bi-bicycle','bi-water'];
$colors = ['#4CAF50','#FF6B35','#FFD700','#E91E63','#9C27B0','#2196F3','#00BCD4','#FF9800'];

$pesan = '';
if (isset($_SESSION['pesan'])) { $pesan = $_SESSION['pesan']; unset($_SESSION['pesan']); }
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8"/>
  <link rel="icon" type="image/png" href="../assets/img/favicon.png"/>
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>HH-FIT | Fitness Center Terbaik</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"/>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet"/>
  <link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet"/>
  <link rel="stylesheet" href="../assets/css/user-style.css"/>
  <style>
    /* Animasi counter */
    .counter { display:inline-block; }
    /* Toast notifikasi */
    .toast-hhfit { position:fixed; top:80px; right:20px; z-index:9999; min-width:280px; border-radius:12px; padding:14px 18px; font-size:.88rem; animation:slideIn .3s ease; }
    .toast-success { background:#0f2415; border:1px solid rgba(129,199,132,.4); color:#81c784; }
    .toast-error   { background:#1a0808; border:1px solid rgba(229,115,115,.4); color:#e57373; }
    @keyframes slideIn { from{transform:translateX(120%);opacity:0} to{transform:translateX(0);opacity:1} }
    /* Kuota badge */
    .kuota-bar { height:6px; border-radius:3px; background:rgba(255,255,255,.1); margin-top:6px; }
    .kuota-fill { height:100%; border-radius:3px; transition:width 1s ease; }
    /* Scroll indicator */
    .scroll-indicator { position:fixed; top:0; left:0; width:0%; height:3px; background:linear-gradient(90deg,#C9A84C,#e8c96a); z-index:9999; transition:width .1s; }
  </style>
</head>
<body>

<div class="scroll-indicator" id="scrollBar"></div>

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
        <li class="nav-item"><a class="nav-link active" href="index.php">Home</a></li>
        <li class="nav-item"><a class="nav-link" href="#kelas">Kelas Fitness</a></li>
        <li class="nav-item"><a class="nav-link" href="#layanan">Layanan</a></li>
        <li class="nav-item"><a class="nav-link" href="#tentang">Tentang</a></li>
        <li class="nav-item"><a class="nav-link" href="produk.php">Produk Herbalife</a></li>
        <li class="nav-item"><a class="nav-link" href="#kontak">Kontak</a></li>
      </ul>
      <div class="d-flex gap-2 align-items-center">
        <?php if ($isLoggedIn): ?>
          <?php $cart_count = array_sum(array_column($_SESSION['cart'] ?? [], 'qty')); ?>
          <a href="keranjang.php" class="btn btn-outline-gold btn-sm position-relative">
            <i class="bi bi-cart me-1"></i>Keranjang
            <?php if($cart_count>0): ?><span class="position-absolute top-0 start-100 translate-middle badge rounded-pill" style="background:var(--gold);color:#0d1a0f;font-size:.55rem;"><?=$cart_count?></span><?php endif; ?>
          </a>
          <div class="dropdown">
            <button class="btn btn-outline-gold dropdown-toggle" data-bs-toggle="dropdown">
              <i class="bi bi-person-circle me-1"></i><?= htmlspecialchars($userName) ?>
            </button>
            <ul class="dropdown-menu dropdown-menu-dark dropdown-menu-end">
              <li><a class="dropdown-item" href="booking.php"><i class="bi bi-calendar-check me-2"></i>Booking Kelas</a></li>
              <li><a class="dropdown-item" href="riwayat-pembayaran.php"><i class="bi bi-credit-card me-2"></i>Riwayat Bayar Kelas</a></li>
              <li><a class="dropdown-item" href="riwayat-transaksi.php"><i class="bi bi-receipt me-2"></i>Riwayat Pesanan</a></li>
              <li><a class="dropdown-item" href="konsultasi.php"><i class="bi bi-chat-dots me-2"></i>Konsultasi</a></li>
              <li><a class="dropdown-item" href="progres.php"><i class="bi bi-graph-up me-2"></i>Progress Saya</a></li>
              <li><hr class="dropdown-divider"></li>
              <li><a class="dropdown-item text-danger" href="../auth/user/logout.php"><i class="bi bi-box-arrow-right me-2"></i>Logout</a></li>
            </ul>
          </div>
        <?php else: ?>
          <a href="../auth/user/login.php" class="btn btn-outline-gold btn-sm">Masuk</a>
          <a href="../auth/user/register.php" class="btn btn-gold btn-sm">Daftar Gratis</a>
        <?php endif; ?>
      </div>
    </div>
  </div>
</nav>

<!-- Toast notifikasi -->
<?php if($pesan): ?>
<?php [$type,$msg] = explode('|',$pesan,2); ?>
<div class="toast-hhfit toast-<?=$type?>" id="toastMsg">
  <i class="bi bi-<?=$type==='success'?'check-circle-fill':'exclamation-circle-fill'?> me-2"></i><?=htmlspecialchars($msg)?>
  <button onclick="document.getElementById('toastMsg').remove()" style="float:right;background:none;border:none;color:inherit;cursor:pointer;">✕</button>
</div>
<script>setTimeout(()=>{const t=document.getElementById('toastMsg');if(t)t.remove();},5000);</script>
<?php endif; ?>

<!-- ===================== HERO ===================== -->
<section class="hero-section d-flex align-items-center" id="home">
  <div class="hero-overlay"></div>
  <div class="container position-relative py-5" style="padding-top:100px!important;">
    <div class="row align-items-center">
      <div class="col-lg-7">
        <div class="badge-hero mb-3">⚡ FITNESS CENTER #1 DI KOTA</div>
        <h1 class="hero-title mb-3">
          WUJUDKAN TUBUH<br><span class="text-gold">IMPIANMU</span><br>BERSAMA KAMI
        </h1>
        <p class="hero-desc mb-4">
          Program fitness profesional dengan trainer berpengalaman. Ratusan member telah membuktikan hasilnya. Bergabunglah sekarang dan mulai perjalanan sehat Anda!
        </p>
        <div class="d-flex flex-wrap gap-3 mb-5 hero-stats">
          <?php if ($isLoggedIn): ?>
            <a href="booking.php" class="btn btn-gold px-4 py-2">
              <i class="bi bi-calendar-plus me-2"></i>Booking Kelas Sekarang
            </a>
            <a href="#kelas" class="btn btn-outline-gold px-4 py-2">Lihat Kelas</a>
          <?php else: ?>
            <a href="../auth/user/register.php" class="btn btn-gold px-4 py-2">
              <i class="bi bi-lightning me-2"></i>Mulai Sekarang — Gratis!
            </a>
            <a href="#kelas" class="btn btn-outline-gold px-4 py-2">Lihat Kelas</a>
          <?php endif; ?>
        </div>
        <div class="d-flex align-items-center gap-4 hero-stats">
          <div class="stat-item">
            <span class="stat-num counter" data-target="<?=$total_member?>">0</span>
            <span class="stat-label">Member Aktif</span>
          </div>
          <div class="stat-divider"></div>
          <div class="stat-item">
            <span class="stat-num counter" data-target="<?=$total_kelas?>">0</span>
            <span class="stat-label">Kelas Tersedia</span>
          </div>
          <div class="stat-divider"></div>
          <div class="stat-item">
            <span class="stat-num">5★</span>
            <span class="stat-label">Rating Member</span>
          </div>
          <div class="stat-divider"></div>
          <div class="stat-item">
            <span class="stat-num counter" data-target="10">0</span><span class="stat-num">+</span>
            <span class="stat-label">Tahun Berpengalaman</span>
          </div>
        </div>
      </div>
      <div class="col-lg-5 d-none d-lg-flex justify-content-center">
        <div style="position:relative;width:340px;height:340px;">
          <div style="position:absolute;inset:0;border-radius:50%;background:radial-gradient(circle,rgba(201,168,76,.15) 0%,transparent 70%);animation:pulse 3s infinite;"></div>
          <div style="position:absolute;inset:20px;border-radius:50%;border:2px dashed rgba(201,168,76,.2);animation:rotate 20s linear infinite;"></div>
          <div style="position:absolute;inset:0;display:flex;align-items:center;justify-content:center;font-size:8rem;">💪</div>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- ===================== KELAS ===================== -->
<section class="section-darker py-5" id="kelas">
  <div class="container">
    <div class="text-center mb-5">
      <span class="section-tag">Program Kami</span>
      <h2 class="section-title">KELAS FITNESS TERSEDIA</h2>
      <p class="section-sub">Pilih kelas yang sesuai dengan goals dan jadwal kamu</p>
    </div>
    <?php if(empty($kelas_list)): ?>
    <div class="text-center py-5" style="color:var(--text-muted);">
      <i class="bi bi-calendar-x" style="font-size:3rem;display:block;margin-bottom:1rem;"></i>
      Belum ada kelas tersedia. Hubungi admin untuk informasi lebih lanjut.
    </div>
    <?php else: ?>
    <div class="row g-4">
      <?php foreach($kelas_list as $i=>$k):
        $icon  = $icons[$i % count($icons)];
        $color = $colors[$i % count($colors)];
        $sisa  = $k['kuota'] - $k['booked_count'];
        $pct   = $k['kuota'] > 0 ? round(($k['booked_count']/$k['kuota'])*100) : 0;
        $penuh = $sisa <= 0;
      ?>
      <div class="col-md-6 col-lg-4">
        <div class="kelas-card h-100" style="cursor:default;">
          <div class="d-flex align-items-start justify-content-between mb-3">
            <div class="kelas-icon" style="color:<?=$color?>;font-size:2.5rem;"><i class="bi <?=$icon?>"></i></div>
            <?php if($penuh): ?>
              <span class="badge" style="background:rgba(229,115,115,.15);color:#e57373;border:1px solid rgba(229,115,115,.3);">PENUH</span>
            <?php else: ?>
              <span class="badge" style="background:rgba(129,199,132,.15);color:#81c784;border:1px solid rgba(129,199,132,.3);"><?=$sisa?> Sisa</span>
            <?php endif; ?>
          </div>
          <div class="kelas-name"><?=htmlspecialchars($k['nama_kelas'])?></div>
          <div class="kelas-desc"><?=htmlspecialchars($k['deskripsi'] ?: 'Kelas fitness profesional dengan instruktur berpengalaman.')?></div>
          <div class="kelas-meta mb-3">
            <div class="kelas-jadwal"><i class="bi bi-calendar3"></i><?=date('D, d M Y H:i',strtotime($k['jadwal']))?></div>
            <div class="kelas-level"><i class="bi bi-people"></i>Kuota: <?=$k['kuota']?> orang</div>
            <div class="kelas-level text-gold"><i class="bi bi-tag"></i>Rp <?=number_format($k['harga'],0,',','.')?>/sesi</div>
          </div>
          <!-- Progress kuota -->
          <div class="kuota-bar mb-3">
            <div class="kuota-fill" style="width:<?=$pct?>%;background:<?=$pct>=90?'#e57373':($pct>=60?'#FFD700':'#81c784')?>;" data-width="<?=$pct?>"></div>
          </div>
          <?php if($isLoggedIn): ?>
            <?php if($penuh): ?>
              <button class="btn-gold-sm w-100" disabled>Kelas Penuh</button>
            <?php else: ?>
              <a href="booking.php" class="btn-gold-sm w-100 text-center">
                <i class="bi bi-calendar-plus me-1"></i>Booking Sekarang
              </a>
            <?php endif; ?>
          <?php else: ?>
            <a href="../auth/user/login.php" class="btn-gold-sm w-100 text-center">
              <i class="bi bi-box-arrow-in-right me-1"></i>Login untuk Booking
            </a>
          <?php endif; ?>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>
</section>

<!-- ===================== LAYANAN ===================== -->
<section class="section-dark py-5" id="layanan">
  <div class="container">
    <div class="text-center mb-5">
      <span class="section-tag">Fasilitas</span>
      <h2 class="section-title">LAYANAN UNGGULAN KAMI</h2>
      <p class="section-sub">Semua yang kamu butuhkan untuk perjalanan fitness terbaik</p>
    </div>
    <div class="row g-4">
      <?php
      $layanan = [
        ['bi-person-workspace','Personal Trainer','Didampingi trainer profesional bersertifikat yang siap membantu mencapai goals kamu.'],
        ['bi-graph-up-arrow','Tracking Progress','Pantau perkembangan berat badan, BMI, dan kondisi fisik kamu setiap minggu.'],
        ['bi-chat-dots','Konsultasi Gratis','Konsultasikan program diet dan olahraga langsung dengan ahli gizi kami.'],
        ['bi-qr-code-scan','Pembayaran QRIS','Bayar dengan mudah via QRIS, Transfer Bank, atau tunai langsung di tempat.'],
        ['bi-calendar-check','Booking Online','Booking kelas favorit kapan saja dan di mana saja melalui website.'],
        ['bi-trophy','Program Reward','Dapatkan reward spesial untuk member setia yang aktif setiap bulannya.'],
      ];
      foreach($layanan as $l): ?>
      <div class="col-md-6 col-lg-4">
        <div class="layanan-card">
          <i class="bi <?=$l[0]?> layanan-icon"></i>
          <h5><?=$l[1]?></h5>
          <p><?=$l[2]?></p>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<!-- ===================== TENTANG ===================== -->
<section class="section-darker py-5" id="tentang">
  <div class="container">
    <div class="row align-items-center g-5">
      <div class="col-lg-6">
        <span class="section-tag">Tentang Kami</span>
        <h2 class="section-title mt-2">KENAPA MEMILIH HH-FIT?</h2>
        <p class="text-muted-light mb-4" style="font-size:.9rem;line-height:1.8;">
          HH-FIT adalah fitness center terkemuka yang telah berdiri lebih dari 10 tahun. Kami berkomitmen memberikan pengalaman olahraga terbaik dengan fasilitas modern dan trainer berpengalaman.
        </p>
        <div class="feature-list">
          <?php foreach(['Trainer tersertifikasi internasional','Peralatan gym modern & lengkap','Kelas beragam untuk semua level','Loker & shower bersih','Parkir luas & aman','Wifi gratis di seluruh area'] as $f): ?>
          <div class="feature-item"><i class="bi bi-check-circle-fill" style="color:var(--gold);"></i><span><?=$f?></span></div>
          <?php endforeach; ?>
        </div>
      </div>
      <div class="col-lg-6">
        <div class="stats-grid">
          <?php foreach([
            ['500+','Member Aktif','var(--gold)'],
            [$total_kelas.' Kelas','Program Tersedia','#81c784'],
            ['10+','Trainer Pro','#64b5f6'],
            ['4.9★','Rating App','#ff8a65']
          ] as $s): ?>
          <div class="stat-box">
            <span class="stat-big" style="color:<?=$s[2]?>;"><span class="counter" data-target="<?=preg_replace('/[^0-9]/','',$s[0])?>"><?=preg_replace('/[^0-9]/','',$s[0])?></span><?=preg_replace('/[0-9]/','',$s[0])?></span>
            <span><?=$s[1]?></span>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- ===================== CTA ===================== -->
<?php if(!$isLoggedIn): ?>
<section class="cta-section py-5">
  <div class="container text-center">
    <h2 class="cta-title mb-2">SIAP MEMULAI PERJALANAN FITNESMU?</h2>
    <p class="cta-sub mb-4">Daftar sekarang dan dapatkan akses ke semua kelas dan layanan HH-FIT!</p>
    <div class="d-flex justify-content-center gap-3 flex-wrap">
      <a href="../auth/user/register.php" class="btn btn-gold px-5 py-2">
        <i class="bi bi-person-plus me-2"></i>Daftar Sekarang — GRATIS!
      </a>
      <a href="../auth/user/login.php" class="btn btn-outline-gold px-5 py-2">Sudah Punya Akun</a>
    </div>
  </div>
</section>
<?php endif; ?>

<!-- ===================== KONTAK ===================== -->
<section class="section-dark py-5" id="kontak">
  <div class="container">
    <div class="text-center mb-5">
      <span class="section-tag">Hubungi Kami</span>
      <h2 class="section-title">INFORMASI KONTAK</h2>
    </div>
    <div class="row g-4 justify-content-center">
      <?php foreach([
        ['bi-geo-alt','Alamat','Jl. Fitness No. 123, Kota Sehat'],
        ['bi-telephone','Telepon','(021) 1234-5678'],
        ['bi-clock','Jam Buka','Sen–Sab: 06.00–22.00 | Min: 08.00–20.00'],
        ['bi-envelope','Email','info@hhfit.com'],
      ] as $k): ?>
      <div class="col-md-6 col-lg-3">
        <div class="kontak-card text-center">
          <i class="bi <?=$k[0]?> text-gold" style="font-size:2rem;margin-bottom:1rem;display:block;"></i>
          <h6><?=$k[1]?></h6>
          <p style="color:var(--text-muted);font-size:.83rem;margin:0;"><?=$k[2]?></p>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<!-- FOOTER -->
<footer class="hhfit-footer py-4">
  <div class="container d-flex align-items-center justify-content-between flex-wrap gap-3">
    <div class="d-flex align-items-center gap-2">
      <img src="../assets/img/logo-hhfit.png" alt="HH-FIT" class="logo-img-sm" onerror="this.style.display='none'">
    </div>
    <p class="footer-copy">© 2025 HH-FIT Fitness Center. All rights reserved.</p>
    <div class="d-flex gap-3">
      <a href="../auth/admin/login.php" style="color:var(--text-muted);font-size:.78rem;text-decoration:none;">Admin Panel</a>
    </div>
  </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="../assets/js/hhfit.js"></script>
<script>
// Scroll progress bar
window.addEventListener('scroll', () => {
  const pct = (window.scrollY / (document.documentElement.scrollHeight - window.innerHeight)) * 100;
  document.getElementById('scrollBar').style.width = pct + '%';
  const nav = document.querySelector('.hhfit-navbar');
  nav.classList.toggle('scrolled', window.scrollY > 50);
});

// Smooth scroll
document.querySelectorAll('a[href^="#"]').forEach(a => {
  a.addEventListener('click', e => {
    const target = document.querySelector(a.getAttribute('href'));
    if (target) { e.preventDefault(); target.scrollIntoView({ behavior: 'smooth', block: 'start' }); }
  });
});

// Animated counter
const counters = document.querySelectorAll('.counter');
const observer = new IntersectionObserver(entries => {
  entries.forEach(entry => {
    if (entry.isIntersecting) {
      const el = entry.target;
      const target = parseInt(el.dataset.target) || 0;
      let current = 0;
      const step = Math.ceil(target / 40);
      const timer = setInterval(() => {
        current = Math.min(current + step, target);
        el.textContent = current;
        if (current >= target) clearInterval(timer);
      }, 40);
      observer.unobserve(el);
    }
  });
}, { threshold: 0.5 });
counters.forEach(c => observer.observe(c));

// Kuota bar animation
document.querySelectorAll('.kuota-fill').forEach(bar => {
  bar.style.width = '0%';
  setTimeout(() => { bar.style.width = bar.dataset.width + '%'; }, 500);
});

// Pulse animation
const style = document.createElement('style');
style.textContent = `
  @keyframes pulse { 0%,100%{transform:scale(1);opacity:.7} 50%{transform:scale(1.1);opacity:1} }
  @keyframes rotate { from{transform:rotate(0deg)} to{transform:rotate(360deg)} }
`;
document.head.appendChild(style);
</script>
<?php ob_end_flush(); ?>
</body>
</html>
