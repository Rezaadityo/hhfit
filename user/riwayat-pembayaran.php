<?php
ob_start();
session_start();
if (!isset($_SESSION['user_id'])) { header("Location: ../auth/user/login.php"); exit; }
require_once '../config/database.php';
require_once '../config/helpers.php';

$id_member = $_SESSION['id_member'];
$userName  = $_SESSION['user_name'];
$id_user   = $_SESSION['user_id'];

// Auto-cancel expired
$koneksi->query("UPDATE booking b LEFT JOIN pembayaran p ON b.id_booking=p.id_booking SET b.status='cancel' WHERE b.status='booked' AND b.batas_bayar<NOW() AND (p.id_pembayaran IS NULL OR p.bukti_transfer IS NULL)");

// ── Proses Upload Bukti ──────────────────────────────────────
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['aksi']) && $_POST['aksi']==='bayar') {
    $id_booking = (int)($_POST['id_booking'] ?? 0);
    $metode     = trim($_POST['metode'] ?? '');
    $allowed    = ['Transfer Bank','QRIS','Cash'];

    if (!in_array($metode, $allowed)) {
        $_SESSION['pesan']='error|Metode tidak valid.';
        header("Location: riwayat-pembayaran.php"); exit;
    }

    // Validasi booking milik user ini
    $cek = $koneksi->prepare("SELECT b.id_booking, k.harga FROM booking b JOIN kelas k ON k.id_kelas=b.id_kelas WHERE b.id_booking=? AND b.id_member=? AND b.status='booked'");
    $cek->bind_param("ii",$id_booking,$id_member); $cek->execute();
    $bdata = $cek->get_result()->fetch_assoc(); $cek->close();
    if (!$bdata) { $_SESSION['pesan']='error|Booking tidak valid.'; header("Location: riwayat-pembayaran.php"); exit; }

    $bukti_path  = null;
    $new_status  = 'belum';

    // Upload bukti untuk Transfer/QRIS
    if (in_array($metode,['Transfer Bank','QRIS']) && !empty($_FILES['bukti']['name'])) {
        $up = upload_file($_FILES['bukti'], '../assets/uploads/bukti/', ['jpg','jpeg','png','pdf'], 2);
        if (!$up['ok']) { $_SESSION['pesan']='error|'.$up['msg']; header("Location: riwayat-pembayaran.php"); exit; }
        $bukti_path = $up['filename'];
        $new_status = 'menunggu_verifikasi';
    } elseif ($metode === 'Cash') {
        $new_status = 'belum';
    }

    $jumlah = $bdata['harga'];
    $tgl    = date('Y-m-d');

    // Cek sudah ada pembayaran atau belum
    $cekP = $koneksi->prepare("SELECT id_pembayaran, bukti_transfer FROM pembayaran WHERE id_booking=?");
    $cekP->bind_param("i",$id_booking); $cekP->execute();
    $existing = $cekP->get_result()->fetch_assoc(); $cekP->close();

    if ($existing) {
        // Jika ada bukti baru, update
        if ($bukti_path) {
            // Hapus bukti lama
            if ($existing['bukti_transfer']) delete_file('../assets/uploads/bukti/', $existing['bukti_transfer']);
            $upd = $koneksi->prepare("UPDATE pembayaran SET metode=?,jumlah=?,bukti_transfer=?,tanggal=?,status=? WHERE id_booking=? AND status IN ('belum','ditolak')");
            $upd->bind_param("sdsssi",$metode,$jumlah,$bukti_path,$tgl,$new_status,$id_booking); $upd->execute();
        } else {
            $upd = $koneksi->prepare("UPDATE pembayaran SET metode=?,jumlah=?,tanggal=?,status=? WHERE id_booking=? AND status IN ('belum','ditolak')");
            $upd->bind_param("sdssi",$metode,$jumlah,$tgl,$new_status,$id_booking); $upd->execute();
        }
    } else {
        $ins = $koneksi->prepare("INSERT INTO pembayaran (id_booking,metode,jumlah,bukti_transfer,tanggal,status) VALUES (?,?,?,?,?,?)");
        $ins->bind_param("isdsss",$id_booking,$metode,$jumlah,$bukti_path,$tgl,$new_status);
        $ins->execute();
    }

    // Notifikasi admin jika ada bukti baru
    if ($bukti_path) {
        push_notif($koneksi, null, null, '💳 Bukti Pembayaran Baru', "Member baru mengupload bukti pembayaran. Silakan verifikasi di panel admin.", 'info');
        $_SESSION['pesan'] = 'success|Bukti pembayaran berhasil dikirim! Menunggu verifikasi admin.';
    } elseif ($metode==='Cash') {
        $_SESSION['pesan'] = 'success|Metode Cash dipilih. Bayar langsung di HH-FIT!';
    } else {
        $_SESSION['pesan'] = 'success|Metode dipilih. Silakan upload bukti pembayaran.';
    }
    header("Location: riwayat-pembayaran.php"); exit;
}

