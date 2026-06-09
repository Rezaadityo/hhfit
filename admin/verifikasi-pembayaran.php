<?php
/**
 * verifikasi-pembayaran.php — Admin: Verifikasi Semua Pembayaran Member
 * Menampilkan bukti transfer dari booking kelas DAN produk dalam satu halaman.
 * Admin bisa Approve (Lunas) atau Reject (Tolak) tiap pembayaran.
 */
ob_start();
session_start();
// Lapis 1: tendang member yang sedang login sebagai user biasa
if (isset($_SESSION['user_id']) && !isset($_SESSION['admin_id'])) {
    header("Location: ../user/index.php"); exit;
}
// Lapis 2: tendang siapa pun tanpa session admin
if (!isset($_SESSION['admin_id'])) { header("Location: ../auth/admin/login.php"); exit; }
require_once '../config/database.php';
require_once '../config/helpers.php';

$page_title = 'Verifikasi Pembayaran';
require_once 'includes/header.php';

$admin_id = (int)$_SESSION['admin_id'];

// ════════════════════════════════════════════════════════
//  AKSI: Approve / Reject — Pembayaran Booking
// ════════════════════════════════════════════════════════
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['aksi_booking'])) {
    $id_p  = (int)$_POST['id_pembayaran'];
    $aksi  = $_POST['aksi_booking'];

    if ($aksi === 'approve') {
        $stmt = $koneksi->prepare("UPDATE pembayaran SET status='diterima', verified_at=NOW(), verified_by=? WHERE id_pembayaran=? AND status='menunggu_verifikasi'");
        $stmt->bind_param("ii", $admin_id, $id_p); $stmt->execute();

        if ($stmt->affected_rows > 0) {
            // Tandai booking sebagai selesai
            $koneksi->query("UPDATE booking b JOIN pembayaran p ON p.id_booking=b.id_booking SET b.status='selesai' WHERE p.id_pembayaran=$id_p");
            // Notifikasi member
            $row = $koneksi->query("SELECT m.id_user, k.nama_kelas FROM pembayaran p JOIN booking b ON b.id_booking=p.id_booking JOIN member m ON m.id_member=b.id_member JOIN kelas k ON k.id_kelas=b.id_kelas WHERE p.id_pembayaran=$id_p")->fetch_assoc();
            if ($row) push_notif($koneksi, $row['id_user'], null, '✅ Pembayaran Kelas Diterima', "Pembayaran kelas \"{$row['nama_kelas']}\" telah dikonfirmasi. Selamat!", 'success');
            set_flash('success', 'Pembayaran booking berhasil di-APPROVE → status: Lunas.');
        } else { set_flash('danger', 'Gagal approve. Status mungkin sudah berubah.'); }

    } elseif ($aksi === 'reject') {
        $alasan = trim($_POST['alasan'] ?? '');
        if (!$alasan) { set_flash('danger', 'Alasan penolakan wajib diisi.'); ob_end_clean(); header("Location: verifikasi-pembayaran.php"); exit; }
        $stmt = $koneksi->prepare("UPDATE pembayaran SET status='ditolak', alasan_tolak=?, verified_at=NOW(), verified_by=? WHERE id_pembayaran=? AND status='menunggu_verifikasi'");
        $stmt->bind_param("sii", $alasan, $admin_id, $id_p); $stmt->execute();
        if ($stmt->affected_rows > 0) {
            $row = $koneksi->query("SELECT m.id_user FROM pembayaran p JOIN booking b ON b.id_booking=p.id_booking JOIN member m ON m.id_member=b.id_member WHERE p.id_pembayaran=$id_p")->fetch_assoc();
            if ($row) push_notif($koneksi, $row['id_user'], null, '❌ Pembayaran Kelas Ditolak', "Pembayaran ditolak: $alasan. Silakan upload ulang bukti.", 'danger');
            set_flash('success', 'Pembayaran booking berhasil di-REJECT.');
        }
    }
    ob_end_clean(); header("Location: verifikasi-pembayaran.php"); exit;
}

