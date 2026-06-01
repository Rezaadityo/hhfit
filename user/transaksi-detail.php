<?php
ob_start();
session_start();
if (!isset($_SESSION['user_id'])) { header("Location: ../auth/user/login.php"); exit; }
require_once '../config/database.php';
require_once '../config/helpers.php';

$id_user   = (int)$_SESSION['user_id'];
$id_member = (int)($_SESSION['id_member'] ?? 0);
$id_trx    = (int)($_GET['id'] ?? 0);

if (!$id_trx) { header("Location: riwayat-transaksi.php"); exit; }

// Validasi transaksi milik user ini
$trx = $koneksi->query("
    SELECT t.*, m.id_user FROM transaksi t
    JOIN member m ON m.id_member = t.id_member
    WHERE t.id_transaksi = $id_trx AND m.id_user = $id_user
")->fetch_assoc();

if (!$trx) { header("Location: riwayat-transaksi.php"); exit; }

// ── Upload Bukti Bayar ───────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'upload_bukti') {
    if (!in_array($trx['status'], ['pending','ditolak'])) {
        $_SESSION['pesan'] = "error|Status pesanan tidak mengizinkan upload bukti.";
    } elseif (empty($_FILES['bukti_bayar']['name'])) {
        $_SESSION['pesan'] = "error|Pilih file bukti pembayaran terlebih dahulu.";
    } else {
        $up = upload_file($_FILES['bukti_bayar'], '../assets/uploads/bukti/', ['jpg','jpeg','png','pdf'], 5);
        if (!$up['ok']) {
            $_SESSION['pesan'] = "error|{$up['msg']}";
        } else {
            // Hapus bukti lama jika ada
            if ($trx['bukti_bayar']) delete_file('../assets/uploads/bukti/', $trx['bukti_bayar']);
            $filename = $up['filename'];
            $stmt = $koneksi->prepare("UPDATE transaksi SET bukti_bayar=?, status='menunggu_verifikasi', updated_at=NOW() WHERE id_transaksi=?");
            $stmt->bind_param("si", $filename, $id_trx);
            $stmt->execute();
            push_notif($koneksi, null, null, '💳 Bukti Baru', "Pesanan #{$trx['kode_transaksi']} telah upload bukti bayar.", 'info');
            $_SESSION['pesan'] = "success|Bukti pembayaran berhasil dikirim! Menunggu verifikasi admin.";
        }
    }
    ob_end_clean();
    header("Location: transaksi-detail.php?id=$id_trx");
    exit;
}

// Refresh data transaksi
$trx = $koneksi->query("SELECT * FROM transaksi WHERE id_transaksi=$id_trx")->fetch_assoc();
$items = $koneksi->query("SELECT * FROM detail_transaksi WHERE id_transaksi=$id_trx")->fetch_all(MYSQLI_ASSOC);

