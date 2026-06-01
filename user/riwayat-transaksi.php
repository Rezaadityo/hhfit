<?php
ob_start();
session_start();
if (!isset($_SESSION['user_id'])) { header("Location: ../auth/user/login.php"); exit; }
require_once '../config/database.php';
require_once '../config/helpers.php';

$id_user   = (int)$_SESSION['user_id'];
$id_member = (int)($_SESSION['id_member'] ?? 0);
if (!$id_member) {
    $r = $koneksi->query("SELECT id_member FROM member WHERE id_user=$id_user LIMIT 1")->fetch_assoc();
    if ($r) { $_SESSION['id_member'] = $r['id_member']; $id_member = $r['id_member']; }
}

$transaksi_list = $koneksi->query("
    SELECT t.*,
           COUNT(dt.id_detail) AS jumlah_item
    FROM transaksi t
    LEFT JOIN detail_transaksi dt ON dt.id_transaksi = t.id_transaksi
    WHERE t.id_member = $id_member
    GROUP BY t.id_transaksi
    ORDER BY t.created_at DESC
")->fetch_all(MYSQLI_ASSOC);

$status_map = [
    'pending'             => ['sp-belum',   '⏳ Menunggu Pembayaran'],
    'menunggu_verifikasi' => ['sp-menunggu','🔍 Menunggu Verifikasi'],
    'diterima'            => ['sp-lunas',   '✅ Pembayaran Diterima'],
    'ditolak'             => ['sp-ditolak', '❌ Pembayaran Ditolak'],
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8"/>
  <link rel="icon" type="image/png" href="../assets/img/favicon.png"/><meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>Riwayat Pesanan — HH-FIT</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"/>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet"/>
  <link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet"/>
  <link rel="stylesheet" href="../assets/css/user-style.css"/>
  <style>
    .trx-card{background:var(--green-card);border:1px solid var(--border);border-radius:14px;padding:1.1rem 1.3rem;margin-bottom:.75rem;transition:.2s;text-decoration:none;display:block;color:inherit;}
    .trx-card:hover{border-color:rgba(201,168,76,.35);transform:translateY(-2px);color:inherit;}
    .sp-belum{background:rgba(158,158,158,.1);color:#9e9e9e;border:1px solid rgba(158,158,158,.2);}
    .sp-menunggu{background:rgba(255,193,7,.1);color:#ffc107;border:1px solid rgba(255,193,7,.25);}
    .sp-lunas{background:rgba(129,199,132,.1);color:#81c784;border:1px solid rgba(129,199,132,.25);}
    .sp-ditolak{background:rgba(229,115,115,.1);color:#e57373;border:1px solid rgba(229,115,115,.25);}
    .status-pill{display:inline-flex;align-items:center;gap:5px;padding:4px 12px;border-radius:20px;font-size:.73rem;font-weight:700;}
  </style>
</head>
<body>
<nav class="hhfit-navbar fixed-top px-4 d-flex align-items-center justify-content-between">
  <a href="index.php" class="navbar-brand d-flex align-items-center gap-2 text-decoration-none">
    <img src="../assets/img/logo-hhfit.png" alt="HH-FIT" class="logo-img" onerror="this.style.display='none'">
  </a>
  <div class="d-flex gap-2">
    <a href="produk.php" class="btn btn-outline-gold btn-sm"><i class="bi bi-box-seam me-1"></i>Produk</a>
    <a href="keranjang.php" class="btn btn-outline-gold btn-sm"><i class="bi bi-cart me-1"></i>Keranjang</a>
    <a href="../auth/user/logout.php" class="btn btn-sm" style="color:var(--danger);border:1px solid rgba(229,115,115,.3);border-radius:8px;font-size:.82rem;padding:.45rem 1rem;">Logout</a>
  </div>
</nav>

<?= render_toast() ?>

<div class="inner-page">
  <div class="page-header">
    <div class="container">
      <h1 class="page-title"><i class="bi bi-list-ul me-2"></i>Riwayat Pesanan</h1>
      <p style="color:var(--text-muted);font-size:.82rem;margin:4px 0 0;">Semua transaksi produk Herbalife kamu.</p>
    </div>
  </div>
  <div class="container py-4">
    <?php if(empty($transaksi_list)): ?>
    <div class="content-card text-center py-5">
      <i class="bi bi-receipt" style="font-size:3rem;color:var(--text-muted);display:block;margin-bottom:1rem;"></i>
      <p style="color:var(--text-muted);">Belum ada pesanan. Yuk belanja produk Herbalife!</p>
      <a href="produk.php" class="btn btn-gold mt-2"><i class="bi bi-box-seam me-2"></i>Lihat Produk</a>
    </div>
    <?php else: ?>
    <?php foreach($transaksi_list as $t):
      [$scls, $slabel] = $status_map[$t['status']] ?? ['sp-belum', $t['status']];
    ?>
    <a href="transaksi-detail.php?id=<?=$t['id_transaksi']?>" class="trx-card">
      <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
        <div>
          <div style="font-weight:700;color:var(--gold);"><?=htmlspecialchars($t['kode_transaksi'])?></div>
          <div style="font-size:.78rem;color:var(--text-muted);"><?=date('d M Y H:i',strtotime($t['created_at']))?> · <?=$t['jumlah_item']?> item</div>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
          <span style="font-weight:800;color:var(--gold);"><?=rupiah($t['total_harga'])?></span>
          <span class="status-pill <?=$scls?>"><?=$slabel?></span>
        </div>
      </div>
      <div style="font-size:.75rem;color:var(--text-muted);margin-top:.4rem;">
        <?=['Transfer Bank'=>'💳 Transfer Bank','QRIS'=>'📱 QRIS','Cash'=>'💵 Cash'][$t['metode_bayar']]??$t['metode_bayar']?>
        &nbsp;·&nbsp; Klik untuk lihat detail →
      </div>
    </a>
    <?php endforeach; ?>
    <?php endif; ?>
  </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="../assets/js/hhfit.js"></script>
<?php ob_end_flush(); ?>
</body>
</html>
