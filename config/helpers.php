<?php
/**
 * HH-FIT Helpers v4.0
 * Fungsi pembantu: sanitasi, upload, notifikasi, toast, logo, error handling
 */

// ── Error Handler Global ─────────────────────────────────────
set_error_handler(function($errno, $errstr, $errfile, $errline) {
    if (!(error_reporting() & $errno)) return false;
    // Log ke file
    $logdir = __DIR__ . '/../logs/';
    if (!is_dir($logdir)) @mkdir($logdir, 0755, true);
    $msg = date('[Y-m-d H:i:s]') . " [$errno] $errstr in $errfile:$errline\n";
    @file_put_contents($logdir . 'error.log', $msg, FILE_APPEND);
    return true;
});

set_exception_handler(function($e) {
    $logdir = __DIR__ . '/../logs/';
    if (!is_dir($logdir)) @mkdir($logdir, 0755, true);
    $msg = date('[Y-m-d H:i:s]') . " EXCEPTION: " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine() . "\n";
    @file_put_contents($logdir . 'error.log', $msg, FILE_APPEND);
    // Friendly message untuk user
    if (!headers_sent()) {
        http_response_code(500);
    }
    echo "<div style='font-family:Poppins,sans-serif;background:#0d1a0f;color:#e57373;padding:2rem;border-radius:12px;margin:2rem;border:1px solid rgba(229,115,115,.3);max-width:500px;'>
        <h4 style='color:#C9A84C;'>⚠ Terjadi Kesalahan</h4>
        <p>Terjadi kesalahan pada sistem. Silakan coba kembali.</p>
        <a href='javascript:history.back()' style='color:#C9A84C;'>← Kembali</a>
    </div>";
    exit;
});

// ── Logo Helper ──────────────────────────────────────────────
function logo_img(string $class = 'logo-img', string $alt = 'HH-FIT', string $base_path = '../'): string {
    $src = $base_path . 'assets/img/logo-hhfit.png';
    return "<img src=\"$src\" alt=\"$alt\" class=\"$class\" onerror=\"this.style.display='none'\">";
}

// ── Sanitasi ─────────────────────────────────────────────────
function sanitize(string $val): string {
    return htmlspecialchars(strip_tags(trim($val)), ENT_QUOTES, 'UTF-8');
}

// ── Flash Message (admin) ────────────────────────────────────
function set_flash(string $type, string $msg): void {
    $_SESSION['flash'] = ['type' => $type, 'msg' => $msg];
}

function get_flash(): string {
    if (!isset($_SESSION['flash'])) return '';
    $f    = $_SESSION['flash'];
    unset($_SESSION['flash']);
    $icons = [
        'success' => 'check-circle-fill',
        'danger'  => 'x-circle-fill',
        'warning' => 'exclamation-triangle-fill',
        'info'    => 'info-circle-fill'
    ];
    $icon = $icons[$f['type']] ?? 'info-circle-fill';
    $msg  = htmlspecialchars($f['msg'], ENT_QUOTES, 'UTF-8');
    return "<div class='alert alert-{$f['type']} d-flex align-items-center gap-2' style='border-radius:10px;font-size:.88rem;'>
                <i class='bi bi-{$icon}'></i><span>{$msg}</span>
            </div>";
}

// ── Toast untuk User Pages ────────────────────────────────────
function render_toast(): string {
    if (!isset($_SESSION['pesan'])) return '';
    $raw = $_SESSION['pesan'];
    unset($_SESSION['pesan']);
    [$type, $msg] = array_pad(explode('|', $raw, 2), 2, '');
    $type = in_array($type, ['success','error','warning','info']) ? $type : 'info';
    $icon_map = ['success'=>'check-circle-fill','error'=>'x-circle-fill','warning'=>'exclamation-triangle-fill','info'=>'info-circle-fill'];
    $icon = $icon_map[$type];
    $msg  = htmlspecialchars($msg, ENT_QUOTES, 'UTF-8');
    $css_type = $type === 'error' ? 'error' : $type;

    // ── Auto-redirect: set $_SESSION['pesan_redirect'] sebelum memanggil ini ──
    $redirect_js   = '';
    $progress_html = '';
    if (isset($_SESSION['pesan_redirect'])) {
        $url   = htmlspecialchars($_SESSION['pesan_redirect'], ENT_QUOTES, 'UTF-8');
        $delay = (int)($_SESSION['pesan_redirect_delay'] ?? 2500);
        unset($_SESSION['pesan_redirect'], $_SESSION['pesan_redirect_delay']);
        $redirect_js   = "setTimeout(()=>{ window.location.href='{$url}'; }, {$delay});";
        // Progress bar visual countdown
        $progress_html = "<div class='toast-progress' style='animation:toastProgress {$delay}ms linear forwards;'></div>";
    }

    return "<div class='toast-hhfit toast-{$css_type}' id='toastMsg' style='position:relative;'>
                <i class='bi bi-{$icon}' style='flex-shrink:0;margin-top:2px;'></i>
                <span style='flex:1;'>{$msg}</span>
                <button class='toast-close' onclick=\"(function(){clearTimeout(window._toastRedirect);document.getElementById('toastMsg')?.remove();})()\">&#x2715;</button>
                {$progress_html}
            </div>
            <script>
              setTimeout(()=>{ document.getElementById('toastMsg')?.remove(); }, 6500);
              {$redirect_js}
            <\/script>";
}



