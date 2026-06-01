<?php
/**
 * keranjang.php — Keranjang Belanja Produk Herbalife
 * Menggunakan PHP Session sebagai penyimpanan cart sementara.
 * Struktur session: $_SESSION['cart'] = [id_produk => ['nama','harga','qty','foto'], ...]
 */
ob_start();
session_start();
if (!isset($_SESSION['user_id'])) { header("Location: ../auth/user/login.php"); exit; }
require_once '../config/database.php';
require_once '../config/helpers.php';

$id_user   = (int)$_SESSION['user_id'];
$id_member = (int)($_SESSION['id_member'] ?? 0);
$userName  = $_SESSION['user_name'];

// Pastikan id_member valid
if (!$id_member) {
    $r = $koneksi->query("SELECT id_member FROM member WHERE id_user=$id_user LIMIT 1")->fetch_assoc();
    if ($r) { $_SESSION['id_member'] = $r['id_member']; $id_member = $r['id_member']; }
}

if (!isset($_SESSION['cart'])) $_SESSION['cart'] = [];

// ── Aksi Cart ────────────────────────────────────────────────
$aksi = $_POST['aksi'] ?? $_GET['aksi'] ?? '';

// Tambah ke keranjang
if ($aksi === 'tambah' && isset($_POST['id_produk'])) {
    $id_p = (int)$_POST['id_produk'];
    $qty  = max(1, (int)($_POST['qty'] ?? 1));
    $p    = $koneksi->query("SELECT id,nama_produk,harga,stok,foto_produk,kategori_produk FROM produk WHERE id=$id_p AND status_produk='aktif'")->fetch_assoc();
    if ($p) {
        $stok_tersedia = (int)$p['stok'];
        $qty_cart      = isset($_SESSION['cart'][$id_p]) ? $_SESSION['cart'][$id_p]['qty'] : 0;
        $qty_baru      = min($qty_cart + $qty, $stok_tersedia);
        if ($qty_baru > 0) {
            $_SESSION['cart'][$id_p] = [
                'id'       => $p['id'],
                'nama'     => $p['nama_produk'],
                'harga'    => (float)$p['harga'],
                'kategori' => $p['kategori_produk'],
                'foto'     => $p['foto_produk'],
                'qty'      => $qty_baru,
                'stok'     => $stok_tersedia,
            ];
            $_SESSION['pesan'] = "success|{$p['nama_produk']} ditambahkan ke keranjang! 🛒";
        } else {
            $_SESSION['pesan'] = "error|Stok produk tidak mencukupi.";
        }
    }
    ob_end_clean();
    // Redirect ke produk agar tidak blank page
    header("Location: produk.php");
    exit;
}

// Update qty
if ($aksi === 'update' && isset($_POST['id_produk'])) {
    $id_p = (int)$_POST['id_produk'];
    $qty  = (int)($_POST['qty'] ?? 0);
    if ($qty <= 0) {
        unset($_SESSION['cart'][$id_p]);
    } elseif (isset($_SESSION['cart'][$id_p])) {
        $stok = $_SESSION['cart'][$id_p]['stok'];
        $_SESSION['cart'][$id_p]['qty'] = min($qty, $stok);
    }
    ob_end_clean();
    header("Location: keranjang.php");
    exit;
}

// Hapus item
if ($aksi === 'hapus' && isset($_GET['id'])) {
    unset($_SESSION['cart'][(int)$_GET['id']]);
    ob_end_clean();
    header("Location: keranjang.php");
    exit;
}

// Kosongkan keranjang
if ($aksi === 'kosongkan') {
    $_SESSION['cart'] = [];
    ob_end_clean();
    header("Location: keranjang.php");
    exit;
}

