<?php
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

// Note: ob_start() in header.php handles output buffering for redirects
$page_title = 'Kelola Pembayaran';
require_once 'includes/header.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['aksi'])) {
    $id   = (int)($_POST['id_pembayaran'] ?? 0);
    $aksi = $_POST['aksi'];

    if ($aksi === 'approve') {
        $stmt = $koneksi->prepare("UPDATE pembayaran SET status='diterima', verified_at=NOW(), verified_by=? WHERE id_pembayaran=? AND status='menunggu_verifikasi'");
        $stmt->bind_param("ii", $_SESSION['admin_id'], $id); $stmt->execute();
        if ($stmt->affected_rows > 0) {
            $row = $koneksi->query("SELECT m.id_user FROM pembayaran p JOIN booking b ON b.id_booking=p.id_booking JOIN member m ON m.id_member=b.id_member WHERE p.id_pembayaran=$id")->fetch_assoc();
            if ($row) push_notif($koneksi, $row['id_user'], null, 'Pembayaran Diterima', 'Pembayaran kamu telah diverifikasi dan diterima. Selamat!', 'success');
            set_flash('success', 'Pembayaran berhasil di-APPROVE.');
        } else { set_flash('danger', 'Gagal approve.'); }

    } elseif ($aksi === 'reject') {
        $alasan = trim($_POST['alasan'] ?? '');
        if (!$alasan) { set_flash('danger', 'Alasan penolakan wajib diisi!'); ob_end_clean();
    header("Location: manage-pembayaran.php"); exit; }
        $stmt = $koneksi->prepare("UPDATE pembayaran SET status='ditolak', alasan_tolak=?, verified_at=NOW(), verified_by=? WHERE id_pembayaran=? AND status='menunggu_verifikasi'");
        $stmt->bind_param("sii", $alasan, $_SESSION['admin_id'], $id); $stmt->execute();
        if ($stmt->affected_rows > 0) {
            $row = $koneksi->query("SELECT m.id_user FROM pembayaran p JOIN booking b ON b.id_booking=p.id_booking JOIN member m ON m.id_member=b.id_member WHERE p.id_pembayaran=$id")->fetch_assoc();
            if ($row) push_notif($koneksi, $row['id_user'], null, 'Pembayaran Ditolak', "Pembayaran ditolak: $alasan. Silakan upload ulang bukti pembayaran.", 'danger');
            set_flash('success', 'Pembayaran berhasil di-REJECT.');
        }
    }
    header("Location: manage-pembayaran.php"); exit;
}

$filter = $_GET['status'] ?? 'semua';
$where  = $filter !== 'semua' ? "WHERE p.status='".mysqli_real_escape_string($koneksi,$filter)."'" : '';

