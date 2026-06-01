-- ============================================================
--  HHFIT MIGRATION v3.0
--  Jalankan di phpMyAdmin → tab SQL
--  (Setelah migration.sql v2.0 sudah dijalankan)
-- ============================================================
USE hhfitmain;

-- ── Tabel Transaksi (header) ──────────────────────────────────
CREATE TABLE IF NOT EXISTS transaksi (
    id_transaksi    INT AUTO_INCREMENT PRIMARY KEY,
    id_member       INT NOT NULL,
    kode_transaksi  VARCHAR(30) NOT NULL UNIQUE,
    total_harga     DECIMAL(12,2) NOT NULL DEFAULT 0,
    metode_bayar    ENUM('Transfer Bank','QRIS','Cash') DEFAULT 'Transfer Bank',
    bukti_bayar     VARCHAR(255) DEFAULT NULL,
    status          ENUM('pending','menunggu_verifikasi','diterima','ditolak') DEFAULT 'pending',
    alasan_tolak    TEXT DEFAULT NULL,
    catatan         TEXT DEFAULT NULL,
    verified_by     INT DEFAULT NULL,
    verified_at     DATETIME DEFAULT NULL,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (id_member) REFERENCES member(id_member) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ── Tabel Detail Transaksi (items) ───────────────────────────
CREATE TABLE IF NOT EXISTS detail_transaksi (
    id_detail       INT AUTO_INCREMENT PRIMARY KEY,
    id_transaksi    INT NOT NULL,
    id_produk       INT NOT NULL,
    nama_produk     VARCHAR(200) NOT NULL,  -- snapshot nama saat transaksi
    harga_satuan    DECIMAL(12,2) NOT NULL,
    qty             INT NOT NULL DEFAULT 1,
    subtotal        DECIMAL(12,2) NOT NULL,
    FOREIGN KEY (id_transaksi) REFERENCES transaksi(id_transaksi) ON DELETE CASCADE,
    FOREIGN KEY (id_produk)    REFERENCES produk(id)              ON DELETE RESTRICT
) ENGINE=InnoDB;

-- ── Data produk minuman HHFit Herbalife ──────────────────────
INSERT INTO produk (nama_produk, kategori_produk, deskripsi, harga, stok, status_produk) VALUES
('HHFit Mango Royale',   'Minuman Sehat', 'Kesegaran maksimal dengan perpaduan mangga pilihan dan nutrisi Herbalife. Kaya vitamin A & C untuk memperkuat sistem imunitas tubuh, sekaligus mendukung pencernaan yang sehat dan lancar. Cocok dinikmati kapan saja!', 35000, 100, 'aktif'),
('HHFit Lychee Breeze',  'Minuman Sehat', 'Rasakan hidrasi instan yang menyegarkan dari ekstrak leci pilihan. Kaya antioksidan tinggi yang membantu melindungi sel tubuh dari kerusakan, menjaga kebugaran kulit, dan membuat tubuh terasa segar sepanjang hari.', 35000, 100, 'aktif'),
('HHFit Dragon Fuel',    'Pre-Workout',   'Minuman pre-workout berbasis buah naga yang membantu meningkatkan energi dan stamina sebelum olahraga. Formula Herbalife-nya menyiapkan otot dan metabolisme tubuh agar siap tampil maksimal di setiap sesi latihan.', 40000, 80,  'aktif'),
('HHFit Matcha Supreme', 'Fat Burner',    'Paduan matcha premium grade dan formula Herbalife untuk meningkatkan fokus mental dan konsentrasi. Kaya katekin antioksidan yang terbukti membantu membakar lemak, meningkatkan metabolisme, dan menjaga kesehatan jantung.', 38000, 90,  'aktif'),
('HHFit Purple Fusion',  'Recovery',      'Perpaduan berry pilihan — blueberry, blackberry, dan acai — yang kaya antioksidan kuat. Membantu mempercepat pemulihan otot setelah latihan intens, menangkal radikal bebas, dan menjaga daya tahan tubuh tetap optimal.', 40000, 75,  'aktif'),
('HHFit Choco Titan',    'Post-Workout',  'Minuman post-workout berbasis cokelat dengan kandungan protein tinggi dari formula Herbalife. Mendukung proses pembentukan dan pemulihan otot secara efektif setelah latihan intensitas tinggi. Lezat, bergizi, dan mengenyangkan!', 42000, 85,  'aktif'),
('HHFit Pink Spark',     'Energi',        'Minuman mood booster energi rendah kalori dengan rasa buah tropis yang menyegarkan. Memberikan energi instan untuk aktivitas harianmu, memperbaiki suasana hati, dan membuatmu tetap bersemangat tanpa rasa bersalah.', 33000, 120, 'aktif'),
('HHFit Lemon Fresh+',   'Detox',         'Formula detoks alami berbasis lemon segar yang membantu membersihkan racun dalam tubuh, melancarkan sistem pencernaan, dan menyeimbangkan pH tubuh. Rasakan tubuh yang lebih ringan, segar, dan bersih dari dalam.', 35000, 110, 'aktif'),
('HHFit Coffee Boost',   'Energi',        'Paduan kopi arabika premium dan formula Herbalife untuk asupan kafein yang sehat dan terkontrol. Tingkatkan fokus, konsentrasi, dan energi ekstra tanpa kandungan gula berlebih. Pilihan cerdas untuk morning routine-mu!', 38000, 95,  'aktif'),
('HHFit Vanilla Balance','Meal Replacement','Formula meal replacement rasa vanilla yang mengenyangkan lebih lama berkat kandungan protein dan serat tinggi dari Herbalife. Ideal untuk program manajemen berat badan sebagai pengganti sarapan atau makan siang yang sehat.', 45000, 70,  'aktif'),
('HHFit Tropical Rush',  'Recovery',      'Kombinasi buah tropis — nanas, kelapa, dan pepaya — yang kaya elektrolit alami. Membantu mengembalikan keseimbangan elektrolit tubuh yang hilang setelah beraktivitas intensif, sehingga kamu pulih lebih cepat dan segar kembali.', 37000, 100, 'aktif'),
('HHFit Berry Burst',    'Kesehatan',     'Campuran buah beri terbaik yang kaya flavonoid dan antosianin untuk menjaga kesehatan jantung dan pembuluh darah. Bantu turunkan tekanan darah, jaga sirkulasi darah tetap lancar, dan lindungi sistem kardiovaskular kamu.', 39000, 90,  'aktif'),
('HHFit Green Vitality', 'Detox',         'Superfood drink premium kaya serat, klorofil, dan nutrisi esensial dari sayuran hijau terpilih. Mendukung proses detoksifikasi total tubuh, memberikan energi berkelanjutan sepanjang hari, dan menjaga keseimbangan gizi harian.', 40000, 85,  'aktif'),
('HHFit Mocha Power',    'Pre-Workout',   'Kombinasi cokelat dan kopi yang harmonis dalam satu minuman lezat dan menyehatkan. Membangkitkan stamina dan energi sebelum aktivitas fisik, sekaligus memanjakan lidahmu. Nikmati kelezatan tanpa rasa bersalah!', 42000, 80,  'aktif'),
('HHFit Citrus Charge',  'Fat Burner',    'Ledakan vitamin C alami dari jeruk, lemon, dan grapefruit untuk membantu membakar kalori ekstra dan mempercepat metabolisme tubuh. Menyegarkan tubuh seharian, meningkatkan imunitas, dan mendukung program diet harianmu.', 36000, 105, 'aktif')
ON DUPLICATE KEY UPDATE stok = stok; -- Hindari duplikasi jika sudah ada
