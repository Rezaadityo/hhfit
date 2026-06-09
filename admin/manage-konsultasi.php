<?php
/**
 * FIX: Semua POST handler dijalankan SEBELUM include header.php
 * karena header.php sudah mengeluarkan output HTML (ob_start di header.php
 * menangkap semua output, tapi header() redirect harus dipanggil sebelum
 * ob_start selesai — cara paling bersih: proses dulu, redirect, baru render).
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

// ── POST handler — HARUS sebelum include header.php ──────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['id_konsultasi'])) {
    $id      = (int)$_POST['id_konsultasi'];
    $balasan = trim($_POST['balasan'] ?? '');
    if ($balasan) {
        $stmt = $koneksi->prepare("UPDATE konsultasi SET balasan=?, status='dibalas' WHERE id_konsultasi=?");
        $stmt->bind_param("si", $balasan, $id);
        $stmt->execute();
        // Notifikasi ke user
        $row = $koneksi->query("SELECT m.id_user FROM konsultasi k JOIN member m ON m.id_member=k.id_member WHERE k.id_konsultasi=$id")->fetch_assoc();
        if ($row) push_notif($koneksi, $row['id_user'], null, '💬 Konsultasi Dibalas', 'Admin telah membalas konsultasimu. Cek sekarang!', 'success');
        set_flash('success', 'Balasan berhasil dikirim!');
    } else {
        set_flash('danger', 'Balasan tidak boleh kosong!');
    }
    ob_end_clean();
    header("Location: manage-konsultasi.php");
    exit;
}

// ── Data ─────────────────────────────────────────────────────
$filter = $_GET['status'] ?? 'semua';
$where  = $filter !== 'semua' ? "WHERE k.status='".mysqli_real_escape_string($koneksi,$filter)."'" : '';

$list = $koneksi->query("
    SELECT k.*, u.nama AS nama_member
    FROM konsultasi k
    JOIN member m ON m.id_member = k.id_member
    JOIN users u ON u.id_user = m.id_user
    $where
    ORDER BY FIELD(k.status,'pending','dibalas'), k.created_at DESC
")->fetch_all(MYSQLI_ASSOC);

$c_pending  = $koneksi->query("SELECT COUNT(*) as c FROM konsultasi WHERE status='pending'")->fetch_assoc()['c'];
$c_dibalas  = $koneksi->query("SELECT COUNT(*) as c FROM konsultasi WHERE status='dibalas'")->fetch_assoc()['c'];

// ── Render ────────────────────────────────────────────────────
$page_title = 'Kelola Konsultasi';
ob_end_clean(); // bersihkan buffer sementara, lalu mulai fresh dengan header.php
require_once 'includes/header.php';
?>

<?= get_flash() ?>

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
  <h6 class="fw-bold mb-0">Konsultasi Member</h6>
  <div class="d-flex gap-2">
    <?php foreach([['semua','Semua'],['pending','⏳ Belum Dibalas'],['dibalas','✔ Sudah Dibalas']] as $f): $act=$filter===$f[0]; ?>
    <a href="?status=<?=$f[0]?>" class="btn btn-sm" style="border-radius:9px;font-size:.8rem;<?=$act?'background:#1a7a4a;color:#fff;':'background:white;color:#374151;border:1px solid #e5e7eb;'?>"><?=$f[1]?></a>
    <?php endforeach; ?>
  </div>
</div>

<?php if($c_pending > 0): ?>
<div class="alert" style="background:#fef3c7;border:1px solid #fde68a;color:#92400e;border-radius:10px;font-size:.85rem;padding:.75rem 1rem;margin-bottom:1rem;">
  <i class="bi bi-exclamation-triangle-fill me-2"></i>Ada <strong><?=$c_pending?></strong> konsultasi belum dibalas.
</div>
<?php endif; ?>

<div class="row g-3">
<?php if(empty($list)): ?>
<div class="col-12"><div class="card border-0 p-4 text-center text-muted" style="border-radius:14px;">Tidak ada konsultasi<?=$filter!=='semua'?' dengan filter ini':''?>.</div></div>
<?php endif; ?>

<?php foreach($list as $k): ?>
<div class="col-12">
  <div class="card border-0" style="border-radius:14px;box-shadow:0 2px 8px rgba(0,0,0,.07);border-left:4px solid <?=$k['status']==='pending'?'#f59e0b':'#10b981'?>!important;">
    <div class="card-body p-4">
      <div class="d-flex justify-content-between align-items-start mb-2 flex-wrap gap-2">
        <div>
          <strong><?=htmlspecialchars($k['nama_member'])?></strong>
          <?php if($k['status']==='pending'): ?>
          <span class="ms-2 badge" style="background:#fef3c7;color:#92400e;">⏳ Belum Dibalas</span>
          <?php else: ?>
          <span class="ms-2 badge" style="background:#d1fae5;color:#065f46;">✔ Sudah Dibalas</span>
          <?php endif; ?>
        </div>
        <small style="color:#6b7280;"><?=date('d M Y H:i',strtotime($k['created_at']))?></small>
      </div>
      <?php if($k['subjek']): ?>
      <p class="fw-bold mb-1" style="font-size:.9rem;"><?=htmlspecialchars($k['subjek'])?></p>
      <?php endif; ?>
      <div style="background:#f9fafb;padding:10px 14px;border-radius:8px;font-size:.85rem;color:#374151;margin-bottom:.85rem;">
        <?=nl2br(htmlspecialchars($k['pesan']))?>
      </div>
      <?php if($k['balasan']): ?>
      <div style="background:#ecfdf5;border-radius:8px;padding:10px 14px;margin-bottom:.85rem;">
        <div style="font-size:.72rem;color:#065f46;font-weight:700;margin-bottom:4px;">BALASAN ADMIN:</div>
        <div style="font-size:.85rem;"><?=nl2br(htmlspecialchars($k['balasan']))?></div>
      </div>
      <?php endif; ?>
      <?php if($k['status']==='pending'): ?>
      <form method="POST">
        <input type="hidden" name="id_konsultasi" value="<?=$k['id_konsultasi']?>">
        <textarea name="balasan" class="form-control mb-2" rows="3" placeholder="Tulis balasan..." required style="border-radius:9px;font-size:.85rem;"></textarea>
        <button type="submit" class="btn btn-sm text-white" style="background:#1a7a4a;border-radius:8px;">
          <i class="bi bi-send me-1"></i>Kirim Balasan
        </button>
      </form>
      <?php else: ?>
      <button class="btn btn-sm" style="background:#f3f4f6;color:#6b7280;border-radius:8px;font-size:.78rem;" onclick="this.closest('.card-body').querySelector('form').style.display='block';this.style.display='none';">
        <i class="bi bi-pencil me-1"></i>Edit Balasan
      </button>
      <form method="POST" style="display:none;margin-top:.75rem;">
        <input type="hidden" name="id_konsultasi" value="<?=$k['id_konsultasi']?>">
        <textarea name="balasan" class="form-control mb-2" rows="3" style="border-radius:9px;font-size:.85rem;" required><?=htmlspecialchars($k['balasan'])?></textarea>
        <button type="submit" class="btn btn-sm text-white" style="background:#1a7a4a;border-radius:8px;"><i class="bi bi-save me-1"></i>Update</button>
      </form>
      <?php endif; ?>
    </div>
  </div>
</div>
<?php endforeach; ?>
</div>

<?php require_once 'includes/footer.php'; ?>
