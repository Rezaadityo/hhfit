<?php
/**
 * HHFIT Helpers v2.0
 * Fungsi-fungsi pembantu yang digunakan di seluruh sistem
 */

// ─── SANITASI ───────────────────────────────────────────────
function sanitize(string $val): string {
    return htmlspecialchars(strip_tags(trim($val)), ENT_QUOTES, 'UTF-8');
}

// ─── FLASH MESSAGE ──────────────────────────────────────────
function set_flash(string $type, string $msg): void {
    $_SESSION['flash'] = ['type' => $type, 'msg' => $msg];
}

function get_flash(): string {
    if (!isset($_SESSION['flash'])) return '';
    $f    = $_SESSION['flash'];
    unset($_SESSION['flash']);
    $icons = ['success'=>'check-circle-fill','danger'=>'x-circle-fill','warning'=>'exclamation-triangle-fill','info'=>'info-circle-fill'];
    $icon  = $icons[$f['type']] ?? 'info-circle-fill';
    $msg   = htmlspecialchars($f['msg'], ENT_QUOTES, 'UTF-8');
    return "<div class='alert alert-{$f['type']} d-flex align-items-center gap-2' style='border-radius:10px;font-size:.88rem;'>
                <i class='bi bi-{$icon}'></i><span>{$msg}</span>
            </div>";
}

// ─── TOAST HTML (user pages) ─────────────────────────────────
function render_toast(): string {
    if (!isset($_SESSION['pesan'])) return '';
    $raw = $_SESSION['pesan'];
    unset($_SESSION['pesan']);
    [$type, $msg] = array_pad(explode('|', $raw, 2), 2, '');
    $icon = $type === 'success' ? 'check-circle-fill' : 'exclamation-circle-fill';
    $msg  = htmlspecialchars($msg, ENT_QUOTES, 'UTF-8');
    return "<div class='toast-hhfit toast-{$type}' id='toastMsg'>
                <i class='bi bi-{$icon} me-2'></i>{$msg}
                <button onclick=\"document.getElementById('toastMsg').remove()\" style='float:right;background:none;border:none;color:inherit;cursor:pointer;'>✕</button>
            </div>
            <script>setTimeout(()=>{const t=document.getElementById('toastMsg');if(t)t.remove();},6000);<\/script>";
}

// ─── UPLOAD FILE ─────────────────────────────────────────────
function upload_file(array $file, string $dir, array $allowed = ['jpg','jpeg','png','webp','pdf'], int $maxMB = 5): array {
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'msg' => 'File gagal diupload (error code: '.$file['error'].')'];
    }
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $allowed)) {
        return ['ok' => false, 'msg' => 'Format file tidak didukung. Gunakan: '.implode(', ', $allowed)];
    }
    if ($file['size'] > $maxMB * 1024 * 1024) {
        return ['ok' => false, 'msg' => "Ukuran file maks {$maxMB}MB"];
    }
    // Validasi MIME type
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime  = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);
    $allowed_mime = ['image/jpeg','image/png','image/webp','application/pdf'];
    if (!in_array($mime, $allowed_mime)) {
        return ['ok' => false, 'msg' => 'Tipe file tidak valid.'];
    }
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    $filename = bin2hex(random_bytes(8)).'_'.time().'.'.$ext;
    if (!move_uploaded_file($file['tmp_name'], $dir.$filename)) {
        return ['ok' => false, 'msg' => 'Gagal menyimpan file.'];
    }
    return ['ok' => true, 'filename' => $filename];
}

// ─── HAPUS FILE LAMA ─────────────────────────────────────────
function delete_file(string $dir, ?string $filename): void {
    if ($filename && file_exists($dir.$filename)) {
        @unlink($dir.$filename);
    }
}

// ─── NOTIFIKASI ──────────────────────────────────────────────
function push_notif($koneksi, ?int $id_user, ?int $id_admin, string $judul, string $pesan, string $tipe = 'info'): void {
    $stmt = $koneksi->prepare("INSERT INTO notifikasi (id_user,id_admin,judul,pesan,tipe) VALUES (?,?,?,?,?)");
    $stmt->bind_param("iisss", $id_user, $id_admin, $judul, $pesan, $tipe);
    $stmt->execute();
    $stmt->close();
}

// ─── FORMAT RUPIAH ───────────────────────────────────────────
function rupiah(float $n): string {
    return 'Rp '.number_format($n, 0, ',', '.');
}
