<?php
session_start();
// Tolak member yang login sebagai user biasa
if (isset($_SESSION['user_id']) && !isset($_SESSION['admin_id'])) { http_response_code(403); exit; }
// Tolak siapa pun tanpa session admin
if (!isset($_SESSION['admin_id'])) { http_response_code(403); exit; }
require_once '../config/database.php';
require_once '../config/helpers.php';

$id = (int)($_GET['id'] ?? 0);
if (!$id) { echo '<p class="text-danger">ID tidak valid.</p>'; exit; }

$items = $koneksi->query("
    SELECT dt.*, p.foto_produk
    FROM detail_transaksi dt
    LEFT JOIN produk p ON p.id = dt.id_produk
    WHERE dt.id_transaksi = $id
")->fetch_all(MYSQLI_ASSOC);

$trx = $koneksi->query("SELECT * FROM transaksi WHERE id_transaksi=$id")->fetch_assoc();
if (!$trx) { echo '<p class="text-danger">Transaksi tidak ditemukan.</p>'; exit; }
?>
<div style="font-size:.83rem;">
  <div class="mb-3 pb-2" style="border-bottom:1px solid #e5e7eb;">
    <div class="d-flex justify-content-between">
      <strong style="color:#1a7a4a;"><?=htmlspecialchars($trx['kode_transaksi'])?></strong>
      <small class="text-muted"><?=date('d M Y H:i',strtotime($trx['created_at']))?></small>
    </div>
    <?php if($trx['catatan']): ?><div class="text-muted mt-1" style="font-size:.78rem;"><i class="bi bi-chat-text me-1"></i><?=htmlspecialchars($trx['catatan'])?></div><?php endif; ?>
  </div>

  <?php foreach($items as $it): ?>
  <div class="d-flex justify-content-between align-items-center py-2" style="border-bottom:1px solid #f3f4f6;">
    <div class="d-flex align-items-center gap-2">
      <?php if($it['foto_produk'] && file_exists('../assets/uploads/produk/'.$it['foto_produk'])): ?>
      <img src="../assets/uploads/produk/<?=htmlspecialchars($it['foto_produk'])?>" style="width:36px;height:36px;object-fit:cover;border-radius:6px;">
      <?php else: ?>
      <div style="width:36px;height:36px;background:#f3f4f6;border-radius:6px;display:flex;align-items:center;justify-content:center;font-size:.8rem;color:#9ca3af;"><i class="bi bi-box-seam"></i></div>
      <?php endif; ?>
      <div>
        <div style="font-weight:600;"><?=htmlspecialchars($it['nama_produk'])?></div>
        <div style="font-size:.73rem;color:#6b7280;"><?=rupiah($it['harga_satuan'])?> × <?=$it['qty']?></div>
      </div>
    </div>
    <strong><?=rupiah($it['subtotal'])?></strong>
  </div>
  <?php endforeach; ?>

  <div class="d-flex justify-content-between pt-2" style="font-weight:800;font-size:.95rem;">
    <span>Total Bayar</span>
    <span style="color:#1a7a4a;"><?=rupiah($trx['total_harga'])?></span>
  </div>

  <?php if($trx['bukti_bayar']): ?>
  <div class="mt-3 text-center">
    <a href="../assets/uploads/bukti/<?=htmlspecialchars($trx['bukti_bayar'])?>" target="_blank" class="btn btn-sm" style="background:#eff6ff;color:#2563eb;border-radius:8px;font-size:.78rem;">
      <i class="bi bi-eye me-1"></i>Lihat Bukti Pembayaran
    </a>
  </div>
  <?php endif; ?>
</div>
