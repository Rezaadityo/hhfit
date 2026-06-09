<?php
/**
 * admin/index.php — Dashboard Admin HH-FIT
 *
 * KEAMANAN:
 * Halaman ini dilindungi oleh middleware di includes/header.php.
 * Guard berlapis dua:
 *   Lapis 1 → Member (user_id) yang iseng akses URL ini → redirect ke user/index.php
 *   Lapis 2 → Siapa pun tanpa admin_id (guest/session expired) → redirect ke auth/admin/login.php
 *
 * JANGAN hapus baris require_once di bawah ini.
 */
$page_title = 'Dashboard';
require_once 'includes/header.php';

// ── Stats ─────────────────────────────────────────────
$total_member    = $koneksi->query("SELECT COUNT(*) as c FROM member")->fetch_assoc()['c'];
$booking_hari    = $koneksi->query("SELECT COUNT(*) as c FROM booking WHERE DATE(tanggal_booking)=CURDATE()")->fetch_assoc()['c'];
$pendapatan      = $koneksi->query("SELECT COALESCE(SUM(jumlah),0) as c FROM pembayaran WHERE status='diterima'")->fetch_assoc()['c'];
$kelas_aktif     = $koneksi->query("SELECT COUNT(*) as c FROM kelas")->fetch_assoc()['c'];
$menunggu_verif  = $koneksi->query("SELECT COUNT(*) as c FROM pembayaran WHERE status='menunggu_verifikasi'")->fetch_assoc()['c'];
$pending_konsul  = $koneksi->query("SELECT COUNT(*) as c FROM konsultasi WHERE status='pending'")->fetch_assoc()['c'];
$total_produk    = $koneksi->query("SELECT COUNT(*) as c FROM produk")->fetch_assoc()['c'];
$produk_aktif    = $koneksi->query("SELECT COUNT(*) as c FROM produk WHERE status_produk='aktif'")->fetch_assoc()['c'];
$produk_nonaktif = $koneksi->query("SELECT COUNT(*) as c FROM produk WHERE status_produk='nonaktif'")->fetch_assoc()['c'];
$stok_habis      = $koneksi->query("SELECT COUNT(*) as c FROM produk WHERE stok=0 AND status_produk='aktif'")->fetch_assoc()['c'];

