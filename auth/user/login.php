<?php
ob_start();
session_start();
if (isset($_SESSION['user_id'])) {
    ob_end_clean();
    header("Location: ../../user/index.php");
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_once '../../config/database.php';

    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    $stmt = $koneksi->prepare("SELECT id_user, nama, email, password FROM users WHERE email = ? AND role = 'member'");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($user && password_verify($password, $user['password'])) {
        // Cek/buat data member
        $stmtM = $koneksi->prepare("SELECT id_member FROM member WHERE id_user = ?");
        $stmtM->bind_param("i", $user['id_user']);
        $stmtM->execute();
        $member = $stmtM->get_result()->fetch_assoc();
        $stmtM->close();

        if (!$member) {
            $insM = $koneksi->prepare("INSERT INTO member (id_user, tanggal_daftar, status) VALUES (?, CURDATE(), 'aktif')");
            $insM->bind_param("i", $user['id_user']);
            $insM->execute();
            $_SESSION['id_member'] = $koneksi->insert_id;
            $insM->close();
        } else {
            $_SESSION['id_member'] = $member['id_member'];
        }

        $_SESSION['user_id']    = $user['id_user'];
        $_SESSION['user_name']  = $user['nama'];
        $_SESSION['user_email'] = $user['email'];

        ob_end_clean();
        header("Location: ../../user/index.php");
        exit;
    } else {
        $error = 'Email atau password salah!';
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8"/>
  <link rel="icon" type="image/png" href="../../assets/img/logo-hhfit.png"/>
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>HH-FIT | Masuk</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"/>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet"/>
  <link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet"/>
  <link rel="stylesheet" href="../../assets/css/user-style.css"/>
  <style>
    .auth-page {
      min-height: 100vh;
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 90px 16px 40px;
      /* Menggunakan skema gradasi terang bawaan tema baru */
      background: linear-gradient(150deg, #f0faf5 0%, #ffffff 50%, #e8f8f1 100%);
    }
    .auth-card {
      background: var(--white);
      border: 1px solid var(--border);
      border-radius: 20px;
      padding: 2.5rem 2rem;
      width: 100%;
      max-width: 420px;
      box-shadow: var(--shadow-lg);
    }
    .auth-logo-wrap {
      display: flex;
      flex-direction: column;
      align-items: center;
      margin-bottom: 1.5rem;
    }
    .auth-logo-wrap img {
      height: 64px;
      width: auto;
      max-width: 160px;
      object-fit: contain;
      margin-bottom: 0.75rem;
    }
    .input-group-text {
      background: var(--off-white) !important;
      border-color: var(--border) !important;
      color: var(--text-muted) !important;
    }
    .auth-divider { 
      border-color: var(--border); 
      opacity: 1;
    }
    label { 
      font-size:.83rem; 
      font-weight:600; 
      color:var(--charcoal); 
      margin-bottom:.4rem; 
      display:block; 
    }
  </style>
</head>
<body>

<nav class="hhfit-navbar fixed-top px-4 d-flex align-items-center justify-content-between">
  <a href="../../user/index.php" class="navbar-brand d-flex align-items-center gap-2 text-decoration-none">
    <img src="../../assets/img/logo-hhfit.png" alt="HH-FIT" style="height:38px;width:auto;object-fit:contain;"
         onerror="this.style.display='none';document.getElementById('navFallback').style.display='flex'">
    <div id="navFallback" style="display:none;align-items:center;gap:8px;">
      <div class="brand-icon"><i class="bi bi-lightning-charge-fill"></i></div>
      <div>
        <span class="brand-name">HH-FIT</span>
        <span class="brand-sub d-block">FITNESS CENTER</span>
      </div>
    </div>
  </a>
  <a href="../../user/index.php" class="btn btn-outline-gold btn-sm">
    <i class="bi bi-arrow-left me-1"></i>Beranda
  </a>
</nav>

<div class="auth-page">
  <div class="auth-card">

    <div class="auth-logo-wrap">
      <img src="../../assets/img/logo-hhfit.png" alt="HH-FIT"
           onerror="this.style.display='none';document.getElementById('fallbackIcon').style.display='flex'">
      <div id="fallbackIcon" class="brand-icon mb-3" style="width:60px;height:60px;font-size:1.8rem;display:none;">
        <i class="bi bi-lightning-charge-fill"></i>
      </div>
      <h4 style="font-family:'Bebas Neue',cursive; letter-spacing:2px; font-size:1.9rem; margin:0; color:var(--charcoal);">SELAMAT DATANG</h4>
      <p class="text-muted mb-0" style="font-size:.85rem;">Masuk ke akun HH-FIT Anda</p>
    </div>

    <?php if($error): ?>
      <div class="alert-hhfit-danger p-3 mb-3 rounded d-flex align-items-center gap-2">
        <i class="bi bi-exclamation-circle-fill"></i>
        <span><?= htmlspecialchars($error) ?></span>
      </div>
    <?php endif; ?>

    <form method="POST">
      <div class="mb-3">
        <label for="emailInput">Alamat Email</label>
        <div class="input-group">
          <span class="input-group-text" style="border: 1.5px solid var(--border);"><i class="bi bi-envelope"></i></span>
          <input type="email" name="email" id="emailInput" class="form-control"
                 placeholder="email@example.com"
                 value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" required/>
        </div>
      </div>
      <div class="mb-4">
        <label for="passwordInput">Password</label>
        <div class="input-group">
          <span class="input-group-text" style="border: 1.5px solid var(--border);"><i class="bi bi-lock"></i></span>
          <input type="password" name="password" id="passwordInput"
                 class="form-control" placeholder="••••••••" required/>
          <button class="input-group-text" type="button" onclick="togglePass()" style="cursor:pointer; border: 1.5px solid var(--border);">
            <i class="bi bi-eye" id="eyeIcon"></i>
          </button>
        </div>
      </div>
      <button type="submit" class="btn btn-gold w-100 py-2 mb-3" style="font-size:1rem;">
        <i class="bi bi-box-arrow-in-right me-2"></i>Masuk
      </button>
    </form>

    <hr class="auth-divider my-3"/>
    <p class="text-center text-muted mb-0" style="font-size:.87rem;">
      Belum punya akun?
      <a href="register.php" class="text-decoration-none fw-bold" style="color: var(--green-primary);">Daftar Sekarang</a>
    </p>
  </div>
</div>

<script>
function togglePass() {
  const inp   = document.getElementById('passwordInput');
  const icon = document.getElementById('eyeIcon');
  inp.type   = inp.type === 'password' ? 'text' : 'password';
  icon.className = inp.type === 'password' ? 'bi bi-eye' : 'bi bi-eye-slash';
}
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="../../assets/js/hhfit.js"></script>
<?php ob_end_flush(); ?>
</body>
</html>