<?php
/**
 * user/includes/navbar.php
 * Navbar universal untuk semua halaman user
 * Dipanggil dengan: $active_page = 'home' | 'produk' | 'booking' | dll
 */
$active_page = $active_page ?? '';
$cart_count  = cart_count();
?>
<nav class="navbar navbar-expand-lg hhfit-navbar fixed-top">
  <div class="container">
    <a class="navbar-brand d-flex align-items-center gap-2 text-decoration-none" href="<?= isset($base_path) ? $base_path : '../' ?>user/index.php">
      <img src="<?= isset($base_path) ? $base_path : '../' ?>assets/img/logo-hhfit.png"
           alt="HH-FIT" class="logo-img"
           onerror="this.style.display='none';this.nextElementSibling.style.display='flex'">
      <div class="brand-icon" style="display:none;"><i class="bi bi-lightning-charge-fill"></i></div>
    </a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navMain">
      <i class="bi bi-list text-white fs-4"></i>
    </button>
    <div class="collapse navbar-collapse" id="navMain">
      <ul class="navbar-nav mx-auto gap-1">
        <li class="nav-item"><a class="nav-link <?=$active_page==='home'?'active':''?>" href="<?= isset($base_path) ? $base_path : '../' ?>user/index.php">Home</a></li>
        <li class="nav-item"><a class="nav-link <?=$active_page==='produk'?'active':''?>" href="<?= isset($base_path) ? $base_path : '../' ?>user/produk.php">Produk</a></li>
        <li class="nav-item"><a class="nav-link <?=$active_page==='kelas'?'active':''?>" href="<?= isset($base_path) ? $base_path : '../' ?>user/index.php#kelas">Kelas</a></li>
        <li class="nav-item"><a class="nav-link" href="<?= isset($base_path) ? $base_path : '../' ?>user/index.php#kontak">Kontak</a></li>
      </ul>
      <div class="d-flex gap-2 align-items-center">
        <?php if(isset($_SESSION['user_id'])): ?>
          <a href="<?= isset($base_path) ? $base_path : '../' ?>user/keranjang.php" class="btn btn-outline-gold btn-sm position-relative">
            <i class="bi bi-cart me-1"></i>Keranjang
            <?php if($cart_count>0): ?>
            <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill" style="background:var(--gold);color:#0d1a0f;font-size:.55rem;"><?=$cart_count?></span>
            <?php endif; ?>
          </a>
          <div class="dropdown">
            <button class="btn btn-outline-gold btn-sm dropdown-toggle" data-bs-toggle="dropdown">
              <i class="bi bi-person-circle me-1"></i><?=htmlspecialchars($_SESSION['user_name'])?>
            </button>
            <ul class="dropdown-menu dropdown-menu-dark dropdown-menu-end">
              <li><a class="dropdown-item" href="<?= isset($base_path) ? $base_path : '../' ?>user/booking.php"><i class="bi bi-calendar-check me-2"></i>Booking Kelas</a></li>
              <li><a class="dropdown-item" href="<?= isset($base_path) ? $base_path : '../' ?>user/riwayat-pembayaran.php"><i class="bi bi-credit-card me-2"></i>Bayar Kelas</a></li>
              <li><a class="dropdown-item" href="<?= isset($base_path) ? $base_path : '../' ?>user/riwayat-transaksi.php"><i class="bi bi-receipt me-2"></i>Pesanan Produk</a></li>
              <li><a class="dropdown-item" href="<?= isset($base_path) ? $base_path : '../' ?>user/konsultasi.php"><i class="bi bi-chat-dots me-2"></i>Konsultasi</a></li>
              <li><a class="dropdown-item" href="<?= isset($base_path) ? $base_path : '../' ?>user/progres.php"><i class="bi bi-graph-up me-2"></i>Progress</a></li>
              <li><hr class="dropdown-divider"></li>
              <li><a class="dropdown-item text-danger" href="<?= isset($base_path) ? $base_path : '../' ?>auth/user/logout.php"><i class="bi bi-box-arrow-right me-2"></i>Logout</a></li>
            </ul>
          </div>
        <?php else: ?>
          <a href="<?= isset($base_path) ? $base_path : '../' ?>auth/user/login.php" class="btn btn-outline-gold btn-sm">Masuk</a>
          <a href="<?= isset($base_path) ? $base_path : '../' ?>auth/user/register.php" class="btn btn-gold btn-sm">Daftar Gratis</a>
        <?php endif; ?>
      </div>
    </div>
  </div>
</nav>