// ── Hitung Total ─────────────────────────────────────────────
$cart      = $_SESSION['cart'];
$subtotal  = array_sum(array_map(fn($i) => $i['harga'] * $i['qty'], $cart));
$total_item= array_sum(array_column($cart, 'qty'));
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8"/>
  <link rel="icon" type="image/png" href="../assets/img/favicon.png"/><meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>Keranjang Belanja — HH-FIT</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"/>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet"/>
  <link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet"/>
  <link rel="stylesheet" href="../assets/css/user-style.css"/>
  <style>
    .cart-row{background:var(--green-card);border:1px solid var(--border);border-radius:14px;padding:1rem 1.2rem;margin-bottom:.75rem;display:flex;align-items:center;gap:1rem;flex-wrap:wrap;transition:.2s;}
    .cart-row:hover{border-color:rgba(201,168,76,.3);}
    .cart-img{width:64px;height:64px;object-fit:cover;border-radius:10px;border:1px solid var(--border);flex-shrink:0;background:#0d1a0f;}
    .cart-img-placeholder{width:64px;height:64px;border-radius:10px;border:1px solid var(--border);display:flex;align-items:center;justify-content:center;font-size:1.6rem;color:rgba(201,168,76,.2);background:#0d1a0f;flex-shrink:0;}
    .cart-nama{font-weight:700;font-size:.92rem;color:var(--text-main);}
    .cart-kat{font-size:.73rem;color:var(--text-muted);margin-top:2px;}
    .cart-harga{color:var(--gold);font-weight:700;font-size:.92rem;}
    .qty-ctrl{display:flex;align-items:center;gap:.4rem;}
    .qty-btn{width:30px;height:30px;border-radius:50%;border:1px solid var(--border);background:rgba(255,255,255,.04);color:var(--text-main);display:flex;align-items:center;justify-content:center;cursor:pointer;font-size:1rem;transition:.15s;}
    .qty-btn:hover{background:rgba(201,168,76,.15);border-color:var(--gold);color:var(--gold);}
    .qty-input{width:44px;text-align:center;background:rgba(0,0,0,.2);border:1px solid var(--border);border-radius:8px;color:var(--text-main);font-size:.88rem;padding:4px;font-weight:600;}
    .qty-input:focus{outline:none;border-color:var(--gold);}
    .summary-card{background:var(--green-card);border:1px solid var(--border);border-radius:16px;padding:1.5rem;position:sticky;top:90px;}
    .summary-row{display:flex;justify-content:space-between;font-size:.88rem;margin-bottom:.6rem;}
    .summary-total{display:flex;justify-content:space-between;font-size:1.05rem;font-weight:800;color:var(--gold);padding-top:.75rem;border-top:1px solid var(--border);margin-top:.75rem;}
    .empty-cart{text-align:center;padding:4rem 1rem;}
    .toast-hhfit{position:fixed;top:80px;right:20px;z-index:9999;min-width:300px;border-radius:12px;padding:14px 18px;font-size:.88rem;animation:slideIn .3s ease;}
    .toast-success{background:#0f2415;border:1px solid rgba(129,199,132,.4);color:#81c784;}
    .toast-error{background:#1a0808;border:1px solid rgba(229,115,115,.4);color:#e57373;}
    @keyframes slideIn{from{transform:translateX(120%);opacity:0}to{transform:translateX(0);opacity:1}}
  </style>
</head>
<body>

<nav class="hhfit-navbar fixed-top px-4 d-flex align-items-center justify-content-between">
  <a href="index.php" class="navbar-brand d-flex align-items-center gap-2 text-decoration-none">
    <img src="../assets/img/logo-hhfit.png" alt="HH-FIT" class="logo-img" onerror="this.style.display='none'">
  </a>
  <div class="d-flex gap-2 align-items-center">
    <a href="produk.php" class="btn btn-outline-gold btn-sm"><i class="bi bi-box-seam me-1"></i>Produk</a>
    <span class="btn btn-gold btn-sm" style="cursor:default;">
      <i class="bi bi-cart-fill me-1"></i>Keranjang
      <?php if($total_item>0): ?><span class="badge bg-dark ms-1"><?=$total_item?></span><?php endif; ?>
    </span>
    <a href="../auth/user/logout.php" class="btn btn-sm" style="color:var(--danger);border:1px solid rgba(229,115,115,.3);border-radius:8px;font-size:.82rem;padding:.45rem 1rem;">Logout</a>
  </div>
</nav>

<?= render_toast() ?>

<div class="inner-page">
  <div class="page-header">
    <div class="container">
      <h1 class="page-title"><i class="bi bi-cart3 me-2"></i>Keranjang Belanja</h1>
      <p style="color:var(--text-muted);font-size:.82rem;margin:4px 0 0;">
        Halo <strong style="color:var(--gold);"><?=htmlspecialchars($userName)?></strong>!
        <?= $total_item > 0 ? "$total_item item dalam keranjangmu." : "Keranjang kamu kosong." ?>
      </p>
    </div>
  </div>

  <div class="container py-4">
    <?php if(empty($cart)): ?>
    <!-- Keranjang Kosong -->
    <div class="content-card empty-cart">
      <div style="font-size:4rem;margin-bottom:1rem;">🛒</div>
      <h5 style="color:var(--text-muted-light);font-weight:700;">Keranjang Kosong</h5>
      <p style="color:var(--text-muted);font-size:.85rem;margin:.5rem 0 1.5rem;">Yuk tambahkan produk Herbalife favoritmu!</p>
      <a href="produk.php" class="btn btn-gold px-4"><i class="bi bi-box-seam me-2"></i>Lihat Produk</a>
    </div>

    <?php else: ?>
    <div class="row g-4">
      <!-- Kiri: Item Cart -->
      <div class="col-lg-8">
        <div class="d-flex justify-content-between align-items-center mb-3">
          <h6 style="font-weight:700;margin:0;"><?=count($cart)?> Produk</h6>
          <a href="?aksi=kosongkan" class="btn btn-sm" style="background:rgba(229,115,115,.1);color:#e57373;border:1px solid rgba(229,115,115,.2);border-radius:8px;font-size:.78rem;" onclick="return confirm('Kosongkan keranjang?')">
            <i class="bi bi-trash me-1"></i>Kosongkan
          </a>
        </div>

        <?php foreach($cart as $id_p => $item): ?>
        <div class="cart-row">
          <!-- Foto -->
          <?php if($item['foto'] && file_exists('../assets/uploads/produk/'.$item['foto'])): ?>
          <img src="../assets/uploads/produk/<?=htmlspecialchars($item['foto'])?>" class="cart-img" alt="">
          <?php else: ?>
          <div class="cart-img-placeholder"><i class="bi bi-box-seam"></i></div>
          <?php endif; ?>

          <!-- Info -->
          <div class="flex-fill">
            <div class="cart-nama"><?=htmlspecialchars($item['nama'])?></div>
            <div class="cart-kat"><span class="badge" style="background:#eff6ff;color:#1d4ed8;font-size:.68rem;"><?=htmlspecialchars($item['kategori'])?></span></div>
            <div class="cart-harga mt-1"><?=rupiah($item['harga'])?>/item</div>
          </div>

          <!-- Qty Control -->
          <form method="POST" class="d-flex align-items-center gap-2">
            <input type="hidden" name="aksi" value="update">
            <input type="hidden" name="id_produk" value="<?=$id_p?>">
            <div class="qty-ctrl">
              <button type="button" class="qty-btn" onclick="changeQty(<?=$id_p?>, -1)">−</button>
              <input type="number" name="qty" id="qty_<?=$id_p?>" class="qty-input" value="<?=$item['qty']?>" min="0" max="<?=$item['stok']?>" onchange="this.form.submit()">
              <button type="button" class="qty-btn" onclick="changeQty(<?=$id_p?>, 1)">+</button>
            </div>
            <button type="submit" class="btn btn-sm" style="background:rgba(201,168,76,.1);color:var(--gold);border:1px solid rgba(201,168,76,.2);border-radius:8px;font-size:.75rem;">✓ Update</button>
          </form>

          <!-- Subtotal -->
          <div style="text-align:right;min-width:100px;">
            <div style="font-size:.72rem;color:var(--text-muted);">Subtotal</div>
            <div style="font-weight:800;color:var(--gold);"><?=rupiah($item['harga'] * $item['qty'])?></div>
          </div>

          <!-- Hapus -->
          <a href="?aksi=hapus&id=<?=$id_p?>" class="btn btn-sm" style="background:rgba(229,115,115,.1);color:#e57373;border:1px solid rgba(229,115,115,.2);border-radius:8px;padding:.35rem .6rem;" onclick="return confirm('Hapus item ini?')">
            <i class="bi bi-trash"></i>
          </a>
        </div>
        <?php endforeach; ?>

        <a href="produk.php" class="btn btn-outline-gold btn-sm mt-2">
          <i class="bi bi-plus-circle me-1"></i>Tambah Produk Lagi
        </a>
      </div>

      <!-- Kanan: Ringkasan & Checkout -->
      <div class="col-lg-4">
        <div class="summary-card">
          <h6 style="font-weight:700;color:var(--gold);margin-bottom:1.2rem;"><i class="bi bi-receipt me-2"></i>Ringkasan Pesanan</h6>

          <?php foreach($cart as $item): ?>
          <div class="summary-row">
            <span style="color:var(--text-muted);font-size:.78rem;"><?=htmlspecialchars(mb_substr($item['nama'],0,22))?><?=mb_strlen($item['nama'])>22?'...':''?> ×<?=$item['qty']?></span>
            <span style="font-weight:600;"><?=rupiah($item['harga'] * $item['qty'])?></span>
          </div>
          <?php endforeach; ?>

          <div class="summary-total">
            <span>Total (<?=$total_item?> item)</span>
            <span><?=rupiah($subtotal)?></span>
          </div>

          <a href="checkout.php" class="btn btn-gold w-100 mt-3 py-2">
            <i class="bi bi-bag-check me-2"></i>Checkout Sekarang
          </a>
          <a href="produk.php" class="btn btn-outline-gold w-100 mt-2 py-2" style="font-size:.85rem;">
            <i class="bi bi-arrow-left me-1"></i>Lanjut Belanja
          </a>

          <div class="mt-3 p-2" style="background:rgba(129,199,132,.05);border:1px solid rgba(129,199,132,.1);border-radius:8px;font-size:.74rem;color:var(--text-muted);text-align:center;">
            <i class="bi bi-shield-check text-success me-1"></i>
            Pembayaran diverifikasi manual oleh admin
          </div>
        </div>
      </div>
    </div>
    <?php endif; ?>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="../assets/js/hhfit.js"></script>
<script>
function changeQty(id, delta) {
  const input = document.getElementById('qty_' + id);
  const max   = parseInt(input.max);
  let   val   = parseInt(input.value) + delta;
  val = Math.max(0, Math.min(val, max));
  input.value = val;
  input.form.submit();
}
</script>
<?php ob_end_flush(); ?>
</body>
</html>
