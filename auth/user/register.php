<?php
ob_start();
session_start();
if (isset($_SESSION['user_id'])) { ob_end_clean();
    header("Location: ../../user/index.php"); exit; }

$error = $success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_once '../../config/database.php';
    $nama    = trim($_POST['nama'] ?? '');
    $email   = trim($_POST['email'] ?? '');
    $no_hp   = trim($_POST['no_hp'] ?? '');
    $alamat  = trim($_POST['alamat'] ?? '');
    $pass    = $_POST['password'] ?? '';
    $konfirm = $_POST['konfirm'] ?? '';

    if ($pass !== $konfirm) $error = 'Password dan konfirmasi tidak cocok!';
    elseif (strlen($pass) < 8) $error = 'Password minimal 8 karakter!';
    else {
        $cek = $koneksi->prepare("SELECT id_user FROM users WHERE email = ?");
        $cek->bind_param("s", $email); $cek->execute();
        if ($cek->get_result()->num_rows > 0) {
            $error = 'Email sudah terdaftar!';
        } else {
            $koneksi->begin_transaction();
            try {
                $hash = password_hash($pass, PASSWORD_DEFAULT);
                $ins = $koneksi->prepare("INSERT INTO users (nama, email, password, role) VALUES (?, ?, ?, 'member')");
                $ins->bind_param("sss", $nama, $email, $hash); $ins->execute();
                $id_user = $koneksi->insert_id;
                $insM = $koneksi->prepare("INSERT INTO member (id_user, no_hp, alamat, tanggal_daftar, status) VALUES (?, ?, ?, CURDATE(), 'aktif')");
                $insM->bind_param("iss", $id_user, $no_hp, $alamat); $insM->execute();
                $koneksi->commit();
                $success = 'Pendaftaran berhasil! Silakan login.';
            } catch (Exception $e) {
                $koneksi->rollback(); $error = 'Terjadi kesalahan, coba lagi.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8"/>
  <link rel="icon" type="image/png" href="../../assets/img/favicon.png"/><meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>HH-FIT | Daftar</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"/>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet"/>
  <link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet"/>
  <link rel="stylesheet" href="../../assets/css/user-style.css"/>
  <style>
    .auth-page { min-height:100vh; display:flex; align-items:center; justify-content:center; padding:90px 16px 40px; }
    .auth-card { background:rgba(23,42,26,0.95); border:1px solid rgba(201,168,76,0.2); border-radius:20px; padding:2.5rem 2rem; width:100%; max-width:520px; box-shadow:0 20px 60px rgba(0,0,0,0.5); }
    label { font-size:.83rem; font-weight:600; color:#b0c4b3; margin-bottom:.4rem; display:block; }
    .input-group-text { background:#0d1a0f!important; border-color:rgba(201,168,76,0.2)!important; color:#C9A84C!important; }
    .auth-divider { border-color:rgba(201,168,76,0.15); }
  </style>
</head>
<body>
<nav class="hhfit-navbar fixed-top px-4 d-flex align-items-center justify-content-between">
  <a href="../../user/index.php" class="navbar-brand d-flex align-items-center gap-2 text-decoration-none">
    <img src="../../assets/img/logo-hhfit.png" alt="HH-FIT" class="logo-img" onerror="this.style.display='none'">
  </a>
  <a href="login.php" class="btn btn-outline-gold btn-sm">Sudah punya akun? Masuk</a>
</nav>

<div class="auth-page">
  <div class="auth-card">
    <div class="text-center mb-4">
      <img src="../../assets/img/logo-hhfit.png" alt="HH-FIT" class="logo-img-auth mx-auto d-block" onerror="this.style.display='none'">
      <h4 style="font-family:'Bebas Neue',cursive;letter-spacing:2px;font-size:1.8rem;">BUAT AKUN BARU</h4>
      <p class="text-muted-light" style="font-size:.85rem;">Bergabung dengan HH-FIT — Gratis!</p>
    </div>

    <?php if($error): ?><div class="alert-hhfit-danger p-3 mb-3 rounded"><i class="bi bi-exclamation-circle-fill me-2"></i><?= htmlspecialchars($error) ?></div><?php endif; ?>
    <?php if($success): ?><div class="alert-hhfit-success p-3 mb-3 rounded"><i class="bi bi-check-circle-fill me-2"></i><?= $success ?> <a href="login.php" class="text-gold fw-bold">Login sekarang</a></div><?php endif; ?>

    <?php if(!$success): ?>
    <form method="POST">
      <div class="mb-3">
        <label>Nama Lengkap</label>
        <div class="input-group"><span class="input-group-text"><i class="bi bi-person"></i></span>
        <input type="text" name="nama" class="form-control" placeholder="Nama lengkap" value="<?= htmlspecialchars($_POST['nama'] ?? '') ?>" required/></div>
      </div>
      <div class="mb-3">
        <label>Email</label>
        <div class="input-group"><span class="input-group-text"><i class="bi bi-envelope"></i></span>
        <input type="email" name="email" class="form-control" placeholder="email@example.com" value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" required/></div>
      </div>
      <div class="mb-3">
        <label>Nomor HP</label>
        <div class="input-group"><span class="input-group-text"><i class="bi bi-telephone"></i></span>
        <input type="tel" name="no_hp" class="form-control" placeholder="08xx-xxxx-xxxx" value="<?= htmlspecialchars($_POST['no_hp'] ?? '') ?>" required/></div>
      </div>
      <div class="mb-3">
        <label>Alamat</label>
        <div class="input-group"><span class="input-group-text" style="align-items:flex-start;padding-top:10px;"><i class="bi bi-geo-alt"></i></span>
        <textarea name="alamat" class="form-control" rows="2" placeholder="Alamat lengkap"><?= htmlspecialchars($_POST['alamat'] ?? '') ?></textarea></div>
      </div>
      <div class="mb-3">
        <label>Password</label>
        <div class="input-group"><span class="input-group-text"><i class="bi bi-lock"></i></span>
        <input type="password" name="password" id="pw1" class="form-control" placeholder="Min. 8 karakter" required minlength="8"/>
        <button class="input-group-text" type="button" onclick="togglePass('pw1','e1')" style="cursor:pointer;"><i class="bi bi-eye" id="e1"></i></button></div>
      </div>
      <div class="mb-4">
        <label>Konfirmasi Password</label>
        <div class="input-group"><span class="input-group-text"><i class="bi bi-lock-fill"></i></span>
        <input type="password" name="konfirm" id="pw2" class="form-control" placeholder="Ulangi password" required minlength="8"/>
        <button class="input-group-text" type="button" onclick="togglePass('pw2','e2')" style="cursor:pointer;"><i class="bi bi-eye" id="e2"></i></button></div>
        <div id="pwMatch" class="mt-1" style="font-size:.78rem;"></div>
      </div>
      <button type="submit" class="btn btn-gold w-100 py-2"><i class="bi bi-person-plus me-2"></i>Buat Akun</button>
    </form>
    <?php endif; ?>

    <hr class="auth-divider my-3"/>
    <p class="text-center text-muted-light mb-0" style="font-size:.87rem;">Sudah punya akun? <a href="login.php" class="text-gold text-decoration-none fw-bold">Masuk Sekarang</a></p>
  </div>
</div>
<script>
function togglePass(id, eid) {
  const inp = document.getElementById(id), icon = document.getElementById(eid);
  inp.type = inp.type === 'password' ? 'text' : 'password';
  icon.className = inp.type === 'password' ? 'bi bi-eye' : 'bi bi-eye-slash';
}
document.getElementById('pw2')?.addEventListener('input', function() {
  const p1 = document.getElementById('pw1').value, msg = document.getElementById('pwMatch');
  if (!this.value) { msg.innerHTML = ''; return; }
  msg.innerHTML = this.value === p1
    ? '<span style="color:#81c784;"><i class="bi bi-check-circle me-1"></i>Password cocok</span>'
    : '<span style="color:#e57373;"><i class="bi bi-x-circle me-1"></i>Password tidak cocok</span>';
});
</script>
<script src="../../assets/js/hhfit.js"></script>
</body>
</html>
