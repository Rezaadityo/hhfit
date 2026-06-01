<?php
/**
 * checkout.php v4.0
 * FIX: QRIS-only payment, proper error handling, blank page fix
 */
ob_start();
session_start();
if (!isset($_SESSION['user_id'])) {
    ob_end_clean();
    header("Location: ../auth/user/login.php");
    exit;
}
require_once '../config/database.php';
require_once '../config/helpers.php';

$id_user   = (int)$_SESSION['user_id'];
$id_member = get_or_create_member($koneksi, $id_user);
$userName  = $_SESSION['user_name'];

if (!$id_member) {
    ob_end_clean();
    header("Location: ../auth/user/logout.php");
    exit;
}
$_SESSION['id_member'] = $id_member;

if (!isset($_SESSION['cart']) || empty($_SESSION['cart'])) {
    $_SESSION['pesan'] = "error|Keranjang belanja kosong.";
    ob_end_clean();
    header("Location: produk.php");
    exit;
}

$cart      = $_SESSION['cart'];
$subtotal  = array_sum(array_map(fn($i) => $i['harga'] * $i['qty'], $cart));
$total_item= array_sum(array_column($cart, 'qty'));
$error     = '';

// ── Proses Checkout ──────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'checkout') {
    $metode  = 'QRIS'; // Default QRIS
    $catatan = trim($_POST['catatan'] ?? '');

    // Validasi stok real-time
    $stok_ok = true;
    foreach ($cart as $id_p => $item) {
        $row = $koneksi->query("SELECT stok FROM produk WHERE id=$id_p AND status_produk='aktif'")->fetch_assoc();
        if (!$row || (int)$row['stok'] < (int)$item['qty']) {
            $error   = "Stok produk <strong>{$item['nama']}</strong> tidak mencukupi. Silakan update keranjang.";
            $stok_ok = false;
            break;
        }
    }

    if ($stok_ok) {
        $koneksi->begin_transaction();
        try {
            $kode = 'HHF-' . strtoupper(substr(md5(uniqid(rand(), true)), 0, 8));

            $ins = $koneksi->prepare("INSERT INTO transaksi (id_member, kode_transaksi, total_harga, metode_bayar, status, catatan) VALUES (?,?,?,?,  'pending',?)");
            $ins->bind_param("isdss", $id_member, $kode, $subtotal, $metode, $catatan);
            $ins->execute();
            $id_transaksi = (int)$koneksi->insert_id;
            $ins->close();

            foreach ($cart as $id_p => $item) {
                $sub = round($item['harga'] * $item['qty'], 2);
                $det = $koneksi->prepare("INSERT INTO detail_transaksi (id_transaksi, id_produk, nama_produk, harga_satuan, qty, subtotal) VALUES (?,?,?,?,?,?)");
                $det->bind_param("iisdid", $id_transaksi, $id_p, $item['nama'], $item['harga'], $item['qty'], $sub);
                $det->execute();
                $det->close();
                $koneksi->query("UPDATE produk SET stok = stok - {$item['qty']} WHERE id = $id_p AND stok >= {$item['qty']}");
            }

            $koneksi->commit();
            $_SESSION['cart'] = [];
            $_SESSION['pesan'] = "success|Pesanan berhasil dibuat! Kode: <strong>$kode</strong>. Silakan scan QRIS dan upload bukti bayar.";
            ob_end_clean();
            header("Location: transaksi-detail.php?id=$id_transaksi");
            exit;

        } catch (Exception $e) {
            $koneksi->rollback();
            $error = 'Gagal membuat pesanan. Silakan coba kembali.';
            error_log("Checkout error: " . $e->getMessage());
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8"/>
  <link rel="icon" type="image/png" href="../assets/img/favicon.png"/><meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>Checkout — HH-FIT</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"/>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet"/>
  <link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet"/>
  <link rel="stylesheet" href="../assets/css/user-style.css"/>
  <style>
    .checkout-card{background:var(--green-card);border:1px solid var(--border);border-radius:16px;padding:1.4rem;}
    .item-row{display:flex;align-items:center;gap:.75rem;padding:.65rem 0;border-bottom:1px solid var(--border);}
    .item-row:last-child{border-bottom:none;}
    .item-thumb{width:48px;height:48px;object-fit:cover;border-radius:8px;border:1px solid var(--border);background:#0d1a0f;flex-shrink:0;}
  </style>
</head>
<body>

<nav class="hhfit-navbar fixed-top px-4 d-flex align-items-center justify-content-between">
  <a href="index.php" class="navbar-brand d-flex align-items-center gap-2 text-decoration-none">
    <img src="../assets/img/logo-hhfit.png" alt="HH-FIT" class="logo-img" onerror="this.style.display='none'">
  </a>
  <div class="d-flex gap-2">
    <a href="keranjang.php" class="btn btn-outline-gold btn-sm"><i class="bi bi-cart me-1"></i>Keranjang (<?=$total_item?>)</a>
    <a href="../auth/user/logout.php" class="btn btn-sm" style="color:var(--danger);border:1px solid rgba(229,115,115,.3);border-radius:8px;font-size:.82rem;padding:.45rem 1rem;">Logout</a>
  </div>
</nav>

<?= render_toast() ?>

<div class="inner-page">
  <div class="page-header">
    <div class="container">
      <h1 class="page-title"><i class="bi bi-bag-check me-2"></i>Checkout</h1>
      <p style="color:var(--text-muted);font-size:.82rem;margin:4px 0 0;">Periksa pesanan dan lakukan pembayaran via QRIS.</p>
    </div>
  </div>

  <div class="container py-4">
    <?php if($error): ?>
    <div class="alert-hhfit-danger p-3 mb-4 d-flex align-items-start gap-2">
      <i class="bi bi-exclamation-circle-fill mt-1"></i>
      <span><?= $error ?></span>
    </div>
    <?php endif; ?>

    <form method="POST" id="formCheckout" data-loading="Membuat pesanan...">
      <input type="hidden" name="aksi" value="checkout">
      <div class="row g-4">

        <!-- Ringkasan Pesanan -->
        <div class="col-lg-7">
          <div class="checkout-card mb-3">
            <h6 style="font-weight:700;color:var(--gold);margin-bottom:1rem;"><i class="bi bi-box-seam me-2"></i>Ringkasan Pesanan</h6>
            <?php foreach($cart as $id_p => $item): ?>
            <div class="item-row">
              <?php if($item['foto'] && file_exists('../assets/uploads/produk/'.$item['foto'])): ?>
              <img src="../assets/uploads/produk/<?=htmlspecialchars($item['foto'])?>" class="item-thumb" alt="">
              <?php else: ?>
              <div class="item-thumb d-flex align-items-center justify-content-center" style="color:rgba(201,168,76,.2);font-size:1.2rem;"><i class="bi bi-box-seam"></i></div>
              <?php endif; ?>
              <div class="flex-fill">
                <div style="font-weight:600;font-size:.88rem;"><?=htmlspecialchars($item['nama'])?></div>
                <div style="font-size:.75rem;color:var(--text-muted);"><?=rupiah($item['harga'])?> × <?=$item['qty']?></div>
              </div>
              <div style="font-weight:800;color:var(--gold);white-space:nowrap;"><?=rupiah($item['harga'] * $item['qty'])?></div>
            </div>
            <?php endforeach; ?>
          </div>

          <div class="checkout-card">
            <h6 style="font-weight:700;margin-bottom:.75rem;font-size:.9rem;"><i class="bi bi-chat-text me-2 text-gold"></i>Catatan (opsional)</h6>
            <textarea name="catatan" class="form-control" rows="2" placeholder="Catatan untuk pesananmu..."></textarea>
          </div>
        </div>

        <!-- Pembayaran QRIS -->
        <div class="col-lg-5">
          <div class="checkout-card">
            <h6 style="font-weight:700;color:var(--gold);margin-bottom:1rem;"><i class="bi bi-qr-code-scan me-2"></i>Pembayaran QRIS</h6>

            <div class="qris-payment-box mb-3">
              <img src="../assets/uploads/qris/qris-hhfit.jpg" alt="QRIS HH-FIT"
                   onerror="this.outerHTML='<div style=\'padding:2rem;text-align:center;color:#9ca3af;font-size:.83rem;\'>⚠ Gambar QRIS tidak ditemukan</div>'">
              <div class="qris-merchant-name mt-2">HH-FIT Fitness Center</div>
              <div style="font-size:.75rem;color:#6b7280;">Scan QR code di atas untuk membayar</div>
              <div style="font-size:1.1rem;font-weight:800;color:#1a7a4a;margin-top:.5rem;"><?=rupiah($subtotal)?></div>
            </div>

            <div class="p-3 mb-3" style="background:rgba(129,199,132,.05);border:1px solid rgba(129,199,132,.15);border-radius:10px;font-size:.78rem;color:var(--text-muted);">
              <ol style="margin:0;padding-left:1.2rem;line-height:1.8;">
                <li>Buka aplikasi e-wallet / m-banking</li>
                <li>Scan QR code di atas</li>
                <li>Masukkan nominal <strong style="color:var(--gold);"><?=rupiah($subtotal)?></strong></li>
                <li>Klik <strong>Buat Pesanan</strong> di bawah</li>
                <li>Upload screenshot bukti bayar di halaman berikutnya</li>
              </ol>
            </div>

            <div style="border-top:1px solid var(--border);padding-top:1rem;">
              <div class="d-flex justify-content-between align-items-center mb-3">
                <span style="color:var(--text-muted);font-size:.88rem;">Total Bayar</span>
                <span style="font-size:1.3rem;font-weight:800;color:var(--gold);"><?=rupiah($subtotal)?></span>
              </div>
              <button type="submit" class="btn btn-gold w-100 py-2" id="btnCheckout">
                <i class="bi bi-bag-check me-2"></i>Buat Pesanan & Upload Bukti
              </button>
              <a href="keranjang.php" class="btn btn-outline-gold w-100 mt-2 py-2" style="font-size:.85rem;">
                <i class="bi bi-arrow-left me-1"></i>Kembali ke Keranjang
              </a>
            </div>
          </div>
        </div>
      </div>
    </form>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="../assets/js/hhfit.js"></script>
<?php ob_end_flush(); ?>
</body>
</html>
