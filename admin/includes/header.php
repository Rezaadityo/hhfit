<?php
/**
 * HH-FIT Admin Header
 * ob_start() di sini menangkap semua output sehingga header('Location:')
 * di halaman admin tidak akan error "headers already sent".
 */
if (session_status() === PHP_SESSION_NONE) {
    ob_start();
    session_start();
}

// ════════════════════════════════════════════════════════════
//  MIDDLEWARE KEAMANAN ADMIN — Lapis 1 & 2
// ════════════════════════════════════════════════════════════

// Lapis 1 — Tolak member yang sedang login sebagai user biasa.
// Jika session user_id ada (member), tendang ke halaman home member.
// Ini mencegah member yang iseng mengetik URL admin/ langsung.
if (isset($_SESSION['user_id']) && !isset($_SESSION['admin_id'])) {
    header("Location: ../user/index.php");
    exit;
}

// Lapis 2 — Tolak siapa pun yang tidak punya session admin_id yang valid.
// Ini menangani: guest, session expired, atau percobaan akses langsung.
if (!isset($_SESSION['admin_id'])) {
    header("Location: ../auth/admin/login.php");
    exit;
}
require_once '../config/database.php';
require_once '../config/helpers.php';

$admin_nama = $_SESSION['admin_nama'];
$page_title = $page_title ?? 'Dashboard';

