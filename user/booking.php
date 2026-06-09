<?php
/**
 * booking.php
 * FIX: 
 * 1. Hapus fungsi get_or_create_member() duplikat (sudah ada di helpers.php)
 * 2. Perbaiki path require_once helpers.php (hilangkan slash di depan)
 */
ob_start();
session_start();
if (!isset($_SESSION['user_id'])) { header("Location: ../auth/user/login.php"); exit; }
require_once '../config/database.php';
require_once '../config/helpers.php'; // FIX: hilangkan slash di awal '/../...'

$userName = $_SESSION['user_name'];
$id_user  = (int)$_SESSION['user_id'];
$error    = '';

// FIX: fungsi get_or_create_member() DIHAPUS dari sini, sudah ada di helpers.php

$id_member = get_or_create_member($koneksi, $id_user);
if (!$id_member) {
    session_destroy();
    header("Location: ../auth/user/login.php?err=no_member");
    exit;
}
$_SESSION['id_member'] = $id_member;

// Auto-cancel booking yang melewati batas waktu pembayaran
$koneksi->query("
    UPDATE booking b
    LEFT JOIN pembayaran p ON b.id_booking = p.id_booking
    SET b.status = 'cancel'
    WHERE b.status = 'booked'
      AND b.batas_bayar < NOW()
      AND (p.id_pembayaran IS NULL OR p.bukti_transfer IS NULL OR p.status = 'belum')
");

// ── Proses Booking ─────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['id_kelas'])) {
    $id_kelas = (int)$_POST['id_kelas'];

    // Cek apakah sudah booking kelas ini
    $cek = $koneksi->prepare("SELECT id_booking FROM booking WHERE id_member=? AND id_kelas=? AND status='booked'");
    $cek->bind_param("ii", $id_member, $id_kelas);
    $cek->execute();
    if ($cek->get_result()->num_rows > 0) {
        $error = 'Kamu sudah memiliki booking aktif untuk kelas ini!';
    } else {
        // Cek kuota
        $kq = $koneksi->prepare("
            SELECT k.kuota, k.nama_kelas, k.harga, k.jadwal, COUNT(CASE WHEN b.status='booked' THEN 1 END) AS booked
            FROM kelas k
            LEFT JOIN booking b ON b.id_kelas = k.id_kelas
            WHERE k.id_kelas = ?
            GROUP BY k.id_kelas
        ");
        $kq->bind_param("i", $id_kelas);
        $kq->execute();
        $kdata = $kq->get_result()->fetch_assoc();
        $kq->close();

        if (!$kdata) {
            $error = 'Kelas tidak ditemukan.';
        } elseif (($kdata['kuota'] - $kdata['booked']) <= 0) {
            $error = 'Maaf, kuota kelas ini sudah penuh!';
        } else {
            $koneksi->begin_transaction();
            try {
                $ins = $koneksi->prepare("
                    INSERT INTO booking (id_member, id_kelas, tanggal_booking, batas_bayar, status)
                    VALUES (?, ?, NOW(), DATE_ADD(NOW(), INTERVAL 2 HOUR), 'booked')
                ");
                $ins->bind_param("ii", $id_member, $id_kelas);
                $ins->execute();
                $id_booking_baru = (int)$koneksi->insert_id;
                $koneksi->commit();

                // ── PERUBAHAN ALUR: Masukkan ke keranjang booking, bukan langsung ke pembayaran ──
                if (!isset($_SESSION['cart_booking'])) $_SESSION['cart_booking'] = [];
                $_SESSION['cart_booking'][$id_booking_baru] = [
                    'id_booking' => $id_booking_baru,
                    'id_kelas'   => $id_kelas,
                    'nama_kelas' => $kdata['nama_kelas'] ?? '',
                    'harga'      => (float)($kdata['harga'] ?? 0),
                    'jadwal'     => $kdata['jadwal'] ?? '',
                ];

                // ── Flash Message: tersimpan di session, dibaca index.php ──
                // Tidak memakai pesan_redirect — index.php yang mengurus setTimeout sendiri
                $_SESSION['pesan']            = "success|📅 Booking kelas <strong>{$kdata['nama_kelas']}</strong> berhasil masuk keranjang! Buka Keranjang untuk menyelesaikan pembayaran.";
                $_SESSION['flash_booking']    = true;   // flag khusus: trigger auto-toast di index.php
                ob_end_clean();
                header("Location: index.php");
                exit;
            } catch (Exception $e) {
                $koneksi->rollback();
                $error = 'Gagal booking: ' . $e->getMessage();
            }
        }
    }
}

// ── Data Kelas ─────────────────────────────────────────────────
$kelas_list = $koneksi->query("
    SELECT k.*, COUNT(CASE WHEN b.status='booked' THEN 1 END) AS booked_count
    FROM kelas k
    LEFT JOIN booking b ON b.id_kelas = k.id_kelas
    GROUP BY k.id_kelas
    ORDER BY k.jadwal ASC
")->fetch_all(MYSQLI_ASSOC);

$booked_ids = array_column(
    $koneksi->query("SELECT id_kelas FROM booking WHERE id_member=$id_member AND status='booked'")->fetch_all(MYSQLI_ASSOC),
    'id_kelas'
);

$icons  = ['bi-person-arms-up','bi-activity','bi-trophy','bi-heart-pulse','bi-people','bi-lightning','bi-bicycle','bi-water'];
$colors = ['#4CAF50','#FF6B35','#FFD700','#E91E63','#9C27B0','#2196F3','#00BCD4','#FF9800'];
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8"/>
  <link rel="icon" type="image/png" href="../assets/img/favicon.png"/>
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>Booking Kelas — HH-FIT</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"/>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet"/>
  <link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet"/>
  <link rel="stylesheet" href="../assets/css/user-style.css"/>
  <style>
    .kuota-bar{height:6px;border-radius:3px;background:rgba(255,255,255,.08);margin-top:8px;}
    .kuota-fill{height:100%;border-radius:3px;transition:width 1s ease;}
  </style>
</head>
<body>

<nav class="hhfit-navbar fixed-top px-4 d-flex align-items-center justify-content-between">
  <a href="index.php" class="navbar-brand d-flex align-items-center gap-2 text-decoration-none">
    <img src="../assets/img/logo-hhfit.png" alt="HH-FIT" class="logo-img" onerror="this.style.display='none'">
  </a>
  <div class="d-flex gap-2">
    <a href="keranjang.php" class="btn btn-outline-gold btn-sm"><i class="bi bi-cart me-1"></i>Keranjang</a>
    <a href="riwayat-pembayaran.php" class="btn btn-outline-gold btn-sm"><i class="bi bi-credit-card me-1"></i>Bayar</a>
    <a href="../auth/user/logout.php" class="btn btn-sm" style="color:var(--danger);border:1px solid rgba(229,115,115,.3);border-radius:8px;font-size:.82rem;padding:.45rem 1rem;">Logout</a>
  </div>
</nav>

<div class="inner-page">
  <div class="page-header">
    <div class="container">
      <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
        <div>
          <h1 class="page-title"><i class="bi bi-calendar-plus me-2"></i>Booking Kelas</h1>
          <p style="color:var(--text-muted);font-size:.82rem;margin:4px 0 0;">Halo <strong style="color:var(--gold);"><?=htmlspecialchars($userName)?></strong>! Pilih kelas fitness favoritmu.</p>
        </div>
        <a href="index.php" class="btn btn-outline-gold btn-sm"><i class="bi bi-arrow-left me-1"></i>Beranda</a>
      </div>
    </div>
  </div>

  <div class="container py-4">
    <?php if($error): ?>
    <div class="alert-hhfit-danger p-3 mb-4 rounded d-flex align-items-center gap-2">
      <i class="bi bi-exclamation-circle-fill"></i><?=htmlspecialchars($error)?>
    </div>
    <?php endif; ?>

    <?php if(empty($kelas_list)): ?>
    <div class="content-card text-center py-5">
      <i class="bi bi-calendar-x" style="font-size:3rem;color:var(--text-muted);display:block;margin-bottom:1rem;"></i>
      <p style="color:var(--text-muted);">Belum ada kelas tersedia.</p>
    </div>
    <?php else: ?>
    <div class="row g-4">
      <?php foreach($kelas_list as $i=>$k):
        $icon   = $icons[$i % count($icons)];
        $color  = $colors[$i % count($colors)];
        $sisa   = $k['kuota'] - $k['booked_count'];
        $pct    = $k['kuota'] > 0 ? round(($k['booked_count']/$k['kuota'])*100) : 0;
        $penuh  = $sisa <= 0;
        $sudah  = in_array($k['id_kelas'], $booked_ids);
      ?>
      <div class="col-md-6 col-lg-4">
        <div class="kelas-card h-100">
          <div class="d-flex align-items-start justify-content-between mb-3">
            <div style="color:<?=$color?>;font-size:2.5rem;"><i class="bi <?=$icon?>"></i></div>
            <?php if($penuh): ?>
              <span class="badge" style="background:rgba(229,115,115,.15);color:#e57373;border:1px solid rgba(229,115,115,.3);">PENUH</span>
            <?php elseif($sudah): ?>
              <span class="badge" style="background:rgba(201,168,76,.15);color:var(--gold);border:1px solid rgba(201,168,76,.3);">SUDAH BOOKING</span>
            <?php else: ?>
              <span class="badge" style="background:rgba(129,199,132,.15);color:#81c784;border:1px solid rgba(129,199,132,.3);"><?=$sisa?> Sisa</span>
            <?php endif; ?>
          </div>
          <div class="kelas-name mb-1"><?=htmlspecialchars($k['nama_kelas'])?></div>
          <div class="kelas-desc"><?=htmlspecialchars($k['deskripsi'] ?: 'Kelas fitness profesional dengan instruktur berpengalaman.')?></div>
          <div class="kelas-meta mb-2">
            <div class="kelas-jadwal"><i class="bi bi-calendar3"></i><?=date('D, d M Y',strtotime($k['jadwal']))?></div>
            <div class="kelas-jadwal"><i class="bi bi-clock"></i><?=date('H:i',strtotime($k['jadwal']))?> WIB</div>
            <div class="kelas-level"><i class="bi bi-people"></i><?=$k['booked_count']?>/<?=$k['kuota']?> peserta</div>
            <div class="kelas-level" style="color:var(--gold);"><i class="bi bi-tag"></i>Rp <?=number_format($k['harga'],0,',','.')?></div>
          </div>
          <div class="kuota-bar mb-3">
            <div class="kuota-fill" style="width:<?=$pct?>%;background:<?=$pct>=90?'#e57373':($pct>=60?'#FFD700':'#81c784')?>;" data-width="<?=$pct?>"></div>
          </div>
          <?php if($sudah): ?>
            <div class="btn-gold-sm w-100 text-center" style="opacity:.6;cursor:not-allowed;">✔ Sudah Terbooking</div>
          <?php elseif($penuh): ?>
            <div class="btn-gold-sm w-100 text-center" style="opacity:.5;cursor:not-allowed;">Kelas Penuh</div>
          <?php else: ?>
            <form method="POST">
              <input type="hidden" name="id_kelas" value="<?=$k['id_kelas']?>">
              <button type="button" class="btn-gold-sm w-100"
                onclick="konfirmBook(this.form,'<?=htmlspecialchars(addslashes($k['nama_kelas']))?>','<?=number_format($k['harga'],0,',','.')?>','<?=date('d M Y H:i',strtotime($k['jadwal']))?>')">
                <i class="bi bi-calendar-plus me-1"></i>Booking Sekarang
              </button>
            </form>
          <?php endif; ?>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>
</div>

<!-- Modal Konfirmasi Booking -->
<div class="modal fade" id="modalKonfirm" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content hhfit-modal">
      <div class="modal-header border-0">
        <h5 class="modal-title" style="font-family:'Bebas Neue',cursive;letter-spacing:2px;">KONFIRMASI BOOKING</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body text-center py-3">
        <div style="font-size:3rem;margin-bottom:1rem;">💪</div>
        <h6 id="kNama" class="text-gold" style="font-size:1.1rem;font-weight:700;"></h6>
        <p class="text-muted-light" style="font-size:.85rem;margin:.5rem 0;">Jadwal: <span id="kJadwal" class="text-gold"></span></p>
        <p class="text-muted-light" style="font-size:.85rem;">Harga: <strong style="color:var(--gold);">Rp <span id="kHarga"></span></strong></p>
        <div class="alert-hhfit-danger p-2 mt-3" style="font-size:.78rem;border-radius:8px;">
          🛒 Kelas akan masuk ke <strong>Keranjang Belanja</strong>. Selesaikan pembayaran dari menu Keranjang dalam <strong>2 jam</strong> agar tidak dibatalkan otomatis.
        </div>
      </div>
      <div class="modal-footer border-0 justify-content-center gap-2">
        <button class="btn btn-outline-gold" data-bs-dismiss="modal">Batal</button>
        <button class="btn btn-gold px-4" id="btnKonfirm">✔ Ya, Booking!</button>
      </div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="../assets/js/hhfit.js"></script>
<script>
let _form = null;
function konfirmBook(form, nama, harga, jadwal) {
  _form = form;
  document.getElementById('kNama').textContent   = nama;
  document.getElementById('kHarga').textContent  = harga;
  document.getElementById('kJadwal').textContent = jadwal;
  new bootstrap.Modal(document.getElementById('modalKonfirm')).show();
}
document.getElementById('btnKonfirm').addEventListener('click', () => { if(_form) _form.submit(); });
// Animasi kuota bar
document.querySelectorAll('.kuota-fill').forEach(b => {
  const w = b.dataset.width; b.style.width='0%';
  setTimeout(()=>{ b.style.width=w+'%'; }, 400);
});
</script>
<?php ob_end_flush(); ?>
</body>
</html>