// ── Upload File ───────────────────────────────────────────────
function upload_file(array $file, string $dir, array $allowed = ['jpg','jpeg','png','webp','pdf'], int $maxMB = 5): array {
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $errs = [1=>'File terlalu besar (php.ini)',2=>'File terlalu besar',3=>'Upload tidak lengkap',4=>'Tidak ada file'];
        return ['ok' => false, 'msg' => $errs[$file['error']] ?? 'Gagal upload (error '.$file['error'].')'];
    }
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $allowed)) {
        return ['ok' => false, 'msg' => 'Format tidak didukung. Gunakan: ' . implode(', ', $allowed)];
    }
    if ($file['size'] > $maxMB * 1024 * 1024) {
        return ['ok' => false, 'msg' => "Ukuran file maks {$maxMB}MB"];
    }
    // MIME type check
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime  = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);
    $ok_mime = ['image/jpeg','image/png','image/webp','image/gif','application/pdf'];
    if (!in_array($mime, $ok_mime)) {
        return ['ok' => false, 'msg' => 'Tipe file tidak valid.'];
    }
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    $filename = bin2hex(random_bytes(8)) . '_' . time() . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $dir . $filename)) {
        return ['ok' => false, 'msg' => 'Gagal menyimpan file. Cek permission folder.'];
    }
    return ['ok' => true, 'filename' => $filename];
}

// ── Hapus File ────────────────────────────────────────────────
function delete_file(string $dir, ?string $filename): void {
    if ($filename && file_exists($dir . $filename)) {
        @unlink($dir . $filename);
    }
}

// ── Notifikasi DB ─────────────────────────────────────────────
function push_notif($koneksi, ?int $id_user, ?int $id_admin, string $judul, string $pesan, string $tipe = 'info'): void {
    try {
        $stmt = $koneksi->prepare("INSERT INTO notifikasi (id_user,id_admin,judul,pesan,tipe) VALUES (?,?,?,?,?)");
        $stmt->bind_param("iisss", $id_user, $id_admin, $judul, $pesan, $tipe);
        $stmt->execute();
        $stmt->close();
    } catch (Exception $e) {
        // Jangan crash jika notifikasi gagal
        error_log("push_notif failed: " . $e->getMessage());
    }
}

// ── Format Rupiah ─────────────────────────────────────────────
function rupiah(float $n): string {
    return 'Rp ' . number_format($n, 0, ',', '.');
}

// ── Get/Create Member ─────────────────────────────────────────
function get_or_create_member($koneksi, int $id_user): ?int {
    $stmt = $koneksi->prepare("SELECT id_member FROM member WHERE id_user = ? LIMIT 1");
    $stmt->bind_param("i", $id_user);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($row) return (int)$row['id_member'];

    $chk = $koneksi->prepare("SELECT id_user FROM users WHERE id_user = ? LIMIT 1");
    $chk->bind_param("i", $id_user);
    $chk->execute();
    if (!$chk->get_result()->fetch_assoc()) return null;
    $chk->close();

    $ins = $koneksi->prepare("INSERT INTO member (id_user, tanggal_daftar, status) VALUES (?, CURDATE(), 'aktif')");
    $ins->bind_param("i", $id_user);
    if ($ins->execute()) {
        $id = (int)$koneksi->insert_id;
        $ins->close();
        return $id;
    }
    return null;
}

// ── Cart Count ────────────────────────────────────────────────
function cart_count(): int {
    $produk_count   = isset($_SESSION['cart'])         ? (int)array_sum(array_column($_SESSION['cart'], 'qty')) : 0;
    $booking_count  = isset($_SESSION['cart_booking']) ? count($_SESSION['cart_booking'])                       : 0;
    return $produk_count + $booking_count;
}