$payments = $koneksi->query("
    SELECT p.*, b.tanggal_booking, u.nama AS nama_member, k.nama_kelas, k.harga
    FROM pembayaran p
    JOIN booking b ON b.id_booking=p.id_booking
    JOIN member m ON m.id_member=b.id_member
    JOIN users u ON u.id_user=m.id_user
    JOIN kelas k ON k.id_kelas=b.id_kelas
    $where
    ORDER BY FIELD(p.status,'menunggu_verifikasi','belum','ditolak','diterima'), p.created_at DESC
")->fetch_all(MYSQLI_ASSOC);

$counts = []; $res = $koneksi->query("SELECT status, COUNT(*) as c FROM pembayaran GROUP BY status");
while($r=$res->fetch_assoc()) $counts[$r['status']]=$r['c'];
$total_diterima = $koneksi->query("SELECT COALESCE(SUM(jumlah),0) as c FROM pembayaran WHERE status='diterima'")->fetch_assoc()['c'];
?>
<?= get_flash() ?>

<div class="row g-3 mb-4">
  <?php foreach([
    ['Menunggu Verifikasi',$counts['menunggu_verifikasi']??0,'#fef3c7','#92400e','clock-history'],
    ['Diterima',          $counts['diterima']??0,           '#d1fae5','#065f46','check-circle-fill'],
    ['Ditolak',           $counts['ditolak']??0,            '#fee2e2','#991b1b','x-circle-fill'],
    ['Total Pendapatan',  rupiah($total_diterima),          '#eff6ff','#2563eb','cash-stack'],
  ] as $s): ?>
  <div class="col-6 col-lg-3"><div class="card stat-card"><div class="card-body d-flex align-items-center gap-3 p-3">
    <div style="width:44px;height:44px;border-radius:12px;background:<?=$s[2]?>;display:flex;align-items:center;justify-content:center;">
      <i class="bi bi-<?=$s[4]?>" style="color:<?=$s[3]?>;font-size:1.3rem;"></i></div>
    <div><div style="font-size:.7rem;color:#6b7280;"><?=$s[0]?></div><div style="font-size:1.1rem;font-weight:800;"><?=$s[1]?></div></div>
  </div></div></div>
  <?php endforeach; ?>
</div>

<div class="d-flex gap-2 mb-3 flex-wrap">
  <?php foreach([['semua','Semua'],['menunggu_verifikasi','⏳ Menunggu'],['diterima','✔ Diterima'],['ditolak','✘ Ditolak'],['belum','Belum Bayar']] as $f):
  $act=$filter===$f[0]; ?>
  <a href="?status=<?=$f[0]?>" class="btn btn-sm" style="border-radius:9px;font-size:.8rem;<?=$act?'background:#1a7a4a;color:#fff;':'background:white;color:#374151;border:1px solid #e5e7eb;'?>">
    <?=$f[1]?><?php if(isset($counts[$f[0]])): ?> (<?=$counts[$f[0]]?>)<?php endif; ?>
  </a>
  <?php endforeach; ?>
</div>

<div class="card border-0" style="border-radius:14px;box-shadow:0 2px 12px rgba(0,0,0,.08);">
<div class="card-body p-0"><div class="table-responsive">
<table class="table table-hover align-middle mb-0">
  <thead style="background:#f9fafb;"><tr>
    <th class="px-4 py-3">#</th><th>Member</th><th>Kelas</th><th>Metode</th><th>Jumlah</th><th>Bukti</th><th>Status</th><th>Aksi</th>
  </tr></thead>
  <tbody>
  <?php if(empty($payments)): ?>
  <tr><td colspan="8" class="text-center py-4 text-muted">Tidak ada data</td></tr>
  <?php endif; ?>
  <?php foreach($payments as $i=>$p): ?>
  <tr>
    <td class="px-4" style="font-size:.74rem;color:#9ca3af;">#<?=$p['id_pembayaran']?></td>
    <td><strong><?=htmlspecialchars($p['nama_member'])?></strong><div style="font-size:.72rem;color:#6b7280;"><?=date('d M Y',strtotime($p['created_at']))?></div></td>
    <td><?=htmlspecialchars($p['nama_kelas'])?><div style="font-size:.72rem;color:#6b7280;"><?=rupiah($p['harga'])?></div></td>
    <td><?=(['Transfer Bank'=>'💳 Transfer','QRIS'=>'📱 QRIS','Cash'=>'💵 Cash'][$p['metode']]??htmlspecialchars($p['metode']))?></td>
    <td><strong><?=rupiah($p['jumlah'])?></strong></td>
    <td>
      <?php if($p['bukti_transfer']): ?>
      <a href="../assets/uploads/bukti/<?=htmlspecialchars($p['bukti_transfer'])?>" target="_blank" class="btn btn-sm" style="background:#eff6ff;color:#2563eb;border-radius:7px;font-size:.74rem;"><i class="bi bi-eye me-1"></i>Lihat</a>
      <?php else: ?><span style="font-size:.75rem;color:#9ca3af;">Tidak ada</span><?php endif; ?>
    </td>
    <td>
      <?php $sm=['menunggu_verifikasi'=>['#fef3c7','#92400e','⏳ Menunggu Verifikasi'],'diterima'=>['#d1fae5','#065f46','✔ Pembayaran Diterima'],'ditolak'=>['#fee2e2','#991b1b','✘ Pembayaran Ditolak'],'belum'=>['#f3f4f6','#6b7280','Belum Bayar']];
      $s=$sm[$p['status']]??['#f3f4f6','#9ca3af',$p['status']];
      echo "<span class='badge' style='background:{$s[0]};color:{$s[1]};white-space:normal;line-height:1.4;'>{$s[2]}</span>"; ?>
      <?php if($p['alasan_tolak']): ?><div style="font-size:.7rem;color:#dc2626;margin-top:3px;">Alasan: <?=htmlspecialchars($p['alasan_tolak'])?></div><?php endif; ?>
      <?php if($p['verified_at']): ?><div style="font-size:.68rem;color:#9ca3af;"><?=date('d M Y H:i',strtotime($p['verified_at']))?></div><?php endif; ?>
    </td>
    <td>
      <?php if($p['status']==='menunggu_verifikasi'): ?>
      <div class="d-flex gap-1 flex-wrap">
        <form method="POST" onsubmit="return confirm('APPROVE pembayaran ini?')">
          <input type="hidden" name="id_pembayaran" value="<?=$p['id_pembayaran']?>">
          <button type="submit" name="aksi" value="approve" class="btn btn-sm" style="background:#d1fae5;color:#065f46;border-radius:7px;font-size:.75rem;">✔ Approve</button>
        </form>
        <button class="btn btn-sm" style="background:#fee2e2;color:#dc2626;border-radius:7px;font-size:.75rem;" onclick="openReject(<?=$p['id_pembayaran']?>,'<?=htmlspecialchars(addslashes($p['nama_member']))?>')">✘ Reject</button>
      </div>
      <?php else: ?><span style="font-size:.73rem;color:#9ca3af;"><?=$p['status']==='belum'?'Belum ada bukti':'Selesai'?></span><?php endif; ?>
    </td>
  </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div></div></div>

<!-- Modal Reject -->
<div class="modal fade" id="modalReject" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content" style="border-radius:16px;">
      <div class="modal-header border-0"><h5 class="modal-title fw-bold text-danger">✘ Tolak Pembayaran</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <form method="POST" id="formReject">
        <input type="hidden" name="aksi" value="reject">
        <input type="hidden" name="id_pembayaran" id="reject_id">
        <div class="modal-body">
          <p class="text-muted" style="font-size:.85rem;">Tolak pembayaran dari <strong id="reject_nama"></strong>.</p>
          <label class="form-label fw-600">Alasan Penolakan <span class="text-danger">*</span></label>
          <textarea name="alasan" class="form-control" rows="3" placeholder="Contoh: Bukti tidak jelas, nominal tidak sesuai..." required minlength="10"></textarea>
          <div class="form-text mt-1">Alasan akan dikirim sebagai notifikasi ke member.</div>
        </div>
        <div class="modal-footer border-0">
          <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn btn-sm text-white" style="background:#dc2626;border-radius:8px;">Konfirmasi Penolakan</button>
        </div>
      </form>
    </div>
  </div>
</div>
<script>
function openReject(id,nama){document.getElementById('reject_id').value=id;document.getElementById('reject_nama').textContent=nama;new bootstrap.Modal(document.getElementById('modalReject')).show();}
</script>
<?php require_once 'includes/footer.php'; ?>
