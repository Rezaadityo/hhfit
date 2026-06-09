-- ============================================================
--  HH-FIT DATABASE
--  Nama Database: hhfitmain
--  Import file ini di phpMyAdmin → tab SQL
-- ============================================================

CREATE DATABASE IF NOT EXISTS hhfitmain CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE hhfitmain;

-- ============================================================
-- TABEL USERS
-- ============================================================
CREATE TABLE IF NOT EXISTS users (
    id_user INT AUTO_INCREMENT PRIMARY KEY,
    nama VARCHAR(100) NOT NULL,
    email VARCHAR(100) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    role ENUM('member','admin') DEFAULT 'member',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ============================================================
-- TABEL ADMIN
-- ============================================================
CREATE TABLE IF NOT EXISTS admin (
    id_admin INT AUTO_INCREMENT PRIMARY KEY,
    nama VARCHAR(100) NOT NULL,
    email VARCHAR(100) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ============================================================
-- TABEL MEMBER
-- ============================================================
CREATE TABLE IF NOT EXISTS member (
    id_member INT AUTO_INCREMENT PRIMARY KEY,
    id_user INT NOT NULL,
    no_hp VARCHAR(20),
    alamat TEXT,
    tanggal_daftar DATE DEFAULT (CURDATE()),
    status ENUM('aktif','nonaktif') DEFAULT 'aktif',
    FOREIGN KEY (id_user) REFERENCES users(id_user) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ============================================================
-- TABEL KELAS
-- ============================================================
CREATE TABLE IF NOT EXISTS kelas (
    id_kelas INT AUTO_INCREMENT PRIMARY KEY,
    nama_kelas VARCHAR(100) NOT NULL,
    deskripsi TEXT,
    jadwal DATETIME NOT NULL,
    kuota INT DEFAULT 20,
    harga DECIMAL(10,2) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ============================================================
-- TABEL BOOKING
-- ============================================================
CREATE TABLE IF NOT EXISTS booking (
    id_booking INT AUTO_INCREMENT PRIMARY KEY,
    id_member INT NOT NULL,
    id_kelas INT NOT NULL,
    tanggal_booking TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    batas_bayar DATETIME,
    status ENUM('booked','cancel','selesai') DEFAULT 'booked',
    FOREIGN KEY (id_member) REFERENCES member(id_member) ON DELETE CASCADE,
    FOREIGN KEY (id_kelas) REFERENCES kelas(id_kelas) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ============================================================
-- TABEL PEMBAYARAN
-- ============================================================
CREATE TABLE IF NOT EXISTS pembayaran (
    id_pembayaran INT AUTO_INCREMENT PRIMARY KEY,
    id_booking INT NOT NULL,
    metode ENUM('Transfer Bank','QRIS','Cash') DEFAULT 'Cash',
    jumlah DECIMAL(10,2) DEFAULT 0,
    bukti_transfer VARCHAR(255),
    tanggal DATE,
    status ENUM('belum','lunas') DEFAULT 'belum',
    keterangan TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (id_booking) REFERENCES booking(id_booking) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ============================================================
-- TABEL KONSULTASI
-- ============================================================
CREATE TABLE IF NOT EXISTS konsultasi (
    id_konsultasi INT AUTO_INCREMENT PRIMARY KEY,
    id_member INT NOT NULL,
    subjek VARCHAR(200),
    pesan TEXT NOT NULL,
    balasan TEXT,
    status ENUM('pending','dibalas') DEFAULT 'pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (id_member) REFERENCES member(id_member) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ============================================================
-- TABEL PROGRES (tracking berat badan dll)
-- ============================================================
CREATE TABLE IF NOT EXISTS progres (
    id_progres INT AUTO_INCREMENT PRIMARY KEY,
    id_member INT NOT NULL,
    tanggal DATE NOT NULL,
    berat_badan DECIMAL(5,2),
    tinggi_badan DECIMAL(5,2),
    catatan TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (id_member) REFERENCES member(id_member) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ============================================================
-- DATA AWAL: ADMIN
-- Email: admin@hhfit.com | Password: admin123
-- ============================================================
INSERT INTO admin (nama, email, password) VALUES
('Super Admin', 'admin@hhfit.com', '$2y$12$eImiTXuWVxfM37uY4JANjOe5XscKAlEoyAg8cbOV.OFi1S5kx5o6.');

-- ============================================================
-- DATA AWAL: KELAS SAMPLE
-- ============================================================
INSERT INTO kelas (nama_kelas, deskripsi, jadwal, kuota, harga) VALUES
('Yoga Morning', 'Kelas yoga pagi hari untuk pemula dan menengah. Fokus pada fleksibilitas dan ketenangan pikiran.', DATE_ADD(NOW(), INTERVAL 1 DAY), 15, 75000),
('HIIT Cardio', 'High Intensity Interval Training. Membakar kalori maksimal dalam waktu singkat.', DATE_ADD(NOW(), INTERVAL 2 DAY), 20, 100000),
('Zumba Dance', 'Olahraga seru dengan tarian latin yang menyenangkan. Cocok untuk semua usia.', DATE_ADD(NOW(), INTERVAL 3 DAY), 25, 85000),
('Body Combat', 'Latihan intensitas tinggi terinspirasi bela diri. Tingkatkan kekuatan dan ketahanan.', DATE_ADD(NOW(), INTERVAL 4 DAY), 20, 100000),
('Pilates', 'Kelas pilates untuk memperkuat otot inti dan meningkatkan postur tubuh.', DATE_ADD(NOW(), INTERVAL 5 DAY), 15, 90000),
('Spinning Bike', 'Latihan sepeda statis intensitas tinggi. Ideal untuk kesehatan jantung.', DATE_ADD(NOW(), INTERVAL 6 DAY), 18, 80000);

-- ============================================================
-- PATCH v2.0 (sudah digabung, import sekali)
-- ============================================================
ALTER TABLE pembayaran
    MODIFY COLUMN status ENUM('belum','menunggu_verifikasi','diterima','ditolak') DEFAULT 'belum';

ALTER TABLE pembayaran
    ADD COLUMN IF NOT EXISTS alasan_tolak TEXT DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS verified_at DATETIME DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS verified_by INT DEFAULT NULL;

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

INSERT IGNORE INTO produk (nama_produk, kategori_produk, deskripsi, harga, stok, status_produk) VALUES
('Formula 1 Shake Vanilla',   'Meal Replacement', 'Suplemen pengganti makan kaya protein, vitamin, dan mineral untuk program penurunan berat badan.', 385000, 50, 'aktif'),
('Formula 1 Shake Chocolate', 'Meal Replacement', 'Formula 1 rasa cokelat mengandung 21 vitamin dan mineral penting untuk nutrisi harian.', 385000, 40, 'aktif'),
('Formula 3 PPP',             'Protein',          'Personalized Protein Powder untuk membangun dan mempertahankan massa otot.', 410000, 35, 'aktif'),
('Herbal Aloe Concentrate',   'Minuman Sehat',    'Konsentrat lidah buaya premium untuk sistem pencernaan sehat dan hidrasi optimal.', 310000, 60, 'aktif'),
('Multivitamin Complex',      'Suplemen',         'Kompleks multivitamin dan mineral esensial untuk kesehatan optimal dan sistem imun.', 275000, 80, 'aktif'),
('Cell Activator',            'Suplemen',         'Suplemen untuk meningkatkan penyerapan nutrisi pada tingkat seluler.', 290000, 45, 'aktif'),
('Total Control',             'Energi',           'Formula energi dengan kafein alami teh hijau dan guarana untuk fokus dan metabolisme.', 320000, 30, 'aktif'),
('Niteworks',                 'Kardiovaskular',   'Formula asam amino L-Arginine dan L-Citrulline untuk kesehatan jantung dan peredaran darah.', 650000, 25, 'aktif');
