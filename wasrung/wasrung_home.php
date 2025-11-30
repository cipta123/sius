<?php
session_start();
include "../config.php";

// ====================================
//    LOGIN MENGGUNAKAN USERNAME DAN PASSWORD
// ====================================
$showDashboard = false;
$notifPassword = "";

// Jika input username dan password disubmit
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['username'], $_POST['password'])) {

    $username = trim($_POST['username']);
    $password = trim($_POST['password']);

    // Ambil pengawas dari tabel pengawas_ruang menggunakan id_pengawas sebagai username
    $q = mysqli_query($conn2, "
        SELECT * FROM pengawas_ruang 
        WHERE id_pengawas = '".mysqli_real_escape_string($conn2, $username)."'
        LIMIT 1
    ");

    if (mysqli_num_rows($q) > 0) {
        $d = mysqli_fetch_assoc($q);

        // Cek password (default 123456, atau dari kolom password jika ada)
        $stored_password = isset($d['password']) ? trim($d['password']) : '123456';
        
        // Jika password kosong di database, gunakan default 123456
        if (empty($stored_password)) {
            $stored_password = '123456';
        }

        if ($stored_password === $password) {
            $_SESSION['pengawas_unlock'] = true;
            $_SESSION['nama']            = $d['nama_pengawas'];
            $_SESSION['id_pengawas']     = $d['id_pengawas'];

            header("Location: wasrung_home.php");
            exit;
        } else {
            $notifPassword = "<div style='color:red;font-weight:bold;margin-top:10px;'>Login Gagal: Password salah.</div>";
        }

    } else {
        $notifPassword = "<div style='color:red;font-weight:bold;margin-top:10px;'>Login Gagal: Username (ID Pengawas) tidak ditemukan.</div>";
    }
}

// Support untuk passcode lama (backward compatibility)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['passcode']) && !isset($_POST['username'])) {
    $input = trim($_POST['passcode']);

    $q = mysqli_query($conn2, "
        SELECT * FROM pengawas_ruang 
        WHERE id_pengawas = '".mysqli_real_escape_string($conn2,$input)."'
        LIMIT 1
    ");

    if (mysqli_num_rows($q) > 0) {
        $d = mysqli_fetch_assoc($q);

        $_SESSION['pengawas_unlock'] = true;
        $_SESSION['nama']            = $d['nama_pengawas'];
        $_SESSION['id_pengawas']     = $d['id_pengawas'];

        $showDashboard = true;

    } else {
        $notifPassword = "<div style='color:red;font-weight:bold;margin-top:10px;'>ID Pengawas tidak ditemukan!</div>";
    }
}

// Sudah login sebelumnya
if (isset($_SESSION['pengawas_unlock']) && $_SESSION['pengawas_unlock'] === true) {
    $showDashboard = true;
}

?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<title>Mobile Dashboard</title>

<style>
    body {margin:0;font-family:Arial;background:#f2f4f8;}
    .container {max-width:480px;margin:0 auto;padding:15px;}
    .header {display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;}
    .profile {display:flex;align-items:center;gap:10px;}
    .profile img {width:50px;height:50px;border-radius:50%;object-fit:cover;}

    /* Tombol Logout DITAMBAHKAN */
    .btn-logout { 
        margin-left: auto; /* Mendorong tombol ke kanan */
        background: #e74c3c; /* Warna merah untuk logout */
        color: white;
        text-decoration: none;
        padding: 8px 12px;
        border-radius: 8px;
        font-weight: bold;
        font-size: 14px;
        white-space: nowrap;
        align-self: center; /* Memastikan posisi vertikal di tengah */
        transition: background 0.2s;
    }
    .btn-logout:hover {
        background: #c0392b;
    }
    /* Akhir Tombol Logout */

    .purple-card {
        background:#6a4ff7;
        color:#fff;
        padding:20px;
        border-radius:20px;
        display:flex;
        justify-content:space-between;
        margin-bottom:20px;
    }
    .purple-item {
        text-align:center;
        flex:1;
        margin:0 5px;
        border-radius:15px;
        padding:10px;
        background:#7a5df9;
        color:white;
        cursor:pointer; 
    }
    .purple-item:hover { 
        background:#8a6dfa;
    }

    .card {background:#fff;border-radius:15px;padding:20px;box-shadow:0 4px 12px rgba(0,0,0,0.1);text-align:center;margin-bottom:15px;}

    /* LOGIN BOX */
    .lock-box{
        max-width:360px;
        margin:70px auto;
        background:white;
        padding:25px;
        border-radius:15px;
        text-align:center;
        box-shadow:0 5px 15px rgba(0,0,0,0.2);
    }
    .lock-input{
        width:100%;
        padding:12px;
        margin-top:10px;
        border-radius:10px;
        border:1px solid #bbb;
        font-size:16px;
        text-align:center;
    }
    .btn-lock{
        width:100%;
        padding:12px;
        margin-top:15px;
        border:none;
        background:#6a4ff7;
        color:white;
        border-radius:10px;
        font-size:16px;
        cursor:pointer;
    }
</style>
</head>
<body>

<?php if(!$showDashboard): ?>

<div class="lock-box">
    <h3>Login Manajemen</h3>
    <p>Masukkan ID Pengawas dan password untuk mengakses dashboard.</p>

    <form method="post" action="wasrung_home.php">
        <label style="font-size:13px;color:#475569;display:block;margin-bottom:6px;text-align:left;">ID Pengawas (Username)</label>
        <input type="text" 
               name="username" 
               class="lock-input" 
               placeholder="Masukkan ID Pengawas"
               autofocus required
               style="text-align:left;padding-left:12px;">

        <label style="font-size:13px;color:#475569;display:block;margin-bottom:6px;margin-top:12px;text-align:left;">Password</label>
        <input type="password" 
               name="password" 
               class="lock-input" 
               placeholder="Masukkan Password"
               required
               style="text-align:left;padding-left:12px;">

        <button type="submit" class="btn-lock">Masuk</button>
    </form>

    <?= $notifPassword ?>
</div>

<?php else: ?>

<div class="container">

    <div class="header">
        <span>&larr;</span>
        <span>&#128722;</span>
    </div>

    <div class="profile">
        <img src="https://i.pravatar.cc/100" />
        <div>
            <strong><?= $_SESSION['nama'] ?></strong><br>
            <small>ID: <?= $_SESSION['id_pengawas'] ?></small>
        </div>
        <a href="logout.php" class="btn-logout">
            Keluar
        </a>
    </div>
    <br>

    <div class="purple-card">
        
        <div class="purple-item" onclick="loadPage('rekap_ujian.php')">
            <h3>📄</h3>
            <small>Rekap Ujian</small>
        </div>
        
        <div class="purple-item" onclick="loadPage('jam_ujian.php')">
            <h3>⏰</h3>
            <small>Jam Ujian</small>
        </div>
        
        <div class="purple-item" onclick="loadPage('tandatangan.php')">
            <h3>✍️</h3>
            <small>Tanda Tangan</small>
        </div>
        
        </div>

    <div id="content-area">
        <div class="card">Silakan pilih menu</div>
    </div>

</div>

<script>
function loadPage(page){
    document.getElementById("content-area").innerHTML =
        '<div class="card">Memuat...</div>';

    fetch(page)
        .then(res => res.text())
        .then(html => {
            document.getElementById("content-area").innerHTML = html;

            document.querySelectorAll(".dynamic-script").forEach(e => e.remove());

            const scripts = document.querySelectorAll("#content-area script");
            scripts.forEach(scr => {
                const s = document.createElement("script");
                s.classList.add("dynamic-script");
                if (scr.src) {
                    s.src = scr.src;
                } else {
                    s.textContent = scr.innerHTML;
                }
                document.body.appendChild(s);
            });
        })
        .catch(() => {
            document.getElementById("content-area").innerHTML =
                '<div class="card">Gagal memuat halaman</div>';
        });
}
</script>

<?php endif; ?>

<script src="https://cdn.jsdelivr.net/npm/signature_pad@4.0.0/dist/signature_pad.umd.min.js"></script>

</body>
</html>