$status_map = [
    'pending'              => ['⏳', 'Menunggu Pembayaran',  'sp-belum'],
    'menunggu_verifikasi'  => ['🔍', 'Menunggu Verifikasi',  'sp-menunggu'],
    'diterima'             => ['✅', 'Pembayaran Diterima',   'sp-lunas'],
    'ditolak'              => ['❌', 'Pembayaran Ditolak',    'sp-ditolak'],
];
[$sicon, $slabel, $scls] = $status_map[$trx['status']] ?? ['❓', $trx['status'], 'sp-belum'];
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8"/>
  <link rel="icon" type="image/png" href="../assets/img/favicon.png"/><meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>Detail Pesanan — HH-FIT</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"/>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet"/>
  <link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet"/>
  <link rel="stylesheet" href="../assets/css/user-style.css"/>
  <style>
    .detail-card{background:var(--green-card);border:1px solid var(--border);border-radius:16px;padding:1.4rem;margin-bottom:1rem;}
    .status-step{display:flex;align-items:flex-start;gap:1rem;padding:.75rem 0;position:relative;}
    .step-icon{width:36px;height:36px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:.9rem;flex-shrink:0;}
    .step-active{background:rgba(201,168,76,.2);border:2px solid var(--gold);}
    .step-done{background:rgba(129,199,132,.15);border:2px solid #81c784;}
    .step-next{background:rgba(255,255,255,.04);border:2px solid var(--border);}
    .sp-belum{background:rgba(158,158,158,.1);color:#9e9e9e;border:1px solid rgba(158,158,158,.2);}
    .sp-menunggu{background:rgba(255,193,7,.1);color:#ffc107;border:1px solid rgba(255,193,7,.25);}
    .sp-lunas{background:rgba(129,199,132,.1);color:#81c784;border:1px solid rgba(129,199,132,.25);}
    .sp-ditolak{background:rgba(229,115,115,.1);color:#e57373;border:1px solid rgba(229,115,115,.25);}
    .status-pill{display:inline-flex;align-items:center;gap:5px;padding:5px 14px;border-radius:20px;font-size:.78rem;font-weight:700;}
    .upload-zone{border:2px dashed rgba(201,168,76,.3);border-radius:12px;padding:1.5rem;text-align:center;cursor:pointer;transition:.2s;}
    .upload-zone:hover{border-color:var(--gold);background:rgba(201,168,76,.04);}
    .alasan-box{background:rgba(229,115,115,.07);border:1px solid rgba(229,115,115,.2);border-radius:10px;padding:.75rem 1rem;font-size:.83rem;color:#e57373;margin-bottom:1rem;}
    input[type="file"]{display:none;}
    .toast-hhfit{position:fixed;top:80px;right:20px;z-index:9999;min-width:300px;border-radius:12px;padding:14px 18px;font-size:.88rem;animation:slideIn .3s ease;}
    .toast-success{background:#0f2415;border:1px solid rgba(129,199,132,.4);color:#81c784;}
    .toast-error{background:#1a0808;border:1px solid rgba(229,115,115,.4);color:#e57373;}
    @keyframes slideIn{from{transform:translateX(120%);opacity:0}to{transform:translateX(0);opacity:1}}
  </style>
</head>
<body>

<nav class="hhfit-navbar fixed-top px-4 d-flex align-items-center justify-content-between">
  <a href="index.php" class="navbar-brand d-flex align-items-center gap-2 text-decoration-none">
    <img src="../assets/img/logo-hhfit.png" alt="HH-FIT" class="logo-img" onerror="this.style.display='none'">
  </a>
  <div class="d-flex gap-2">
    <a href="riwayat-transaksi.php" class="btn btn-outline-gold btn-sm"><i class="bi bi-list-ul me-1"></i>Semua Pesanan</a>
    <a href="../auth/user/logout.php" class="btn btn-sm" style="color:var(--danger);border:1px solid rgba(229,115,115,.3);border-radius:8px;font-size:.82rem;padding:.45rem 1rem;">Logout</a>
  </div>
</nav>

<?= render_toast() ?>

<div class="inner-page">
  <div class="page-header">
    <div class="container">
      <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
        <div>
          <h1 class="page-title"><i class="bi bi-receipt me-2"></i>Detail Pesanan</h1>
          <p style="color:var(--text-muted);font-size:.82rem;margin:4px 0 0;">
            Kode: <strong style="color:var(--gold);"><?=htmlspecialchars($trx['kode_transaksi'])?></strong>
            &nbsp;·&nbsp; <?=date('d M Y H:i',strtotime($trx['created_at']))?>
          </p>
        </div>
        <span class="status-pill <?=$scls?>"><?=$sicon?> <?=$slabel?></span>
      </div>
    </div>
  </div>

  <div class="container py-4">
    <div class="row g-4">

      <!-- Kiri: Item & Timeline -->
      <div class="col-lg-7">

        <!-- Alasan ditolak -->
        <?php if($trx['status']==='ditolak' && $trx['alasan_tolak']): ?>
        <div class="alasan-box">
          <i class="bi bi-x-circle-fill me-2"></i>
          <strong>Pembayaran Ditolak.</strong> Alasan: <?=htmlspecialchars($trx['alasan_tolak'])?>
          <br><small>Silakan upload ulang bukti pembayaran yang benar di bawah.</small>
        </div>
        <?php endif; ?>

        <!-- Item Pesanan -->
        <div class="detail-card">
          <h6 style="font-weight:700;color:var(--gold);margin-bottom:1rem;"><i class="bi bi-box-seam me-2"></i>Item Pesanan</h6>
          <?php foreach($items as $it): ?>
          <div class="d-flex justify-content-between align-items-center py-2" style="border-bottom:1px solid var(--border);">
            <div>
              <div style="font-weight:600;font-size:.88rem;"><?=htmlspecialchars($it['nama_produk'])?></div>
              <div style="font-size:.75rem;color:var(--text-muted);"><?=rupiah($it['harga_satuan'])?> × <?=$it['qty']?></div>
            </div>
            <strong style="color:var(--gold);"><?=rupiah($it['subtotal'])?></strong>
          </div>
          <?php endforeach; ?>
          <div class="d-flex justify-content-between align-items-center pt-2" style="font-size:1rem;font-weight:800;">
            <span style="color:var(--text-muted);">Total</span>
            <span style="color:var(--gold);"><?=rupiah($trx['total_harga'])?></span>
          </div>
        </div>

        <!-- Info Pembayaran -->
        <div class="detail-card">
          <h6 style="font-weight:700;margin-bottom:.75rem;font-size:.9rem;"><i class="bi bi-credit-card me-2 text-gold"></i>Info Pembayaran</h6>
          <div style="display:grid;grid-template-columns:1fr 1fr;gap:.75rem;">
            <div><div style="font-size:.7rem;color:var(--text-muted);text-transform:uppercase;font-weight:700;">Metode</div>
                 <div style="font-weight:600;"><?=['Transfer Bank'=>'💳 Transfer Bank','QRIS'=>'📱 QRIS','Cash'=>'💵 Cash'][$trx['metode_bayar']]??$trx['metode_bayar']?></div></div>
            <div><div style="font-size:.7rem;color:var(--text-muted);text-transform:uppercase;font-weight:700;">Status</div>
                 <div><span class="status-pill <?=$scls?>" style="font-size:.72rem;"><?=$sicon?> <?=$slabel?></span></div></div>
            <?php if($trx['catatan']): ?>
            <div class="col-2"><div style="font-size:.7rem;color:var(--text-muted);text-transform:uppercase;font-weight:700;">Catatan</div>
                 <div style="font-size:.83rem;"><?=htmlspecialchars($trx['catatan'])?></div></div>
            <?php endif; ?>
          </div>
          <?php if($trx['bukti_bayar']): ?>
          <div class="mt-2">
            <a href="../assets/uploads/bukti/<?=htmlspecialchars($trx['bukti_bayar'])?>" target="_blank"
               style="font-size:.82rem;color:var(--gold);text-decoration:none;">
              <i class="bi bi-file-earmark-image me-1"></i>Lihat Bukti Pembayaran
            </a>
          </div>
          <?php endif; ?>
        </div>

        <!-- Timeline Status -->
        <div class="detail-card">
          <h6 style="font-weight:700;margin-bottom:1rem;font-size:.9rem;"><i class="bi bi-clock-history me-2 text-gold"></i>Status Pesanan</h6>
          <?php
          $steps = [
            ['pending',              '🛒', 'Pesanan Dibuat',        'Pesanan kamu berhasil dibuat.'],
            ['menunggu_verifikasi',  '📤', 'Bukti Dikirim',         'Bukti pembayaran sedang diverifikasi admin.'],
            ['diterima',             '✅', 'Pembayaran Diterima',   'Admin telah memverifikasi pembayaranmu.'],
          ];
          $order = ['pending','menunggu_verifikasi','diterima','ditolak'];
          $cur   = array_search($trx['status'], $order);
          foreach ($steps as $step):
            $idx   = array_search($step[0], $order);
            $done  = ($trx['status']==='diterima' && $idx <= $cur) || $step[0]===$trx['status'] || ($trx['status']!=='ditolak' && $idx<$cur);
            $active= $step[0]===$trx['status'];
            $cls   = $active ? 'step-active' : ($done ? 'step-done' : 'step-next');
          ?>
          <div class="status-step">
            <div class="step-icon <?=$cls?>"><?=$step[1]?></div>
            <div>
              <div style="font-weight:700;font-size:.88rem;color:<?=$active?'var(--gold)':($done?'#81c784':'var(--text-muted)')?>;"><?=$step[2]?></div>
              <div style="font-size:.75rem;color:var(--text-muted);"><?=$step[3]?></div>
            </div>
          </div>
          <?php endforeach; ?>
          <?php if($trx['status']==='ditolak'): ?>
          <div class="status-step">
            <div class="step-icon" style="background:rgba(229,115,115,.15);border:2px solid #e57373;">❌</div>
            <div>
              <div style="font-weight:700;font-size:.88rem;color:#e57373;">Pembayaran Ditolak</div>
              <div style="font-size:.75rem;color:var(--text-muted);">Silakan upload ulang bukti yang benar.</div>
            </div>
          </div>
          <?php endif; ?>
        </div>

      </div>

      <!-- Kanan: Upload Bukti -->
      <div class="col-lg-5">
        <?php if(in_array($trx['status'], ['pending','ditolak'])): ?>
        <div class="detail-card">
          <h6 style="font-weight:700;color:var(--gold);margin-bottom:1rem;"><i class="bi bi-upload me-2"></i>
            <?=$trx['status']==='ditolak'?'Upload Ulang Bukti':'Upload Bukti Pembayaran'?>
          </h6>

          <?php if($trx['metode_bayar']==='Transfer Bank'): ?>
          <div style="background:rgba(100,181,246,.06);border:1px solid rgba(100,181,246,.2);border-radius:10px;padding:.85rem 1rem;margin-bottom:1rem;">
            <div style="font-size:.7rem;color:#64b5f6;font-weight:700;text-transform:uppercase;margin-bottom:4px;">Rekening BCA HH-FIT</div>
            <div style="font-size:1.1rem;font-weight:800;color:#64b5f6;">1234 567 890</div>
            <div style="font-size:.8rem;">a.n Rucci Nabil Pratama</div>
          </div>
          <?php elseif($trx['metode_bayar']==='QRIS'): ?>
          <div class="qris-payment-box mb-3">
            <img src="../assets/uploads/qris/qris-hhfit.jpg" alt="QRIS HH-FIT"
                 onerror="this.outerHTML='<div style=&quot;padding:1rem;text-align:center;color:#9ca3af;font-size:.8rem;&quot;>⚠ Gambar QRIS tidak ditemukan</div>'">
            <div class="qris-merchant-name">HH-FIT Fitness Center</div>
            <div style="font-size:.73rem;color:#6b7280;">Total: <strong style="color:#1a7a4a;"><?=rupiah($trx['total_harga'])?></strong></div>
          </div>
          <?php else: ?>
          <div style="background:rgba(129,199,132,.06);border:1px solid rgba(129,199,132,.2);border-radius:10px;padding:.85rem 1rem;margin-bottom:1rem;font-size:.83rem;color:#81c784;">
            <i class="bi bi-info-circle me-2"></i>Bayar langsung di HH-FIT. Total: <strong><?=rupiah($trx['total_harga'])?></strong>
          </div>
          <?php endif; ?>

          <form method="POST" enctype="multipart/form-data">
            <input type="hidden" name="aksi" value="upload_bukti">
            <div class="upload-zone" id="uploadZone" onclick="document.getElementById('fileBukti').click()">
              <i class="bi bi-cloud-upload" style="font-size:2.5rem;color:var(--gold);display:block;margin-bottom:.5rem;"></i>
              <div id="uploadLabel" style="font-size:.85rem;color:var(--text-muted);">Klik untuk pilih file bukti</div>
              <div style="font-size:.72rem;color:var(--text-muted);margin-top:4px;">JPG, PNG, PDF · Maks 5MB</div>
            </div>
            <input type="file" name="bukti_bayar" id="fileBukti" accept=".jpg,.jpeg,.png,.pdf" onchange="previewFile(this)">
            <div id="previewWrap" style="display:none;margin:.75rem 0;">
              <img id="previewImg" src="" alt="" style="max-width:100%;border-radius:8px;border:1px solid var(--border);">
            </div>
            <button type="submit" class="btn btn-gold w-100 mt-2" id="btnUpload" disabled>
              <i class="bi bi-send me-2"></i>Kirim Bukti Pembayaran
            </button>
          </form>
        </div>

        <?php elseif($trx['status']==='menunggu_verifikasi'): ?>
        <div class="detail-card text-center py-4">
          <div style="font-size:3rem;margin-bottom:1rem;">🔍</div>
          <h6 style="font-weight:700;color:#ffc107;">Sedang Diverifikasi</h6>
          <p style="font-size:.83rem;color:var(--text-muted);">Bukti pembayaranmu sedang diperiksa oleh admin. Biasanya selesai dalam 1×24 jam.</p>
          <a href="../assets/uploads/bukti/<?=htmlspecialchars($trx['bukti_bayar'])?>" target="_blank" class="btn btn-outline-gold btn-sm">
            <i class="bi bi-eye me-1"></i>Lihat Bukti yang Dikirim
          </a>
        </div>

        <?php elseif($trx['status']==='diterima'): ?>
        <div class="detail-card text-center py-4">
          <div style="font-size:3rem;margin-bottom:1rem;">🎉</div>
          <h6 style="font-weight:700;color:#81c784;">Pembayaran Diterima!</h6>
          <p style="font-size:.83rem;color:var(--text-muted);">Pesananmu telah dikonfirmasi. Terima kasih sudah berbelanja di HH-FIT!</p>
          <p style="font-size:.78rem;color:var(--text-muted);">Diverifikasi: <?=date('d M Y H:i',strtotime($trx['verified_at']))?></p>
          <a href="produk.php" class="btn btn-gold btn-sm mt-1"><i class="bi bi-box-seam me-1"></i>Belanja Lagi</a>
        </div>
        <?php endif; ?>

        <!-- Ringkasan harga -->
        <div class="detail-card">
          <div class="d-flex justify-content-between mb-2" style="font-size:.85rem;">
            <span style="color:var(--text-muted);">Subtotal (<?=count($items)?> produk)</span>
            <span><?=rupiah($trx['total_harga'])?></span>
          </div>
          <div class="d-flex justify-content-between" style="font-size:1rem;font-weight:800;color:var(--gold);">
            <span>Total Bayar</span>
            <span><?=rupiah($trx['total_harga'])?></span>
          </div>
        </div>
      </div>

    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="../assets/js/hhfit.js"></script>
<script>
function previewFile(input) {
  const btn   = document.getElementById('btnUpload');
  const label = document.getElementById('uploadLabel');
  const prev  = document.getElementById('previewWrap');
  const img   = document.getElementById('previewImg');
  if (!input.files[0]) return;
  label.textContent = '📎 ' + input.files[0].name;
  btn.disabled = false;
  if (input.files[0].type.startsWith('image/')) {
    const reader = new FileReader();
    reader.onload = e => { img.src = e.target.result; prev.style.display = 'block'; };
    reader.readAsDataURL(input.files[0]);
  } else {
    prev.style.display = 'none';
  }
}
</script>
<?php ob_end_flush(); ?>
</body>
</html>
