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
$page_title = 'Kelola Transaksi';
require_once 'includes/header.php';

// ── Approve ──────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'approve') {
    $id = (int)$_POST['id_transaksi'];
    $stmt = $koneksi->prepare("UPDATE transaksi SET status='diterima', verified_at=NOW(), verified_by=? WHERE id_transaksi=? AND status='menunggu_verifikasi'");
    $stmt->bind_param("ii", $_SESSION['admin_id'], $id);
    $stmt->execute();
    if ($stmt->affected_rows > 0) {
        $row = $koneksi->query("SELECT t.kode_transaksi, m.id_user FROM transaksi t JOIN member m ON m.id_member=t.id_member WHERE t.id_transaksi=$id")->fetch_assoc();
        if ($row) push_notif($koneksi, $row['id_user'], null, '✅ Pembayaran Diterima', "Pesanan {$row['kode_transaksi']} telah dikonfirmasi. Terima kasih!", 'success');
        set_flash('success', 'Pembayaran berhasil di-APPROVE.');
    } else {
        set_flash('danger', 'Gagal approve, status mungkin sudah berubah.');
    }
    header("Location: manage-transaksi.php"); exit;
}

// ── Reject ───────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'reject') {
    $id     = (int)$_POST['id_transaksi'];
    $alasan = trim($_POST['alasan'] ?? '');
    if (!$alasan) { set_flash('danger','Alasan penolakan wajib diisi!'); ob_end_clean();
    header("Location: manage-transaksi.php"); exit; }
    $stmt = $koneksi->prepare("UPDATE transaksi SET status='ditolak', alasan_tolak=?, verified_at=NOW(), verified_by=? WHERE id_transaksi=? AND status='menunggu_verifikasi'");
    $stmt->bind_param("sii", $alasan, $_SESSION['admin_id'], $id);
    $stmt->execute();
    if ($stmt->affected_rows > 0) {
        $row = $koneksi->query("SELECT t.kode_transaksi, m.id_user FROM transaksi t JOIN member m ON m.id_member=t.id_member WHERE t.id_transaksi=$id")->fetch_assoc();
        if ($row) push_notif($koneksi, $row['id_user'], null, '❌ Pembayaran Ditolak', "Pesanan {$row['kode_transaksi']} ditolak: $alasan. Silakan upload ulang bukti.", 'danger');
        set_flash('success', 'Pembayaran berhasil di-REJECT.');
    }
    header("Location: manage-transaksi.php"); exit;
}

// ── Filter ───────────────────────────────────────────────────
$filter = $_GET['status'] ?? 'semua';
$where  = $filter !== 'semua' ? "WHERE t.status = '".mysqli_real_escape_string($koneksi,$filter)."'" : '';

