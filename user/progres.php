<?php
ob_start();
session_start();
if (!isset($_SESSION['user_id'])) { header("Location: ../auth/user/login.php"); exit; }
require_once '../config/database.php';

$id_member = $_SESSION['id_member'];
$userName  = $_SESSION['user_name'];

// Simpan data progres
if ($_SERVER['REQUEST_METHOD']==='POST') {
    $tgl    = $_POST['tanggal'];
    $berat  = (float)$_POST['berat_badan'];
    $tinggi = (float)$_POST['tinggi_badan'];
    $catatan= trim($_POST['catatan'] ?? '');
    $stmt = $koneksi->prepare("INSERT INTO progres (id_member,tanggal,berat_badan,tinggi_badan,catatan) VALUES (?,?,?,?,?)");
    $stmt->bind_param("isdds",$id_member,$tgl,$berat,$tinggi,$catatan); $stmt->execute();
    $_SESSION['pesan']='success|Data progres berhasil disimpan!';
    header("Location: progres.php"); exit;
}

$data_progres = $koneksi->query("
    SELECT * FROM progres WHERE id_member=$id_member ORDER BY tanggal ASC
")->fetch_all(MYSQLI_ASSOC);

$latest = !empty($data_progres) ? end($data_progres) : null;
$bmi    = null;
if ($latest && $latest['tinggi_badan'] > 0) {
    $tb_m = $latest['tinggi_badan']/100;
    $bmi = round($latest['berat_badan'] / ($tb_m * $tb_m), 1);
}

$pesan = '';
if (isset($_SESSION['pesan'])) { $pesan=$_SESSION['pesan']; unset($_SESSION['pesan']); }
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8"/>
  <link rel="icon" type="image/png" href="../assets/img/favicon.png"/><meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>Progress Saya — HH-FIT</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"/>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet"/>
  <link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet"/>
  <link rel="stylesheet" href="../assets/css/user-style.css"/>
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
  <style>
    .stat-mini { background:var(--green-card);border:1px solid var(--border);border-radius:12px;padding:1rem 1.2rem;text-align:center; }
    .bmi-box { border-radius:12px; padding:1rem 1.4rem; margin-bottom:1rem; }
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
      <h1 class="page-title"><i class="bi bi-graph-up me-2"></i>Progress Saya</h1>
      <p style="color:var(--text-muted);font-size:.82rem;margin:4px 0 0;">Pantau perkembangan tubuh dan perjalanan fitness kamu.</p>
    </div>
  </div>

  <div class="container py-4">
    <div class="row g-4">
      <!-- Kolom kiri: form + stats -->
      <div class="col-lg-4">
        <!-- Stats terkini -->
        <?php if($latest): ?>
        <div class="row g-2 mb-3">
          <div class="col-6"><div class="stat-mini">
            <div style="font-size:.7rem;color:var(--text-muted);font-weight:600;text-transform:uppercase;">Berat</div>
            <div style="font-size:1.4rem;font-weight:800;color:var(--gold);"><?=$latest['berat_badan']?><span style="font-size:.8rem;font-weight:400;"> kg</span></div>
          </div></div>
          <div class="col-6"><div class="stat-mini">
            <div style="font-size:.7rem;color:var(--text-muted);font-weight:600;text-transform:uppercase;">Tinggi</div>
            <div style="font-size:1.4rem;font-weight:800;color:#64b5f6;"><?=$latest['tinggi_badan']?><span style="font-size:.8rem;font-weight:400;"> cm</span></div>
          </div></div>
          <?php if($bmi): ?>
          <div class="col-12">
            <?php
            if ($bmi < 18.5)      { $bmi_cat='Kurus'; $bmi_color='#64b5f6'; $bmi_bg='rgba(100,181,246,.1)'; }
            elseif ($bmi < 25)    { $bmi_cat='Normal ✓'; $bmi_color='#81c784'; $bmi_bg='rgba(129,199,132,.1)'; }
            elseif ($bmi < 30)    { $bmi_cat='Overweight'; $bmi_color='#ffc107'; $bmi_bg='rgba(255,193,7,.1)'; }
            else                  { $bmi_cat='Obesitas'; $bmi_color='#e57373'; $bmi_bg='rgba(229,115,115,.1)'; }
            ?>
            <div class="bmi-box" style="background:<?=$bmi_bg?>;border:1px solid <?=$bmi_color?>33;">
              <div style="font-size:.7rem;color:var(--text-muted);font-weight:600;text-transform:uppercase;">BMI</div>
              <div style="font-size:1.6rem;font-weight:800;color:<?=$bmi_color?>;"><?=$bmi?></div>
              <div style="font-size:.78rem;color:<?=$bmi_color?>;font-weight:600;"><?=$bmi_cat?></div>
            </div>
          </div>
          <?php endif; ?>
        </div>
        <?php endif; ?>

        <!-- Form input -->
        <div class="content-card">
          <h6 style="font-weight:700;color:var(--gold);margin-bottom:1rem;"><i class="bi bi-plus-circle me-2"></i>Catat Progress</h6>
          <form method="POST">
            <div class="mb-3">
              <label class="form-label">Tanggal</label>
              <input type="date" name="tanggal" class="form-control" value="<?=date('Y-m-d')?>" max="<?=date('Y-m-d')?>" required>
            </div>
            <div class="mb-3">
              <label class="form-label">Berat Badan (kg)</label>
              <input type="number" name="berat_badan" class="form-control" step="0.1" min="20" max="300" placeholder="Contoh: 65.5" required>
            </div>
            <div class="mb-3">
              <label class="form-label">Tinggi Badan (cm)</label>
              <input type="number" name="tinggi_badan" class="form-control" step="0.1" min="100" max="250" placeholder="Contoh: 170" required>
            </div>
            <div class="mb-3">
              <label class="form-label">Catatan (opsional)</label>
              <textarea name="catatan" class="form-control" rows="2" placeholder="Catatan aktivitas, perasaan, dll..."></textarea>
            </div>
            <button type="submit" class="btn btn-gold w-100"><i class="bi bi-save me-2"></i>Simpan Progress</button>
          </form>
        </div>
      </div>

      <!-- Kolom kanan: grafik + tabel -->
      <div class="col-lg-8">
        <?php if(count($data_progres) >= 2): ?>
        <div class="content-card mb-4">
          <h6 style="font-weight:700;margin-bottom:1rem;"><i class="bi bi-bar-chart-line me-2 text-gold"></i>Grafik Berat Badan</h6>
          <canvas id="beratChart" height="120"></canvas>
        </div>
        <?php endif; ?>

        <div class="content-card">
          <h6 style="font-weight:700;margin-bottom:1rem;"><i class="bi bi-table me-2 text-gold"></i>Riwayat Progress</h6>
          <?php if(empty($data_progres)): ?>
          <div class="text-center py-4">
            <i class="bi bi-clipboard-data" style="font-size:2.5rem;color:var(--text-muted);display:block;margin-bottom:.75rem;"></i>
            <p style="color:var(--text-muted);font-size:.85rem;">Belum ada data. Mulai catat progress kamu!</p>
          </div>
          <?php else: ?>
          <div class="table-responsive">
            <table class="table align-middle mb-0">
              <thead><tr>
                <th>Tanggal</th><th>Berat (kg)</th><th>Tinggi (cm)</th><th>BMI</th><th>Catatan</th>
              </tr></thead>
              <tbody>
              <?php foreach(array_reverse($data_progres) as $p):
                $b_m = $p['tinggi_badan']/100;
                $bmi_v = $p['tinggi_badan']>0 ? round($p['berat_badan']/($b_m*$b_m),1) : '-';
              ?>
              <tr>
                <td><?=date('d M Y',strtotime($p['tanggal']))?></td>
                <td><strong style="color:var(--gold);"><?=$p['berat_badan']?></strong></td>
                <td><?=$p['tinggi_badan']?></td>
                <td><?=$bmi_v?></td>
                <td style="font-size:.78rem;color:var(--text-muted);"><?=htmlspecialchars($p['catatan'] ?: '-')?></td>
              </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="../assets/js/hhfit.js"></script>
<?php if(count($data_progres) >= 2): ?>
<script>
const labels = <?=json_encode(array_map(fn($p)=>date('d M',strtotime($p['tanggal'])),$data_progres))?>;
const beratData = <?=json_encode(array_map(fn($p)=>(float)$p['berat_badan'],$data_progres))?>;
const ctx = document.getElementById('beratChart').getContext('2d');
new Chart(ctx, {
  type: 'line',
  data: {
    labels,
    datasets: [{
      label: 'Berat Badan (kg)',
      data: beratData,
      borderColor: '#C9A84C',
      backgroundColor: 'rgba(201,168,76,.1)',
      borderWidth: 2.5,
      pointBackgroundColor: '#C9A84C',
      pointRadius: 5,
      tension: 0.4,
      fill: true
    }]
  },
  options: {
    responsive: true,
    plugins: { legend: { display: false } },
    scales: {
      x: { ticks: { color:'#8a9e8d', font:{size:11} }, grid: { color:'rgba(255,255,255,.05)' } },
      y: { ticks: { color:'#8a9e8d', font:{size:11} }, grid: { color:'rgba(255,255,255,.05)' } }
    }
  }
});
</script>
<?php endif; ?>
<?php ob_end_flush(); ?>
</body>
</html>
