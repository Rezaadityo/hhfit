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
$page_title = 'Kelola Kelas';
require_once 'includes/header.php';

// Tambah kelas
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['aksi']) && $_POST['aksi']==='tambah') {
    $nama = trim($_POST['nama_kelas']); $desc = trim($_POST['deskripsi']);
    $jadwal = $_POST['jadwal']; $kuota = (int)$_POST['kuota']; $harga = (float)$_POST['harga'];
    $stmt = $koneksi->prepare("INSERT INTO kelas (nama_kelas,deskripsi,jadwal,kuota,harga) VALUES (?,?,?,?,?)");
    $stmt->bind_param("sssid",$nama,$desc,$jadwal,$kuota,$harga); $stmt->execute();
    set_flash('success','Kelas berhasil ditambahkan!'); ob_end_clean();
    header("Location: manage-kelas.php"); exit;
}
// Edit kelas
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['aksi']) && $_POST['aksi']==='edit') {
    $id=(int)$_POST['id_kelas']; $nama=trim($_POST['nama_kelas']); $desc=trim($_POST['deskripsi']);
    $jadwal=$_POST['jadwal']; $kuota=(int)$_POST['kuota']; $harga=(float)$_POST['harga'];
    $stmt = $koneksi->prepare("UPDATE kelas SET nama_kelas=?,deskripsi=?,jadwal=?,kuota=?,harga=? WHERE id_kelas=?");
    $stmt->bind_param("sssidi",$nama,$desc,$jadwal,$kuota,$harga,$id); $stmt->execute();
    set_flash('success','Kelas berhasil diperbarui!'); ob_end_clean();
    header("Location: manage-kelas.php"); exit;
}
// Hapus kelas
if (isset($_GET['hapus'])) {
    $id=(int)$_GET['hapus'];
    $koneksi->query("DELETE FROM kelas WHERE id_kelas=$id");
    set_flash('success','Kelas dihapus.'); ob_end_clean();
    header("Location: manage-kelas.php"); exit;
}

$kelas_list = $koneksi->query("SELECT * FROM kelas ORDER BY jadwal ASC")->fetch_all(MYSQLI_ASSOC);
?>

<?= get_flash() ?>

<div class="d-flex justify-content-between align-items-center mb-3">
  <h6 class="fw-bold mb-0">Daftar Kelas Fitness</h6>
  <button class="btn btn-sm text-white" style="background:#1a7a4a;border-radius:9px;" data-bs-toggle="modal" data-bs-target="#modalTambah">
    <i class="bi bi-plus-lg me-1"></i>Tambah Kelas
  </button>
</div>

<div class="card border-0" style="border-radius:14px;box-shadow:0 2px 12px rgba(0,0,0,.08);">
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead style="background:#f9fafb;"><tr>
          <th class="px-4 py-3">#</th><th>Nama Kelas</th><th>Jadwal</th><th>Kuota</th><th>Harga</th><th>Aksi</th>
        </tr></thead>
        <tbody>
        <?php foreach($kelas_list as $i=>$k): ?>
        <tr>
          <td class="px-4"><?=$i+1?></td>
          <td><strong><?=htmlspecialchars($k['nama_kelas'])?></strong><div style="font-size:.75rem;color:#6b7280;"><?=htmlspecialchars(substr($k['deskripsi'],0,60))?>...</div></td>
          <td><?=date('d M Y H:i',strtotime($k['jadwal']))?></td>
          <td><?=$k['kuota']?> orang</td>
          <td>Rp <?=number_format($k['harga'],0,',','.')?></td>
          <td>
            <button class="btn btn-sm me-1" style="background:#eff6ff;color:#2563eb;border-radius:7px;"
              onclick="editKelas(<?=htmlspecialchars(json_encode($k))?>)" data-bs-toggle="modal" data-bs-target="#modalEdit">
              <i class="bi bi-pencil"></i>
            </button>
            <a href="?hapus=<?=$k['id_kelas']?>" class="btn btn-sm" style="background:#fef2f2;color:#dc2626;border-radius:7px;"
              onclick="return confirm('Hapus kelas ini?')">
              <i class="bi bi-trash"></i>
            </a>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php if(empty($kelas_list)): ?>
        <tr><td colspan="6" class="text-center py-4 text-muted">Belum ada kelas</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- Modal Tambah -->
<div class="modal fade" id="modalTambah" tabindex="-1">
  <div class="modal-dialog">
    <div class="modal-content" style="border-radius:16px;">
      <div class="modal-header"><h5 class="modal-title fw-bold">Tambah Kelas Baru</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <form method="POST">
        <input type="hidden" name="aksi" value="tambah">
        <div class="modal-body">
          <div class="mb-3"><label class="form-label fw-600">Nama Kelas</label><input type="text" name="nama_kelas" class="form-control" required></div>
          <div class="mb-3"><label class="form-label fw-600">Deskripsi</label><textarea name="deskripsi" class="form-control" rows="3"></textarea></div>
          <div class="mb-3"><label class="form-label fw-600">Jadwal</label><input type="datetime-local" name="jadwal" class="form-control" required></div>
          <div class="row g-3">
            <div class="col"><label class="form-label fw-600">Kuota</label><input type="number" name="kuota" class="form-control" value="20" min="1" required></div>
            <div class="col"><label class="form-label fw-600">Harga (Rp)</label><input type="number" name="harga" class="form-control" value="0" min="0" required></div>
          </div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-sm text-white" style="background:#1a7a4a;">Simpan</button></div>
      </form>
    </div>
  </div>
</div>

<!-- Modal Edit -->
<div class="modal fade" id="modalEdit" tabindex="-1">
  <div class="modal-dialog">
    <div class="modal-content" style="border-radius:16px;">
      <div class="modal-header"><h5 class="modal-title fw-bold">Edit Kelas</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <form method="POST">
        <input type="hidden" name="aksi" value="edit">
        <input type="hidden" name="id_kelas" id="edit_id">
        <div class="modal-body">
          <div class="mb-3"><label class="form-label fw-600">Nama Kelas</label><input type="text" name="nama_kelas" id="edit_nama" class="form-control" required></div>
          <div class="mb-3"><label class="form-label fw-600">Deskripsi</label><textarea name="deskripsi" id="edit_desc" class="form-control" rows="3"></textarea></div>
          <div class="mb-3"><label class="form-label fw-600">Jadwal</label><input type="datetime-local" name="jadwal" id="edit_jadwal" class="form-control" required></div>
          <div class="row g-3">
            <div class="col"><label class="form-label fw-600">Kuota</label><input type="number" name="kuota" id="edit_kuota" class="form-control" min="1" required></div>
            <div class="col"><label class="form-label fw-600">Harga (Rp)</label><input type="number" name="harga" id="edit_harga" class="form-control" min="0" required></div>
          </div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-sm text-white" style="background:#1a7a4a;">Update</button></div>
      </form>
    </div>
  </div>
</div>

<script>
function editKelas(k) {
  document.getElementById('edit_id').value = k.id_kelas;
  document.getElementById('edit_nama').value = k.nama_kelas;
  document.getElementById('edit_desc').value = k.deskripsi;
  document.getElementById('edit_jadwal').value = k.jadwal ? k.jadwal.replace(' ','T').substring(0,16) : '';
  document.getElementById('edit_kuota').value = k.kuota;
  document.getElementById('edit_harga').value = k.harga;
}
</script>

<?php require_once 'includes/footer.php'; ?>
