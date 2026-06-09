<?php
ob_start();
session_start();
require_once '../config/database.php';
require_once '../config/helpers.php';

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

// Icons & colors (disesuaikan tema terang)
$icons  = ['bi-person-arms-up','bi-activity','bi-trophy','bi-heart-pulse','bi-people','bi-lightning','bi-bicycle','bi-water'];
$colors = ['#27AE60','#2ECC71','#1E8449','#27AE60','#2ECC71','#1E8449','#27AE60','#2ECC71'];

$pesan = '';
// render_toast() di helpers.php menangani pesan biasa + auto-redirect

// Deteksi flash_booking: booking kelas baru saja sukses
$is_flash_booking  = false;
$booking_toast_msg = '';
if (!empty($_SESSION['flash_booking'])) {
    $is_flash_booking  = true;
    unset($_SESSION['flash_booking']);
    // Ambil teks pesan sebelum render_toast() menghapusnya dari session
    if (isset($_SESSION['pesan'])) {
        [, $booking_toast_msg] = array_pad(explode('|', $_SESSION['pesan'], 2), 2, '');
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8"/>
  <link rel="icon" type="image/png" href="../assets/img/logo-hhfit.png"/>
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>HH-FIT | Fitness Center Terbaik</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"/>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet"/>
  <link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=DM+Sans:wght@300;400;500;600;700&family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet"/>
  <link rel="stylesheet" href="../assets/css/user-style.css"/>
  <style>
    .kuota-bar  { height:6px; border-radius:3px; background:#E9ECEF; margin-top:6px; }
    .kuota-fill { height:100%; border-radius:3px; transition:width 1s ease; }
    .scroll-indicator { position:fixed; top:0; left:0; width:0%; height:3px; background:linear-gradient(90deg,#27AE60,#2ECC71); z-index:9999; transition:width .1s; }
  </style>
</head>
<body>

<div class="scroll-indicator" id="scrollBar"></div>

<!-- NAVBAR -->
<nav class="navbar navbar-expand-lg hhfit-navbar fixed-top">
  <div class="container">
    <a class="navbar-brand d-flex align-items-center gap-2" href="index.php">
      <img src="../assets/img/logo-hhfit.png" alt="HH-FIT" style="height:38px;width:auto;object-fit:contain;"
           onerror="this.style.display='none';document.getElementById('navFallback').style.display='flex'">
      <div id="navFallback" style="display:none;align-items:center;gap:8px;">
        <div class="brand-icon"><i class="bi bi-lightning-charge-fill"></i></div>
        <div><span class="brand-name">HH-FIT</span><span class="brand-sub d-block">FITNESS CENTER</span></div>
      </div>
    </a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navMain">
      <i class="bi bi-list fs-4" style="color:var(--green-primary)"></i>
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
            <?php if($cart_count>0): ?>
              <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill"
                    style="background:var(--green-primary);color:#fff;font-size:.55rem;"><?=$cart_count?></span>
            <?php endif; ?>
          </a>
          <div class="dropdown">
            <button class="btn btn-outline-gold dropdown-toggle" data-bs-toggle="dropdown">
              <i class="bi bi-person-circle me-1"></i><?= htmlspecialchars($userName) ?>
            </button>
            <ul class="dropdown-menu dropdown-menu-dark dropdown-menu-end">
              <li><a class="dropdown-item" href="booking.php"><i class="bi bi-calendar-check me-2 text-success"></i>Booking Kelas</a></li>
              <li><a class="dropdown-item" href="riwayat-pembayaran.php"><i class="bi bi-credit-card me-2 text-success"></i>Riwayat Bayar Kelas</a></li>
              <li><a class="dropdown-item" href="riwayat-transaksi.php"><i class="bi bi-receipt me-2 text-success"></i>Riwayat Pesanan</a></li>
              <li><a class="dropdown-item" href="konsultasi.php"><i class="bi bi-chat-dots me-2 text-success"></i>Konsultasi</a></li>
              <li><a class="dropdown-item" href="progres.php"><i class="bi bi-graph-up me-2 text-success"></i>Progress Saya</a></li>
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

<!-- Toast notifikasi (otomatis hilang + auto-redirect jika ada) -->
<?= render_toast() ?>

<?php if ($is_flash_booking): ?>
<!-- ════════════════════════════════════════════════════════════════
     BOOKING TOAST: muncul setelah 800ms, tetap di halaman index
     Member bisa baca notifikasi, lalu klik tombol Keranjang sendiri
════════════════════════════════════════════════════════════════ -->
<div id="bookingToast" style="display:none;"
     class="toast-hhfit toast-success booking-toast-special">
  <div style="display:flex;align-items:flex-start;gap:.65rem;width:100%;">
    <i class="bi bi-calendar-check-fill" style="font-size:1.3rem;flex-shrink:0;margin-top:1px;"></i>
    <div style="flex:1;">
      <div style="font-weight:700;margin-bottom:3px;">Booking Berhasil! 🎉</div>
      <div style="font-size:.8rem;opacity:.85;"><?= htmlspecialchars($booking_toast_msg, ENT_QUOTES) ?></div>
      <a href="keranjang.php"
         style="display:inline-flex;align-items:center;gap:.35rem;margin-top:.55rem;
                background:rgba(39,174,96,.2);border:1px solid rgba(39,174,96,.4);
                color:inherit;border-radius:7px;padding:.3rem .75rem;font-size:.78rem;font-weight:700;
                text-decoration:none;transition:.15s;"
         onmouseover="this.style.background='rgba(39,174,96,.35)'"
         onmouseout="this.style.background='rgba(39,174,96,.2)'">
        <i class="bi bi-cart-fill"></i>Buka Keranjang &rsaquo;
      </a>
    </div>
    <button class="toast-close" onclick="document.getElementById('bookingToast').remove()">&#x2715;</button>
  </div>
  <!-- Progress bar countdown -->
  <div class="toast-progress" style="animation:toastProgress 8000ms linear forwards;"></div>
</div>
<script>
  // Muncul setelah 800ms agar member sempat melihat halaman home dulu
  setTimeout(function() {
    var t = document.getElementById('bookingToast');
    if (t) {
      t.style.display = 'flex';
      // Auto-dismiss setelah 8 detik (lebih lama karena ada tombol keranjang)
      setTimeout(function() { t.remove(); }, 8000);
    }
  }, 800);
</script>
<?php endif; ?>

<!-- ===================== HERO ===================== -->
<section class="hero-section d-flex align-items-center" id="home">
  <div class="hero-overlay"></div>
  <div class="container position-relative py-5" style="padding-top:100px!important;">
    <div class="row justify-content-center">
      <div class="col-lg-8 text-center">
        <div class="badge-hero mb-3 mx-auto">⚡ FITNESS CENTER #1 DI KOTA</div>
        <h1 class="hero-title mb-3">
          WUJUDKAN TUBUH<br><span class="text-gold">IMPIANMU</span><br>BERSAMA KAMI
        </h1>
        <p class="hero-desc mb-4 mx-auto">
          Program fitness profesional dengan trainer berpengalaman. Ratusan member telah membuktikan hasilnya. Bergabunglah sekarang dan mulai perjalanan sehat Anda!
        </p>
        <div class="d-flex flex-wrap gap-3 mb-5 justify-content-center">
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
        <div class="d-flex align-items-center gap-4 hero-stats justify-content-center">
          <div class="stat-item text-center">
            <span class="stat-num counter" data-target="<?=$total_member?>">0</span>
            <span class="stat-label">Member Aktif</span>
          </div>
          <div class="stat-divider"></div>
          <div class="stat-item text-center">
            <span class="stat-num counter" data-target="<?=$total_kelas?>">0</span>
            <span class="stat-label">Kelas Tersedia</span>
          </div>
          <div class="stat-divider"></div>
          <div class="stat-item text-center">
            <span class="stat-num">5★</span>
            <span class="stat-label">Rating Member</span>
          </div>
          <div class="stat-divider"></div>
          <div class="stat-item text-center">
            <span class="stat-num counter" data-target="10">0</span><span class="stat-num">+</span>
            <span class="stat-label">Tahun Berpengalaman</span>
          </div>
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
        <i class="bi bi-calendar-x" style="font-size:3rem;display:block;margin-bottom:1rem;color:var(--green-primary)"></i>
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
            <div class="kelas-card h-100">
              <div class="d-flex align-items-start justify-content-between mb-3">
                <div class="kelas-icon" style="color:<?=$color?>;font-size:2.5rem;"><i class="bi <?=$icon?>"></i></div>
                <?php if($penuh): ?>
                  <span class="badge" style="background:#fdf2f2;color:#c0392b;border:1px solid rgba(192,57,43,0.2);">PENUH</span>
                <?php else: ?>
                  <span class="badge" style="background:var(--green-mint);color:var(--green-dark);border:1px solid var(--border-green);"><?=$sisa?> Sisa</span>
                <?php endif; ?>
              </div>
              <div class="kelas-name"><?=htmlspecialchars($k['nama_kelas'])?></div>
              <div class="kelas-desc"><?=htmlspecialchars($k['deskripsi'] ?: 'Kelas fitness profesional dengan instruktur berpengalaman.')?></div>
              <div class="kelas-meta mb-3">
                <div class="kelas-jadwal"><i class="bi bi-calendar3 text-success"></i><?=date('D, d M Y H:i',strtotime($k['jadwal']))?></div>
                <div class="kelas-level"><i class="bi bi-people text-success"></i>Kuota: <?=$k['kuota']?> orang</div>
                <div class="kelas-level" style="color:var(--green-primary);font-weight:600;"><i class="bi bi-tag"></i>Rp <?=number_format($k['harga'],0,',','.')?>/sesi</div>
              </div>
              <div class="kuota-bar mb-3">
                <div class="kuota-fill" style="width:0%;background:<?=$pct>=90?'#e74c3c':($pct>=60?'#f39c12':'#27AE60')?>"
                     data-width="<?=$pct?>"></div>
              </div>
              <?php if($isLoggedIn): ?>
                <?php if($penuh): ?>
                  <button class="btn-gold-sm w-100" disabled>Kelas Penuh</button>
                <?php else: ?>
                  <a href="booking.php" class="btn-gold-sm w-100 text-center d-block">
                    <i class="bi bi-calendar-plus me-1"></i>Booking Sekarang
                  </a>
                <?php endif; ?>
              <?php else: ?>
                <a href="../auth/user/login.php" class="btn-gold-sm w-100 text-center d-block">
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
        <p style="color:var(--text-muted);font-size:.9rem;line-height:1.8;margin-bottom:1.5rem;">
          HH-FIT adalah fitness center terkemuka yang telah berdiri lebih dari 10 tahun. Kami berkomitmen memberikan pengalaman olahraga terbaik dengan fasilitas modern dan trainer berpengalaman.
        </p>
        <div class="feature-list">
          <?php foreach(['Trainer tersertifikasi internasional','Peralatan gym modern & lengkap','Kelas beragam untuk semua level','Loker & shower bersih','Parkir luas & aman','Wifi gratis di seluruh area'] as $f): ?>
            <div class="feature-item">
              <i class="bi bi-check-circle-fill"></i>
              <span><?=$f?></span>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
      <div class="col-lg-6">
        <div class="stats-grid">
          <?php foreach([
            ['500+','Member Aktif','var(--green-primary)'],
            [$total_kelas.' Kelas','Program Tersedia','var(--green-dark)'],
            ['10+','Trainer Pro','#2980b9'],
            ['4.9★','Rating App','#e67e22']
          ] as $s): ?>
            <div class="stat-box">
              <span class="stat-big" style="color:<?=$s[2]?>;">
                <span class="counter" data-target="<?=preg_replace('/[^0-9]/','',$s[0])?>">
                  <?=preg_replace('/[^0-9]/','',$s[0])?>
                </span><?=preg_replace('/[0-9]/','',$s[0])?>
              </span>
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
  <div class="container text-center position-relative">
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
<section class="section-darker py-5" id="kontak">
  <div class="container">
    <div class="text-center mb-5">
      <span class="section-tag">Hubungi Kami</span>
      <h2 class="section-title">INFORMASI KONTAK</h2>
    </div>
    <div class="row g-4 justify-content-center">
      <?php foreach([
        ['bi-geo-alt','Alamat','Jl. Sektor 13 No 46, RT.001/RW.010, Sudimara Jaya, Kec. Ciledug, Kota Tangerang, Banten 15151'],
        ['bi-telephone','Telepon','0812-9797-7418'],
        ['bi-clock','Jam Buka','Sen–Sab: 07.30–20.30 | Min: 07.30–20.30'],
        ['bi-envelope','Email','Novasucisari99@gmail.com'],
      ] as $k): ?>
        <div class="col-md-6 col-lg-3">
          <div class="kontak-card text-center">
            <i class="bi <?=$k[0]?>" style="font-size:2rem;margin-bottom:1rem;display:block;color:var(--green-primary);"></i>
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
      <img src="../assets/img/logo-hhfit.png" alt="HH-FIT" style="height:28px;width:auto;object-fit:contain;"
           onerror="this.style.display='none'">
      <span class="brand-name" style="font-size:1rem;">HH-FIT</span>
    </div>
    <p class="footer-copy">© <?=date('Y')?> HH-FIT Fitness Center. All rights reserved.</p>
    <div class="d-flex gap-3">
      <?php
        /**
         * KEAMANAN FOOTER:
         * Link Admin Panel HANYA muncul jika session admin_id ada (login sebagai Admin).
         * Member (user_id) dan Guest tidak pernah melihat link ini.
         * Kondisi: isset(admin_id) = TRUE  → tampilkan
         *          isset(user_id) = TRUE   → sembunyikan (member)
         *          tidak ada session        → sembunyikan (guest)
         */
        $is_admin_session = isset($_SESSION['admin_id']) && !isset($_SESSION['user_id']);
      ?>
      <?php if ($is_admin_session): ?>
        <a href="../admin/index.php"
           style="color:rgba(255,255,255,0.4);font-size:.78rem;text-decoration:none;"
           title="Admin Panel">
          <i class="bi bi-shield-lock" style="margin-right:3px;"></i>Admin Panel
        </a>
      <?php endif; /* Tidak ada else — member & guest tidak melihat apapun */ ?>
    </div>
  </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="../assets/js/hhfit.js"></script>
<script>
window.addEventListener('scroll', () => {
  const pct = (window.scrollY / (document.documentElement.scrollHeight - window.innerHeight)) * 100;
  document.getElementById('scrollBar').style.width = pct + '%';
  document.querySelector('.hhfit-navbar').classList.toggle('scrolled', window.scrollY > 50);
});

document.querySelectorAll('a[href^="#"]').forEach(a => {
  a.addEventListener('click', e => {
    const target = document.querySelector(a.getAttribute('href'));
    if (target) { e.preventDefault(); target.scrollIntoView({ behavior:'smooth', block:'start' }); }
  });
});

const observer = new IntersectionObserver(entries => {
  entries.forEach(entry => {
    if (!entry.isIntersecting) return;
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
  });
}, { threshold: 0.5 });
document.querySelectorAll('.counter').forEach(c => observer.observe(c));

document.querySelectorAll('.kuota-fill').forEach(bar => {
  setTimeout(() => { bar.style.width = bar.dataset.width + '%'; }, 500);
});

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