<?php
session_start();
include "../config.php";

if (!isset($_SESSION['id_wasling'])) {
    echo "<div class='card'><div style='text-align:center; padding:20px; color:#ef4444;'>Session Wasling tidak ditemukan.</div></div>";
    exit;
}

$id_wasling = $_SESSION['id_wasling'];
$masa = "20252";
$ruang = intval($_GET['ruang'] ?? 0);
$hari = trim($_GET['hari'] ?? '');

if ($ruang <= 0 || empty($hari)) {
    echo "<div class='card'><div style='text-align:center; padding:20px; color:#ef4444;'>Parameter ruang dan hari tidak valid.</div></div>";
    exit;
}

// Validasi bahwa wasling memiliki akses ke ruang ini
$stmt_check = $conn2->prepare("
    SELECT wr.id_pengawas, wr.lokasi, pr.nama_pengawas
    FROM wasling_ruang wr
    LEFT JOIN pengawas_ruang pr
        ON pr.id_pengawas = wr.id_pengawas
        AND CAST(pr.hari AS CHAR) = wr.hari
        AND pr.ruang = wr.no_ruang
        AND pr.masa = ?
    WHERE wr.id_wasling = ? AND wr.no_ruang = ? AND wr.hari = ?
    LIMIT 1
");

$pengawas_info = null;
if ($stmt_check) {
    $stmt_check->bind_param("ssis", $masa, $id_wasling, $ruang, $hari);
    $stmt_check->execute();
    $result_check = $stmt_check->get_result();
    if ($row = $result_check->fetch_assoc()) {
        $pengawas_info = $row;
    }
    $stmt_check->close();
}

if (!$pengawas_info) {
    echo "<div class='card'><div style='text-align:center; padding:20px; color:#ef4444;'>Anda tidak memiliki akses ke ruang ini.</div></div>";
    exit;
}

// Ambil data bahan ujian per jam dari rekap_ujian
$bahan_per_jam = [];
$stmt_bahan = $conn2->prepare("
    SELECT 
        r.jam1, r.jam2, r.jam3, r.jam4, r.jam5
    FROM rekap_ujian r
    LEFT JOIN e_lokasi_uas e 
        ON r.kode_tpu = e.kode_tpu 
        AND e.masa = ?
        AND CAST(r.ruang_ke AS UNSIGNED) BETWEEN CAST(e.ruang_awal AS UNSIGNED) AND CAST(e.ruang_akhir AS UNSIGNED)
        AND CAST(r.hari_ke AS CHAR) = e.hari
    WHERE 
        r.masa = ? 
        AND e.lokasi = ?
        AND r.hari_ke = ?
        AND CAST(r.ruang_ke AS UNSIGNED) = CAST(? AS UNSIGNED)
    LIMIT 1
");

if ($stmt_bahan) {
    $hari_str = (string)$hari;
    $ruang_str = (string)$ruang;
    $stmt_bahan->bind_param("sssss", $masa, $masa, $pengawas_info['lokasi'], $hari_str, $ruang_str);
    $stmt_bahan->execute();
    $result_bahan = $stmt_bahan->get_result();
    if ($row = $result_bahan->fetch_assoc()) {
        $bahan_per_jam = [
            1 => intval($row['jam1'] ?? 0),
            2 => intval($row['jam2'] ?? 0),
            3 => intval($row['jam3'] ?? 0),
            4 => intval($row['jam4'] ?? 0),
            5 => intval($row['jam5'] ?? 0)
        ];
    }
    $stmt_bahan->close();
}

// Fallback: jika tidak ada data di rekap_ujian, ambil dari pengawas_ruang
if (empty($bahan_per_jam) || array_sum($bahan_per_jam) == 0) {
    $stmt_bahan_fallback = $conn2->prepare("
        SELECT jam1, jam2, jam3, jam4, jam5
        FROM pengawas_ruang
        WHERE id_pengawas = ? AND hari = ? AND ruang = ? AND masa = ?
        LIMIT 1
    ");
    
    if ($stmt_bahan_fallback) {
        $hari_int = intval($hari);
        $stmt_bahan_fallback->bind_param("siis", $pengawas_info['id_pengawas'], $hari_int, $ruang, $masa);
        $stmt_bahan_fallback->execute();
        $result_bahan_fallback = $stmt_bahan_fallback->get_result();
        if ($row = $result_bahan_fallback->fetch_assoc()) {
            $bahan_per_jam = [
                1 => intval($row['jam1'] ?? 0),
                2 => intval($row['jam2'] ?? 0),
                3 => intval($row['jam3'] ?? 0),
                4 => intval($row['jam4'] ?? 0),
                5 => intval($row['jam5'] ?? 0)
            ];
        }
        $stmt_bahan_fallback->close();
    }
}

// Jika nama_pengawas masih NULL, coba ambil langsung dari pengawas_ruang berdasarkan ruang dan hari
if (empty($pengawas_info['nama_pengawas']) || $pengawas_info['nama_pengawas'] == 'N/A') {
    $stmt_pengawas = $conn2->prepare("
        SELECT nama_pengawas
        FROM pengawas_ruang
        WHERE ruang = ? AND CAST(hari AS CHAR) = ? AND masa = ?
        LIMIT 1
    ");
    
    if ($stmt_pengawas) {
        $hari_int = intval($hari);
        $stmt_pengawas->bind_param("iis", $ruang, $hari_int, $masa);
        $stmt_pengawas->execute();
        $result_pengawas = $stmt_pengawas->get_result();
        if ($row = $result_pengawas->fetch_assoc()) {
            $pengawas_info['nama_pengawas'] = $row['nama_pengawas'];
        }
        $stmt_pengawas->close();
    }
}

// Ambil data existing per jam jika ada
$existing_data_per_jam = [];
$stmt_existing = $conn2->prepare("
    SELECT * FROM berita_acara_serah_terima
    WHERE id_wasling = ? AND id_pengawas = ? AND hari = ? AND ruang = ? AND masa = ?
    ORDER BY jam_ke ASC
");

if ($stmt_existing) {
    $stmt_existing->bind_param("sssis", $id_wasling, $pengawas_info['id_pengawas'], $hari, $ruang, $masa);
    $stmt_existing->execute();
    $result_existing = $stmt_existing->get_result();
    while ($row = $result_existing->fetch_assoc()) {
        $existing_data_per_jam[$row['jam_ke']] = $row;
    }
    $stmt_existing->close();
}

// Ambil info wasling
$wasling_info = [];
$q_wasling = mysqli_query($conn2, "SELECT nama_wasling, lokasi_tpu FROM wasling WHERE id_wasling='".mysqli_real_escape_string($conn2, $id_wasling)."' LIMIT 1");
if ($q_wasling && mysqli_num_rows($q_wasling) > 0) {
    $wasling_info = mysqli_fetch_assoc($q_wasling);
}
?>

<style>
.berita-acara-form {
    padding: 0;
}

.form-header {
    margin-bottom: 20px;
}

.form-header h2 {
    margin: 0 0 8px;
    font-size: 20px;
    font-weight: 600;
    color: #0f172a;
}

.form-header p {
    margin: 0;
    font-size: 13px;
    color: #64748b;
}

.info-card {
    background: linear-gradient(135deg, #e0f2fe, #e0e7ff);
    border-radius: 12px;
    padding: 16px;
    margin-bottom: 20px;
}

.info-row {
    display: flex;
    justify-content: space-between;
    margin-bottom: 8px;
    font-size: 13px;
}

.info-row:last-child {
    margin-bottom: 0;
}

.info-label {
    color: #64748b;
    font-weight: 500;
}

.info-value {
    color: #0f172a;
    font-weight: 600;
}

.jam-section {
    background: white;
    border-radius: 16px;
    padding: 0;
    margin-bottom: 16px;
    box-shadow: 0 4px 12px rgba(15,23,42,0.08);
    border-left: 4px solid #2979ff;
    overflow: hidden;
}

.jam-section.jam-1 { border-left-color: #0ea5e9; }
.jam-section.jam-2 { border-left-color: #ef4444; }
.jam-section.jam-3 { border-left-color: #f59e0b; }
.jam-section.jam-4 { border-left-color: #10b981; }
.jam-section.jam-5 { border-left-color: #3b82f6; }

.jam-header {
    padding: 16px 20px;
    cursor: pointer;
    user-select: none;
    display: flex;
    align-items: center;
    justify-content: space-between;
    transition: background-color 0.2s;
    border-bottom: 1px solid #e2e8f0;
}

.jam-header:hover {
    background-color: #f8fafc;
}

.jam-title {
    font-size: 18px;
    font-weight: 600;
    color: #0f172a;
    margin: 0;
    display: flex;
    align-items: center;
    gap: 8px;
}

.jam-chevron {
    font-size: 14px;
    color: #64748b;
    transition: transform 0.3s ease;
    display: inline-block;
}

.jam-content {
    padding: 20px;
    max-height: 10000px;
    overflow: hidden;
    transition: max-height 0.4s cubic-bezier(0.4, 0, 0.2, 1), padding 0.3s ease, opacity 0.3s ease;
    opacity: 1;
}

.jam-section.collapsed .jam-content {
    max-height: 0 !important;
    padding-top: 0 !important;
    padding-bottom: 0 !important;
    opacity: 0;
    overflow: hidden;
}

.jam-badge {
    background: linear-gradient(120deg, #00bcd4, #2979ff);
    color: #fff;
    padding: 4px 10px;
    border-radius: 8px;
    font-size: 12px;
    font-weight: 600;
}

.readonly-field {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    padding: 12px 14px;
    font-size: 14px;
    color: #64748b;
    margin-bottom: 12px;
}

.bahan-table {
    width: 100%;
    border-collapse: collapse;
    margin: 12px 0;
    font-size: 13px;
    background: #f8fafc;
    border-radius: 10px;
    overflow: hidden;
}

.bahan-table th {
    background: #e2e8f0;
    color: #475569;
    font-weight: 600;
    padding: 10px 8px;
    text-align: center;
    font-size: 12px;
    border-right: 1px solid #cbd5e1;
}

.bahan-table th:last-child {
    border-right: none;
}

.bahan-table td {
    padding: 10px 8px;
    text-align: center;
    color: #64748b;
    font-weight: 500;
    border-right: 1px solid #e2e8f0;
    border-bottom: 1px solid #e2e8f0;
}

.bahan-table td:last-child {
    border-right: none;
}

.bahan-table tr:last-child td {
    border-bottom: none;
}

.form-group {
    margin-bottom: 16px;
}

.form-label {
    display: block;
    font-size: 13px;
    font-weight: 500;
    color: #475569;
    margin-bottom: 6px;
}

.form-input {
    width: 100%;
    padding: 12px 14px;
    border: 1.5px solid #cbd5f5;
    border-radius: 12px;
    font-size: 14px;
    box-sizing: border-box;
    transition: border-color 0.2s;
    font-family: inherit;
}

.form-input:focus {
    outline: none;
    border-color: #2979ff;
    box-shadow: 0 0 0 3px rgba(41,121,255,0.1);
}

.signature-section {
    margin-top: 20px;
}

.signature-container {
    background: #f8fafc;
    border: 2px dashed #cbd5e1;
    border-radius: 12px;
    padding: 16px;
    margin-bottom: 12px;
}

.signature-pad-wrapper {
    position: relative;
}

.signature-pad-wrapper canvas {
    width: 100%;
    height: 180px;
    border-radius: 8px;
    touch-action: none;
    background: white;
    border: 1px solid #e2e8f0;
}

.signature-actions {
    display: flex;
    gap: 10px;
}

.btn {
    flex: 1;
    padding: 12px;
    border: none;
    border-radius: 10px;
    font-size: 14px;
    font-weight: 600;
    cursor: pointer;
    transition: transform 0.2s, box-shadow 0.2s;
}

.btn:active {
    transform: scale(0.98);
}

.btn-clear {
    background: #f1f5f9;
    color: #475569;
}

.btn-save {
    background: linear-gradient(120deg, #00bcd4, #2979ff);
    color: white;
    width: 100%;
    margin-top: 20px;
}

.btn-edit {
    background: linear-gradient(135deg, #f59e0b, #d97706);
    color: white;
    border: none;
    padding: 10px 16px;
    border-radius: 10px;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.3s ease;
}

.btn-edit:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(245, 158, 11, 0.4);
}

.btn-cancel {
    background: #f1f5f9;
    color: #475569;
    width: 100%;
    margin-top: 10px;
}

.message {
    padding: 12px;
    border-radius: 10px;
    margin-bottom: 16px;
    font-size: 13px;
    font-weight: 500;
    display: none;
}

.message.success {
    background: #d1fae5;
    color: #065f46;
    border: 1px solid #6ee7b7;
}

.message.error {
    background: #fee2e2;
    color: #991b1b;
    border: 1px solid #fca5a5;
}

.signature-saved {
    margin-top: 12px;
    padding: 12px;
    background: #d1fae5;
    border-radius: 8px;
}

.signature-saved p {
    margin: 0 0 8px;
    font-size: 12px;
    color: #065f46;
}

.signature-saved img {
    max-width: 100%;
    border-radius: 8px;
}
</style>

<script src="https://cdn.jsdelivr.net/npm/signature_pad@4.1.7/dist/signature_pad.umd.min.js"></script>

<div class="berita-acara-form">
    <div class="form-header">
        <h2>📋 Berita Acara Serah Terima</h2>
        <p>Form serah terima hasil ujian dari pengawas ruang per jam</p>
    </div>

    <div class="info-card">
        <div class="info-row">
            <span class="info-label">Ruang:</span>
            <span class="info-value">Ruang <?php echo htmlspecialchars($ruang); ?></span>
        </div>
        <div class="info-row">
            <span class="info-label">Hari:</span>
            <span class="info-value">Hari <?php echo htmlspecialchars($hari); ?></span>
        </div>
        <div class="info-row">
            <span class="info-label">Pengawas:</span>
            <span class="info-value"><?php echo htmlspecialchars($pengawas_info['nama_pengawas'] ?? 'N/A'); ?></span>
        </div>
        <div class="info-row">
            <span class="info-label">Lokasi:</span>
            <span class="info-value"><?php echo htmlspecialchars($pengawas_info['lokasi']); ?></span>
        </div>
    </div>

    <div id="form-message" class="message"></div>

    <form id="berita-acara-form">
        <input type="hidden" name="ruang" value="<?php echo htmlspecialchars($ruang); ?>">
        <input type="hidden" name="hari" value="<?php echo htmlspecialchars($hari); ?>">
        <input type="hidden" name="id_pengawas" value="<?php echo htmlspecialchars($pengawas_info['id_pengawas']); ?>">

        <?php for ($jam = 1; $jam <= 5; $jam++): 
            $existing = $existing_data_per_jam[$jam] ?? null;
            $bahan_naskah = $bahan_per_jam[$jam] ?? 0;
        ?>
        <!-- Card Jam <?php echo $jam; ?> -->
        <div class="jam-section jam-<?php echo $jam; ?> collapsed" data-jam="<?php echo $jam; ?>" id="jam-section-<?php echo $jam; ?>">
            <div class="jam-header" data-jam="<?php echo $jam; ?>" onclick="window.toggleJamSection && window.toggleJamSection(<?php echo $jam; ?>)">
                <h3 class="jam-title">
                    <span class="jam-badge">Jam <?php echo $jam; ?></span>
                    <?php if ($existing): ?>
                        <span style="font-size: 12px; color: #10b981; margin-left: 8px;">✓ Tersimpan</span>
                    <?php endif; ?>
                </h3>
                <span class="jam-chevron" id="jam-chevron-<?php echo $jam; ?>">▶</span>
            </div>
            
            <div class="jam-content" id="jam-content-<?php echo $jam; ?>">
                <!-- Bahan Ujian yang Diserahkan (Read-only) -->
                <div style="margin-bottom: 20px;">
                    <h4 style="font-size: 14px; font-weight: 600; color: #475569; margin: 0 0 12px;">📦 Bahan Ujian yang Diserahkan</h4>
                    <table class="bahan-table">
                        <thead>
                            <tr>
                                <th>Naskah<br><small style="font-weight: 400;">(amplop)</small></th>
                                <th>LJU<br><small style="font-weight: 400;">(lembar)</small></th>
                                <th>BJU<br><small style="font-weight: 400;">(buku)</small></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td><?php echo $bahan_naskah; ?></td>
                                <td><?php echo $bahan_naskah; ?></td>
                                <td>0</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Hasil Ujian yang Diterima (Input) -->
                <div style="margin-bottom: 20px;">
                    <h4 style="font-size: 14px; font-weight: 600; color: #475569; margin: 0 0 12px;">📥 Hasil Ujian yang Diterima</h4>
                    <div class="form-group">
                        <label class="form-label">Naskah (eksp. per amplop) *</label>
                        <input type="number" name="hasil_naskah[<?php echo $jam; ?>]" class="form-input" 
                               value="<?php echo htmlspecialchars($existing['hasil_naskah_eksp'] ?? '0'); ?>" 
                               min="0" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">LJU Terisi *</label>
                        <input type="number" name="hasil_lju_terisi[<?php echo $jam; ?>]" class="form-input" 
                               value="<?php echo htmlspecialchars($existing['hasil_lju_terisi'] ?? '0'); ?>" 
                               min="0" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">LJU Kosong *</label>
                        <input type="number" name="hasil_lju_kosong[<?php echo $jam; ?>]" class="form-input" 
                               value="<?php echo htmlspecialchars($existing['hasil_lju_kosong'] ?? '0'); ?>" 
                               min="0" required>
                    </div>
                </div>

                <!-- Tanda Tangan Pengawas Ruang -->
                <div class="signature-section">
                    <h4 style="font-size: 14px; font-weight: 600; color: #475569; margin: 0 0 12px;">✍️ Tanda Tangan Pengawas Ruang</h4>
                    <?php if ($existing && !empty($existing['ttd_pengawas_ruang'])): ?>
                        <!-- Tampilkan tanda tangan yang sudah tersimpan -->
                        <div class="signature-saved">
                            <p>✓ Tanda tangan sudah tersimpan</p>
                            <img src="data:image/png;base64,<?php echo htmlspecialchars($existing['ttd_pengawas_ruang']); ?>" alt="Tanda Tangan">
                            <button type="button" class="btn btn-edit" onclick="editSignature(<?php echo $jam; ?>)" style="margin-top: 12px; width: 100%;">
                                ✏️ Edit Tanda Tangan
                            </button>
                        </div>
                        <!-- Canvas tersembunyi, akan ditampilkan saat edit -->
                        <div class="signature-container" id="signature-container-<?php echo $jam; ?>" style="display: none;">
                            <div class="signature-pad-wrapper">
                                <canvas id="signature-pad-<?php echo $jam; ?>"></canvas>
                            </div>
                        </div>
                        <div class="signature-actions" id="signature-actions-<?php echo $jam; ?>" style="display: none;">
                            <button type="button" class="btn btn-clear" onclick="clearSignature(<?php echo $jam; ?>)">Clear</button>
                            <button type="button" class="btn btn-cancel" onclick="cancelEditSignature(<?php echo $jam; ?>)" style="margin-left: 8px;">Batal</button>
                        </div>
                    <?php else: ?>
                        <!-- Tampilkan canvas jika belum ada tanda tangan -->
                        <div class="signature-container" id="signature-container-<?php echo $jam; ?>">
                            <div class="signature-pad-wrapper">
                                <canvas id="signature-pad-<?php echo $jam; ?>"></canvas>
                            </div>
                        </div>
                        <div class="signature-actions" id="signature-actions-<?php echo $jam; ?>">
                            <button type="button" class="btn btn-clear" onclick="clearSignature(<?php echo $jam; ?>)">Clear</button>
                        </div>
                    <?php endif; ?>
                    
                    <!-- Tombol Simpan per Jam -->
                    <button type="button" class="btn btn-save" onclick="saveJam(<?php echo $jam; ?>)" style="width: 100%; margin-top: 20px;">
                        💾 Simpan Jam <?php echo $jam; ?>
                    </button>
                </div>
            </div>
        </div>
        <!-- End Card Jam <?php echo $jam; ?> -->
        <?php endfor; ?>

        <button type="button" class="btn btn-cancel" onclick="loadPage('berita_acara_list.php')" style="width: 100%; margin-top: 10px;">❌ Kembali ke Daftar Ruang</button>
    </form>
</div>

<script>
const signaturePads = {};

function initSignaturePads() {
    for (let jam = 1; jam <= 5; jam++) {
        const canvas = document.getElementById('signature-pad-' + jam);
        if (!canvas) continue;
        
        // Hanya inisialisasi jika canvas terlihat (tidak tersembunyi)
        const container = document.getElementById('signature-container-' + jam);
        if (container && container.style.display === 'none') {
            continue;
        }

        function resizeCanvas() {
            const ratio = Math.max(window.devicePixelRatio || 1, 1);
            canvas.width = canvas.offsetWidth * ratio;
            canvas.height = canvas.offsetHeight * ratio;
            canvas.getContext('2d').scale(ratio, ratio);
        }

        resizeCanvas();
        signaturePads[jam] = new SignaturePad(canvas, { backgroundColor: 'white' });
        window.addEventListener('resize', resizeCanvas);
    }
}

function clearSignature(jam) {
    if (signaturePads[jam]) {
        signaturePads[jam].clear();
    }
}

function editSignature(jam) {
    // Sembunyikan tanda tangan yang tersimpan
    const savedDiv = document.querySelector(`#jam-section-${jam} .signature-saved`);
    if (savedDiv) {
        savedDiv.style.display = 'none';
    }
    
    // Tampilkan canvas dan tombol
    const container = document.getElementById('signature-container-' + jam);
    const actions = document.getElementById('signature-actions-' + jam);
    if (container) container.style.display = 'block';
    if (actions) actions.style.display = 'block';
    
    // Inisialisasi signature pad jika belum ada
    setTimeout(() => {
        initSignaturePadForJam(jam);
    }, 100);
}

function cancelEditSignature(jam) {
    // Sembunyikan canvas dan tombol
    const container = document.getElementById('signature-container-' + jam);
    const actions = document.getElementById('signature-actions-' + jam);
    if (container) container.style.display = 'none';
    if (actions) actions.style.display = 'none';
    
    // Tampilkan kembali tanda tangan yang tersimpan
    const savedDiv = document.querySelector(`#jam-section-${jam} .signature-saved`);
    if (savedDiv) {
        savedDiv.style.display = 'block';
    }
    
    // Clear canvas
    if (signaturePads[jam]) {
        signaturePads[jam].clear();
    }
}

function toggleJamSection(jam) {
    try {
        const section = document.getElementById('jam-section-' + jam);
        const chevron = document.getElementById('jam-chevron-' + jam);
        
        if (!section) {
            console.error('Section not found for jam:', jam);
            return false;
        }
        
        const isCollapsed = section.classList.contains('collapsed');
        
        if (isCollapsed) {
            section.classList.remove('collapsed');
            if (chevron) chevron.textContent = '▼';
            
            // Inisialisasi signature pad ketika section dibuka
            // Gunakan delay lebih lama untuk memastikan content sudah ter-render
            setTimeout(() => {
                initSignaturePadForJam(jam);
            }, 300);
            
            // Retry jika belum berhasil
            setTimeout(() => {
                if (!signaturePads[jam]) {
                    initSignaturePadForJam(jam);
                }
            }, 600);
        } else {
            section.classList.add('collapsed');
            if (chevron) chevron.textContent = '▶';
        }
        
        return true;
    } catch (error) {
        console.error('Error in toggleJamSection:', error);
        return false;
    }
}

function initSignaturePadForJam(jam) {
    const canvas = document.getElementById('signature-pad-' + jam);
    if (!canvas) {
        console.log('Canvas not found for jam:', jam);
        return;
    }
    
    // Jika sudah diinisialisasi, skip
    if (signaturePads[jam]) {
        console.log('Signature pad already initialized for jam:', jam);
        return;
    }
    
    // Cek apakah container terlihat
    const container = document.getElementById('signature-container-' + jam);
    if (container && container.style.display === 'none') {
        console.log('Container hidden for jam:', jam);
        return; // Container tersembunyi, skip
    }
    
    // Cek apakah ada tanda tangan tersimpan
    const savedDiv = document.querySelector(`#jam-section-${jam} .signature-saved`);
    if (savedDiv && savedDiv.style.display !== 'none') {
        console.log('Saved signature exists for jam:', jam);
        return; // Ada tanda tangan tersimpan yang ditampilkan, skip
    }
    
    // Pastikan canvas sudah terlihat dan memiliki dimensi
    if (canvas.offsetWidth === 0 || canvas.offsetHeight === 0) {
        console.log('Canvas has no dimensions for jam:', jam, 'Retrying...');
        setTimeout(() => initSignaturePadForJam(jam), 200);
        return;
    }
    
    // Inisialisasi signature pad
    try {
        function resizeCanvas() {
            const ratio = Math.max(window.devicePixelRatio || 1, 1);
            canvas.width = canvas.offsetWidth * ratio;
            canvas.height = canvas.offsetHeight * ratio;
            const ctx = canvas.getContext('2d');
            if (ctx) {
                ctx.scale(ratio, ratio);
            }
        }
        
        resizeCanvas();
        signaturePads[jam] = new SignaturePad(canvas, { backgroundColor: 'white' });
        window.addEventListener('resize', resizeCanvas);
        console.log('Signature pad initialized successfully for jam:', jam);
    } catch (error) {
        console.error('Error initializing signature pad for jam', jam, ':', error);
    }
}

// Pastikan fungsi tersedia di window scope
window.toggleJamSection = toggleJamSection;

function showMessage(message, type) {
    const messageDiv = document.getElementById('form-message');
    messageDiv.textContent = message;
    messageDiv.className = 'message ' + type;
    messageDiv.style.display = 'block';
    setTimeout(() => {
        messageDiv.style.display = 'none';
    }, 5000);
}

async function saveJam(jam) {
    const form = document.getElementById('berita-acara-form');
    const formData = new FormData();
    
    // Ambil data dasar
    formData.append('ruang', form.querySelector('input[name="ruang"]').value);
    formData.append('hari', form.querySelector('input[name="hari"]').value);
    formData.append('id_pengawas', form.querySelector('input[name="id_pengawas"]').value);
    formData.append('jam_ke', jam);
    
    // Ambil data untuk jam ini
    formData.append('hasil_naskah', form.querySelector(`input[name="hasil_naskah[${jam}]"]`).value);
    formData.append('hasil_lju_terisi', form.querySelector(`input[name="hasil_lju_terisi[${jam}]"]`).value);
    formData.append('hasil_lju_kosong', form.querySelector(`input[name="hasil_lju_kosong[${jam}]"]`).value);
    
    // Ambil tanda tangan
    const jamSection = document.getElementById('jam-section-' + jam);
    const savedSignature = jamSection.querySelector('.signature-saved');
    const isEditing = savedSignature && savedSignature.style.display === 'none';
    
    if (signaturePads[jam] && !signaturePads[jam].isEmpty()) {
        // Jika ada signature pad dan tidak kosong, gunakan tanda tangan baru
        const signatureData = signaturePads[jam].toDataURL('image/png');
        formData.append('ttd_pengawas_ruang', signatureData);
    } else if (isEditing) {
        // Jika sedang edit tapi signature pad kosong, wajib isi
        showMessage(`Tanda tangan pengawas ruang untuk Jam ${jam} wajib diisi!`, 'error');
        return;
    } else if (!savedSignature) {
        // Jika tidak ada tanda tangan tersimpan dan tidak ada signature pad, wajib isi
        showMessage(`Tanda tangan pengawas ruang untuk Jam ${jam} wajib diisi!`, 'error');
        return;
    } else {
        // Jika ada tanda tangan tersimpan dan tidak sedang edit, gunakan yang tersimpan (kosongkan untuk tetap menggunakan yang lama)
        formData.append('ttd_pengawas_ruang', '');
    }
    
    const btn = event.target;
    btn.disabled = true;
    btn.textContent = 'Memproses...';

    try {
        const response = await fetch('save_berita_acara.php', {
            method: 'POST',
            body: formData
        });

        const result = await response.json();

        if (result.status === 'ok') {
            showMessage(result.message, 'success');
            // Reload halaman setelah 1.5 detik untuk refresh data
            setTimeout(() => {
                const ruang = form.querySelector('input[name="ruang"]').value;
                const hari = form.querySelector('input[name="hari"]').value;
                loadPage(`berita_acara.php?ruang=${ruang}&hari=${hari}`);
            }, 1500);
        } else {
            showMessage(result.message, 'error');
        }
    } catch (error) {
        showMessage('Terjadi kesalahan: ' + error, 'error');
    } finally {
        btn.disabled = false;
        btn.textContent = `💾 Simpan Jam ${jam}`;
    }
}

// Initialize signature pads after page loads
setTimeout(initSignaturePads, 100);

// Pastikan fungsi tersedia di window scope
window.toggleJamSection = toggleJamSection;
window.clearSignature = clearSignature;
window.editSignature = editSignature;
window.cancelEditSignature = cancelEditSignature;
window.saveJam = saveJam;
window.showMessage = showMessage;
window.initSignaturePadForJam = initSignaturePadForJam;

// Tambahkan event listener untuk semua jam header
(function() {
    function attachListeners() {
        // Gunakan event delegation pada parent untuk menghindari masalah timing
        const form = document.getElementById('berita-acara-form');
        if (form) {
            form.addEventListener('click', function(e) {
                const header = e.target.closest('.jam-header');
                if (header) {
                    const jam = parseInt(header.getAttribute('data-jam') || header.closest('.jam-section')?.getAttribute('data-jam'));
                    if (jam && jam >= 1 && jam <= 5) {
                        e.preventDefault();
                        e.stopPropagation();
                        toggleJamSection(jam);
                    }
                }
            });
        }
        
        // Juga attach langsung ke setiap header sebagai backup
        for (let jam = 1; jam <= 5; jam++) {
            const header = document.querySelector(`#jam-section-${jam} .jam-header`);
            if (header && !header.hasAttribute('data-listener-attached')) {
                header.setAttribute('data-listener-attached', 'true');
                header.addEventListener('click', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    toggleJamSection(jam);
                }, true); // Use capture phase
            }
        }
    }
    
    // Coba attach listeners beberapa kali untuk memastikan
    attachListeners();
    setTimeout(attachListeners, 50);
    setTimeout(attachListeners, 200);
    setTimeout(attachListeners, 500);
})();
</script>
