<?php
/**
 * checkout.php — Halaman Checkout
 * Menyimpan transaksi ke DB, update stok, kosongkan cart.
 */
ob_start();
session_start();
if (!isset($_SESSION['user_id'])) { header("Location: ../auth/user/login.php"); exit; }
require_once '../config/database.php';
require_once '../config/helpers.php';

$id_user   = (int)$_SESSION['user_id'];
$id_member = (int)($_SESSION['id_member'] ?? 0);
$userName  = $_SESSION['user_name'];

if (!$id_member) {
    $r = $koneksi->query("SELECT id_member FROM member WHERE id_user=$id_user LIMIT 1")->fetch_assoc();
    if ($r) { $_SESSION['id_member'] = $r['id_member']; $id_member = $r['id_member']; }
}

if (!isset($_SESSION['cart']) || empty($_SESSION['cart'])) {
    header("Location: keranjang.php"); exit;
}

$cart      = $_SESSION['cart'];
$subtotal  = array_sum(array_map(fn($i) => $i['harga'] * $i['qty'], $cart));
$total_item= array_sum(array_column($cart, 'qty'));

$error = '';

// ── Proses Checkout ──────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'checkout') {
    $metode  = $_POST['metode_bayar'] ?? '';
    $catatan = trim($_POST['catatan'] ?? '');
    $allowed_metode = ['Transfer Bank','QRIS','Cash'];

    if (!in_array($metode, $allowed_metode)) {
        $error = 'Pilih metode pembayaran terlebih dahulu.';
    } else {
        // Validasi ulang stok produk
        $stok_ok = true;
        foreach ($cart as $id_p => $item) {
            $row = $koneksi->query("SELECT stok FROM produk WHERE id=$id_p AND status_produk='aktif'")->fetch_assoc();
            if (!$row || $row['stok'] < $item['qty']) {
                $error = "Stok produk \"{$item['nama']}\" tidak mencukupi. Silakan update keranjang.";
                $stok_ok = false;
                break;
            }
        }

        if ($stok_ok) {
            $koneksi->begin_transaction();
            try {
                // Generate kode unik transaksi
                $kode = 'HHF-' . strtoupper(substr(md5(uniqid()), 0, 8));

                // Insert header transaksi
                $ins = $koneksi->prepare("
                    INSERT INTO transaksi (id_member, kode_transaksi, total_harga, metode_bayar, status, catatan)
                    VALUES (?, ?, ?, ?, 'pending', ?)
                ");
                $ins->bind_param("isdss", $id_member, $kode, $subtotal, $metode, $catatan);
                $ins->execute();
                $id_transaksi = $koneksi->insert_id;
                $ins->close();

                // Insert detail transaksi & kurangi stok
                foreach ($cart as $id_p => $item) {
                    $sub = $item['harga'] * $item['qty'];
                    $det = $koneksi->prepare("
                        INSERT INTO detail_transaksi (id_transaksi, id_produk, nama_produk, harga_satuan, qty, subtotal)
                        VALUES (?, ?, ?, ?, ?, ?)
                    ");
                    $det->bind_param("iisdid", $id_transaksi, $id_p, $item['nama'], $item['harga'], $item['qty'], $sub);
                    $det->execute();
                    $det->close();

                    // Kurangi stok
                    $koneksi->query("UPDATE produk SET stok = stok - {$item['qty']} WHERE id = $id_p AND stok >= {$item['qty']}");
                }

                $koneksi->commit();
                $_SESSION['cart'] = [];
                $_SESSION['last_transaksi'] = $id_transaksi;
                $_SESSION['pesan'] = "success|Pesanan berhasil dibuat! Kode: <strong>$kode</strong>. Silakan upload bukti pembayaran.";
                ob_end_clean();
                header("Location: transaksi-detail.php?id=$id_transaksi");
                exit;

            } catch (Exception $e) {
                $koneksi->rollback();
                $error = 'Gagal membuat pesanan: ' . $e->getMessage();
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8"/><meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>Checkout — HH-FIT</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"/>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet"/>
  <link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet"/>
  <link rel="stylesheet" href="../assets/css/user-style.css"/>
  <style>
    .checkout-section{background:var(--green-card);border:1px solid var(--border);border-radius:16px;padding:1.4rem;}
    .item-row{display:flex;align-items:center;gap:.75rem;padding:.6rem 0;border-bottom:1px solid var(--border);}
    .item-row:last-child{border-bottom:none;}
    .item-thumb{width:48px;height:48px;object-fit:cover;border-radius:8px;border:1px solid var(--border);background:#0d1a0f;flex-shrink:0;}
    .metode-btn{position:relative;}
    .metode-btn input[type="radio"]{position:absolute;opacity:0;width:0;}
    .metode-btn label{display:flex;align-items:center;gap:.6rem;padding:.75rem 1.1rem;border-radius:10px;border:2px solid var(--border);background:rgba(255,255,255,.03);font-size:.88rem;font-weight:600;cursor:pointer;transition:.2s;color:var(--text-muted-light);width:100%;}
    .metode-btn input:checked+label{border-color:var(--gold);background:rgba(201,168,76,.1);color:var(--gold);}
    .bank-info{background:rgba(201,168,76,.06);border:1px solid rgba(201,168,76,.2);border-radius:10px;padding:.85rem 1rem;margin-top:.75rem;display:none;}
    .qris-info{background:rgba(124,58,237,.06);border:1px solid rgba(124,58,237,.3);border-radius:10px;padding:.85rem 1rem;margin-top:.75rem;display:none;}
    .info-visible{display:block!important;}
  </style>
</head>
<body>

<nav class="hhfit-navbar fixed-top px-4 d-flex align-items-center justify-content-between">
  <a href="index.php" class="navbar-brand d-flex align-items-center gap-2 text-decoration-none">
    <div class="brand-icon"><i class="bi bi-lightning-charge-fill"></i></div>
    <div><span class="brand-name">HH-FIT</span><span class="brand-sub d-block">FITNESS CENTER</span></div>
  </a>
  <div class="d-flex gap-2">
    <a href="keranjang.php" class="btn btn-outline-gold btn-sm"><i class="bi bi-cart me-1"></i>Keranjang (<?=$total_item?>)</a>
    <a href="../auth/user/logout.php" class="btn btn-sm" style="color:var(--danger);border:1px solid rgba(229,115,115,.3);border-radius:8px;font-size:.82rem;padding:.45rem 1rem;">Logout</a>
  </div>
</nav>

<div class="inner-page">
  <div class="page-header">
    <div class="container">
      <h1 class="page-title"><i class="bi bi-bag-check me-2"></i>Checkout</h1>
      <p style="color:var(--text-muted);font-size:.82rem;margin:4px 0 0;">Periksa pesanan dan pilih metode pembayaran.</p>
    </div>
  </div>

  <div class="container py-4">
    <?php if($error): ?>
    <div class="alert-hhfit-danger p-3 mb-4 rounded d-flex align-items-center gap-2">
      <i class="bi bi-exclamation-circle-fill"></i><?=htmlspecialchars($error)?>
    </div>
    <?php endif; ?>

    <form method="POST" id="formCheckout">
      <input type="hidden" name="aksi" value="checkout">
      <div class="row g-4">

        <!-- Kiri: Ringkasan Pesanan -->
        <div class="col-lg-7">
          <div class="checkout-section mb-3">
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

          <!-- Catatan -->
          <div class="checkout-section">
            <h6 style="font-weight:700;margin-bottom:.75rem;font-size:.9rem;"><i class="bi bi-chat-text me-2 text-gold"></i>Catatan Pesanan (opsional)</h6>
            <textarea name="catatan" class="form-control" rows="2" placeholder="Contoh: Tolong disiapkan sebelum sesi jam 08.00..."></textarea>
          </div>
        </div>

        <!-- Kanan: Metode Bayar + Tombol -->
        <div class="col-lg-5">
          <div class="checkout-section">
            <h6 style="font-weight:700;color:var(--gold);margin-bottom:1rem;"><i class="bi bi-credit-card me-2"></i>Metode Pembayaran</h6>
            <div class="d-flex flex-column gap-2">
              <div class="metode-btn">
                <input type="radio" name="metode_bayar" id="m_tf" value="Transfer Bank" onchange="showPayInfo('transfer')" required>
                <label for="m_tf"><i class="bi bi-bank2" style="color:#64b5f6;font-size:1.2rem;"></i>Transfer Bank BCA</label>
              </div>
              <div class="metode-btn">
                <input type="radio" name="metode_bayar" id="m_qr" value="QRIS" onchange="showPayInfo('qris')">
                <label for="m_qr"><i class="bi bi-qr-code-scan" style="color:#a78bfa;font-size:1.2rem;"></i>Bayar via QRIS</label>
              </div>
              <div class="metode-btn">
                <input type="radio" name="metode_bayar" id="m_cs" value="Cash" onchange="showPayInfo('cash')">
                <label for="m_cs"><i class="bi bi-cash-stack" style="color:#81c784;font-size:1.2rem;"></i>Bayar di Tempat (Cash)</label>
              </div>
            </div>

            <!-- Info Bank -->
            <div class="bank-info" id="info_transfer">
              <div style="font-size:.7rem;color:var(--text-muted);font-weight:700;text-transform:uppercase;margin-bottom:4px;">Rekening BCA HH-FIT</div>
              <div style="font-size:1.15rem;font-weight:800;color:#64b5f6;">1234 567 890</div>
              <div style="font-size:.8rem;color:var(--text-muted-light);">a.n Rucci Nabil Pratama</div>
              <button type="button" onclick="navigator.clipboard.writeText('1234567890').then(()=>alert('✅ Nomor rekening disalin!'))" class="btn-gold-sm mt-2" style="font-size:.73rem;padding:.3rem .8rem;">📋 Salin</button>
            </div>

            <!-- Info QRIS -->
            <div class="qris-info" id="info_qris">
              <div style="font-size:.7rem;color:#a78bfa;font-weight:700;text-transform:uppercase;margin-bottom:6px;">Scan QRIS HH-FIT</div>
              <img src="../assets/uploads/qris/qris-hhfit.png" alt="QRIS" style="width:160px;height:160px;object-fit:contain;border:2px solid #e5e7eb;border-radius:8px;background:#fff;padding:6px;display:block;" onerror="this.style.display='none'">
              <div style="font-size:.74rem;color:var(--text-muted);margin-top:8px;">Setelah bayar, upload bukti di halaman detail pesanan.</div>
            </div>

            <!-- Total & Submit -->
            <div style="border-top:1px solid var(--border);padding-top:1rem;margin-top:1rem;">
              <div class="d-flex justify-content-between align-items-center mb-3">
                <span style="color:var(--text-muted);font-size:.88rem;">Total Pembayaran</span>
                <span style="font-size:1.3rem;font-weight:800;color:var(--gold);"><?=rupiah($subtotal)?></span>
              </div>
              <button type="submit" class="btn btn-gold w-100 py-2" id="btnCheckout">
                <i class="bi bi-bag-check me-2"></i>Buat Pesanan
              </button>
              <a href="keranjang.php" class="btn btn-outline-gold w-100 mt-2 py-2" style="font-size:.85rem;">
                <i class="bi bi-arrow-left me-1"></i>Kembali ke Keranjang
              </a>
            </div>

            <div class="mt-2 p-2" style="background:rgba(201,168,76,.05);border:1px solid rgba(201,168,76,.1);border-radius:8px;font-size:.73rem;color:var(--text-muted);text-align:center;">
              <i class="bi bi-info-circle text-gold me-1"></i>
              Upload bukti bayar setelah pesanan dibuat. Admin akan verifikasi dalam 1×24 jam.
            </div>
          </div>
        </div>
      </div>
    </form>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
function showPayInfo(type) {
  document.getElementById('info_transfer').classList.remove('info-visible');
  document.getElementById('info_qris').classList.remove('info-visible');
  if (type === 'transfer') document.getElementById('info_transfer').classList.add('info-visible');
  if (type === 'qris')     document.getElementById('info_qris').classList.add('info-visible');
}
document.getElementById('formCheckout').addEventListener('submit', function(e) {
  const btn = document.getElementById('btnCheckout');
  btn.disabled = true;
  btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Memproses...';
});
</script>
<?php ob_end_flush(); ?>
</body>
</html>