// ════════════════════════════════════════════════════════
//  AKSI: Approve / Reject — Transaksi Produk
// ════════════════════════════════════════════════════════
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['aksi_transaksi'])) {
    $id_t = (int)$_POST['id_transaksi'];
    $aksi = $_POST['aksi_transaksi'];

    if ($aksi === 'approve') {
        $stmt = $koneksi->prepare("UPDATE transaksi SET status='diterima', verified_at=NOW(), verified_by=? WHERE id_transaksi=? AND status='menunggu_verifikasi'");
        $stmt->bind_param("ii", $admin_id, $id_t); $stmt->execute();
        if ($stmt->affected_rows > 0) {
            $row = $koneksi->query("SELECT kode_transaksi, m.id_user FROM transaksi t JOIN member m ON m.id_member=t.id_member WHERE t.id_transaksi=$id_t")->fetch_assoc();
            if ($row) push_notif($koneksi, $row['id_user'], null, '✅ Pesanan Dikonfirmasi', "Pesanan {$row['kode_transaksi']} telah lunas. Terima kasih!", 'success');
            set_flash('success', 'Transaksi produk berhasil di-APPROVE → Lunas.');
        } else { set_flash('danger', 'Gagal approve transaksi.'); }

    } elseif ($aksi === 'reject') {
        $alasan = trim($_POST['alasan'] ?? '');
        if (!$alasan) { set_flash('danger', 'Alasan penolakan wajib diisi.'); ob_end_clean(); header("Location: verifikasi-pembayaran.php"); exit; }
        $stmt = $koneksi->prepare("UPDATE transaksi SET status='ditolak', alasan_tolak=?, verified_at=NOW(), verified_by=? WHERE id_transaksi=? AND status='menunggu_verifikasi'");
        $stmt->bind_param("sii", $alasan, $admin_id, $id_t); $stmt->execute();
        if ($stmt->affected_rows > 0) {
            $row = $koneksi->query("SELECT kode_transaksi, m.id_user FROM transaksi t JOIN member m ON m.id_member=t.id_member WHERE t.id_transaksi=$id_t")->fetch_assoc();
            if ($row) push_notif($koneksi, $row['id_user'], null, '❌ Pesanan Ditolak', "Pesanan {$row['kode_transaksi']} ditolak: $alasan. Upload ulang bukti.", 'danger');
            set_flash('success', 'Transaksi produk berhasil di-REJECT.');
        }
    }
    ob_end_clean(); header("Location: verifikasi-pembayaran.php"); exit;
}

// ════════════════════════════════════════════════════════
//  DATA: Ambil semua pembayaran menunggu verifikasi
// ════════════════════════════════════════════════════════
$filter = $_GET['tab'] ?? 'semua';