// ── Data Booking ─────────────────────────────────────────────
$bookings = $koneksi->query("
    SELECT b.id_booking, b.status AS status_booking, b.tanggal_booking, b.batas_bayar,
           k.nama_kelas, k.jadwal, k.harga,
           p.id_pembayaran, p.metode, p.bukti_transfer, p.status AS status_bayar,
           p.tanggal AS tgl_bayar, p.alasan_tolak, p.verified_at
    FROM booking b
    JOIN kelas k ON k.id_kelas=b.id_kelas
    LEFT JOIN pembayaran p ON p.id_booking=b.id_booking
    WHERE b.id_member=$id_member
    ORDER BY b.tanggal_booking DESC
")->fetch_all(MYSQLI_ASSOC);

// ── Notifikasi user ──────────────────────────────────────────
$notifs = $koneksi->query("SELECT * FROM notifikasi WHERE id_user=$id_user AND is_read=0 ORDER BY created_at DESC LIMIT 5")->fetch_all(MYSQLI_ASSOC);
if ($notifs) $koneksi->query("UPDATE notifikasi SET is_read=1 WHERE id_user=$id_user AND is_read=0");
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8"/><meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>Riwayat Pembayaran — HH-FIT</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"/>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet"/>
  <link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet"/>
  <link rel="stylesheet" href="../assets/css/user-style.css"/>
  <style>
    .booking-card{background:var(--green-card);border:1px solid var(--border);border-radius:16px;margin-bottom:1rem;overflow:hidden;transition:.25s;}
    .booking-card:hover{border-color:rgba(201,168,76,.3);}
    .booking-head{background:rgba(201,168,76,.04);border-bottom:1px solid var(--border);padding:1rem 1.2rem;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:.5rem;}
    .booking-body{padding:1.2rem;}
    .info-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:.75rem;margin-bottom:.85rem;}
    .info-item label{font-size:.7rem;color:var(--text-muted);text-transform:uppercase;letter-spacing:.5px;font-weight:700;display:block;margin-bottom:3px;}
    .info-item span{font-size:.85rem;color:var(--text-main);font-weight:500;}
    .status-pill{display:inline-flex;align-items:center;gap:5px;padding:5px 12px;border-radius:20px;font-size:.74rem;font-weight:700;}
    .sp-lunas{background:rgba(129,199,132,.12);color:#81c784;border:1px solid rgba(129,199,132,.25);}
    .sp-menunggu{background:rgba(255,193,7,.12);color:#ffc107;border:1px solid rgba(255,193,7,.25);}
    .sp-ditolak{background:rgba(229,115,115,.12);color:#e57373;border:1px solid rgba(229,115,115,.25);}
    .sp-belum{background:rgba(158,158,158,.12);color:#9e9e9e;border:1px solid rgba(158,158,158,.2);}
    .sp-booked{background:rgba(100,181,246,.12);color:#64b5f6;border:1px solid rgba(100,181,246,.25);}
    .sp-cancel{background:rgba(158,158,158,.1);color:#9e9e9e;border:1px solid rgba(158,158,158,.15);}
    .alasan-box{background:rgba(229,115,115,.07);border:1px solid rgba(229,115,115,.2);border-radius:9px;padding:.65rem .9rem;font-size:.8rem;color:#e57373;margin-bottom:.75rem;}
    .metode-form{background:rgba(0,0,0,.2);border:1.5px dashed var(--border);border-radius:10px;padding:1.1rem;margin-top:.75rem;}
    .metode-options{display:flex;gap:.75rem;flex-wrap:wrap;margin-bottom:1rem;}
    .metode-btn{position:relative;}
    .metode-btn input[type="radio"]{position:absolute;opacity:0;width:0;}
    .metode-btn label{display:flex;align-items:center;gap:.5rem;padding:.6rem 1.1rem;border-radius:8px;border:2px solid var(--border);background:rgba(255,255,255,.03);font-size:.85rem;font-weight:600;cursor:pointer;transition:all .18s;color:var(--text-muted-light);}
    .metode-btn input[type="radio"]:checked+label{border-color:var(--gold);background:rgba(201,168,76,.1);color:var(--gold);}
    .bank-box{background:rgba(201,168,76,.06);border:1px solid rgba(201,168,76,.2);border-radius:10px;padding:.85rem 1rem;margin:.75rem 0;}
    .qris-box{background:rgba(124,58,237,.06);border:1px solid rgba(124,58,237,.3);border-radius:10px;padding:.85rem 1rem;margin:.75rem 0;}
    .upload-area{border:2px dashed rgba(201,168,76,.25);border-radius:10px;padding:1rem;text-align:center;display:none;margin-top:.75rem;cursor:pointer;transition:.2s;}
    .upload-area.show{display:block;}
    .upload-area:hover{border-color:var(--gold);background:rgba(201,168,76,.05);}
    .upload-label{cursor:pointer;display:flex;flex-direction:column;align-items:center;gap:6px;color:var(--text-muted);font-size:.82rem;}
    input[type="file"]{display:none;}
    .file-chosen{margin-top:6px;font-size:.78rem;color:var(--gold);}
    .notif-bar{border-radius:12px;padding:.75rem 1rem;margin-bottom:.75rem;font-size:.83rem;display:flex;align-items:flex-start;gap:.6rem;}
    .notif-success{background:rgba(129,199,132,.1);border:1px solid rgba(129,199,132,.2);color:#81c784;}
    .notif-danger{background:rgba(229,115,115,.1);border:1px solid rgba(229,115,115,.2);color:#e57373;}
    .notif-info{background:rgba(100,181,246,.1);border:1px solid rgba(100,181,246,.2);color:#64b5f6;}
    .toast-hhfit{position:fixed;top:80px;right:20px;z-index:9999;min-width:300px;border-radius:12px;padding:14px 18px;font-size:.88rem;animation:slideIn .3s ease;}
    .toast-success{background:#0f2415;border:1px solid rgba(129,199,132,.4);color:#81c784;}
    .toast-error{background:#1a0808;border:1px solid rgba(229,115,115,.4);color:#e57373;}
    @keyframes slideIn{from{transform:translateX(120%);opacity:0}to{transform:translateX(0);opacity:1}}
    .timer-badge{background:rgba(229,115,115,.08);border:1px solid rgba(229,115,115,.2);border-radius:8px;padding:.45rem .8rem;font-size:.75rem;color:#e57373;}
  </style>
</head>
<body>

<nav class="hhfit-navbar fixed-top px-4 d-flex align-items-center justify-content-between">
  <a href="index.php" class="navbar-brand d-flex align-items-center gap-2 text-decoration-none">
    <div class="brand-icon"><i class="bi bi-lightning-charge-fill"></i></div>
    <div><span class="brand-name">HH-FIT</span><span class="brand-sub d-block">FITNESS CENTER</span></div>
  </a>
  <div class="d-flex gap-2">
    <a href="booking.php" class="btn btn-gold btn-sm"><i class="bi bi-plus me-1"></i>Booking Baru</a>
    <a href="produk.php" class="btn btn-outline-gold btn-sm"><i class="bi bi-box-seam me-1"></i>Produk</a>
    <a href="../auth/user/logout.php" class="btn btn-sm" style="color:var(--danger);border:1px solid rgba(229,115,115,.3);border-radius:8px;font-size:.82rem;padding:.45rem 1rem;">Logout</a>
  </div>
</nav>

<?= render_toast() ?>

<div class="inner-page">
  <div class="page-header">
    <div class="container">
      <h1 class="page-title"><i class="bi bi-credit-card me-2"></i>Riwayat Pembayaran</h1>
      <p style="color:var(--text-muted);font-size:.82rem;margin:4px 0 0;">Halo <strong style="color:var(--gold);"><?=htmlspecialchars($userName)?></strong>! Kelola dan pantau status pembayaranmu.</p>
    </div>
  </div>

  <div class="container py-4">

    <!-- Notifikasi dari admin -->
    <?php foreach($notifs as $n):
      $ncls = 'notif-'.$n['tipe'];
      $icons = ['success'=>'check-circle-fill','danger'=>'x-circle-fill','warning'=>'exclamation-triangle-fill','info'=>'info-circle-fill'];
      $icon  = $icons[$n['tipe']] ?? 'info-circle-fill'; ?>
    <div class="notif-bar <?=$ncls?>">
      <i class="bi bi-<?=$icon?> mt-1 flex-shrink-0"></i>
      <div><strong><?=htmlspecialchars($n['judul'])?></strong><br><span style="font-size:.8rem;opacity:.85;"><?=htmlspecialchars($n['pesan'])?></span></div>
    </div>
    <?php endforeach; ?>

    <?php if(empty($bookings)): ?>
    <div class="content-card text-center py-5">
      <i class="bi bi-calendar-x" style="font-size:3rem;color:var(--text-muted);display:block;margin-bottom:1rem;"></i>
      <p style="color:var(--text-muted);">Belum ada booking.</p>
      <a href="booking.php" class="btn btn-gold mt-2"><i class="bi bi-calendar-plus me-2"></i>Booking Kelas Sekarang</a>
    </div>
    <?php else: ?>
    <?php foreach($bookings as $b): ?>
    <div class="booking-card">
      <div class="booking-head">
        <div>
          <strong style="color:var(--gold);"><?=htmlspecialchars($b['nama_kelas'])?></strong>
          <span style="color:var(--text-muted);font-size:.78rem;margin-left:8px;"><i class="bi bi-calendar3 me-1"></i><?=date('d M Y H:i',strtotime($b['jadwal']))?></span>
        </div>
        <div class="d-flex gap-2 align-items-center flex-wrap">
          <!-- Status booking -->
          <?php
          $sb = ['booked'=>['sp-booked','📅 Aktif'],'selesai'=>['sp-lunas','✔ Selesai'],'cancel'=>['sp-cancel','✘ Dibatalkan']];
          [$sc,$sl] = $sb[$b['status_booking']] ?? ['sp-belum',$b['status_booking']];
          echo "<span class='status-pill $sc'>$sl</span>";
          ?>
          <!-- Status bayar -->
          <?php
          $statusMap = [
            'diterima'            => ['sp-lunas',   '✔ Pembayaran Diterima'],
            'menunggu_verifikasi' => ['sp-menunggu','⏳ Menunggu Verifikasi'],
            'ditolak'             => ['sp-ditolak', '✘ Pembayaran Ditolak'],
            'belum'               => ['sp-belum',   '⚠ Belum Bayar'],
          ];
          if ($b['id_pembayaran']) {
            [$bc,$bl] = $statusMap[$b['status_bayar']] ?? ['sp-belum','—'];
            echo "<span class='status-pill $bc'>$bl</span>";
          }
          ?>
        </div>
      </div>
      <div class="booking-body">
        <div class="info-grid">
          <div class="info-item"><label>Harga</label><span style="color:var(--gold);font-weight:700;"><?=rupiah($b['harga'])?></span></div>
          <div class="info-item"><label>Tgl Booking</label><span><?=date('d M Y',strtotime($b['tanggal_booking']))?></span></div>
          <?php if($b['metode']): ?><div class="info-item"><label>Metode</label><span><?=['Transfer Bank'=>'💳 Transfer','QRIS'=>'📱 QRIS','Cash'=>'💵 Cash'][$b['metode']]??$b['metode']?></span></div><?php endif; ?>
          <?php if($b['verified_at']): ?><div class="info-item"><label>Diverifikasi</label><span><?=date('d M Y H:i',strtotime($b['verified_at']))?></span></div><?php endif; ?>
        </div>

        <!-- Alasan ditolak -->
        <?php if($b['status_bayar']==='ditolak' && $b['alasan_tolak']): ?>
        <div class="alasan-box">
          <i class="bi bi-exclamation-circle-fill me-2"></i>
          <strong>Alasan Penolakan:</strong> <?=htmlspecialchars($b['alasan_tolak'])?>
          <br><small>Silakan upload ulang bukti pembayaran yang benar.</small>
        </div>
        <?php endif; ?>

        <!-- Batas waktu bayar -->
        <?php if($b['status_booking']==='booked' && $b['batas_bayar'] && !in_array($b['status_bayar'],['diterima'])): ?>
        <div class="timer-badge mb-2 d-inline-flex align-items-center gap-2">
          <i class="bi bi-alarm"></i>
          Batas bayar: <strong><?=date('d M Y H:i',strtotime($b['batas_bayar']))?></strong>
        </div>
        <?php endif; ?>

        <!-- Bukti diterima -->
        <?php if($b['bukti_transfer'] && $b['status_bayar']==='diterima'): ?>
        <div class="mb-2">
          <a href="../assets/uploads/bukti/<?=htmlspecialchars($b['bukti_transfer'])?>" target="_blank" style="font-size:.8rem;color:#81c784;text-decoration:none;"><i class="bi bi-check-circle-fill me-1"></i>Bukti Terverifikasi — Klik untuk lihat</a>
        </div>
        <?php elseif($b['bukti_transfer'] && $b['status_bayar']==='menunggu_verifikasi'): ?>
        <div class="mb-2">
          <a href="../assets/uploads/bukti/<?=htmlspecialchars($b['bukti_transfer'])?>" target="_blank" style="font-size:.8rem;color:#ffc107;text-decoration:none;"><i class="bi bi-clock-history me-1"></i>Bukti dikirim, menunggu verifikasi admin</a>
        </div>
        <?php endif; ?>

        <!-- Form upload / pilih metode (hanya jika bisa bayar) -->
        <?php
        $bisa_upload = $b['status_booking']==='booked'
            && !in_array($b['status_bayar']??'',['diterima','menunggu_verifikasi']);
        ?>
        <?php if($bisa_upload): ?>
        <div class="metode-form">
          <p style="font-size:.8rem;color:var(--text-muted);margin-bottom:.75rem;font-weight:700;">
            <?=$b['status_bayar']==='ditolak'?'🔁 Upload ulang bukti pembayaran:':'💳 Pilih metode & upload bukti:'?>
          </p>
          <form method="POST" enctype="multipart/form-data" id="form_<?=$b['id_booking']?>">
            <input type="hidden" name="aksi" value="bayar">
            <input type="hidden" name="id_booking" value="<?=$b['id_booking']?>">

            <?php if($b['status_bayar']!=='ditolak'): ?>
            <div class="metode-options">
              <div class="metode-btn">
                <input type="radio" name="metode" id="tf_<?=$b['id_booking']?>" value="Transfer Bank" onchange="pilihMetode(<?=$b['id_booking']?>,'transfer')" required>
                <label for="tf_<?=$b['id_booking']?>">💳 Transfer Bank</label>
              </div>
              <div class="metode-btn">
                <input type="radio" name="metode" id="qr_<?=$b['id_booking']?>" value="QRIS" onchange="pilihMetode(<?=$b['id_booking']?>,'qris')">
                <label for="qr_<?=$b['id_booking']?>">📱 QRIS</label>
              </div>
              <div class="metode-btn">
                <input type="radio" name="metode" id="cs_<?=$b['id_booking']?>" value="Cash" onchange="pilihMetode(<?=$b['id_booking']?>,'cash')">
                <label for="cs_<?=$b['id_booking']?>">💵 Bayar di Tempat</label>
              </div>
            </div>
            <?php else: ?>
              <input type="hidden" name="metode" value="<?=htmlspecialchars($b['metode'])?>">
            <?php endif; ?>

            <!-- Info rekening -->
            <div class="bank-box" id="bank_<?=$b['id_booking']?>" style="<?=$b['status_bayar']==='ditolak'&&$b['metode']==='Transfer Bank'?'':'display:none;'?>">
              <div style="font-size:.7rem;color:var(--text-muted);font-weight:700;text-transform:uppercase;margin-bottom:4px;">Rekening BCA HH-FIT</div>
              <div style="font-size:1.1rem;font-weight:800;color:#64b5f6;">1234 567 890</div>
              <div style="font-size:.8rem;color:var(--text-muted-light);">a.n Rucci Nabil Pratama</div>
              <button type="button" onclick="navigator.clipboard.writeText('1234567890').then(()=>alert('✅ Disalin!'))" class="btn-gold-sm mt-2" style="font-size:.73rem;padding:.3rem .8rem;">📋 Salin Nomor</button>
            </div>

            <!-- QRIS -->
            <div class="qris-box" id="qris_<?=$b['id_booking']?>" style="<?=$b['status_bayar']==='ditolak'&&$b['metode']==='QRIS'?'':'display:none;'?>">
              <div style="font-size:.7rem;color:#a78bfa;font-weight:700;text-transform:uppercase;margin-bottom:6px;">Scan QRIS HH-FIT</div>
              <img src="../assets/uploads/qris/qris-hhfit.png" alt="QRIS" style="width:170px;height:170px;object-fit:contain;border:2px solid #e5e7eb;border-radius:8px;background:#fff;padding:6px;display:block;" onerror="this.style.display='none'">
              <div style="font-size:.75rem;color:var(--text-muted);margin-top:8px;">Upload screenshot bukti QRIS setelah bayar.</div>
            </div>

            <!-- Upload area -->
            <div class="upload-area <?=($b['status_bayar']==='ditolak'&&in_array($b['metode'],['Transfer Bank','QRIS']))?'show':''?>" id="upload_<?=$b['id_booking']?>" onclick="document.getElementById('bukti_<?=$b['id_booking']?>').click()">
              <label class="upload-label">
                <span style="font-size:2rem;">📁</span>
                <span id="upload_label_<?=$b['id_booking']?>">Upload bukti pembayaran</span>
                <span style="font-size:.72rem;">JPG, PNG, PDF · Maks 2MB</span>
              </label>
            </div>
            <input type="file" name="bukti" id="bukti_<?=$b['id_booking']?>" accept=".jpg,.jpeg,.png,.pdf" onchange="showFile(this,'fn_<?=$b['id_booking']?>')">
            <div id="fn_<?=$b['id_booking']?>" class="file-chosen"></div>

            <button type="submit" class="btn btn-gold btn-sm mt-2">
              <i class="bi bi-send me-1"></i><?=$b['status_bayar']==='ditolak'?'Kirim Ulang Bukti':'Simpan Pembayaran'?>
            </button>
          </form>
        </div>
        <?php endif; ?>
      </div>
    </div>
    <?php endforeach; ?>
    <?php endif; ?>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
function pilihMetode(id, metode) {
  const bank   = document.getElementById('bank_'+id);
  const qris   = document.getElementById('qris_'+id);
  const upload = document.getElementById('upload_'+id);
  const label  = document.getElementById('upload_label_'+id);
  bank.style.display='none'; qris.style.display='none'; upload.classList.remove('show');
  if (metode==='transfer') { bank.style.display='block'; upload.classList.add('show'); if(label)label.textContent='Upload bukti transfer'; }
  else if (metode==='qris'){ qris.style.display='block'; upload.classList.add('show'); if(label)label.textContent='Upload screenshot QRIS'; }
}
function showFile(input, id) {
  const el = document.getElementById(id);
  if(el) el.textContent = input.files[0] ? '📎 '+input.files[0].name : '';
}
</script>
<?php ob_end_flush(); ?>
</body>
</html>