$badge_bayar  = (int)$koneksi->query("SELECT COUNT(*) as c FROM pembayaran WHERE status='menunggu_verifikasi'")->fetch_assoc()['c'];
$badge_konsul = (int)$koneksi->query("SELECT COUNT(*) as c FROM konsultasi WHERE status='pending'")->fetch_assoc()['c'];
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8"/>
  <link rel="icon" type="image/png" href="../assets/img/favicon.png"/>
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title><?= htmlspecialchars($page_title) ?> — HH-FIT Admin</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"/>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet"/>
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet"/>
  <style>
    :root{--primary:#1a7a4a;--sidebar-w:250px;--header-h:64px;}
    body{font-family:'Poppins',sans-serif;background:#f4f6f9;margin:0;}
    .sidebar{position:fixed;top:0;left:0;width:var(--sidebar-w);height:100vh;background:linear-gradient(180deg,#0d2018,#0f2a1a);border-right:1px solid rgba(201,168,76,.1);z-index:1000;overflow-y:auto;transition:.3s;}
    .sidebar-brand{padding:1.2rem 1.4rem;border-bottom:1px solid rgba(201,168,76,.1);display:flex;align-items:center;gap:.75rem;}
    .brand-logo{width:36px;height:36px;background:linear-gradient(135deg,#C9A84C,#a07830);border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:1.1rem;color:#0d1a0f;flex-shrink:0;}
    .brand-text{font-size:1.05rem;font-weight:700;color:#C9A84C;letter-spacing:1px;}
    .brand-sub2{font-size:.6rem;color:#4a6a50;letter-spacing:2px;text-transform:uppercase;}
    .nav-section{padding:.6rem 1rem .25rem;font-size:.65rem;font-weight:700;color:#4a6a50;text-transform:uppercase;letter-spacing:1.5px;}
    .nav-item a{display:flex;align-items:center;gap:.7rem;padding:.6rem 1.2rem;color:#8a9e8d;font-size:.83rem;font-weight:500;text-decoration:none;border-radius:8px;margin:.1rem .6rem;transition:.2s;position:relative;}
    .nav-item a:hover,.nav-item a.active{background:rgba(201,168,76,.1);color:#C9A84C;}
    .nav-item a i{font-size:1rem;width:18px;text-align:center;}
    .nav-badge{background:#dc2626;color:#fff;font-size:.6rem;font-weight:700;padding:2px 6px;border-radius:10px;margin-left:auto;}
    .admin-header{position:fixed;top:0;left:var(--sidebar-w);right:0;height:var(--header-h);background:#fff;border-bottom:1px solid #e5e7eb;display:flex;align-items:center;justify-content:space-between;padding:0 1.5rem;z-index:999;box-shadow:0 1px 4px rgba(0,0,0,.06);}
    .page-heading{font-size:1.05rem;font-weight:700;color:#111827;}
    .admin-avatar{width:36px;height:36px;background:linear-gradient(135deg,#1a7a4a,#0d5c34);border-radius:50%;display:flex;align-items:center;justify-content:center;color:#fff;font-weight:700;font-size:.9rem;}
    .admin-main{margin-left:var(--sidebar-w);padding-top:var(--header-h);min-height:100vh;}
    .main-content{padding:1.5rem;}
    .stat-card{border-radius:14px;border:none;box-shadow:0 2px 12px rgba(0,0,0,.08);transition:.25s;}
    .stat-card:hover{transform:translateY(-3px);box-shadow:0 6px 24px rgba(0,0,0,.12);}
    .table{font-size:.83rem;}
    .table th{font-weight:600;color:#6b7280;font-size:.75rem;text-transform:uppercase;letter-spacing:.5px;}
    .badge{font-size:.72rem;font-weight:600;padding:4px 10px;border-radius:6px;}
    .img-produk-thumb{width:44px;height:44px;object-fit:cover;border-radius:8px;border:1px solid #e5e7eb;}
    @media(max-width:768px){
      .sidebar{transform:translateX(-100%)}
      .sidebar.open{transform:translateX(0)}
      .admin-header{left:0}
      .admin-main{margin-left:0}
    }
  </style>
</head>
<body>

<div class="sidebar" id="sidebar">
  <div class="sidebar-brand">
    <img src="../assets/img/logo-hhfit.png" alt="HH-FIT" class="logo-img-admin"
         onerror="this.style.display='none';document.getElementById('adminLogoFallback').style.display='flex'">
    <div id="adminLogoFallback" class="brand-logo" style="display:none;"><i class="bi bi-lightning-charge-fill"></i></div>
    <div><div class="brand-text">HH-FIT</div><div class="brand-sub2">Admin Panel</div></div>
  </div>
  <div class="py-2">
    <div class="nav-section">Utama</div>
    <div class="nav-item"><a href="../admin/index.php" class="<?=($page_title==='Dashboard')?'active':''?>"><i class="bi bi-speedometer2"></i>Dashboard</a></div>
    <div class="nav-item"><a href="../admin/manage-member.php" class="<?=($page_title==='Kelola Member')?'active':''?>"><i class="bi bi-people"></i>Member</a></div>

    <div class="nav-section">Kelas & Booking</div>
    <div class="nav-item"><a href="../admin/manage-kelas.php" class="<?=($page_title==='Kelola Kelas')?'active':''?>"><i class="bi bi-collection"></i>Kelas</a></div>
    <div class="nav-item"><a href="../admin/manage-booking.php" class="<?=($page_title==='Kelola Booking')?'active':''?>"><i class="bi bi-calendar-check"></i>Booking</a></div>
    <div class="nav-item">
      <a href="../admin/manage-pembayaran.php" class="<?=($page_title==='Kelola Pembayaran')?'active':''?>">
        <i class="bi bi-credit-card"></i>Pembayaran
        <?php if($badge_bayar>0): ?><span class="nav-badge"><?=$badge_bayar?></span><?php endif; ?>
      </a>
    </div>

    <div class="nav-section">Produk Herbalife</div>
    <div class="nav-item"><a href="../admin/manage-produk.php" class="<?=($page_title==='Kelola Produk')?'active':''?>"><i class="bi bi-box-seam"></i>Produk</a></div>
    <div class="nav-item"><a href="../admin/manage-transaksi.php" class="<?=($page_title==='Kelola Transaksi')?'active':''?>"><i class="bi bi-cart-check"></i>Transaksi Produk</a></div>

    <div class="nav-section">Lainnya</div>
    <div class="nav-item">
      <a href="../admin/manage-konsultasi.php" class="<?=($page_title==='Kelola Konsultasi')?'active':''?>">
        <i class="bi bi-chat-dots"></i>Konsultasi
        <?php if($badge_konsul>0): ?><span class="nav-badge"><?=$badge_konsul?></span><?php endif; ?>
      </a>
    </div>
    <hr style="border-color:rgba(201,168,76,.1);margin:.5rem 1rem;">
    <div class="nav-item"><a href="../user/index.php" target="_blank"><i class="bi bi-box-arrow-up-right"></i>Lihat Website</a></div>
    <div class="nav-item"><a href="../auth/admin/logout.php"><i class="bi bi-box-arrow-right"></i>Logout</a></div>
  </div>
</div>

<div class="admin-header">
  <div class="d-flex align-items-center gap-3">
    <button class="btn btn-sm d-md-none" onclick="document.getElementById('sidebar').classList.toggle('open')" style="border:none;background:none;">
      <i class="bi bi-list fs-4"></i>
    </button>
    <div class="page-heading"><?= htmlspecialchars($page_title) ?></div>
  </div>
  <div class="d-flex align-items-center gap-3">
    <?php if($badge_bayar>0): ?>
    <a href="../admin/manage-pembayaran.php" class="position-relative text-decoration-none" style="color:#dc2626;font-size:.82rem;">
      <i class="bi bi-bell-fill"></i>
      <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger" style="font-size:.55rem;"><?=$badge_bayar?></span>
    </a>
    <?php endif; ?>
    <span style="font-size:.82rem;color:#6b7280;"><?= htmlspecialchars($admin_nama) ?></span>
    <div class="admin-avatar"><?= strtoupper(substr($admin_nama,0,1)) ?></div>
  </div>
</div>

<div class="admin-main">
<div class="main-content">