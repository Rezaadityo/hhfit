-- ============================================================
--  HHFIT MIGRATION v2.0
--  Jalankan di phpMyAdmin → tab SQL (setelah database.sql)
-- ============================================================
USE hhfitmain;

-- ============================================================
-- PATCH tabel pembayaran: tambah kolom baru
-- ============================================================
ALTER TABLE pembayaran
    MODIFY COLUMN status ENUM('belum','menunggu_verifikasi','diterima','ditolak') DEFAULT 'belum',
    ADD COLUMN IF NOT EXISTS alasan_tolak TEXT DEFAULT NULL AFTER status,
    ADD COLUMN IF NOT EXISTS verified_at DATETIME DEFAULT NULL AFTER alasan_tolak,
    ADD COLUMN IF NOT EXISTS verified_by INT DEFAULT NULL AFTER verified_at;

-- ============================================================
-- TABEL PRODUK
-- ============================================================
CREATE TABLE IF NOT EXISTS produk (
    id               INT AUTO_INCREMENT PRIMARY KEY,
    nama_produk      VARCHAR(200) NOT NULL,
    kategori_produk  VARCHAR(100) NOT NULL,
    deskripsi        TEXT,
    harga            DECIMAL(12,2) NOT NULL DEFAULT 0,
    stok             INT NOT NULL DEFAULT 0,
    foto_produk      VARCHAR(255) DEFAULT NULL,
    status_produk    ENUM('aktif','nonaktif') DEFAULT 'aktif',
    created_at       TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at       TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ============================================================
-- TABEL NOTIFIKASI
-- ============================================================
CREATE TABLE IF NOT EXISTS notifikasi (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    id_user     INT DEFAULT NULL,
    id_admin    INT DEFAULT NULL,
    judul       VARCHAR(200) NOT NULL,
    pesan       TEXT NOT NULL,
    tipe        ENUM('info','success','warning','danger') DEFAULT 'info',
    is_read     TINYINT(1) DEFAULT 0,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ============================================================
-- DATA SAMPLE PRODUK HERBALIFE
-- ============================================================
INSERT INTO produk (nama_produk, kategori_produk, deskripsi, harga, stok, status_produk) VALUES
('Formula 1 Shake Vanilla',   'Meal Replacement', 'Suplemen pengganti makan kaya protein, vitamin, dan mineral. Ideal untuk program penurunan berat badan dan pemeliharaan tubuh ideal.', 385000, 50, 'aktif'),
('Formula 1 Shake Chocolate', 'Meal Replacement', 'Formula 1 rasa cokelat yang lezat. Mengandung 21 vitamin dan mineral penting untuk mendukung nutrisi harian.', 385000, 40, 'aktif'),
('Formula 3 PPP',             'Protein',          'Personalized Protein Powder. Bubuk protein tinggi yang mudah dicampur untuk membantu membangun dan mempertahankan massa otot.', 410000, 35, 'aktif'),
('Herbal Aloe Concentrate',   'Minuman Sehat',    'Konsentrat lidah buaya premium untuk mendukung sistem pencernaan yang sehat dan hidrasi optimal tubuh.', 310000, 60, 'aktif'),
('Multivitamin Complex',      'Suplemen',         'Kompleks multivitamin dan mineral esensial untuk mendukung kesehatan optimal dan sistem imun tubuh.', 275000, 80, 'aktif'),
('Cell Activator',            'Suplemen',         'Suplemen untuk meningkatkan penyerapan nutrisi pada tingkat seluler. Membantu proses metabolisme tubuh.', 290000, 45, 'aktif'),
('Total Control',             'Energi',           'Formula energi dengan kafein alami dari teh hijau dan guarana. Tingkatkan fokus dan metabolisme tanpa efek samping berlebihan.', 320000, 30, 'aktif'),
('Niteworks',                 'Kardiovaskular',   'Formula asam amino untuk mendukung kesehatan jantung dan peredaran darah. Mengandung L-Arginine dan L-Citrulline premium.', 650000, 25, 'aktif');
