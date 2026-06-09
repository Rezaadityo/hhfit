<?php
/**
 * FIX: POST/GET handlers sebelum include header.php
 * agar tidak terjadi "headers already sent"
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

$upload_dir = '../assets/uploads/produk/';

// ── TAMBAH ──────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['aksi']??'')==='tambah') {
    $nama     = trim($_POST['nama_produk']??'');
    $kategori = trim($_POST['kategori_produk']??'');
    $desc     = trim($_POST['deskripsi']??'');
    $harga    = (float)($_POST['harga']??0);
    $stok     = (int)($_POST['stok']??0);
    $status   = in_array($_POST['status_produk']??'',['aktif','nonaktif']) ? $_POST['status_produk'] : 'aktif';
    $foto     = null;

    if (!$nama || !$kategori || $harga <= 0) { set_flash('danger','Nama, kategori, dan harga wajib diisi!'); header("Location: manage-produk.php"); exit; }

    if (!empty($_FILES['foto_produk']['name'])) {
        $up = upload_file($_FILES['foto_produk'], $upload_dir, ['jpg','jpeg','png','webp'], 5);
        if (!$up['ok']) { set_flash('danger', $up['msg']); header("Location: manage-produk.php"); exit; }
        $foto = $up['filename'];
    }

    $stmt = $koneksi->prepare("INSERT INTO produk (nama_produk,kategori_produk,deskripsi,harga,stok,foto_produk,status_produk) VALUES (?,?,?,?,?,?,?)");
    $stmt->bind_param("sssidss",$nama,$kategori,$desc,$harga,$stok,$foto,$status);
    $stmt->execute();
    set_flash('success','Produk berhasil ditambahkan!');
    header("Location: manage-produk.php"); exit;
}

// ── EDIT ────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['aksi']??'')==='edit') {
    $id       = (int)($_POST['id']??0);
    $nama     = trim($_POST['nama_produk']??'');
    $kategori = trim($_POST['kategori_produk']??'');
    $desc     = trim($_POST['deskripsi']??'');
    $harga    = (float)($_POST['harga']??0);
    $stok     = (int)($_POST['stok']??0);
    $status   = in_array($_POST['status_produk']??'',['aktif','nonaktif']) ? $_POST['status_produk'] : 'aktif';

    // Ambil foto lama
    $old = $koneksi->query("SELECT foto_produk FROM produk WHERE id=$id")->fetch_assoc();
    $foto = $old['foto_produk'];

    if (!empty($_FILES['foto_produk']['name'])) {
        $up = upload_file($_FILES['foto_produk'], $upload_dir, ['jpg','jpeg','png','webp'], 5);
        if (!$up['ok']) { set_flash('danger', $up['msg']); header("Location: manage-produk.php"); exit; }
        delete_file($upload_dir, $foto); // hapus foto lama
        $foto = $up['filename'];
    }

    $stmt = $koneksi->prepare("UPDATE produk SET nama_produk=?,kategori_produk=?,deskripsi=?,harga=?,stok=?,foto_produk=?,status_produk=? WHERE id=?");
    $stmt->bind_param("sssidssi",$nama,$kategori,$desc,$harga,$stok,$foto,$status,$id);
    $stmt->execute();
    set_flash('success','Produk berhasil diperbarui!');
    header("Location: manage-produk.php"); exit;
}

// ── HAPUS ────────────────────────────────────────────────────
if (isset($_GET['hapus'])) {
    $id  = (int)$_GET['hapus'];
    $old = $koneksi->query("SELECT foto_produk FROM produk WHERE id=$id")->fetch_assoc();
    if ($old) delete_file($upload_dir, $old['foto_produk']);
    $koneksi->query("DELETE FROM produk WHERE id=$id");
    set_flash('success','Produk berhasil dihapus.');
    header("Location: manage-produk.php"); exit;
}

// ── TOGGLE STATUS ────────────────────────────────────────────
if (isset($_GET['toggle'])) {
    $id  = (int)$_GET['toggle'];
    $koneksi->query("UPDATE produk SET status_produk = IF(status_produk='aktif','nonaktif','aktif') WHERE id=$id");
    set_flash('success','Status produk diperbarui.');
    header("Location: manage-produk.php"); exit;
}

ob_end_clean();
$page_title = 'Kelola Produk';
require_once 'includes/header.php';

// ── DATA ─────────────────────────────────────────────────────
$search   = trim($_GET['q'] ?? '');
$kategori = trim($_GET['kategori'] ?? '');
$sort     = $_GET['sort'] ?? 'terbaru';

$where_parts = [];
if ($search)   $where_parts[] = "(nama_produk LIKE '%".mysqli_real_escape_string($koneksi,$search)."%' OR deskripsi LIKE '%".mysqli_real_escape_string($koneksi,$search)."%')";
if ($kategori) $where_parts[] = "kategori_produk='".mysqli_real_escape_string($koneksi,$kategori)."'";
$where = $where_parts ? 'WHERE '.implode(' AND ',$where_parts) : '';

$order = match($sort) {
    'harga_asc'  => 'harga ASC',
    'harga_desc' => 'harga DESC',
    'stok_asc'   => 'stok ASC',
    default      => 'created_at DESC',
};

$produk_list = $koneksi->query("SELECT * FROM produk $where ORDER BY $order")->fetch_all(MYSQLI_ASSOC);
$kategori_list = $koneksi->query("SELECT DISTINCT kategori_produk FROM produk ORDER BY kategori_produk")->fetch_all(MYSQLI_ASSOC);

$stat_aktif    = $koneksi->query("SELECT COUNT(*) as c FROM produk WHERE status_produk='aktif'")->fetch_assoc()['c'];
$stat_nonaktif = $koneksi->query("SELECT COUNT(*) as c FROM produk WHERE status_produk='nonaktif'")->fetch_assoc()['c'];
$stat_habis    = $koneksi->query("SELECT COUNT(*) as c FROM produk WHERE stok=0")->fetch_assoc()['c'];
?>

<?= get_flash() ?>

<!-- Stats -->
<div class="row g-3 mb-4">
  <?php foreach([
    ['Total Produk',    count($produk_list)+$stat_nonaktif, 'box-seam',        '#0f766e','#ecfdf5'],
    ['Produk Aktif',    $stat_aktif,                         'check-circle',    '#16a34a','#dcfce7'],
    ['Nonaktif',        $stat_nonaktif,                      'eye-slash',       '#6b7280','#f3f4f6'],
    ['Stok Habis',      $stat_habis,                         'exclamation-triangle','#dc2626','#fef2f2'],
  ] as $s): ?>
  <div class="col-6 col-lg-3"><div class="card stat-card"><div class="card-body d-flex align-items-center gap-3 p-3">
    <div style="width:44px;height:44px;border-radius:12px;background:<?=$s[4]?>;display:flex;align-items:center;justify-content:center;">
      <i class="bi bi-<?=$s[2]?>" style="color:<?=$s[3]?>;font-size:1.3rem;"></i></div>
    <div><div style="font-size:.7rem;color:#6b7280;"><?=$s[0]?></div><div style="font-size:1.2rem;font-weight:800;"><?=$s[1]?></div></div>
  </div></div></div>
  <?php endforeach; ?>
</div>

<!-- Filter & Tambah -->
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
  <form class="d-flex gap-2 flex-wrap" method="GET">
    <input type="text" name="q" class="form-control form-control-sm" placeholder="Cari produk..." value="<?=htmlspecialchars($search)?>" style="width:200px;border-radius:9px;">
    <select name="kategori" class="form-select form-select-sm" style="width:160px;border-radius:9px;">
      <option value="">Semua Kategori</option>
      <?php foreach($kategori_list as $k): ?>
      <option value="<?=htmlspecialchars($k['kategori_produk'])?>" <?=$kategori===$k['kategori_produk']?'selected':''?>><?=htmlspecialchars($k['kategori_produk'])?></option>
      <?php endforeach; ?>
    </select>
    <select name="sort" class="form-select form-select-sm" style="width:150px;border-radius:9px;">
      <option value="terbaru" <?=$sort==='terbaru'?'selected':''?>>Terbaru</option>
      <option value="harga_asc" <?=$sort==='harga_asc'?'selected':''?>>Harga Terendah</option>
      <option value="harga_desc" <?=$sort==='harga_desc'?'selected':''?>>Harga Tertinggi</option>
      <option value="stok_asc" <?=$sort==='stok_asc'?'selected':''?>>Stok Terkecil</option>
    </select>
    <button type="submit" class="btn btn-sm text-white" style="background:#1a7a4a;border-radius:9px;"><i class="bi bi-search"></i></button>
    <?php if($search||$kategori||$sort!=='terbaru'): ?><a href="manage-produk.php" class="btn btn-sm btn-secondary border-radius:9px;">Reset</a><?php endif; ?>
  </form>
  <button class="btn btn-sm text-white" style="background:#1a7a4a;border-radius:9px;" data-bs-toggle="modal" data-bs-target="#modalTambah">
    <i class="bi bi-plus-lg me-1"></i>Tambah Produk
  </button>
</div>

<!-- Tabel Produk -->
<div class="card border-0" style="border-radius:14px;box-shadow:0 2px 12px rgba(0,0,0,.08);">
<div class="card-body p-0"><div class="table-responsive">
<table class="table table-hover align-middle mb-0">
  <thead style="background:#f9fafb;"><tr>
    <th class="px-4 py-3">#</th><th>Produk</th><th>Kategori</th><th>Harga</th><th>Stok</th><th>Status</th><th>Aksi</th>
  </tr></thead>
  <tbody>
  <?php if(empty($produk_list)): ?>
  <tr><td colspan="7" class="text-center py-5">
    <i class="bi bi-box-seam" style="font-size:2.5rem;color:#d1d5db;display:block;margin-bottom:.75rem;"></i>
    <span class="text-muted">Belum ada produk<?=$search?' dengan kata "'.$search.'"':''?></span>
  </td></tr>
  <?php endif; ?>
  <?php foreach($produk_list as $i=>$p): ?>
  <tr>
    <td class="px-4 text-muted" style="font-size:.75rem;"><?=$i+1?></td>
    <td>
      <div class="d-flex align-items-center gap-3">
        <?php if($p['foto_produk'] && file_exists($upload_dir.$p['foto_produk'])): ?>
        <img src="../assets/uploads/produk/<?=htmlspecialchars($p['foto_produk'])?>" class="img-produk-thumb" alt="">
        <?php else: ?>
        <div class="img-produk-thumb d-flex align-items-center justify-content-center" style="background:#f3f4f6;color:#9ca3af;"><i class="bi bi-image"></i></div>
        <?php endif; ?>
        <div>
          <strong style="font-size:.88rem;"><?=htmlspecialchars($p['nama_produk'])?></strong>
          <div style="font-size:.73rem;color:#6b7280;"><?=htmlspecialchars(mb_substr($p['deskripsi']??'',0,55))?><?=strlen($p['deskripsi']??'')>55?'...':''?></div>
        </div>
      </div>
    </td>
    <td><span class="badge" style="background:#eff6ff;color:#1d4ed8;border-radius:6px;"><?=htmlspecialchars($p['kategori_produk'])?></span></td>
    <td><strong><?=rupiah($p['harga'])?></strong></td>
    <td>
      <?php if($p['stok']==0): ?>
        <span class="badge" style="background:#fee2e2;color:#991b1b;">Habis</span>
      <?php elseif($p['stok']<=5): ?>
        <span class="badge" style="background:#fef3c7;color:#92400e;"><?=$p['stok']?> (Hampir habis)</span>
      <?php else: ?>
        <span style="font-size:.85rem;font-weight:600;"><?=$p['stok']?></span>
      <?php endif; ?>
    </td>
    <td>
      <a href="?toggle=<?=$p['id']?>" class="badge text-decoration-none" style="background:<?=$p['status_produk']==='aktif'?'#d1fae5':'#f3f4f6'?>;color:<?=$p['status_produk']==='aktif'?'#065f46':'#6b7280'?>;cursor:pointer;" onclick="return confirm('Ubah status produk ini?')">
        <?=$p['status_produk']==='aktif'?'● Aktif':'○ Nonaktif'?>
      </a>
    </td>
    <td>
      <button class="btn btn-sm me-1" style="background:#eff6ff;color:#2563eb;border-radius:7px;" onclick="editProduk(<?=htmlspecialchars(json_encode($p))?>, '<?=$p['foto_produk']?'../assets/uploads/produk/'.htmlspecialchars($p['foto_produk']):''?>')" data-bs-toggle="modal" data-bs-target="#modalEdit">
        <i class="bi bi-pencil"></i>
      </button>
      <a href="?hapus=<?=$p['id']?>" class="btn btn-sm" style="background:#fee2e2;color:#dc2626;border-radius:7px;" onclick="return confirm('Hapus produk ini? Foto juga akan dihapus.')">
        <i class="bi bi-trash"></i>
      </a>
    </td>
  </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div></div></div>

<!-- ── Modal Tambah ── -->
<div class="modal fade" id="modalTambah" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <div class="modal-content" style="border-radius:16px;">
      <div class="modal-header border-0"><h5 class="modal-title fw-bold">Tambah Produk Baru</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <form method="POST" enctype="multipart/form-data">
        <input type="hidden" name="aksi" value="tambah">
        <div class="modal-body">
          <div class="row g-3">
            <div class="col-md-8">
              <label class="form-label fw-600">Nama Produk *</label>
              <input type="text" name="nama_produk" class="form-control" required maxlength="200">
            </div>
            <div class="col-md-4">
              <label class="form-label fw-600">Kategori *</label>
              <input type="text" name="kategori_produk" class="form-control" required list="kategori-list" maxlength="100">
              <datalist id="kategori-list">
                <?php foreach($kategori_list as $k): ?>
                <option value="<?=htmlspecialchars($k['kategori_produk'])?>">
                <?php endforeach; ?>
              </datalist>
            </div>
            <div class="col-12">
              <label class="form-label fw-600">Deskripsi</label>
              <textarea name="deskripsi" class="form-control" rows="3" placeholder="Deskripsi produk..."></textarea>
            </div>
            <div class="col-md-4">
              <label class="form-label fw-600">Harga (Rp) *</label>
              <input type="number" name="harga" class="form-control" min="0" required>
            </div>
            <div class="col-md-4">
              <label class="form-label fw-600">Stok</label>
              <input type="number" name="stok" class="form-control" min="0" value="0">
            </div>
            <div class="col-md-4">
              <label class="form-label fw-600">Status</label>
              <select name="status_produk" class="form-select">
                <option value="aktif">Aktif</option>
                <option value="nonaktif">Nonaktif</option>
              </select>
            </div>
            <div class="col-12">
              <label class="form-label fw-600">Foto Produk</label>
              <input type="file" name="foto_produk" class="form-control" accept=".jpg,.jpeg,.png,.webp" onchange="previewFoto(this,'prevTambah')">
              <div class="form-text">JPG, JPEG, PNG, WEBP · Maks 5MB</div>
              <img id="prevTambah" src="" alt="" style="display:none;max-width:160px;border-radius:8px;margin-top:8px;border:1px solid #e5e7eb;">
            </div>
          </div>
        </div>
        <div class="modal-footer border-0">
          <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn btn-sm text-white" style="background:#1a7a4a;border-radius:8px;"><i class="bi bi-save me-1"></i>Simpan Produk</button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- ── Modal Edit ── -->
<div class="modal fade" id="modalEdit" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <div class="modal-content" style="border-radius:16px;">
      <div class="modal-header border-0"><h5 class="modal-title fw-bold">Edit Produk</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <form method="POST" enctype="multipart/form-data">
        <input type="hidden" name="aksi" value="edit">
        <input type="hidden" name="id" id="edit_id">
        <div class="modal-body">
          <div class="row g-3">
            <div class="col-md-8">
              <label class="form-label fw-600">Nama Produk *</label>
              <input type="text" name="nama_produk" id="edit_nama" class="form-control" required maxlength="200">
            </div>
            <div class="col-md-4">
              <label class="form-label fw-600">Kategori *</label>
              <input type="text" name="kategori_produk" id="edit_kategori" class="form-control" required list="kategori-list" maxlength="100">
            </div>
            <div class="col-12">
              <label class="form-label fw-600">Deskripsi</label>
              <textarea name="deskripsi" id="edit_desc" class="form-control" rows="3"></textarea>
            </div>
            <div class="col-md-4">
              <label class="form-label fw-600">Harga (Rp) *</label>
              <input type="number" name="harga" id="edit_harga" class="form-control" min="0" required>
            </div>
            <div class="col-md-4">
              <label class="form-label fw-600">Stok</label>
              <input type="number" name="stok" id="edit_stok" class="form-control" min="0">
            </div>
            <div class="col-md-4">
              <label class="form-label fw-600">Status</label>
              <select name="status_produk" id="edit_status" class="form-select">
                <option value="aktif">Aktif</option>
                <option value="nonaktif">Nonaktif</option>
              </select>
            </div>
            <div class="col-12">
              <label class="form-label fw-600">Ganti Foto (opsional)</label>
              <input type="file" name="foto_produk" class="form-control" accept=".jpg,.jpeg,.png,.webp" onchange="previewFoto(this,'prevEdit')">
              <div class="form-text">Biarkan kosong untuk tetap menggunakan foto lama.</div>
              <img id="prevEdit" src="" alt="" style="max-width:160px;border-radius:8px;margin-top:8px;border:1px solid #e5e7eb;">
            </div>
          </div>
        </div>
        <div class="modal-footer border-0">
          <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn btn-sm text-white" style="background:#1a7a4a;border-radius:8px;"><i class="bi bi-save me-1"></i>Update Produk</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script>
function previewFoto(input, previewId) {
  const prev = document.getElementById(previewId);
  if (input.files && input.files[0]) {
    const reader = new FileReader();
    reader.onload = e => { prev.src = e.target.result; prev.style.display = 'block'; };
    reader.readAsDataURL(input.files[0]);
  }
}

function editProduk(p, fotoUrl) {
  document.getElementById('edit_id').value      = p.id;
  document.getElementById('edit_nama').value    = p.nama_produk;
  document.getElementById('edit_kategori').value= p.kategori_produk;
  document.getElementById('edit_desc').value    = p.deskripsi || '';
  document.getElementById('edit_harga').value   = p.harga;
  document.getElementById('edit_stok').value    = p.stok;
  document.getElementById('edit_status').value  = p.status_produk;
  const prev = document.getElementById('prevEdit');
  if (fotoUrl) { prev.src = fotoUrl; prev.style.display = 'block'; }
  else { prev.src = ''; prev.style.display = 'none'; }
}
</script>

<?php require_once 'includes/footer.php'; ?>