$transaksi_list = $koneksi->query("
    SELECT t.*, u.nama AS nama_member,
           COUNT(dt.id_detail) AS jumlah_item
    FROM transaksi t
    JOIN member m ON m.id_member = t.id_member
    JOIN users u ON u.id_user = m.id_user
    LEFT JOIN detail_transaksi dt ON dt.id_transaksi = t.id_transaksi
    $where
    GROUP BY t.id_transaksi
    ORDER BY FIELD(t.status,'menunggu_verifikasi','pending','ditolak','diterima'), t.created_at DESC
")->fetch_all(MYSQLI_ASSOC);

$counts = []; $res = $koneksi->query("SELECT status, COUNT(*) as c FROM transaksi GROUP BY status");
while($r=$res->fetch_assoc()) $counts[$r['status']]=$r['c'];
$total_revenue = $koneksi->query("SELECT COALESCE(SUM(total_harga),0) as c FROM transaksi WHERE status='diterima'")->fetch_assoc()['c'];

$status_map = [
    'pending'             => ['#fef3c7','#92400e','⏳ Menunggu Pembayaran'],
    'menunggu_verifikasi' => ['#fef3c7','#d97706','🔍 Menunggu Verifikasi'],
    'diterima'            => ['#d1fae5','#065f46','✅ Diterima'],
    'ditolak'             => ['#fee2e2','#991b1b','❌ Ditolak'],
];
?>

<?= get_flash() ?>

<!-- Stats -->
<div class="row g-3 mb-4">
  <?php foreach([
    ['Menunggu Verifikasi', $counts['menunggu_verifikasi']??0, 'clock-history','#fef3c7','#92400e'],
    ['Diterima',           $counts['diterima']??0,           'check-circle-fill','#d1fae5','#065f46'],
    ['Ditolak',            $counts['ditolak']??0,            'x-circle-fill',    '#fee2e2','#991b1b'],
    ['Total Pendapatan',   rupiah($total_revenue),            'cash-stack',       '#eff6ff','#2563eb'],
  ] as $s): ?>
  <div class="col-6 col-lg-3"><div class="card stat-card"><div class="card-body d-flex align-items-center gap-3 p-3">
    <div style="width:44px;height:44px;border-radius:12px;background:<?=$s[3]?>;display:flex;align-items:center;justify-content:center;">
      <i class="bi bi-<?=$s[2]?>" style="color:<?=$s[4]?>;font-size:1.3rem;"></i></div>
    <div><div style="font-size:.7rem;color:#6b7280;"><?=$s[0]?></div><div style="font-size:1.1rem;font-weight:800;"><?=$s[1]?></div></div>
  </div></div></div>
  <?php endforeach; ?>
</div>

<!-- Filter Tab -->
<div class="d-flex gap-2 mb-3 flex-wrap">
  <?php foreach([
    ['semua','Semua'],
    ['menunggu_verifikasi','🔍 Menunggu Verifikasi'],
    ['pending','⏳ Belum Upload'],
    ['diterima','✅ Diterima'],
    ['ditolak','❌ Ditolak'],
  ] as $f): $act = $filter===$f[0]; ?>
  <a href="?status=<?=$f[0]?>" class="btn btn-sm" style="border-radius:9px;font-size:.8rem;<?=$act?'background:#1a7a4a;color:#fff;':'background:white;color:#374151;border:1px solid #e5e7eb;'?>">
    <?=$f[1]?><?php if(isset($counts[$f[0]])): ?> (<?=$counts[$f[0]]?>)<?php endif; ?>
  </a>
  <?php endforeach; ?>
</div>

<!-- Tabel -->
<div class="card border-0" style="border-radius:14px;box-shadow:0 2px 12px rgba(0,0,0,.08);">
<div class="card-body p-0"><div class="table-responsive">
<table class="table table-hover align-middle mb-0">
  <thead style="background:#f9fafb;"><tr>
    <th class="px-4 py-3">Kode</th><th>Member</th><th>Item</th><th>Total</th><th>Metode</th><th>Bukti</th><th>Status</th><th>Aksi</th>
  </tr></thead>
  <tbody>
  <?php if(empty($transaksi_list)): ?>
  <tr><td colspan="8" class="text-center py-4 text-muted">Tidak ada data transaksi</td></tr>
  <?php endif; ?>
  <?php foreach($transaksi_list as $t):
    [$sbg,$stxt,$slabel] = $status_map[$t['status']] ?? ['#f3f4f6','#6b7280',$t['status']];
  ?>
  <tr>
    <td class="px-4">
      <strong style="font-size:.83rem;color:#1a7a4a;"><?=htmlspecialchars($t['kode_transaksi'])?></strong>
      <div style="font-size:.72rem;color:#9ca3af;"><?=date('d M Y H:i',strtotime($t['created_at']))?></div>
    </td>
    <td><strong><?=htmlspecialchars($t['nama_member'])?></strong></td>
    <td><span class="badge" style="background:#eff6ff;color:#1d4ed8;"><?=$t['jumlah_item']?> item</span></td>
    <td><strong><?=rupiah($t['total_harga'])?></strong></td>
    <td style="font-size:.82rem;"><?=['Transfer Bank'=>'💳 Transfer','QRIS'=>'📱 QRIS','Cash'=>'💵 Cash'][$t['metode_bayar']]??$t['metode_bayar']?></td>
    <td>
      <?php if($t['bukti_bayar']): ?>
      <a href="../assets/uploads/bukti/<?=htmlspecialchars($t['bukti_bayar'])?>" target="_blank" class="btn btn-sm" style="background:#eff6ff;color:#2563eb;border-radius:7px;font-size:.74rem;"><i class="bi bi-eye me-1"></i>Lihat</a>
      <?php else: ?><span style="font-size:.75rem;color:#9ca3af;">Belum ada</span><?php endif; ?>
    </td>
    <td>
      <span class="badge" style="background:<?=$sbg?>;color:<?=$stxt?>;white-space:normal;line-height:1.4;"><?=$slabel?></span>
      <?php if($t['alasan_tolak']): ?><div style="font-size:.68rem;color:#dc2626;margin-top:2px;">Alasan: <?=htmlspecialchars(mb_substr($t['alasan_tolak'],0,40))?>...</div><?php endif; ?>
      <?php if($t['verified_at']): ?><div style="font-size:.67rem;color:#9ca3af;"><?=date('d M H:i',strtotime($t['verified_at']))?></div><?php endif; ?>
    </td>
    <td>
      <?php if($t['status'] === 'menunggu_verifikasi'): ?>
      <div class="d-flex gap-1 flex-wrap">
        <form method="POST" onsubmit="return confirm('APPROVE pesanan ini?')">
          <input type="hidden" name="id_transaksi" value="<?=$t['id_transaksi']?>">
          <button type="submit" name="aksi" value="approve" class="btn btn-sm" style="background:#d1fae5;color:#065f46;border-radius:7px;font-size:.75rem;">✔ Approve</button>
        </form>
        <button class="btn btn-sm" style="background:#fee2e2;color:#dc2626;border-radius:7px;font-size:.75rem;"
          onclick="openReject(<?=$t['id_transaksi']?>,'<?=htmlspecialchars(addslashes($t['nama_member']))?>','<?=htmlspecialchars(addslashes($t['kode_transaksi']))?>')">
          ✘ Reject
        </button>
      </div>
      <?php else: ?>
      <a href="#" onclick="lihatDetail(<?=$t['id_transaksi']?>)" class="btn btn-sm" style="background:#f3f4f6;color:#374151;border-radius:7px;font-size:.74rem;"><i class="bi bi-list-ul me-1"></i>Detail</a>
      <?php endif; ?>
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
      <div class="modal-header border-0"><h5 class="modal-title fw-bold text-danger">✘ Tolak Transaksi</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <form method="POST" id="formReject">
        <input type="hidden" name="aksi" value="reject">
        <input type="hidden" name="id_transaksi" id="reject_id">
        <div class="modal-body">
          <p class="text-muted" style="font-size:.85rem;">Tolak pesanan <strong id="reject_kode" style="color:#1a7a4a;"></strong> dari <strong id="reject_nama"></strong>?</p>
          <label class="form-label fw-bold">Alasan Penolakan <span class="text-danger">*</span></label>
          <textarea name="alasan" class="form-control" rows="3" placeholder="Contoh: Bukti tidak jelas, nominal tidak sesuai, dll." required minlength="10" style="border-radius:9px;"></textarea>
          <div class="form-text">Alasan ini akan dikirim sebagai notifikasi ke member.</div>
        </div>
        <div class="modal-footer border-0">
          <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn btn-sm text-white" style="background:#dc2626;border-radius:8px;">Konfirmasi Penolakan</button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- Modal Detail Item -->
<div class="modal fade" id="modalDetail" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content" style="border-radius:16px;">
      <div class="modal-header border-0"><h5 class="modal-title fw-bold">Detail Pesanan</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body" id="detailContent" style="font-size:.85rem;">Memuat...</div>
      <div class="modal-footer border-0"><button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Tutup</button></div>
    </div>
  </div>
</div>

<script>
function openReject(id, nama, kode) {
  document.getElementById('reject_id').value   = id;
  document.getElementById('reject_nama').textContent = nama;
  document.getElementById('reject_kode').textContent = kode;
  new bootstrap.Modal(document.getElementById('modalReject')).show();
}

function lihatDetail(id) {
  const el = document.getElementById('detailContent');
  el.innerHTML = '<div class="text-center py-3"><div class="spinner-border spinner-border-sm"></div></div>';
  new bootstrap.Modal(document.getElementById('modalDetail')).show();
  fetch('ajax-transaksi-detail.php?id=' + id)
    .then(r => r.text())
    .then(html => { el.innerHTML = html; })
    .catch(() => { el.innerHTML = '<p class="text-danger">Gagal memuat detail.</p>'; });
}
</script>

<?php require_once 'includes/footer.php'; ?>
