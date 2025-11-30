<?php
session_start();
include "../config.php";

$id = $_SESSION['id_wasling'] ?? '';
if ($id == "") { echo "Session kosong"; exit; }

// ================== SIMPAN TTD ==================
if (isset($_POST['save']) && $_POST['save'] == "1") {

    // Cek kembali apakah user SUDAH punya tanda_tangan
    $cek = mysqli_query($conn2, "SELECT tanda_tangan FROM wasling WHERE id_wasling='$id' LIMIT 1");
    $cek_data = mysqli_fetch_assoc($cek);

    if (!empty($cek_data['tanda_tangan'])) {
        echo "Tanda tangan sudah pernah disimpan! Tidak bisa diubah lagi.";
        exit;
    }

    $data = $_POST['image'];

    $data = str_replace('data:image/png;base64,', '', $data);
    $data = str_replace(' ', '+', $data);

    $imgData = base64_decode($data);

    $filename = $id . '_' . time() . '.png';
    $filepath = 'signature/' . $filename;

    if (file_put_contents($filepath, $imgData)) {

        $filenameEscaped = mysqli_real_escape_string($conn2, $filename);
        $q = mysqli_query($conn2, "
            UPDATE wasling 
            SET tanda_tangan = '$filenameEscaped'
            WHERE id_wasling = '$id'
        ");

        echo $q ? "ok" : "SQL ERROR: " . mysqli_error($conn2);
    } else {
        echo "Gagal menyimpan file!";
    }
    exit;
}

// ================== AMBIL DATA EXISTING ==================
$ttd = "";
$r = mysqli_query($conn2, "SELECT tanda_tangan FROM wasling WHERE id_wasling='$id' LIMIT 1");
if ($r && mysqli_num_rows($r)) {
    $d = mysqli_fetch_assoc($r);
    $ttd = $d['tanda_tangan'] ?? "";
}

?>

<!-- LOAD SIGNATUREPAD.JS -->
<script src="https://cdn.jsdelivr.net/npm/signature_pad@4.1.7/dist/signature_pad.umd.min.js"></script>

<div id="signature-container" class="card">
    <h3>Tanda Tangan WASLING</h3>

<?php if ($ttd != ""): ?>

    <!-- ========== TTD SUDAH ADA ========== -->
    <p style="color:green; font-weight:bold;">Tanda tangan sudah tersimpan.</p>

    <img src="signature/<?= htmlspecialchars($ttd) ?>" 
         style="width:100%; max-width:350px; border:2px solid #999; border-radius:12px;" />

    <p style="margin-top:10px; color:#444;">
        Anda sudah melakukan tanda tangan dan tidak dapat mengubahnya lagi, untuk perubahan silahkan lapor ke PJTU/PJLU.
    </p>

<?php else: ?>

    <!-- ========== TTD BELUM ADA → TAMPILKAN CANVAS ========== -->
    <p>Silakan tanda tangan di area berikut:</p>

    <canvas id="signature-pad"></canvas>

    <div style="margin-top:15px;">
        <button class="btn-ttd btn-reset" onclick="resetPad()">Reset</button>
        <button class="btn-ttd btn-save" onclick="saveSignature()">Simpan</button>
    </div>

<?php endif; ?>

</div>

<style>
#signature-container {
    background: white;
    padding: 20px;
    border-radius: 15px;
    box-shadow: 0 4px 12px rgba(0,0,0,0.1);
    text-align: center;
}

#signature-pad {
    border: 2px dashed #888;
    width: 100%;
    height: 220px;
    border-radius: 10px;
    touch-action: none;
}

.btn-ttd {
    padding: 12px 15px;
    border: none;
    border-radius: 10px;
    margin: 8px;
    cursor: pointer;
    font-size: 15px;
    width: 45%;
}

.btn-reset { background: #bbb; color: black; }
.btn-save  { background: #6a4ff7; color: white; }
</style>

<script>
<?php if ($ttd == ""): ?>

// ========== INIT SIGNATURE PAD ==========
let signaturePad;

function initPad() {
    const canvas = document.getElementById("signature-pad");
    if (!canvas) return;

    function resizeCanvas() {
        const ratio = Math.max(window.devicePixelRatio || 1, 1);
        canvas.width  = canvas.offsetWidth * ratio;
        canvas.height = canvas.offsetHeight * ratio;
        canvas.getContext("2d").scale(ratio, ratio);
    }

    resizeCanvas();
    signaturePad = new SignaturePad(canvas, { backgroundColor: 'white' });

    window.addEventListener("resize", resizeCanvas);
}

// Dipanggil setelah HTML dimasukkan oleh loadPage()
setTimeout(initPad, 100);

// RESET
function resetPad() { if (signaturePad) signaturePad.clear(); }
window.resetPad = resetPad;

// SAVE
function saveSignature() {
    if (!signaturePad || signaturePad.isEmpty()) {
        alert("Tanda tangan masih kosong!");
        return;
    }

    let imgData = signaturePad.toDataURL("image/png");
    let form = new FormData();
    form.append("save", "1");
    form.append("image", imgData);

    fetch("tandatangan.php", {
        method: "POST",
        body: form
    })
    .then(r => r.text())
    .then(res => {
        if (res.trim() === "ok") {
            alert("✔ Tanda tangan berhasil disimpan!");
            loadPage('tandatangan.php'); // reload tampilan
        } else {
            alert(res);
        }
    });
}
window.saveSignature = saveSignature;

<?php endif; ?>
</script>