// ── Pembayaran Booking Kelas ─────────────────────────────
$w_booking = match($filter) {
    'menunggu' => "AND p.status='menunggu_verifikasi'",
    'lunas'    => "AND p.status='diterima'",
    'ditolak'  => "AND p.status='ditolak'",
    default    => ''
};
$bookings = $koneksi->query("
    SELECT p.id_pembayaran, p.status AS p_status, p.metode, p.jumlah, p.bukti_transfer,
           p.tanggal, p.alasan_tolak, p.verified_at, p.created_at,
           b.id_booking, b.tanggal_booking,
           u.nama AS nama_member, u.email,
           k.nama_kelas, k.harga
    FROM pembayaran p
    JOIN booking b ON b.id_booking = p.id_booking
    JOIN member m  ON m.id_member  = b.id_member
    JOIN users u   ON u.id_user    = m.id_user
    JOIN kelas k   ON k.id_kelas   = b.id_kelas
    WHERE 1=1 $w_booking
    ORDER BY FIELD(p.status,'menunggu_verifikasi','ditolak','diterima'), p.created_at DESC
")->fetch_all(MYSQLI_ASSOC);

// ── Transaksi Produk ─────────────────────────────────────
$w_trx = match($filter) {
    'menunggu' => "AND t.status='menunggu_verifikasi'",
    'lunas'    => "AND t.status='diterima'",
    'ditolak'  => "AND t.status='ditolak'",
    default    => ''
};
$transaksi = $koneksi->query("
    SELECT t.id_transaksi, t.kode_transaksi, t.total_harga, t.metode_bayar,
           t.bukti_bayar, t.status, t.alasan_tolak, t.verified_at, t.created_at,
           u.nama AS nama_member, u.email,
           COUNT(dt.id_detail) AS jumlah_item
    FROM transaksi t
    JOIN member m ON m.id_member = t.id_member
    JOIN users u  ON u.id_user   = m.id_user
    LEFT JOIN detail_transaksi dt ON dt.id_transaksi = t.id_transaksi
    WHERE 1=1 $w_trx
    GROUP BY t.id_transaksi
    ORDER BY FIELD(t.status,'menunggu_verifikasi','ditolak','diterima'), t.created_at DESC
")->fetch_all(MYSQLI_ASSOC);

// ── Hitung badge menunggu ────────────────────────────────
$cnt_booking = (int)$koneksi->query("SELECT COUNT(*) FROM pembayaran WHERE status='menunggu_verifikasi'")->fetch_row()[0];
$cnt_trx     = (int)$koneksi->query("SELECT COUNT(*) FROM transaksi  WHERE status='menunggu_verifikasi'")->fetch_row()[0];
$cnt_total   = $cnt_booking + $cnt_trx;
?>
<?= get_flash() ?>

<style>
  .page-actions { display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:.75rem; margin-bottom:1.5rem; }
  .tab-bar { display:flex; gap:.4rem; flex-wrap:wrap; }
  .tab-btn { border:1.5px solid #e5e7eb; background:#fff; color:#374151; border-radius:9px; padding:.4rem .9rem; font-size:.8rem; font-weight:600; cursor:pointer; text-decoration:none; transition:.15s; }
  .tab-btn:hover { background:#f0fdf4; border-color:#86efac; color:#16a34a; }
  .tab-btn.active { background:#16a34a; border-color:#16a34a; color:#fff; }
  .panel-title { font-size:.75rem; font-weight:800; text-transform:uppercase; letter-spacing:.8px; color:#374151; margin:1.5rem 0 .75rem; padding-bottom:.5rem; border-bottom:2px solid #e5e7eb; display:flex; align-items:center; gap:.5rem; }
  .panel-title i { color:#16a34a; }
  /* ── Bukti Card ── */
  .bukti-card { background:#fff; border:1.5px solid #e5e7eb; border-radius:14px; overflow:hidden; box-shadow:0 2px 10px rgba(0,0,0,.06); transition:.18s; }
  .bukti-card:hover { box-shadow:0 4px 18px rgba(0,0,0,.1); border-color:#86efac; }
  .bukti-card.status-menunggu { border-top:3px solid #f59e0b; }
  .bukti-card.status-diterima { border-top:3px solid #16a34a; }
  .bukti-card.status-ditolak  { border-top:3px solid #dc2626; }
  .bukti-head { padding:.8rem 1rem .6rem; background:#f9fafb; border-bottom:1px solid #e5e7eb; display:flex; align-items:flex-start; justify-content:space-between; gap:.5rem; }
  .bukti-body { padding:.9rem 1rem; }
  .bukti-img-wrap { background:#f3f4f6; border-radius:10px; overflow:hidden; text-align:center; margin-bottom:.75rem; border:1px solid #e5e7eb; }
  .bukti-img-wrap img { max-width:100%; max-height:220px; object-fit:contain; display:block; margin:0 auto; }
  .meta-row { display:flex; justify-content:space-between; font-size:.76rem; margin-bottom:.3rem; }
  .meta-row .lbl { color:#6b7280; }
  .meta-row .val { font-weight:700; color:#111827; }
  .status-badge { display:inline-flex; align-items:center; gap:.3rem; font-size:.72rem; font-weight:700; padding:3px 10px; border-radius:20px; }
  .s-menunggu { background:#fef3c7; color:#92400e; }
  .s-diterima  { background:#d1fae5; color:#065f46; }
  .s-ditolak   { background:#fee2e2; color:#991b1b; }
  .action-row { display:flex; gap:.5rem; margin-top:.75rem; flex-wrap:wrap; }
  .btn-approve { background:#d1fae5; color:#065f46; border:1.5px solid #6ee7b7; border-radius:8px; padding:.4rem .9rem; font-size:.8rem; font-weight:700; cursor:pointer; transition:.15s; }
  .btn-approve:hover { background:#16a34a; color:#fff; border-color:#16a34a; }
  .btn-reject  { background:#fee2e2; color:#dc2626; border:1.5px solid #fca5a5; border-radius:8px; padding:.4rem .9rem; font-size:.8rem; font-weight:700; cursor:pointer; transition:.15s; }
  .btn-reject:hover  { background:#dc2626; color:#fff; border-color:#dc2626; }
  .btn-view-bukti { background:#eff6ff; color:#2563eb; border:1.5px solid #bfdbfe; border-radius:8px; padding:.4rem .9rem; font-size:.8rem; font-weight:600; text-decoration:none; transition:.15s; display:inline-flex; align-items:center; gap:.3rem; }
  .btn-view-bukti:hover { background:#2563eb; color:#fff; border-color:#2563eb; }
  .reject-form { display:none; margin-top:.6rem; }
  .reject-form textarea { width:100%; border:1.5px solid #fca5a5; border-radius:8px; padding:.5rem .7rem; font-size:.78rem; resize:none; color:#374151; background:#fff; }
  .reject-form textarea:focus { outline:none; border-color:#dc2626; }
  .empty-panel { text-align:center; padding:2.5rem 1rem; color:#9ca3af; font-size:.85rem; }
  .stat-pill { display:inline-flex; align-items:center; gap:.3rem; background:#fff; border:1.5px solid #e5e7eb; border-radius:20px; padding:.35rem .85rem; font-size:.78rem; font-weight:700; color:#374151; }
  .stat-pill.menunggu { border-color:#f59e0b; color:#92400e; background:#fef3c7; }
</style>

<!-- Page Header -->
<div class="page-actions">
  <div>
    <h4 style="font-weight:800;margin:0;">Verifikasi Pembayaran</h4>
    <p style="font-size:.8rem;color:#6b7280;margin:.25rem 0 0;">
      Tinjau bukti transfer member dan konfirmasi status pembayaran.
      <?php if($cnt_total > 0): ?>
      <span class="stat-pill menunggu ms-2"><i class="bi bi-hourglass-split"></i><?=$cnt_total?> menunggu verifikasi</span>
      <?php endif; ?>
    </p>
  </div>
  <!-- Tab Filter -->
  <div class="tab-bar">
    <?php foreach([['semua','Semua'],['menunggu','⏳ Menunggu'],['lunas','✔ Lunas'],['ditolak','✘ Ditolak']] as [$v,$l]): ?>
    <a href="?tab=<?=$v?>" class="tab-btn <?=$filter===$v?'active':''?>"><?=$l?></a>
    <?php endforeach; ?>
  </div>
</div>

<!-- ════════════════════════════════════════════════════
     PANEL 1 — Pembayaran Booking Kelas
════════════════════════════════════════════════════ -->
<div class="panel-title"><i class="bi bi-calendar-check"></i> Booking Kelas <span style="color:#6b7280;font-weight:400;">(<?=count($bookings)?>)</span></div>

<?php if(empty($bookings)): ?>
<div class="empty-panel"><i class="bi bi-calendar-x" style="font-size:2rem;display:block;margin-bottom:.5rem;"></i>Tidak ada data pembayaran booking.</div>
<?php else: ?>
<div class="row g-3 mb-2">
  <?php foreach($bookings as $p): ?>
  <?php
    $sc = match($p['p_status']) { 'menunggu_verifikasi'=>'menunggu', 'diterima'=>'diterima', 'ditolak'=>'ditolak', default=>'menunggu' };
    $sl = match($p['p_status']) { 'menunggu_verifikasi'=>'⏳ Menunggu Verifikasi', 'diterima'=>'✔ Lunas', 'ditolak'=>'✘ Ditolak', default=>$p['p_status'] };
  ?>
  <div class="col-md-6 col-xl-4">
    <div class="bukti-card status-<?=$sc?>">
      <div class="bukti-head">
        <div>
          <div style="font-weight:800;font-size:.88rem;color:#111827;"><?=htmlspecialchars($p['nama_member'])?></div>
          <div style="font-size:.7rem;color:#6b7280;"><?=htmlspecialchars($p['email'])?></div>
        </div>
        <span class="status-badge s-<?=$sc?>"><?=$sl?></span>
      </div>
      <div class="bukti-body">

        <!-- Foto Bukti Transfer -->
        <div class="bukti-img-wrap">
          <?php if($p['bukti_transfer'] && file_exists('../assets/uploads/bukti/'.$p['bukti_transfer'])): ?>
          <img src="../assets/uploads/bukti/<?=htmlspecialchars($p['bukti_transfer'])?>" alt="Bukti Transfer">
          <?php else: ?>
          <div style="padding:2rem;color:#9ca3af;font-size:.8rem;"><i class="bi bi-image" style="font-size:2rem;display:block;margin-bottom:.3rem;"></i>Bukti tidak ditemukan</div>
          <?php endif; ?>
        </div>

        <!-- Detail -->
        <div class="meta-row"><span class="lbl"><i class="bi bi-calendar3 me-1"></i>Kelas</span><span class="val"><?=htmlspecialchars($p['nama_kelas'])?></span></div>
        <div class="meta-row"><span class="lbl"><i class="bi bi-cash me-1"></i>Jumlah</span><span class="val" style="color:#16a34a;"><?=rupiah($p['jumlah'])?></span></div>
        <div class="meta-row"><span class="lbl"><i class="bi bi-calendar-date me-1"></i>Booking</span><span class="val"><?=date('d M Y', strtotime($p['tanggal_booking']))?></span></div>
        <div class="meta-row"><span class="lbl"><i class="bi bi-clock me-1"></i>Dikirim</span><span class="val"><?=date('d M Y H:i', strtotime($p['created_at']))?></span></div>
        <?php if($p['p_status']==='ditolak' && $p['alasan_tolak']): ?>
        <div style="background:#fef2f2;border:1px solid #fecaca;border-radius:8px;padding:.5rem .7rem;font-size:.74rem;color:#dc2626;margin-top:.5rem;">
          <i class="bi bi-x-circle me-1"></i><strong>Alasan:</strong> <?=htmlspecialchars($p['alasan_tolak'])?>
        </div>
        <?php endif; ?>
        <?php if($p['verified_at']): ?>
        <div style="font-size:.68rem;color:#9ca3af;margin-top:.3rem;"><i class="bi bi-check2-all me-1"></i>Diverifikasi: <?=date('d M Y H:i',strtotime($p['verified_at']))?></div>
        <?php endif; ?>

        <!-- Tombol Aksi -->
        <?php if($p['p_status']==='menunggu_verifikasi'): ?>
        <div class="action-row">
          <?php if($p['bukti_transfer']): ?>
          <a href="../assets/uploads/bukti/<?=htmlspecialchars($p['bukti_transfer'])?>" target="_blank" class="btn-view-bukti"><i class="bi bi-eye"></i>Lihat Bukti</a>
          <?php endif; ?>
          <!-- Approve -->
          <form method="POST" onsubmit="return confirm('APPROVE pembayaran ini? Status akan menjadi LUNAS.')">
            <input type="hidden" name="id_pembayaran" value="<?=$p['id_pembayaran']?>">
            <button type="submit" name="aksi_booking" value="approve" class="btn-approve"><i class="bi bi-check-lg me-1"></i>Konfirmasi Lunas</button>
          </form>
          <!-- Reject -->
          <button type="button" class="btn-reject" onclick="toggleReject('bk_<?=$p['id_pembayaran']?>')"><i class="bi bi-x-lg me-1"></i>Tolak</button>
        </div>
        <!-- Form reject -->
        <div class="reject-form" id="bk_<?=$p['id_pembayaran']?>">
          <form method="POST">
            <input type="hidden" name="id_pembayaran" value="<?=$p['id_pembayaran']?>">
            <textarea name="alasan" rows="2" placeholder="Tulis alasan penolakan..." required></textarea>
            <div class="d-flex gap-2 mt-1">
              <button type="submit" name="aksi_booking" value="reject" class="btn-reject" style="flex:1;">Kirim Penolakan</button>
              <button type="button" onclick="toggleReject('bk_<?=$p['id_pembayaran']?>')" class="tab-btn">Batal</button>
            </div>
          </form>
        </div>
        <?php elseif($p['bukti_transfer']): ?>
        <a href="../assets/uploads/bukti/<?=htmlspecialchars($p['bukti_transfer'])?>" target="_blank" class="btn-view-bukti mt-2"><i class="bi bi-eye"></i>Lihat Bukti Transfer</a>
        <?php endif; ?>

      </div>
    </div>
  </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- ════════════════════════════════════════════════════
     PANEL 2 — Transaksi Produk Herbalife
════════════════════════════════════════════════════ -->
<div class="panel-title" style="margin-top:2rem;"><i class="bi bi-box-seam"></i> Transaksi Produk <span style="color:#6b7280;font-weight:400;">(<?=count($transaksi)?>)</span></div>

<?php if(empty($transaksi)): ?>
<div class="empty-panel"><i class="bi bi-box" style="font-size:2rem;display:block;margin-bottom:.5rem;"></i>Tidak ada data transaksi produk.</div>
<?php else: ?>
<div class="row g-3">
  <?php foreach($transaksi as $t): ?>
  <?php
    $sc = match($t['status']) { 'menunggu_verifikasi'=>'menunggu', 'diterima'=>'diterima', 'ditolak'=>'ditolak', default=>'menunggu' };
    $sl = match($t['status']) { 'menunggu_verifikasi'=>'⏳ Menunggu Verifikasi', 'diterima'=>'✔ Lunas', 'ditolak'=>'✘ Ditolak', default=>$t['status'] };
  ?>
  <div class="col-md-6 col-xl-4">
    <div class="bukti-card status-<?=$sc?>">
      <div class="bukti-head">
        <div>
          <div style="font-weight:800;font-size:.88rem;color:#111827;"><?=htmlspecialchars($t['nama_member'])?></div>
          <div style="font-size:.7rem;color:#6b7280;"><?=htmlspecialchars($t['kode_transaksi'])?></div>
        </div>
        <span class="status-badge s-<?=$sc?>"><?=$sl?></span>
      </div>
      <div class="bukti-body">

        <div class="bukti-img-wrap">
          <?php if($t['bukti_bayar'] && file_exists('../assets/uploads/bukti/'.$t['bukti_bayar'])): ?>
          <img src="../assets/uploads/bukti/<?=htmlspecialchars($t['bukti_bayar'])?>" alt="Bukti Transfer">
          <?php else: ?>
          <div style="padding:2rem;color:#9ca3af;font-size:.8rem;"><i class="bi bi-image" style="font-size:2rem;display:block;margin-bottom:.3rem;"></i>Bukti tidak ditemukan</div>
          <?php endif; ?>
        </div>

        <div class="meta-row"><span class="lbl"><i class="bi bi-box-seam me-1"></i>Produk</span><span class="val"><?=$t['jumlah_item']?> item</span></div>
        <div class="meta-row"><span class="lbl"><i class="bi bi-cash me-1"></i>Total</span><span class="val" style="color:#16a34a;"><?=rupiah($t['total_harga'])?></span></div>
        <div class="meta-row"><span class="lbl"><i class="bi bi-clock me-1"></i>Dikirim</span><span class="val"><?=date('d M Y H:i', strtotime($t['created_at']))?></span></div>
        <?php if($t['status']==='ditolak' && $t['alasan_tolak']): ?>
        <div style="background:#fef2f2;border:1px solid #fecaca;border-radius:8px;padding:.5rem .7rem;font-size:.74rem;color:#dc2626;margin-top:.5rem;">
          <i class="bi bi-x-circle me-1"></i><strong>Alasan:</strong> <?=htmlspecialchars($t['alasan_tolak'])?>
        </div>
        <?php endif; ?>
        <?php if($t['verified_at']): ?>
        <div style="font-size:.68rem;color:#9ca3af;margin-top:.3rem;"><i class="bi bi-check2-all me-1"></i>Diverifikasi: <?=date('d M Y H:i',strtotime($t['verified_at']))?></div>
        <?php endif; ?>

        <?php if($t['status']==='menunggu_verifikasi'): ?>
        <div class="action-row">
          <?php if($t['bukti_bayar']): ?>
          <a href="../assets/uploads/bukti/<?=htmlspecialchars($t['bukti_bayar'])?>" target="_blank" class="btn-view-bukti"><i class="bi bi-eye"></i>Lihat Bukti</a>
          <?php endif; ?>
          <form method="POST" onsubmit="return confirm('APPROVE transaksi ini?')">
            <input type="hidden" name="id_transaksi" value="<?=$t['id_transaksi']?>">
            <button type="submit" name="aksi_transaksi" value="approve" class="btn-approve"><i class="bi bi-check-lg me-1"></i>Konfirmasi Lunas</button>
          </form>
          <button type="button" class="btn-reject" onclick="toggleReject('trx_<?=$t['id_transaksi']?>')"><i class="bi bi-x-lg me-1"></i>Tolak</button>
        </div>
        <div class="reject-form" id="trx_<?=$t['id_transaksi']?>">
          <form method="POST">
            <input type="hidden" name="id_transaksi" value="<?=$t['id_transaksi']?>">
            <textarea name="alasan" rows="2" placeholder="Tulis alasan penolakan..." required></textarea>
            <div class="d-flex gap-2 mt-1">
              <button type="submit" name="aksi_transaksi" value="reject" class="btn-reject" style="flex:1;">Kirim Penolakan</button>
              <button type="button" onclick="toggleReject('trx_<?=$t['id_transaksi']?>')" class="tab-btn">Batal</button>
            </div>
          </form>
        </div>
        <?php elseif($t['bukti_bayar']): ?>
        <a href="../assets/uploads/bukti/<?=htmlspecialchars($t['bukti_bayar'])?>" target="_blank" class="btn-view-bukti mt-2"><i class="bi bi-eye"></i>Lihat Bukti Transfer</a>
        <?php endif; ?>

      </div>
    </div>
  </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<script>
function toggleReject(id) {
  const el = document.getElementById(id);
  if (!el) return;
  el.style.display = el.style.display === 'block' ? 'none' : 'block';
  if (el.style.display === 'block') el.querySelector('textarea')?.focus();
}
</script>

<?php
require_once 'includes/footer.php';
ob_end_flush();
?>
