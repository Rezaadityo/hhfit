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
$page_title = 'Kelola Member';
require_once 'includes/header.php';

if (isset($_GET['hapus'])) {
    $id = (int)$_GET['hapus'];
    $koneksi->query("DELETE FROM users WHERE id_user=$id AND role='member'");
    set_flash('success','Member dihapus.'); ob_end_clean();
    header("Location: manage-member.php"); exit;
}
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['aksi']) && $_POST['aksi']==='toggle') {
    $id=(int)$_POST['id_member']; $status=$_POST['status'];
    $koneksi->query("UPDATE member SET status='$status' WHERE id_member=$id");
    set_flash('success','Status member diperbarui.'); ob_end_clean();
    header("Location: manage-member.php"); exit;
}

$members = $koneksi->query("
    SELECT u.id_user, u.nama, u.email, m.id_member, m.no_hp, m.alamat, m.tanggal_daftar, m.status,
           COUNT(DISTINCT b.id_booking) as total_booking
    FROM users u
    JOIN member m ON m.id_user=u.id_user
    LEFT JOIN booking b ON b.id_member=m.id_member
    WHERE u.role='member'
    GROUP BY u.id_user, m.id_member
    ORDER BY m.tanggal_daftar DESC
")->fetch_all(MYSQLI_ASSOC);
?>

<?= get_flash() ?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <h6 class="fw-bold mb-0">Daftar Member</h6>
  <span class="badge" style="background:#e8f5ee;color:#1a7a4a;font-size:.82rem;padding:6px 12px;"><?=count($members)?> Member</span>
</div>
<div class="card border-0" style="border-radius:14px;box-shadow:0 2px 12px rgba(0,0,0,.08);">
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead style="background:#f9fafb;"><tr>
          <th class="px-4 py-3">#</th><th>Nama</th><th>Email</th><th>No. HP</th><th>Daftar</th><th>Booking</th><th>Status</th><th>Aksi</th>
        </tr></thead>
        <tbody>
        <?php foreach($members as $i=>$m): ?>
        <tr>
          <td class="px-4"><?=$i+1?></td>
          <td><strong><?=htmlspecialchars($m['nama'])?></strong></td>
          <td style="font-size:.82rem;"><?=htmlspecialchars($m['email'])?></td>
          <td><?=htmlspecialchars($m['no_hp'])?></td>
          <td style="font-size:.78rem;"><?=date('d M Y',strtotime($m['tanggal_daftar']))?></td>
          <td><span class="badge" style="background:#eff6ff;color:#1d4ed8;"><?=$m['total_booking']?></span></td>
          <td>
            <?php if($m['status']==='aktif'): ?>
              <span class="badge" style="background:#d1fae5;color:#065f46;">Aktif</span>
            <?php else: ?>
              <span class="badge" style="background:#fee2e2;color:#991b1b;">Nonaktif</span>
            <?php endif; ?>
          </td>
          <td>
            <form method="POST" class="d-inline">
              <input type="hidden" name="aksi" value="toggle">
              <input type="hidden" name="id_member" value="<?=$m['id_member']?>">
              <input type="hidden" name="status" value="<?=$m['status']==='aktif'?'nonaktif':'aktif'?>">
              <button type="submit" class="btn btn-sm me-1" style="background:<?=$m['status']==='aktif'?'#fef3c7':'#d1fae5'?>;color:<?=$m['status']==='aktif'?'#92400e':'#065f46'?>;border-radius:7px;">
                <?=$m['status']==='aktif'?'Nonaktifkan':'Aktifkan'?>
              </button>
            </form>
            <a href="?hapus=<?=$m['id_user']?>" class="btn btn-sm" style="background:#fee2e2;color:#dc2626;border-radius:7px;" onclick="return confirm('Hapus member ini?')"><i class="bi bi-trash"></i></a>
          </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
<?php require_once 'includes/footer.php'; ?>
