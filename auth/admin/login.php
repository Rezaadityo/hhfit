<?php
ob_start();
session_start();
if (isset($_SESSION['admin_id'])) { ob_end_clean();
    header("Location: ../../admin/index.php"); exit; }

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_once '../../config/database.php';
    $email = trim($_POST['email'] ?? '');
    $pass  = $_POST['password'] ?? '';
    if ($email && $pass) {
        $stmt = $koneksi->prepare("SELECT * FROM admin WHERE email = ? LIMIT 1");
        $stmt->bind_param("s", $email); $stmt->execute();
        $admin = $stmt->get_result()->fetch_assoc(); $stmt->close();
        if ($admin && password_verify($pass, $admin['password'])) {
            $_SESSION['admin_id']    = $admin['id_admin'];
            $_SESSION['admin_nama']  = $admin['nama'];
            $_SESSION['admin_email'] = $admin['email'];
            ob_end_clean();
    header("Location: ../../admin/index.php"); exit;
        } else { $error = 'Email atau password salah.'; }
    } else { $error = 'Email dan password wajib diisi.'; }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8"/>
  <link rel="icon" type="image/png" href="../../assets/img/favicon.png"/><meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>Login Admin — HH-FIT</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"/>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet"/>
  <link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=Poppins:wght@400;600;700&display=swap" rel="stylesheet"/>
  <style>
    body { background:#0b1e10; font-family:'Poppins',sans-serif; min-height:100vh; display:flex; align-items:center; justify-content:center; }
    .card { background:#0f2415; border:1px solid rgba(201,168,76,.2); border-radius:20px; padding:2.5rem 2rem; width:100%; max-width:400px; box-shadow:0 20px 60px rgba(0,0,0,.6); }
    .brand { font-family:'Bebas Neue',cursive; font-size:2rem; color:#C9A84C; letter-spacing:3px; }
    label { font-size:.82rem; font-weight:600; color:#8a9e8d; margin-bottom:.35rem; display:block; }
    .form-control { background:#0d1a0f!important; border:1px solid rgba(201,168,76,.2)!important; color:#f0ede6!important; border-radius:9px!important; padding:.6rem .9rem; }
    .form-control:focus { border-color:rgba(201,168,76,.5)!important; box-shadow:0 0 0 3px rgba(201,168,76,.1)!important; }
    .form-control::placeholder { color:#4a6a50!important; }
    .igt { background:#0d1a0f!important; border:1px solid rgba(201,168,76,.2)!important; color:#C9A84C!important; }
    .btn-gold { background:linear-gradient(135deg,#C9A84C,#a07830); color:#0d1a0f!important; font-weight:700; border:none; border-radius:9px; padding:.65rem; width:100%; font-size:1rem; }
    .btn-gold:hover { background:linear-gradient(135deg,#e8c96a,#C9A84C); transform:translateY(-1px); }
    .err { background:rgba(229,115,115,.1); border:1px solid rgba(229,115,115,.3); color:#e57373; border-radius:9px; padding:.75rem 1rem; font-size:.85rem; margin-bottom:1rem; }
    .back-link { color:#8a9e8d; font-size:.82rem; text-decoration:none; }
    .back-link:hover { color:#C9A84C; }
  </style>
</head>
<body>
<div class="card">
  <div class="text-center mb-4">
    <img src="../../assets/img/logo-hhfit.png" alt="HH-FIT" class="logo-img-auth mx-auto d-block" style="margin-bottom:.5rem;" onerror="this.style.display='none'">
    <div class="brand">HH-FIT ADMIN</div>
    <p style="color:#4a6a50;font-size:.82rem;margin:4px 0 0;">Panel Administrasi</p>
  </div>

  <?php if($error): ?><div class="err"><i class="bi bi-exclamation-circle me-2"></i><?= htmlspecialchars($error) ?></div><?php endif; ?>

  <form method="POST">
    <div class="mb-3">
      <label>Email Admin</label>
      <div class="input-group">
        <span class="input-group-text igt"><i class="bi bi-envelope"></i></span>
        <input type="email" name="email" class="form-control" placeholder="admin@hhfit.com" value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" required/>
      </div>
    </div>
    <div class="mb-4">
      <label>Password</label>
      <div class="input-group">
        <span class="input-group-text igt"><i class="bi bi-lock"></i></span>
        <input type="password" name="password" id="pw" class="form-control" placeholder="••••••••" required/>
        <button class="input-group-text igt" type="button" onclick="tp()" style="cursor:pointer;"><i class="bi bi-eye" id="ei"></i></button>
      </div>
    </div>
    <button type="submit" class="btn-gold"><i class="bi bi-box-arrow-in-right me-2"></i>Masuk ke Admin</button>
  </form>
  <div class="text-center mt-3">
    <a href="../../user/index.php" class="back-link"><i class="bi bi-arrow-left me-1"></i>Kembali ke Website</a>
  </div>
</div>
<script>
function tp() {
  const p = document.getElementById('pw'), e = document.getElementById('ei');
  p.type = p.type === 'password' ? 'text' : 'password';
  e.className = p.type === 'password' ? 'bi bi-eye' : 'bi bi-eye-slash';
}
</script>
<script src="../../assets/js/hhfit.js"></script>
</body>
</html>
