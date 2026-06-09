<?php
/**
 * keranjang.php — Keranjang Belanja Terpadu HH-FIT
 * Alur bersih: Isi keranjang → Sidebar langsung berisi QRIS + Upload bukti → Bayar
 * TIDAK ada modal/popup. Semua inline di sidebar kanan.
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

if (!isset($_SESSION['cart']))         $_SESSION['cart']         = [];
if (!isset($_SESSION['cart_booking'])) $_SESSION['cart_booking'] = [];

$aksi = $_POST['aksi'] ?? $_GET['aksi'] ?? '';

// ── Tambah produk ke cart ────────────────────────────────────
if ($aksi === 'tambah' && isset($_POST['id_produk'])) {
    $id_p = (int)$_POST['id_produk'];
    $qty  = max(1, (int)($_POST['qty'] ?? 1));
    $p    = $koneksi->query("SELECT id,nama_produk,harga,stok,foto_produk,kategori_produk FROM produk WHERE id=$id_p AND status_produk='aktif'")->fetch_assoc();
    if ($p) {
        $qty_cart = isset($_SESSION['cart'][$id_p]) ? $_SESSION['cart'][$id_p]['qty'] : 0;
        $qty_baru = min($qty_cart + $qty, (int)$p['stok']);
        if ($qty_baru > 0) {
            $_SESSION['cart'][$id_p] = ['id'=>$p['id'],'nama'=>$p['nama_produk'],'harga'=>(float)$p['harga'],'kategori'=>$p['kategori_produk'],'foto'=>$p['foto_produk'],'qty'=>$qty_baru,'stok'=>(int)$p['stok']];
            // Flash message + auto-redirect ke Home setelah 2.5 detik
            $_SESSION['pesan']               = "success|🛒 {$p['nama_produk']} berhasil ditambahkan ke keranjang!";
            $_SESSION['pesan_redirect']       = 'index.php';
            $_SESSION['pesan_redirect_delay'] = 2500;
        } else {
            $_SESSION['pesan'] = "error|Stok produk tidak mencukupi.";
        }
    }
    ob_end_clean(); header("Location: index.php"); exit;
}

// ── Hapus booking dari cart (+ cancel di DB) ─────────────────
if ($aksi === 'hapus_booking' && isset($_GET['id'])) {
    $id_bk = (int)$_GET['id'];
    if (isset($_SESSION['cart_booking'][$id_bk])) {
        $koneksi->query("UPDATE booking SET status='cancel' WHERE id_booking=$id_bk AND id_member=$id_member");
        unset($_SESSION['cart_booking'][$id_bk]);
        $_SESSION['pesan'] = "success|Booking kelas dibatalkan.";
    }
    ob_end_clean(); header("Location: keranjang.php"); exit;
}

// ── Update qty produk ────────────────────────────────────────
if ($aksi === 'update' && isset($_POST['id_produk'])) {
    $id_p = (int)$_POST['id_produk'];
    $qty  = (int)($_POST['qty'] ?? 0);
    if ($qty <= 0) { unset($_SESSION['cart'][$id_p]); }
    elseif (isset($_SESSION['cart'][$id_p])) { $_SESSION['cart'][$id_p]['qty'] = min($qty, $_SESSION['cart'][$id_p]['stok']); }
    ob_end_clean(); header("Location: keranjang.php"); exit;
}

// ── Hapus satu produk ────────────────────────────────────────
if ($aksi === 'hapus' && isset($_GET['id'])) {
    unset($_SESSION['cart'][(int)$_GET['id']]);
    ob_end_clean(); header("Location: keranjang.php"); exit;
}

// ── Kosongkan produk ─────────────────────────────────────────
if ($aksi === 'kosongkan') {
    $_SESSION['cart'] = [];
    ob_end_clean(); header("Location: keranjang.php"); exit;
}

// ════════════════════════════════════════════════════════════
//  CONTROLLER UTAMA: PROSES BAYAR SEMUA (inline, tanpa modal)
// ════════════════════════════════════════════════════════════
if ($aksi === 'bayar_semua' && $_SERVER['REQUEST_METHOD'] === 'POST') {

    $cart    = $_SESSION['cart'];
    $cart_bk = $_SESSION['cart_booking'];
    $error_bayar = '';

    // 1. Cek keranjang tidak kosong
    if (empty($cart) && empty($cart_bk)) {
        $error_bayar = 'Keranjang kosong. Tidak ada yang bisa dibayar.';
    }

    // 2. Validasi & upload file bukti (wajib)
    if (!$error_bayar) {
        if (empty($_FILES['bukti_transfer']['name']) || $_FILES['bukti_transfer']['error'] === UPLOAD_ERR_NO_FILE) {
            $error_bayar = 'Bukti pembayaran wajib diupload sebelum konfirmasi.';
        } else {
            $up = upload_file($_FILES['bukti_transfer'], '../assets/uploads/bukti/', ['jpg','jpeg','png'], 5);
            if (!$up['ok']) { $error_bayar = $up['msg']; }
            else            { $bukti_file  = $up['filename']; }
        }
    }

    // 3. Simpan ke database dalam satu transaksi
    if (!$error_bayar) {
        $koneksi->begin_transaction();
        try {
            $tgl_bayar = date('Y-m-d');
            $metode    = 'QRIS';

            // ── 3A. Booking Kelas → tabel `pembayaran` ──────
            foreach ($cart_bk as $id_bk => $bk) {
                $cek = $koneksi->prepare("SELECT id_booking FROM booking WHERE id_booking=? AND id_member=? AND status='booked'");
                $cek->bind_param("ii", $id_bk, $id_member);
                $cek->execute();
                $valid = $cek->get_result()->fetch_assoc();
                $cek->close();
                if (!$valid) continue;

                $jml = (float)$bk['harga'];
                $cP  = $koneksi->prepare("SELECT id_pembayaran FROM pembayaran WHERE id_booking=?");
                $cP->bind_param("i", $id_bk); $cP->execute();
                $existP = $cP->get_result()->fetch_assoc(); $cP->close();

                if ($existP) {
                    $q = $koneksi->prepare("UPDATE pembayaran SET metode=?,jumlah=?,bukti_transfer=?,tanggal=?,status='menunggu_verifikasi' WHERE id_booking=?");
                    $q->bind_param("sdssi", $metode, $jml, $bukti_file, $tgl_bayar, $id_bk);
                } else {
                    $q = $koneksi->prepare("INSERT INTO pembayaran (id_booking,metode,jumlah,bukti_transfer,tanggal,status) VALUES (?,?,?,?,?,'menunggu_verifikasi')");
                    $q->bind_param("isdss", $id_bk, $metode, $jml, $bukti_file, $tgl_bayar);
                }
                $q->execute(); $q->close();
            }

            // ── 3B. Produk → tabel `transaksi` ──────────────
            if (!empty($cart)) {
                // Validasi stok real-time
                foreach ($cart as $id_p => $item) {
                    $row = $koneksi->query("SELECT stok FROM produk WHERE id=$id_p AND status_produk='aktif'")->fetch_assoc();
                    if (!$row || (int)$row['stok'] < (int)$item['qty'])
                        throw new Exception("Stok \"{$item['nama']}\" tidak mencukupi. Perbarui keranjang.");
                }
                $sub_produk = array_sum(array_map(fn($i) => $i['harga'] * $i['qty'], $cart));
                $kode       = 'HHF-' . strtoupper(substr(md5(uniqid(rand(),true)), 0, 8));

                $iT = $koneksi->prepare("INSERT INTO transaksi (id_member,kode_transaksi,total_harga,metode_bayar,bukti_bayar,status) VALUES (?,?,?,?,?,'menunggu_verifikasi')");
                $iT->bind_param("isdss", $id_member, $kode, $sub_produk, $metode, $bukti_file);
                $iT->execute();
                $id_trx = (int)$koneksi->insert_id;
                $iT->close();

                foreach ($cart as $id_p => $item) {
                    $sub = round($item['harga'] * $item['qty'], 2);
                    $iD  = $koneksi->prepare("INSERT INTO detail_transaksi (id_transaksi,id_produk,nama_produk,harga_satuan,qty,subtotal) VALUES (?,?,?,?,?,?)");
                    $iD->bind_param("iisdid", $id_trx, $id_p, $item['nama'], $item['harga'], $item['qty'], $sub);
                    $iD->execute(); $iD->close();
                    $koneksi->query("UPDATE produk SET stok=stok-{$item['qty']} WHERE id=$id_p AND stok>={$item['qty']}");
                }
            }

            $koneksi->commit();
            $_SESSION['cart']         = [];
            $_SESSION['cart_booking'] = [];
            $_SESSION['pesan'] = "success|Bukti pembayaran berhasil dikirim! 🎉 Admin akan memverifikasi dalam 1×24 jam.";
            ob_end_clean(); header("Location: riwayat-pembayaran.php"); exit;

        } catch (Exception $e) {
            $koneksi->rollback();
            if (isset($bukti_file)) delete_file('../assets/uploads/bukti/', $bukti_file);
            $error_bayar = $e->getMessage();
        }
    }

    // Jika ada error — kembali ke halaman, tampilkan pesan di sidebar
    $_SESSION['error_bayar'] = $error_bayar;
    ob_end_clean(); header("Location: keranjang.php#sidebar-bayar"); exit;
}

// ── Kalkulasi total ──────────────────────────────────────────
$cart             = $_SESSION['cart'];
$cart_booking     = $_SESSION['cart_booking'];
$subtotal         = array_sum(array_map(fn($i) => $i['harga'] * $i['qty'], $cart));
$subtotal_booking = array_sum(array_map(fn($b) => $b['harga'], $cart_booking));
$grand_total      = $subtotal + $subtotal_booking;
$total_item       = array_sum(array_column($cart, 'qty'));
$total_semua      = $total_item + count($cart_booking);

$error_bayar = $_SESSION['error_bayar'] ?? '';
unset($_SESSION['error_bayar']);

// Cari foto QRIS
$qris_src = null;
foreach (['../assets/uploads/qris/qris-hhfit.jpg','../assets/uploads/qris/qris-hhfit.png','../assets/img/qris-hhfit.jpg','../assets/img/qris-hhfit.png'] as $qp) {
    if (file_exists($qp)) { $qris_src = $qp; break; }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8"/>
  <link rel="icon" type="image/png" href="../assets/img/favicon.png"/>
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>Keranjang Belanja — HH-FIT</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"/>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet"/>
  <link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet"/>
  <link rel="stylesheet" href="../assets/css/user-style.css"/>
  <style>
    /* ─── CART ITEM ROWS ─── */
    .cart-row {
      background: #fff;
      border: 1px solid var(--border);
      border-radius: 14px;
      padding: 1rem 1.1rem;
      margin-bottom: .7rem;
      display: flex;
      align-items: center;
      gap: 1rem;
      flex-wrap: wrap;
      transition: box-shadow .18s, border-color .18s;
    }
    .cart-row:hover { box-shadow: var(--shadow-sm); border-color: rgba(39,174,96,.35); }
    .cart-row.booking-row { border-left: 3px solid var(--green-primary); }
    .cart-thumb {
      width: 60px; height: 60px;
      border-radius: 10px;
      border: 1px solid var(--border);
      object-fit: cover;
      flex-shrink: 0;
      background: var(--green-mint);
    }
    .cart-thumb-icon {
      width: 60px; height: 60px;
      border-radius: 10px;
      border: 1px solid var(--border);
      background: var(--green-mint);
      display: flex; align-items: center; justify-content: center;
      font-size: 1.4rem;
      color: var(--green-primary);
      flex-shrink: 0;
    }
    .cart-nama  { font-weight: 700; font-size: .9rem; color: var(--charcoal); }
    .cart-meta  { font-size: .72rem; color: var(--text-muted); margin-top: 2px; }
    .cart-price { color: var(--green-primary); font-weight: 700; font-size: .88rem; }
    .badge-kelas  { background: var(--green-mint); color: var(--green-dark); font-size: .62rem; font-weight: 700; padding: 2px 8px; border-radius: 20px; border: 1px solid var(--border-green); }
    .badge-produk { background: #eff6ff; color: #2563eb; font-size: .62rem; font-weight: 700; padding: 2px 8px; border-radius: 20px; border: 1px solid #dbeafe; }

    /* ─── QTY CONTROL ─── */
    .qty-wrap { display: flex; align-items: center; gap: .35rem; }
    .qty-btn  {
      width: 28px; height: 28px;
      border-radius: 50%;
      border: 1.5px solid var(--border);
      background: var(--off-white);
      color: var(--charcoal);
      display: flex; align-items: center; justify-content: center;
      cursor: pointer; font-size: .95rem; transition: .15s; line-height: 1;
    }
    .qty-btn:hover { background: var(--green-mint); border-color: var(--green-primary); color: var(--green-primary); }
    .qty-input {
      width: 40px; text-align: center;
      border: 1.5px solid var(--border); border-radius: 7px;
      font-size: .85rem; font-weight: 700;
      padding: 3px 4px; color: var(--charcoal);
      background: #fff;
    }
    .qty-input:focus { outline: none; border-color: var(--green-primary); }

    /* ─── SECTION HEADERS ─── */
    .section-title {
      font-size: .7rem; font-weight: 800; text-transform: uppercase;
      letter-spacing: .8px; color: var(--text-muted);
      margin-bottom: .6rem; padding-bottom: .4rem;
      border-bottom: 2px solid var(--border);
    }
    .section-title i { color: var(--green-primary); }

    /* ─── SIDEBAR / RINGKASAN ─── */
    .summary-card {
      background: #fff;
      border: 1.5px solid var(--border);
      border-radius: 18px;
      overflow: hidden;
      position: sticky;
      top: 88px;
      box-shadow: var(--shadow-md);
    }
    .summary-head {
      background: linear-gradient(135deg, var(--green-primary), var(--green-dark));
      padding: 1rem 1.3rem;
      color: #fff;
    }
    .summary-head h6 { font-family: 'Bebas Neue', cursive; letter-spacing: 2px; font-size: 1.15rem; margin: 0; }
    .summary-body { padding: 1.1rem 1.3rem; }

    /* ─── RINGKASAN ITEM ROWS ─── */
    .s-row { display: flex; justify-content: space-between; align-items: flex-start; gap: .5rem; font-size: .82rem; padding: .28rem 0; }
    .s-row .s-name { color: var(--text-muted); flex: 1; line-height: 1.3; }
    .s-row .s-val  { font-weight: 700; white-space: nowrap; color: var(--charcoal); }
    .s-section-label { font-size: .65rem; font-weight: 800; text-transform: uppercase; letter-spacing: .7px; color: var(--green-dark); margin: .7rem 0 .3rem; }
    .s-divider { border: none; border-top: 1px dashed var(--border); margin: .65rem 0; }
    .s-subtotal { display: flex; justify-content: space-between; font-size: .78rem; color: var(--text-muted); font-weight: 600; margin-top: .25rem; }

    /* ─── GRAND TOTAL ─── */
    .grand-total-box {
      background: var(--green-mint);
      border: 1.5px solid var(--border-green);
      border-radius: 10px;
      padding: .75rem 1rem;
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin: .9rem 0;
    }
    .grand-total-box .label { font-size: .75rem; font-weight: 700; color: var(--green-dark); text-transform: uppercase; letter-spacing: .5px; }
    .grand-total-box .amount { font-size: 1.25rem; font-weight: 800; color: var(--green-primary); }

    /* ─── QRIS BOX ─── */
    .qris-divider-label {
      display: flex; align-items: center; gap: .6rem;
      font-size: .68rem; font-weight: 800; text-transform: uppercase;
      letter-spacing: .8px; color: var(--text-muted);
      margin: .9rem 0 .65rem;
    }
    .qris-divider-label::before, .qris-divider-label::after {
      content: ''; flex: 1; height: 1px; background: var(--border);
    }
    .qris-box {
      border: 1.5px solid var(--border-green);
      border-radius: 12px;
      overflow: hidden;
      background: #fff;
      box-shadow: 0 2px 10px rgba(39,174,96,.1);
    }
    .qris-box-header {
      background: linear-gradient(135deg, var(--green-primary), var(--green-dark));
      padding: .55rem .9rem;
      display: flex; align-items: center; justify-content: space-between;
    }
    .qris-box-header span { color: rgba(255,255,255,.85); font-size: .68rem; font-weight: 700; letter-spacing: .5px; }
    .qris-stamp { background: #fff; color: var(--green-primary); font-size: .58rem; font-weight: 900; padding: 2px 7px; border-radius: 5px; letter-spacing: 1px; }
    .qris-img-area { background: #fff; display: flex; align-items: center; justify-content: center; padding: .6rem; min-height: 160px; }
    .qris-img-area img { max-width: 100%; max-height: 190px; object-fit: contain; display: block; }
    .qris-img-placeholder { text-align: center; padding: 1.5rem .5rem; }
    .qris-img-placeholder i { font-size: 2.8rem; color: var(--border); display: block; margin-bottom: .4rem; }
    .qris-img-placeholder p { font-size: .72rem; color: var(--text-muted); margin: 0; line-height: 1.5; }
    .qris-img-placeholder code { font-size: .65rem; background: var(--green-mint); color: var(--green-dark); padding: 2px 5px; border-radius: 4px; }
    .qris-box-footer { background: var(--off-white); padding: .5rem .9rem; text-align: center; border-top: 1px solid var(--border); }
    .qris-box-footer .qris-nominal { font-size: 1rem; font-weight: 800; color: var(--green-primary); }
    .qris-box-footer small { font-size: .65rem; color: var(--text-muted); display: block; margin-top: 1px; }

    /* ─── UPLOAD AREA ─── */
    .upload-divider-label {
      display: flex; align-items: center; gap: .6rem;
      font-size: .68rem; font-weight: 800; text-transform: uppercase;
      letter-spacing: .8px; color: var(--text-muted);
      margin: .9rem 0 .65rem;
    }
    .upload-divider-label::before, .upload-divider-label::after {
      content: ''; flex: 1; height: 1px; background: var(--border);
    }
    .upload-zone {
      border: 2px dashed rgba(39,174,96,.35);
      border-radius: 10px;
      padding: 1.1rem .8rem;
      text-align: center;
      cursor: pointer;
      transition: all .2s;
      background: rgba(39,174,96,.02);
    }
    .upload-zone:hover, .upload-zone.over {
      border-color: var(--green-primary);
      background: var(--green-mint);
    }
    .upload-zone i { font-size: 1.6rem; color: rgba(39,174,96,.4); display: block; margin-bottom: .3rem; }
    .upload-zone .uz-title { font-size: .82rem; font-weight: 600; color: var(--charcoal); }
    .upload-zone .uz-sub   { font-size: .68rem; color: var(--text-muted); margin-top: 2px; }
    .upload-preview-wrap {
      display: none;
      border: 1.5px solid var(--border-green);
      border-radius: 10px;
      overflow: hidden;
      background: var(--green-mint);
    }
    .upload-preview-wrap img { width: 100%; max-height: 130px; object-fit: contain; display: block; background: #fff; }
    .upload-preview-footer {
      display: flex; align-items: center; gap: .4rem;
      padding: .35rem .7rem; background: #fff; border-top: 1px solid var(--border);
    }
    .upload-preview-footer .fn { font-size: .7rem; color: var(--text-muted); flex: 1; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .upload-preview-footer .del-btn { background: none; border: none; color: #dc2626; font-size: .72rem; cursor: pointer; flex-shrink: 0; padding: 0; }

    /* ─── TOMBOL BAYAR ─── */
    .btn-bayar {
      display: block; width: 100%;
      padding: .85rem 1rem;
      background: linear-gradient(135deg, var(--green-primary), var(--green-dark));
      color: #fff; font-weight: 800; font-size: .95rem;
      border: none; border-radius: 11px;
      cursor: pointer; transition: .2s;
      text-align: center; letter-spacing: .3px;
      margin-top: .9rem;
    }
    .btn-bayar:hover { background: linear-gradient(135deg, var(--green-light), var(--green-primary)); box-shadow: 0 4px 16px rgba(39,174,96,.35); transform: translateY(-1px); }
    .btn-bayar:disabled { opacity: .45; cursor: not-allowed; transform: none; box-shadow: none; }
    .btn-bayar i { margin-right: .4rem; }

    /* ─── ERROR ALERT ─── */
    .alert-error {
      background: #fef2f2; border: 1.5px solid #fecaca; border-radius: 10px;
      padding: .75rem .9rem; font-size: .8rem; color: #dc2626;
      display: flex; align-items: flex-start; gap: .5rem; margin-bottom: .8rem;
    }
    .alert-error i { flex-shrink: 0; margin-top: 1px; }

    /* ─── INFO NOTE ─── */
    .info-note {
      background: var(--green-mint);
      border: 1px solid var(--border-green);
      border-radius: 8px;
      padding: .6rem .85rem;
      font-size: .7rem;
      color: var(--green-dark);
      margin-top: .75rem;
      line-height: 1.55;
    }
    .info-note i { color: var(--green-primary); }

    /* ─── EMPTY CART ─── */
    .empty-wrap { text-align: center; padding: 4rem 1.5rem; background: #fff; border-radius: 18px; border: 1.5px solid var(--border); }

    /* ─── TOAST ─── */
    .toast-hhfit { position: fixed; top: 82px; right: 18px; z-index: 9999; min-width: 290px; border-radius: 12px; padding: 13px 17px; font-size: .86rem; animation: toastIn .3s ease; }
    .toast-success { background: #f0fdf4; border: 1.5px solid #86efac; color: #16a34a; }
    .toast-error   { background: #fef2f2; border: 1.5px solid #fca5a5; color: #dc2626; }
    @keyframes toastIn { from { transform: translateX(110%); opacity: 0; } to { transform: translateX(0); opacity: 1; } }

    .catatan-input {
      width: 100%; border: 1.5px solid var(--border); border-radius: 9px;
      padding: .55rem .75rem; font-size: .8rem; color: var(--charcoal);
      background: var(--off-white); resize: none; margin-top: .6rem;
      font-family: inherit;
    }
    .catatan-input:focus { outline: none; border-color: var(--green-primary); background: #fff; }
  </style>
</head>
<body>

<!-- NAVBAR -->
<nav class="hhfit-navbar fixed-top px-4 d-flex align-items-center justify-content-between">
  <a href="index.php" class="navbar-brand d-flex align-items-center gap-2 text-decoration-none">
    <img src="../assets/img/logo-hhfit.png" alt="HH-FIT" class="logo-img" onerror="this.style.display='none'">
  </a>
  <div class="d-flex gap-2 align-items-center">
    <a href="produk.php"  class="btn btn-outline-gold btn-sm"><i class="bi bi-box-seam me-1"></i>Produk</a>
    <a href="booking.php" class="btn btn-outline-gold btn-sm"><i class="bi bi-calendar-plus me-1"></i>Booking</a>
    <span class="btn btn-gold btn-sm" style="cursor:default;">
      <i class="bi bi-cart-fill me-1"></i>Keranjang
      <?php if($total_semua>0): ?><span class="badge bg-white text-dark ms-1" style="font-size:.65rem;"><?=$total_semua?></span><?php endif; ?>
    </span>
    <a href="../auth/user/logout.php" class="btn btn-sm" style="color:#dc2626;border:1.5px solid #fca5a5;border-radius:8px;font-size:.82rem;padding:.4rem .9rem;">Logout</a>
  </div>
</nav>

<?= render_toast() ?>

<div class="inner-page">
  <div class="page-header">
    <div class="container">
      <h1 class="page-title"><i class="bi bi-cart3 me-2"></i>Keranjang Belanja</h1>
      <p style="color:var(--text-muted);font-size:.82rem;margin:4px 0 0;">
        Halo <strong style="color:var(--green-primary);"><?=htmlspecialchars($userName)?></strong> —
        <?= $total_semua > 0 ? "<strong>$total_semua item</strong> menunggu dibayar." : "Keranjangmu masih kosong." ?>
      </p>
    </div>
  </div>

  <div class="container py-4">

    <?php if(empty($cart) && empty($cart_booking)): ?>
    <!-- ═══ EMPTY STATE ═══ -->
    <div class="empty-wrap">
      <div style="font-size:4rem;margin-bottom:1rem;">🛒</div>
      <h5 style="font-weight:800;color:var(--charcoal);margin-bottom:.4rem;">Keranjang Kosong</h5>
      <p style="color:var(--text-muted);font-size:.85rem;margin:0 0 1.5rem;">Yuk tambahkan produk atau booking kelas!</p>
      <div class="d-flex gap-2 justify-content-center flex-wrap">
        <a href="produk.php"  class="btn btn-gold px-4"><i class="bi bi-box-seam me-2"></i>Lihat Produk</a>
        <a href="booking.php" class="btn btn-outline-gold px-4"><i class="bi bi-calendar-plus me-2"></i>Booking Kelas</a>
      </div>
    </div>

    <?php else: ?>
    <div class="row g-4 align-items-start">

      <!-- ═══════════════════════════════════════════════════
           KIRI — Daftar Item Keranjang
      ═══════════════════════════════════════════════════ -->
      <div class="col-lg-7">

        <?php if(!empty($cart_booking)): ?>
        <!-- Booking Kelas -->
        <div class="section-title"><i class="bi bi-calendar-check"></i> Booking Kelas (<?=count($cart_booking)?>)</div>
        <?php foreach($cart_booking as $id_bk => $bk): ?>
        <div class="cart-row booking-row">
          <div class="cart-thumb-icon"><i class="bi bi-calendar-event"></i></div>
          <div class="flex-fill">
            <div class="cart-nama"><?=htmlspecialchars($bk['nama_kelas'])?></div>
            <div class="cart-meta d-flex align-items-center gap-2 flex-wrap mt-1">
              <span class="badge-kelas">KELAS</span>
              <?php if(!empty($bk['jadwal'])): ?>
              <span><i class="bi bi-clock me-1"></i><?=date('d M Y · H:i', strtotime($bk['jadwal']))?> WIB</span>
              <?php endif; ?>
            </div>
            <div class="cart-price mt-1"><?=rupiah($bk['harga'])?></div>
          </div>
          <div style="text-align:right;min-width:80px;">
            <div style="font-size:.65rem;color:var(--text-muted);">Subtotal</div>
            <div style="font-weight:800;color:var(--green-primary);"><?=rupiah($bk['harga'])?></div>
          </div>
          <a href="?aksi=hapus_booking&id=<?=$id_bk?>"
             class="btn btn-sm" style="background:#fef2f2;color:#dc2626;border:1px solid #fecaca;border-radius:8px;padding:.3rem .55rem;"
             onclick="return confirm('Batalkan booking kelas ini?')">
            <i class="bi bi-trash"></i>
          </a>
        </div>
        <?php endforeach; ?>
        <div class="mb-4"></div>
        <?php endif; ?>

        <?php if(!empty($cart)): ?>
        <!-- Produk Herbalife -->
        <div class="d-flex justify-content-between align-items-center mb-2">
          <div class="section-title mb-0"><i class="bi bi-box-seam"></i> Produk Herbalife (<?=count($cart)?>)</div>
          <a href="?aksi=kosongkan" class="btn btn-sm"
             style="background:#fef2f2;color:#dc2626;border:1px solid #fecaca;border-radius:8px;font-size:.75rem;"
             onclick="return confirm('Kosongkan semua produk?')">
            <i class="bi bi-trash me-1"></i>Kosongkan
          </a>
        </div>
        <?php foreach($cart as $id_p => $item): ?>
        <div class="cart-row">
          <?php if($item['foto'] && file_exists('../assets/uploads/produk/'.$item['foto'])): ?>
          <img src="../assets/uploads/produk/<?=htmlspecialchars($item['foto'])?>" class="cart-thumb" alt="">
          <?php else: ?>
          <div class="cart-thumb-icon"><i class="bi bi-box-seam"></i></div>
          <?php endif; ?>

          <div class="flex-fill">
            <div class="cart-nama"><?=htmlspecialchars($item['nama'])?></div>
            <div class="cart-meta mt-1"><span class="badge-produk"><?=htmlspecialchars($item['kategori'])?></span></div>
            <div class="cart-price mt-1"><?=rupiah($item['harga'])?>/item</div>
          </div>

          <form method="POST">
            <input type="hidden" name="aksi" value="update">
            <input type="hidden" name="id_produk" value="<?=$id_p?>">
            <div class="qty-wrap">
              <button type="button" class="qty-btn" onclick="changeQty(<?=$id_p?>,-1)">−</button>
              <input type="number" name="qty" id="qty_<?=$id_p?>" class="qty-input"
                     value="<?=$item['qty']?>" min="0" max="<?=$item['stok']?>"
                     onchange="this.form.submit()">
              <button type="button" class="qty-btn" onclick="changeQty(<?=$id_p?>,1)">+</button>
              <button type="submit" class="qty-btn" title="Simpan" style="border-radius:7px;width:auto;padding:0 .45rem;font-size:.72rem;"><i class="bi bi-check2"></i></button>
            </div>
          </form>

          <div style="text-align:right;min-width:80px;">
            <div style="font-size:.65rem;color:var(--text-muted);">Subtotal</div>
            <div style="font-weight:800;color:var(--green-primary);"><?=rupiah($item['harga']*$item['qty'])?></div>
          </div>

          <a href="?aksi=hapus&id=<?=$id_p?>"
             class="btn btn-sm" style="background:#fef2f2;color:#dc2626;border:1px solid #fecaca;border-radius:8px;padding:.3rem .55rem;"
             onclick="return confirm('Hapus produk ini?')">
            <i class="bi bi-trash"></i>
          </a>
        </div>
        <?php endforeach; ?>
        <?php endif; ?>

        <div class="d-flex gap-2 flex-wrap mt-3">
          <a href="produk.php"  class="btn btn-outline-gold btn-sm"><i class="bi bi-plus-circle me-1"></i>Tambah Produk</a>
          <a href="booking.php" class="btn btn-outline-gold btn-sm"><i class="bi bi-calendar-plus me-1"></i>Booking Lagi</a>
        </div>
      </div>
      <!-- /KIRI -->

      <!-- ═══════════════════════════════════════════════════
           KANAN — Ringkasan + QRIS + Upload + Tombol Bayar
           SEMUA INLINE, TANPA MODAL/POPUP
      ═══════════════════════════════════════════════════ -->
      <div class="col-lg-5" id="sidebar-bayar">
        <div class="summary-card">

          <!-- Header -->
          <div class="summary-head">
            <h6><i class="bi bi-receipt me-2"></i>Ringkasan & Pembayaran</h6>
            <p style="font-size:.72rem;opacity:.8;margin:3px 0 0;">Scan QRIS &amp; upload bukti langsung di sini</p>
          </div>

          <div class="summary-body">

            <!-- ── Error bayar ── -->
            <?php if($error_bayar): ?>
            <div class="alert-error">
              <i class="bi bi-exclamation-circle-fill"></i>
              <span><?=htmlspecialchars($error_bayar)?></span>
            </div>
            <?php endif; ?>

            <!-- ── Rincian Booking Kelas ── -->
            <?php if(!empty($cart_booking)): ?>
            <div class="s-section-label"><i class="bi bi-calendar-check me-1"></i>Booking Kelas</div>
            <?php foreach($cart_booking as $bk): ?>
            <div class="s-row">
              <span class="s-name"><?=htmlspecialchars(mb_substr($bk['nama_kelas'],0,26))?><?=mb_strlen($bk['nama_kelas'])>26?'…':''?></span>
              <span class="s-val"><?=rupiah($bk['harga'])?></span>
            </div>
            <?php endforeach; ?>
            <div class="s-subtotal">
              <span>Subtotal Kelas</span>
              <span><?=rupiah($subtotal_booking)?></span>
            </div>
            <?php endif; ?>

            <?php if(!empty($cart) && !empty($cart_booking)): ?><hr class="s-divider"><?php endif; ?>

            <!-- ── Rincian Produk ── -->
            <?php if(!empty($cart)): ?>
            <div class="s-section-label"><i class="bi bi-box-seam me-1"></i>Produk Herbalife</div>
            <?php foreach($cart as $item): ?>
            <div class="s-row">
              <span class="s-name"><?=htmlspecialchars(mb_substr($item['nama'],0,24))?><?=mb_strlen($item['nama'])>24?'…':''?> <span style="opacity:.55;">×<?=$item['qty']?></span></span>
              <span class="s-val"><?=rupiah($item['harga']*$item['qty'])?></span>
            </div>
            <?php endforeach; ?>
            <div class="s-subtotal">
              <span>Subtotal Produk</span>
              <span><?=rupiah($subtotal)?></span>
            </div>
            <?php endif; ?>

            <!-- ── GRAND TOTAL ── -->
            <div class="grand-total-box">
              <div>
                <div class="label">Grand Total</div>
                <div style="font-size:.68rem;color:var(--text-muted);margin-top:1px;"><?=$total_semua?> item</div>
              </div>
              <div class="amount"><?=rupiah($grand_total)?></div>
            </div>

            <!-- ════════════════════════════════════
                 FORM PEMBAYARAN (langsung di sidebar)
            ════════════════════════════════════ -->
            <form method="POST" action="keranjang.php" enctype="multipart/form-data" id="formBayar">
              <input type="hidden" name="aksi" value="bayar_semua">

              <!-- QRIS -->
              <div class="qris-divider-label"><i class="bi bi-qr-code me-1"></i>Scan QRIS</div>
              <div class="qris-box">
                <div class="qris-box-header">
                  <span>HH-FIT Fitness Center</span>
                  <span class="qris-stamp">QRIS</span>
                </div>
                <div class="qris-img-area">
                  <?php if($qris_src): ?>
                  <img src="<?=htmlspecialchars($qris_src)?>" alt="QRIS HH-FIT">
                  <?php else: ?>
                  <div class="qris-img-placeholder">
                    <i class="bi bi-qr-code"></i>
                    <p>Foto QRIS belum tersedia.<br>Upload ke:<br><code>assets/uploads/qris/qris-hhfit.jpg</code></p>
                  </div>
                  <?php endif; ?>
                </div>
                <div class="qris-box-footer">
                  <div class="qris-nominal"><?=rupiah($grand_total)?></div>
                  <small>Bayar sesuai nominal di atas</small>
                </div>
              </div>

              <!-- Upload Bukti -->
              <div class="upload-divider-label"><i class="bi bi-upload me-1"></i>Upload Bukti <span style="color:#dc2626;margin-left:2px;">*</span></div>

              <!-- Drop Zone -->
              <div class="upload-zone" id="dropZone" onclick="document.getElementById('inputBukti').click()">
                <i class="bi bi-cloud-arrow-up"></i>
                <div class="uz-title">Klik atau seret foto bukti bayar</div>
                <div class="uz-sub">JPG, JPEG, PNG · Maks. 5 MB</div>
              </div>
              <input type="file" name="bukti_transfer" id="inputBukti"
                     accept=".jpg,.jpeg,.png" required
                     style="display:none;" onchange="handleFile(this)">

              <!-- Preview -->
              <div class="upload-preview-wrap mt-2" id="previewWrap">
                <img id="previewImg" src="" alt="Preview">
                <div class="upload-preview-footer">
                  <span class="fn" id="previewName"></span>
                  <button type="button" class="del-btn" onclick="clearFile()"><i class="bi bi-x-circle me-1"></i>Hapus</button>
                </div>
              </div>

              <!-- Hint error upload -->
              <div id="uploadHint" style="display:none;font-size:.71rem;color:#dc2626;margin-top:.4rem;">
                <i class="bi bi-exclamation-circle me-1"></i>Bukti bayar wajib diupload.
              </div>

              <!-- Catatan opsional -->
              <textarea name="catatan" class="catatan-input" rows="2"
                        placeholder="Catatan / nomor referensi transfer (opsional)..."></textarea>

              <!-- TOMBOL BAYAR TUNGGAL -->
              <button type="submit" class="btn-bayar" id="btnBayar" disabled>
                <i class="bi bi-send-check"></i>Konfirmasi Pembayaran
              </button>

            </form>
            <!-- /FORM -->

            <!-- Info verifikasi -->
            <div class="info-note">
              <i class="bi bi-shield-check me-1"></i>
              Pembayaran akan diverifikasi admin dalam <strong>1×24 jam</strong>.
              Status kamu akan berubah menjadi <strong>Lunas</strong> setelah dikonfirmasi.
            </div>

          </div><!-- /summary-body -->
        </div><!-- /summary-card -->
      </div>
      <!-- /KANAN -->

    </div><!-- /row -->
    <?php endif; ?>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="../assets/js/hhfit.js"></script>
<script>
/* ── Qty Control ──────────────────────────────────────── */
function changeQty(id, delta) {
  const inp = document.getElementById('qty_' + id);
  let val = parseInt(inp.value) + delta;
  val = Math.max(0, Math.min(val, parseInt(inp.max)));
  inp.value = val;
  inp.form.submit();
}

/* ── Upload file handler ─────────────────────────────── */
function handleFile(input) {
  if (!input.files || !input.files[0]) return;
  const file = input.files[0];
  if (file.size > 5 * 1024 * 1024) {
    alert('Ukuran file terlalu besar. Maks 5 MB.');
    clearFile(); return;
  }
  const reader = new FileReader();
  reader.onload = e => {
    document.getElementById('previewImg').src       = e.target.result;
    document.getElementById('previewName').textContent = file.name + ' (' + (file.size/1024).toFixed(0) + ' KB)';
    document.getElementById('previewWrap').style.display = 'block';
    document.getElementById('dropZone').style.display   = 'none';
    document.getElementById('uploadHint').style.display = 'none';
    document.getElementById('btnBayar').disabled        = false;
  };
  reader.readAsDataURL(file);
}

function clearFile() {
  document.getElementById('inputBukti').value            = '';
  document.getElementById('previewImg').src              = '';
  document.getElementById('previewWrap').style.display   = 'none';
  document.getElementById('dropZone').style.display      = 'block';
  document.getElementById('btnBayar').disabled           = true;
}

/* ── Drag & Drop ─────────────────────────────────────── */
const dz = document.getElementById('dropZone');
if (dz) {
  dz.addEventListener('dragover',  e => { e.preventDefault(); dz.classList.add('over'); });
  dz.addEventListener('dragleave', () => dz.classList.remove('over'));
  dz.addEventListener('drop', e => {
    e.preventDefault(); dz.classList.remove('over');
    const f = e.dataTransfer.files;
    if (f && f[0]) {
      document.getElementById('inputBukti').files = f;
      handleFile(document.getElementById('inputBukti'));
    }
  });
}

/* ── Validasi & Loading state saat submit ────────────── */
document.getElementById('formBayar').addEventListener('submit', function(e) {
  const fi = document.getElementById('inputBukti');
  if (!fi.files || fi.files.length === 0) {
    e.preventDefault();
    document.getElementById('uploadHint').style.display = 'block';
    document.getElementById('dropZone').scrollIntoView({ behavior: 'smooth', block: 'center' });
    return false;
  }
  const btn      = document.getElementById('btnBayar');
  btn.disabled   = true;
  btn.innerHTML  = '<span class="spinner-border spinner-border-sm me-2" style="width:.85rem;height:.85rem;"></span>Memproses...';
});

/* ── Scroll ke sidebar jika ada error bayar ──────────── */
<?php if($error_bayar): ?>
document.addEventListener('DOMContentLoaded', () => {
  document.getElementById('sidebar-bayar')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
});
<?php endif; ?>
</script>

<?php ob_end_flush(); ?>
</body>
</html>
