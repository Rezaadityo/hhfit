<?php
session_start();
// Lapis 1: tendang member yang sedang login sebagai user biasa
if (isset($_SESSION['user_id']) && !isset($_SESSION['admin_id'])) {
    header("Location: ../user/index.php"); exit;
}
// Lapis 2: tendang siapa pun tanpa session admin
if (!isset($_SESSION['admin_id'])) { header("Location: ../auth/admin/login.php"); exit; }
require_once '../config/database.php';
require_once '../config/helpers.php';

// ── POST handler ──────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['aksi'])) {
    $id  = (int)$_POST['id_booking'];
    $aksi = $_POST['aksi'];

    if ($aksi === 'hapus') {
        // ON DELETE CASCADE sudah handle pembayaran otomatis,
        // tapi kita hapus manual juga buat jaga-jaga
        $koneksi->query("DELETE FROM pembayaran WHERE id_booking=$id");
        $del = $koneksi->query("DELETE FROM booking WHERE id_booking=$id");
        if ($del) {
            set_flash('success', 'Booking berhasil dihapus.');
        } else {
            set_flash('error', 'Gagal hapus: ' . $koneksi->error);
        }
        header("Location: manage-booking.php");
        exit;
    }

    if ($aksi === 'update') {
        $status  = $_POST['status'] ?? '';
        $allowed = ['booked','selesai','cancel'];
        if (in_array($status, $allowed)) {
            $koneksi->query("UPDATE booking SET status='$status' WHERE id_booking=$id");
            set_flash('success', 'Status booking berhasil diperbarui.');
        }
        header("Location: manage-booking.php");
        exit;
    }
}

// ── Data ──────────────────────────────────────────────────────
$filter_status = $_GET['status'] ?? 'semua';
$where = $filter_status !== 'semua'
    ? "WHERE b.status='".mysqli_real_escape_string($koneksi,$filter_status)."'"
    : '';

