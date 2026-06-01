<?php
$host     = "localhost";
$username = "root";
$password = "";
$database = "hhfitmain";

$koneksi = new mysqli($host, $username, $password, $database);

if ($koneksi->connect_error) {
    die("<div style='font-family:sans-serif;background:#1a0000;color:#ff6b6b;padding:30px;border-radius:10px;margin:20px;border:1px solid #ff0000;'>
        <h3>❌ Database Tidak Terkoneksi</h3>
        <p>Error: " . $koneksi->connect_error . "</p>
        <p>Pastikan:</p>
        <ul>
            <li>XAMPP MySQL sudah Running (hijau)</li>
            <li>Database <strong>hhfitmain</strong> sudah dibuat di phpMyAdmin</li>
            <li>File <strong>database.sql</strong> sudah di-import</li>
        </ul>
    </div>");
}

$koneksi->set_charset("utf8mb4");
