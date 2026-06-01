<?php
ob_start();
session_start();
if (!isset($_SESSION['user_id'])) { header("Location: ../auth/user/login.php"); exit; }
require_once '../config/database.php';

$id_member = $_SESSION['id_member'];
$userName  = $_SESSION['user_name'];

// Kirim konsultasi
if ($_SERVER['REQUEST_METHOD']==='POST') {
    $subjek = trim($_POST['subjek'] ?? '');
    $pesan  = trim($_POST['pesan'] ?? '');
    if ($pesan) {
        $stmt = $koneksi->prepare("INSERT INTO konsultasi (id_member,subjek,pesan,status) VALUES (?,?,?,'pending')");
        $stmt->bind_param("iss",$id_member,$subjek,$pesan); $stmt->execute();
        $_SESSION['pesan']='success|Konsultasi berhasil dikirim! Admin akan membalas segera.';
    }
    header("Location: konsultasi.php"); exit;
}

$list = $koneksi->query("
    SELECT * FROM konsultasi WHERE id_member=$id_member ORDER BY created_at DESC
")->fetch_all(MYSQLI_ASSOC);

$pesan = '';
if (isset($_SESSION['pesan'])) { $pesan=$_SESSION['pesan']; unset($_SESSION['pesan']); }
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8"/>
  <link rel="icon" type="image/png" href="../assets/img/favicon.png"/><meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>Konsultasi — HH-FIT</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"/>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet"/>
  <link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet"/>
  <link rel="stylesheet" href="../assets/css/user-style.css"/>
  <style>
    .chat-card { background:var(--green-card); border:1px solid var(--border); border-radius:14px; margin-bottom:1rem; overflow:hidden; }
    .chat-head { padding:.85rem 1.2rem; border-bottom:1px solid var(--border); display:flex; justify-content:space-between; align-items:center; }
    .chat-body { padding:1rem 1.2rem; }
    .bubble-user { background:rgba(201,168,76,.1); border:1px solid rgba(201,168,76,.2); border-radius:12px 12px 4px 12px; padding:.75rem 1rem; font-size:.85rem; margin-bottom:.75rem; }
    .bubble-admin { background:rgba(26,122,74,.15); border:1px solid rgba(26,122,74,.3); border-radius:12px 12px 12px 4px; padding:.75rem 1rem; font-size:.85rem; }
    .pill-pending  { background:rgba(255,193,7,.15);color:#ffc107;border:1px solid rgba(255,193,7,.3);padding:3px 10px;border-radius:20px;font-size:.72rem;font-weight:700; }
    .pill-dibalas  { background:rgba(129,199,132,.15);color:#81c784;border:1px solid rgba(129,199,132,.3);padding:3px 10px;border-radius:20px;font-size:.72rem;font-weight:700; }
    .toast-hhfit { position:fixed;top:80px;right:20px;z-index:9999;min-width:300px;border-radius:12px;padding:14px 18px;font-size:.88rem;animation:slideIn .3s ease; }
    .toast-success{ background:#0f2415;border:1px solid rgba(129,199,132,.4);color:#81c784; }
    @keyframes slideIn{from{transform:translateX(120%);opacity:0}to{transform:translateX(0);opacity:1}}
  </style>
</head>
<body>
<nav class="hhfit-navbar fixed-top px-4 d-flex align-items-center justify-content-between">
  <a href="index.php" class="navbar-brand d-flex align-items-center gap-2 text-decoration-none">
    <img src="../assets/img/logo-hhfit.png" alt="HH-FIT" class="logo-img" onerror="this.style.display='none'">
  </a>
  <div class="d-flex gap-2">
    <a href="booking.php" class="btn btn-outline-gold btn-sm">Booking Kelas</a>
    <a href="../auth/user/logout.php" class="btn btn-sm" style="color:var(--danger);border:1px solid rgba(229,115,115,.3);border-radius:8px;font-size:.82rem;padding:.45rem 1rem;">Logout</a>
  </div>
</nav>

<?php if($pesan): [$t,$m]=explode('|',$pesan,2); ?>
<div class="toast-hhfit toast-<?=$t?>" id="toastMsg">
  <i class="bi bi-check-circle-fill me-2"></i><?=htmlspecialchars($m)?>
  <button onclick="document.getElementById('toastMsg').remove()" style="float:right;background:none;border:none;color:inherit;cursor:pointer;">✕</button>
</div>
<script>setTimeout(()=>{const t=document.getElementById('toastMsg');if(t)t.remove();},5000);</script>
<?php endif; ?>

<div class="inner-page">
  <div class="page-header">
    <div class="container">
      <h1 class="page-title"><i class="bi bi-chat-dots me-2"></i>Konsultasi</h1>
      <p style="color:var(--text-muted);font-size:.82rem;margin:4px 0 0;">Kirim pertanyaan seputar fitness, diet, atau program latihan kamu.</p>
    </div>
  </div>

  <div class="container py-4">
    <div class="row g-4">
      <!-- Form Kirim -->
      <div class="col-lg-5">
        <div class="content-card">
          <h6 style="font-weight:700;color:var(--gold);margin-bottom:1rem;"><i class="bi bi-send me-2"></i>Kirim Konsultasi Baru</h6>
          <form method="POST">
            <div class="mb-3">
              <label class="form-label">Subjek / Topik</label>
              <input type="text" name="subjek" class="form-control" placeholder="Contoh: Program diet untuk pemula" maxlength="200">
            </div>
            <div class="mb-3">
              <label class="form-label">Pertanyaan / Pesan <span style="color:var(--danger);">*</span></label>
              <textarea name="pesan" class="form-control" rows="5" placeholder="Tulis pertanyaan atau konsultasimu di sini..." required minlength="10"></textarea>
            </div>
            <button type="submit" class="btn btn-gold w-100">
              <i class="bi bi-send me-2"></i>Kirim Konsultasi
            </button>
          </form>

          <div class="mt-3 p-3" style="background:rgba(201,168,76,.05);border:1px solid rgba(201,168,76,.1);border-radius:10px;">
            <div style="font-size:.78rem;color:var(--text-muted);">
              <i class="bi bi-info-circle text-gold me-1"></i>
              Admin biasanya membalas dalam <strong style="color:var(--gold);">1×24 jam</strong>. Pastikan pertanyaanmu jelas agar mendapat jawaban terbaik!
            </div>
          </div>
        </div>
      </div>

      <!-- Riwayat -->
      <div class="col-lg-7">
        <h6 style="font-weight:700;color:var(--text-muted-light);margin-bottom:1rem;"><i class="bi bi-clock-history me-2"></i>Riwayat Konsultasi (<?=count($list)?>)</h6>
        <?php if(empty($list)): ?>
        <div class="content-card text-center py-4">
          <i class="bi bi-chat-square" style="font-size:2.5rem;color:var(--text-muted);display:block;margin-bottom:.75rem;"></i>
          <p style="color:var(--text-muted);font-size:.85rem;">Belum ada konsultasi. Kirim pertanyaan pertamamu!</p>
        </div>
        <?php else: ?>
        <?php foreach($list as $k): ?>
        <div class="chat-card">
          <div class="chat-head">
            <div>
              <strong style="font-size:.88rem;"><?=htmlspecialchars($k['subjek'] ?: 'Konsultasi Umum')?></strong>
              <span style="color:var(--text-muted);font-size:.73rem;margin-left:8px;"><?=date('d M Y H:i',strtotime($k['created_at']))?></span>
            </div>
            <span class="<?=$k['status']==='dibalas'?'pill-dibalas':'pill-pending'?>">
              <?=$k['status']==='dibalas'?'✔ Dibalas':'⏳ Menunggu'?>
            </span>
          </div>
          <div class="chat-body">
            <div class="bubble-user">
              <div style="font-size:.72rem;color:var(--gold);font-weight:700;margin-bottom:4px;">KAMU</div>
              <?=nl2br(htmlspecialchars($k['pesan']))?>
            </div>
            <?php if($k['balasan']): ?>
            <div class="bubble-admin">
              <div style="font-size:.72rem;color:#81c784;font-weight:700;margin-bottom:4px;">⚡ ADMIN HH-FIT</div>
              <?=nl2br(htmlspecialchars($k['balasan']))?>
            </div>
            <?php endif; ?>
          </div>
        </div>
        <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="../assets/js/hhfit.js"></script>
<?php ob_end_flush(); ?>
</body>
</html>