$bookings = $koneksi->query("
    SELECT b.*, u.nama AS nama_member, k.nama_kelas, k.jadwal, k.harga,
           p.status AS status_bayar, p.metode
    FROM booking b
    JOIN member m ON m.id_member = b.id_member
    JOIN users u ON u.id_user = m.id_user
    JOIN kelas k ON k.id_kelas = b.id_kelas
    LEFT JOIN pembayaran p ON p.id_booking = b.id_booking
    $where
    ORDER BY b.tanggal_booking DESC
")->fetch_all(MYSQLI_ASSOC);

$counts = [];
$res = $koneksi->query("SELECT status, COUNT(*) as c FROM booking GROUP BY status");
while($r = $res->fetch_assoc()) $counts[$r['status']] = $r['c'];

$page_title = 'Kelola Booking';
require_once 'includes/header.php';
?>

<?= get_flash() ?>

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
  <h6 class="fw-bold mb-0">Semua Booking Kelas</h6>
  <div class="d-flex gap-2 flex-wrap">
    <?php foreach([['semua','Semua'],['booked','Aktif'],['selesai','Selesai'],['cancel','Dibatalkan']] as $f):
      $act = $filter_status === $f[0]; ?>
    <a href="?status=<?=$f[0]?>" class="btn btn-sm" style="border-radius:9px;font-size:.8rem;<?=$act?'background:#1a7a4a;color:#fff;':'background:white;color:#374151;border:1px solid #e5e7eb;'?>">
      <?=$f[1]?><?php if(isset($counts[$f[0]])): ?> (<?=$counts[$f[0]]?>)<?php endif; ?>
    </a>
    <?php endforeach; ?>
  </div>
</div>

<div class="card border-0" style="border-radius:14px;box-shadow:0 2px 12px rgba(0,0,0,.08);">
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead style="background:#f9fafb;">
          <tr>
            <th class="px-4 py-3">#</th>
            <th>Member</th><th>Kelas</th><th>Jadwal</th>
            <th>Tgl Booking</th><th>Status</th><th>Pembayaran</th><th>Aksi</th>
          </tr>
        </thead>
        <tbody>
        <?php if(empty($bookings)): ?>
          <tr><td colspan="8" class="text-center py-4 text-muted">Tidak ada data booking</td></tr>
        <?php endif; ?>
        <?php foreach($bookings as $i => $b): ?>
        <tr>
          <td class="px-4"><?=$i+1?></td>
          <td><strong><?=htmlspecialchars($b['nama_member'])?></strong></td>
          <td><?=htmlspecialchars($b['nama_kelas'])?></td>
          <td style="font-size:.78rem;"><?=date('d M Y H:i', strtotime($b['jadwal']))?></td>
          <td style="font-size:.75rem;"><?=date('d M Y', strtotime($b['tanggal_booking']))?></td>
          <td>
            <?php
            $sbg = [
              'booked'  => ['#dbeafe','#1d4ed8','Aktif'],
              'selesai' => ['#d1fae5','#065f46','Selesai'],
              'cancel'  => ['#fee2e2','#991b1b','Dibatalkan'],
            ];
            $s = $sbg[$b['status']] ?? ['#f3f4f6','#6b7280',$b['status']];
            echo "<span class='badge' style='background:{$s[0]};color:{$s[1]};'>{$s[2]}</span>";
            ?>
          </td>
          <td>
            <?php
            $pm = [
              'diterima'              => ['#d1fae5','#065f46','✔ Diterima'],
              'menunggu_verifikasi'   => ['#fef3c7','#92400e','⏳ Verifikasi'],
              'ditolak'               => ['#fee2e2','#991b1b','✘ Ditolak'],
              'belum'                 => ['#fef3c7','#92400e','Belum Bayar'],
            ];
            $p = $pm[$b['status_bayar']] ?? ['#f3f4f6','#9ca3af','Belum Bayar'];
            echo "<span class='badge' style='background:{$p[0]};color:{$p[1]};'>{$p[2]}</span>";
            ?>
          </td>
          <td>
            <div class="d-flex gap-1 align-items-center flex-wrap">

              <!-- Update Status -->
              <form method="POST" class="d-flex gap-1 align-items-center">
                <input type="hidden" name="id_booking" value="<?=$b['id_booking']?>">
                <select name="status" class="form-select form-select-sm" style="font-size:.78rem;width:auto;border-radius:7px;">
                  <option value="booked"  <?=$b['status']==='booked'  ?'selected':''?>>Aktif</option>
                  <option value="selesai" <?=$b['status']==='selesai' ?'selected':''?>>Selesai</option>
                  <option value="cancel"  <?=$b['status']==='cancel'  ?'selected':''?>>Cancel</option>
                </select>
                <button type="submit" name="aksi" value="update"
                  class="btn btn-sm" style="background:#1a7a4a;color:#fff;border-radius:7px;" title="Simpan Status">✓</button>
              </form>

              <!-- Hapus -->
              <form method="POST">
                <input type="hidden" name="id_booking" value="<?=$b['id_booking']?>">
                <input type="hidden" name="aksi" value="hapus">
                <button type="button"
                  class="btn btn-sm btn-hapus-booking"
                  data-id="<?=$b['id_booking']?>"
                  style="background:#ef4444;color:#fff;border-radius:7px;"
                  title="Hapus Booking">🗑</button>
              </form>

            </div>
          </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- Modal Konfirmasi Hapus -->
<div class="modal fade" id="modalHapus" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content" style="border-radius:14px;">
      <div class="modal-header border-0 pb-0">
        <h6 class="modal-title fw-bold">Konfirmasi Hapus</h6>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body text-center py-3">
        <div style="font-size:2.5rem;">🗑️</div>
        <p class="mt-2 mb-0">Yakin ingin menghapus booking ini?<br>
        <small class="text-muted">Data pembayaran terkait juga akan ikut terhapus dan <strong>tidak bisa dikembalikan</strong>.</small></p>
      </div>
      <div class="modal-footer border-0 pt-0 justify-content-center gap-2">
        <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal" style="border-radius:8px;">Batal</button>
        <button type="button" id="btnHapusKonfirm" class="btn btn-sm btn-danger" style="border-radius:8px;">Ya, Hapus</button>
      </div>
    </div>
  </div>
</div>

<script>
let formHapusPending = null;

document.querySelectorAll('.btn-hapus-booking').forEach(function(btn) {
  btn.addEventListener('click', function() {
    formHapusPending = this.closest('form');
    var modal = new bootstrap.Modal(document.getElementById('modalHapus'));
    modal.show();
  });
});

document.getElementById('btnHapusKonfirm').addEventListener('click', function() {
  if (formHapusPending) {
    formHapusPending.submit();
  }
});
</script>

<?php require_once 'includes/footer.php'; ?>