$booking_terbaru = $koneksi->query("
    SELECT b.*, u.nama AS nama_member, k.nama_kelas, p.status AS status_bayar
    FROM booking b
    JOIN member m ON m.id_member=b.id_member
    JOIN users u ON u.id_user=m.id_user
    JOIN kelas k ON k.id_kelas=b.id_kelas
    LEFT JOIN pembayaran p ON p.id_booking=b.id_booking
    ORDER BY b.tanggal_booking DESC LIMIT 6
")->fetch_all(MYSQLI_ASSOC);

$pembayaran_menunggu = $koneksi->query("
    SELECT p.*, u.nama AS nama_member, k.nama_kelas
    FROM pembayaran p
    JOIN booking b ON b.id_booking=p.id_booking
    JOIN member m ON m.id_member=b.id_member
    JOIN users u ON u.id_user=m.id_user
    JOIN kelas k ON k.id_kelas=b.id_kelas
    WHERE p.status='menunggu_verifikasi'
    ORDER BY p.created_at ASC LIMIT 5
")->fetch_all(MYSQLI_ASSOC);
?>

<?= get_flash() ?>

<!-- ── Stats Row 1: Keuangan & Operasional ── -->
<div class="row g-3 mb-3">
<?php
$stats = [
  ['Total Member',       $total_member,                   'people-fill',         '#1a7a4a','#e8f5ee'],
  ['Booking Hari Ini',   $booking_hari,                   'calendar-check-fill', '#2563eb','#eff6ff'],
  ['Pendapatan Diterima',rupiah($pendapatan),             'cash-stack',          '#d97706','#fef9ee'],
  ['Kelas Tersedia',     $kelas_aktif,                    'collection-fill',     '#7c3aed','#f5f3ff'],
];
foreach($stats as $s): ?>
<div class="col-6 col-xl-3">
  <div class="card stat-card h-100">
    <div class="card-body d-flex align-items-center gap-3 p-3">
      <div style="width:46px;height:46px;border-radius:12px;background:<?=$s[4]?>;display:flex;align-items:center;justify-content:center;flex-shrink:0;">
        <i class="bi bi-<?=$s[2]?>" style="font-size:1.35rem;color:<?=$s[3]?>"></i>
      </div>
      <div><div style="font-size:.72rem;color:#6b7280;font-weight:500;"><?=$s[0]?></div>
           <div style="font-size:1.2rem;font-weight:800;color:#111827;"><?=$s[1]?></div></div>
    </div>
  </div>
</div>
<?php endforeach; ?>
</div>

<!-- ── Stats Row 2: Produk & Alert ── -->
<div class="row g-3 mb-4">
<?php
$stats2 = [
  ['Total Produk',       $total_produk,    'box-seam',      '#0f766e','#ecfdf5'],
  ['Produk Aktif',       $produk_aktif,    'check-circle',  '#16a34a','#dcfce7'],
  ['Stok Habis',         $stok_habis,      'exclamation-triangle','#dc2626','#fef2f2'],
  ['Menunggu Verifikasi',$menunggu_verif,  'clock-history', '#d97706','#fef3c7'],
  ['Konsultasi Baru',    $pending_konsul,  'chat-dots-fill','#0891b2','#ecfeff'],
];
foreach($stats2 as $s): ?>
<div class="col-6 col-lg-4 col-xxl-<?=($menunggu_verif>0?'2':'3')?>">
  <div class="card stat-card h-100 <?=($s[0]==='Menunggu Verifikasi'&&$s[1]>0)?'border border-warning':''?>">
    <div class="card-body d-flex align-items-center gap-3 p-3">
      <div style="width:44px;height:44px;border-radius:12px;background:<?=$s[4]?>;display:flex;align-items:center;justify-content:center;flex-shrink:0;">
        <i class="bi bi-<?=$s[2]?>" style="font-size:1.2rem;color:<?=$s[3]?>"></i>
      </div>
      <div><div style="font-size:.7rem;color:#6b7280;font-weight:500;"><?=$s[0]?></div>
           <div style="font-size:1.2rem;font-weight:800;color:#111827;"><?=$s[1]?></div></div>
    </div>
  </div>
</div>
<?php endforeach; ?>
</div>

<div class="row g-4">
  <!-- Pembayaran menunggu verifikasi -->
  <div class="col-lg-5">
    <div class="card border-0" style="border-radius:14px;box-shadow:0 2px 12px rgba(0,0,0,.08);">
      <div class="card-header bg-white border-0 pt-3 pb-0 px-4 d-flex justify-content-between">
        <h6 class="fw-bold mb-0">⏳ Menunggu Verifikasi</h6>
        <a href="manage-pembayaran.php" class="btn btn-sm" style="background:#fef3c7;color:#92400e;border-radius:8px;font-size:.75rem;">Lihat Semua</a>
      </div>
      <div class="card-body px-4 pb-4">
        <?php if(empty($pembayaran_menunggu)): ?>
        <div class="text-center py-3 text-muted" style="font-size:.83rem;">Tidak ada pembayaran menunggu</div>
        <?php else: ?>
        <?php foreach($pembayaran_menunggu as $p): ?>
        <div class="d-flex align-items-center justify-content-between py-2" style="border-bottom:1px solid #f3f4f6;">
          <div>
            <div style="font-size:.83rem;font-weight:600;"><?=htmlspecialchars($p['nama_member'])?></div>
            <div style="font-size:.73rem;color:#6b7280;"><?=htmlspecialchars($p['nama_kelas'])?> · <?=rupiah($p['jumlah'])?></div>
          </div>
          <a href="manage-pembayaran.php" class="btn btn-sm" style="background:#fef3c7;color:#92400e;border-radius:7px;font-size:.72rem;">Verifikasi</a>
        </div>
        <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <!-- Booking terbaru -->
  <div class="col-lg-7">
    <div class="card border-0" style="border-radius:14px;box-shadow:0 2px 12px rgba(0,0,0,.08);">
      <div class="card-header bg-white border-0 pt-3 pb-0 px-4 d-flex justify-content-between">
        <h6 class="fw-bold mb-0">📋 Booking Terbaru</h6>
        <a href="manage-booking.php" class="btn btn-sm" style="background:#e8f5ee;color:#1a7a4a;border-radius:8px;font-size:.75rem;">Lihat Semua</a>
      </div>
      <div class="card-body px-4 pb-4">
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0">
            <thead><tr><th>Member</th><th>Kelas</th><th>Tanggal</th><th>Pembayaran</th></tr></thead>
            <tbody>
            <?php foreach($booking_terbaru as $b): ?>
            <tr>
              <td><strong><?=htmlspecialchars($b['nama_member'])?></strong></td>
              <td style="font-size:.78rem;"><?=htmlspecialchars($b['nama_kelas'])?></td>
              <td style="font-size:.75rem;"><?=date('d M Y',strtotime($b['tanggal_booking']))?></td>
              <td>
                <?php
                $map = ['diterima'=>['#d1fae5','#065f46','✔ Diterima'],'menunggu_verifikasi'=>['#fef3c7','#92400e','⏳ Verifikasi'],'ditolak'=>['#fee2e2','#991b1b','✘ Ditolak'],'belum'=>['#f3f4f6','#6b7280','Belum Bayar']];
                $s = $map[$b['status_bayar']] ?? ['#f3f4f6','#9ca3af','—'];
                echo "<span class='badge' style='background:{$s[0]};color:{$s[1]};'>{$s[2]}</span>";
                ?>
              </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
</div>

<?php require_once 'includes/footer.php'; ?>
