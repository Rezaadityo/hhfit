-- ============================================================
--  HH-FIT DATABASE LENGKAP v4.0
--  Import file INI SAJA di phpMyAdmin → tab SQL
--  (Menggantikan database.sql + migration.sql + migration_v3.sql)
-- ============================================================

DROP DATABASE IF EXISTS hhfitmain;
CREATE DATABASE hhfitmain CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE hhfitmain;

-- ── users ────────────────────────────────────────────────────
CREATE TABLE users (
    id_user    INT AUTO_INCREMENT PRIMARY KEY,
    nama       VARCHAR(100) NOT NULL,
    email      VARCHAR(100) NOT NULL UNIQUE,
    password   VARCHAR(255) NOT NULL,
    role       ENUM('member','admin') DEFAULT 'member',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ── admin ────────────────────────────────────────────────────
CREATE TABLE admin (
    id_admin   INT AUTO_INCREMENT PRIMARY KEY,
    nama       VARCHAR(100) NOT NULL,
    email      VARCHAR(100) NOT NULL UNIQUE,
    password   VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ── member ───────────────────────────────────────────────────
CREATE TABLE member (
    id_member      INT AUTO_INCREMENT PRIMARY KEY,
    id_user        INT NOT NULL,
    no_hp          VARCHAR(20),
    alamat         TEXT,
    tanggal_daftar DATE DEFAULT (CURDATE()),
    status         ENUM('aktif','nonaktif') DEFAULT 'aktif',
    FOREIGN KEY (id_user) REFERENCES users(id_user) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ── kelas ────────────────────────────────────────────────────
CREATE TABLE kelas (
    id_kelas   INT AUTO_INCREMENT PRIMARY KEY,
    nama_kelas VARCHAR(100) NOT NULL,
    deskripsi  TEXT,
    jadwal     DATETIME NOT NULL,
    kuota      INT DEFAULT 20,
    harga      DECIMAL(10,2) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ── booking ──────────────────────────────────────────────────
CREATE TABLE booking (
    id_booking      INT AUTO_INCREMENT PRIMARY KEY,
    id_member       INT NOT NULL,
    id_kelas        INT NOT NULL,
    tanggal_booking TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    batas_bayar     DATETIME,
    status          ENUM('booked','cancel','selesai') DEFAULT 'booked',
    FOREIGN KEY (id_member) REFERENCES member(id_member) ON DELETE CASCADE,
    FOREIGN KEY (id_kelas)  REFERENCES kelas(id_kelas)  ON DELETE CASCADE
) ENGINE=InnoDB;

-- ── pembayaran (untuk booking kelas) ─────────────────────────
CREATE TABLE pembayaran (
    id_pembayaran INT AUTO_INCREMENT PRIMARY KEY,
    id_booking    INT NOT NULL,
    metode        ENUM('Transfer Bank','QRIS','Cash') DEFAULT 'Cash',
    jumlah        DECIMAL(10,2) DEFAULT 0,
    bukti_transfer VARCHAR(255),
    tanggal       DATE,
    status        ENUM('belum','menunggu_verifikasi','diterima','ditolak') DEFAULT 'belum',
    alasan_tolak  TEXT DEFAULT NULL,
    verified_at   DATETIME DEFAULT NULL,
    verified_by   INT DEFAULT NULL,
    created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (id_booking) REFERENCES booking(id_booking) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ── konsultasi ───────────────────────────────────────────────
CREATE TABLE konsultasi (
    id_konsultasi INT AUTO_INCREMENT PRIMARY KEY,
    id_member     INT NOT NULL,
    subjek        VARCHAR(200),
    pesan         TEXT NOT NULL,
    balasan       TEXT,
    status        ENUM('pending','dibalas') DEFAULT 'pending',
    created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (id_member) REFERENCES member(id_member) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ── progres ──────────────────────────────────────────────────
CREATE TABLE progres (
    id_progres    INT AUTO_INCREMENT PRIMARY KEY,
    id_member     INT NOT NULL,
    tanggal       DATE NOT NULL,
    berat_badan   DECIMAL(5,2),
    tinggi_badan  DECIMAL(5,2),
    catatan       TEXT,
    created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (id_member) REFERENCES member(id_member) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ── produk ───────────────────────────────────────────────────
CREATE TABLE produk (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    nama_produk     VARCHAR(200) NOT NULL,
    kategori_produk VARCHAR(100) NOT NULL,
    deskripsi       TEXT,
    harga           DECIMAL(12,2) NOT NULL DEFAULT 0,
    stok            INT NOT NULL DEFAULT 0,
    foto_produk     VARCHAR(255) DEFAULT NULL,
    status_produk   ENUM('aktif','nonaktif') DEFAULT 'aktif',
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ── transaksi (pesanan produk Herbalife) ─────────────────────
CREATE TABLE transaksi (
    id_transaksi    INT AUTO_INCREMENT PRIMARY KEY,
    id_member       INT NOT NULL,
    kode_transaksi  VARCHAR(30) NOT NULL UNIQUE,
    total_harga     DECIMAL(12,2) NOT NULL DEFAULT 0,
    metode_bayar    ENUM('QRIS','Transfer Bank','Cash') DEFAULT 'QRIS',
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

-- ── detail_transaksi ─────────────────────────────────────────
CREATE TABLE detail_transaksi (
    id_detail    INT AUTO_INCREMENT PRIMARY KEY,
    id_transaksi INT NOT NULL,
    id_produk    INT NOT NULL,
    nama_produk  VARCHAR(200) NOT NULL,
    harga_satuan DECIMAL(12,2) NOT NULL,
    qty          INT NOT NULL DEFAULT 1,
    subtotal     DECIMAL(12,2) NOT NULL,
    FOREIGN KEY (id_transaksi) REFERENCES transaksi(id_transaksi) ON DELETE CASCADE,
    FOREIGN KEY (id_produk)    REFERENCES produk(id)              ON DELETE RESTRICT
) ENGINE=InnoDB;

-- ── notifikasi ───────────────────────────────────────────────
CREATE TABLE notifikasi (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    id_user    INT DEFAULT NULL,
    id_admin   INT DEFAULT NULL,
    judul      VARCHAR(200) NOT NULL,
    pesan      TEXT NOT NULL,
    tipe       ENUM('info','success','warning','danger') DEFAULT 'info',
    is_read    TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ============================================================
-- DATA AWAL: Admin
-- Email: admin@hhfit.com | Password: admin123
-- ============================================================
INSERT INTO admin (nama, email, password) VALUES
('Super Admin', 'admin@hhfit.com', '$2y$12$eImiTXuWVxfM37uY4JANjOe5XscKAlEoyAg8cbOV.OFi1S5kx5o6.');

-- ============================================================
-- DATA KELAS SAMPLE
-- ============================================================
INSERT INTO kelas (nama_kelas, deskripsi, jadwal, kuota, harga) VALUES
('Yoga Morning',   'Kelas yoga pagi hari untuk pemula dan menengah. Fokus pada fleksibilitas dan ketenangan pikiran.',      DATE_ADD(NOW(), INTERVAL 1 DAY),  15, 75000),
('HIIT Cardio',    'High Intensity Interval Training. Membakar kalori maksimal dalam waktu singkat.',                        DATE_ADD(NOW(), INTERVAL 2 DAY),  20, 100000),
('Zumba Dance',    'Olahraga seru dengan tarian latin yang menyenangkan. Cocok untuk semua usia.',                           DATE_ADD(NOW(), INTERVAL 3 DAY),  25, 85000),
('Body Combat',    'Latihan intensitas tinggi terinspirasi bela diri. Tingkatkan kekuatan dan ketahanan.',                   DATE_ADD(NOW(), INTERVAL 4 DAY),  20, 100000),
('Pilates',        'Kelas pilates untuk memperkuat otot inti dan meningkatkan postur tubuh.',                                DATE_ADD(NOW(), INTERVAL 5 DAY),  15, 90000),
('Spinning Bike',  'Latihan sepeda statis intensitas tinggi. Ideal untuk kesehatan jantung.',                                DATE_ADD(NOW(), INTERVAL 6 DAY),  18, 80000);

-- ============================================================
-- DATA PRODUK MINUMAN HERBALIFE
-- ============================================================
INSERT INTO produk (nama_produk, kategori_produk, deskripsi, harga, stok, status_produk) VALUES
('HHFit Mango Royale',   'Minuman Sehat',   'Kesegaran maksimal dengan perpaduan mangga pilihan dan nutrisi Herbalife. Kaya vitamin A & C untuk memperkuat sistem imunitas tubuh, sekaligus mendukung pencernaan yang sehat dan lancar.',                              35000, 100, 'aktif'),
('HHFit Lychee Breeze',  'Minuman Sehat',   'Hidrasi instan yang menyegarkan dari ekstrak leci pilihan. Kaya antioksidan tinggi yang membantu melindungi sel tubuh, menjaga kebugaran kulit, dan membuat tubuh terasa segar sepanjang hari.',                          35000, 100, 'aktif'),
('HHFit Dragon Fuel',    'Pre-Workout',     'Minuman pre-workout berbasis buah naga untuk meningkatkan energi dan stamina sebelum olahraga. Formula Herbalife menyiapkan otot dan metabolisme agar siap tampil maksimal.',                                             40000,  80, 'aktif'),
('HHFit Matcha Supreme', 'Fat Burner',      'Paduan matcha premium dan formula Herbalife untuk meningkatkan fokus mental. Kaya katekin antioksidan yang terbukti membantu membakar lemak dan meningkatkan metabolisme.',                                               38000,  90, 'aktif'),
('HHFit Purple Fusion',  'Recovery',        'Perpaduan berry pilihan kaya antioksidan. Membantu mempercepat pemulihan otot setelah latihan intens, menangkal radikal bebas, dan menjaga daya tahan tubuh.',                                                            40000,  75, 'aktif'),
('HHFit Choco Titan',    'Post-Workout',    'Minuman post-workout berbasis cokelat dengan protein tinggi. Mendukung pembentukan dan pemulihan otot secara efektif setelah latihan intensitas tinggi.',                                                                  42000,  85, 'aktif'),
('HHFit Pink Spark',     'Energi',          'Mood booster energi rendah kalori dengan rasa buah tropis. Memberikan energi instan, memperbaiki suasana hati, dan membuat tetap bersemangat tanpa rasa bersalah.',                                                       33000, 120, 'aktif'),
('HHFit Lemon Fresh+',   'Detox',           'Formula detoks alami berbasis lemon segar. Membantu membersihkan racun, melancarkan pencernaan, dan menyeimbangkan pH tubuh untuk tubuh yang lebih ringan dan segar.',                                                    35000, 110, 'aktif'),
('HHFit Coffee Boost',   'Energi',          'Paduan kopi arabika premium dan formula Herbalife. Tingkatkan fokus dan energi ekstra tanpa gula berlebih. Pilihan cerdas untuk morning routine!',                                                                        38000,  95, 'aktif'),
('HHFit Vanilla Balance','Meal Replacement','Formula meal replacement rasa vanilla yang mengenyangkan lebih lama berkat protein dan serat tinggi. Ideal untuk manajemen berat badan sebagai pengganti sarapan atau makan siang.',                                       45000,  70, 'aktif'),
('HHFit Tropical Rush',  'Recovery',        'Kombinasi buah tropis kaya elektrolit alami. Mengembalikan keseimbangan elektrolit yang hilang setelah aktivitas intensif agar pulih lebih cepat.',                                                                        37000, 100, 'aktif'),
('HHFit Berry Burst',    'Kesehatan',       'Campuran buah beri terbaik kaya flavonoid untuk menjaga kesehatan jantung dan pembuluh darah. Bantu turunkan tekanan darah dan jaga sirkulasi darah.',                                                                     39000,  90, 'aktif'),
('HHFit Green Vitality', 'Detox',           'Superfood drink kaya serat, klorofil, dan nutrisi dari sayuran hijau. Mendukung detoksifikasi total, memberikan energi berkelanjutan, dan menjaga keseimbangan gizi.',                                                    40000,  85, 'aktif'),
('HHFit Mocha Power',    'Pre-Workout',     'Kombinasi cokelat dan kopi yang harmonis. Membangkitkan stamina sebelum aktivitas fisik sekaligus memanjakan lidah dengan kelezatan yang menyehatkan.',                                                                    42000,  80, 'aktif'),
('HHFit Citrus Charge',  'Fat Burner',      'Ledakan vitamin C alami dari jeruk, lemon, dan grapefruit. Bantu bakar kalori ekstra, percepat metabolisme, dan segarkan tubuh seharian.',                                                                                36000, 105, 'aktif');
