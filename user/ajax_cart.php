<?php
/**
 * ajax_cart.php — Endpoint AJAX untuk tambah produk ke keranjang
 * Response: JSON { ok, message, cart_count, cart_booking_count }
 * Dipakai oleh produk.php via fetch() — halaman tidak refresh
 */
ob_start();
session_start();
header('Content-Type: application/json; charset=utf-8');

// Hanya terima POST AJAX
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'message' => 'Method not allowed']);
    exit;
}

require_once '../config/database.php';
require_once '../config/helpers.php';

// Auth check
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'message' => 'Silakan login terlebih dahulu.', 'redirect' => '../auth/user/login.php']);
    exit;
}

$id_produk = (int)($_POST['id_produk'] ?? 0);
$qty       = max(1, (int)($_POST['qty'] ?? 1));

if (!$id_produk) {
    echo json_encode(['ok' => false, 'message' => 'ID produk tidak valid.']);
    exit;
}

// Ambil data produk
$p = $koneksi->query("SELECT id, nama_produk, harga, stok, kategori_produk, foto_produk FROM produk WHERE id=$id_produk AND status_produk='aktif'")->fetch_assoc();

if (!$p) {
    echo json_encode(['ok' => false, 'message' => 'Produk tidak ditemukan atau sudah tidak aktif.']);
    exit;
}

if ((int)$p['stok'] <= 0) {
    echo json_encode(['ok' => false, 'message' => "Stok \"{$p['nama_produk']}\" sudah habis."]);
    exit;
}

// Inisialisasi cart
if (!isset($_SESSION['cart'])) $_SESSION['cart'] = [];

$stok_tersedia = (int)$p['stok'];
$qty_cart      = isset($_SESSION['cart'][$id_produk]) ? (int)$_SESSION['cart'][$id_produk]['qty'] : 0;
$qty_baru      = min($qty_cart + $qty, $stok_tersedia);

if ($qty_baru <= 0) {
    echo json_encode(['ok' => false, 'message' => 'Stok tidak mencukupi.']);
    exit;
}

// Simpan ke session cart
$_SESSION['cart'][$id_produk] = [
    'id'       => $p['id'],
    'nama'     => $p['nama_produk'],
    'harga'    => (float)$p['harga'],
    'kategori' => $p['kategori_produk'],
    'foto'     => $p['foto_produk'],
    'qty'      => $qty_baru,
    'stok'     => $stok_tersedia,
];

// Hitung cart count terbaru
$cart_count         = array_sum(array_column($_SESSION['cart'], 'qty'));
$cart_booking_count = count($_SESSION['cart_booking'] ?? []);
$total_cart         = $cart_count + $cart_booking_count;

ob_end_clean();
echo json_encode([
    'ok'           => true,
    'message'      => "✅ {$p['nama_produk']} berhasil ditambahkan ke keranjang!",
    'nama_produk'  => $p['nama_produk'],
    'cart_count'   => $cart_count,
    'total_cart'   => $total_cart,
    'qty_in_cart'  => $qty_baru,
]);
