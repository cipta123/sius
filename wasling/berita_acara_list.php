<?php
session_start();
include "../config.php";

if (!isset($_SESSION['id_wasling'])) {
    echo "<div class='card'><div style='text-align:center; padding:20px; color:#ef4444;'>Session Wasling tidak ditemukan.</div></div>";
    exit;
}

$id_wasling = $_SESSION['id_wasling'];
$masa = "20252";

// Ambil daftar ruang yang ditugaskan ke wasling ini
$ruang_list = [];
if (isset($conn2)) {
    $stmt = $conn2->prepare("
        SELECT DISTINCT
            wr.hari,
            wr.no_ruang,
            wr.id_pengawas,
            wr.lokasi,
            pr.nama_pengawas
        FROM wasling_ruang wr
        LEFT JOIN pengawas_ruang pr
            ON pr.ruang = wr.no_ruang
            AND CAST(pr.hari AS CHAR) = wr.hari
            AND pr.masa = ?
        WHERE wr.id_wasling = ?
        ORDER BY wr.hari ASC, CAST(wr.no_ruang AS UNSIGNED) ASC
    ");
    
    if ($stmt) {
        $stmt->bind_param("ss", $masa, $id_wasling);
        $stmt->execute();
        $result = $stmt->get_result();
        
        while ($row = $result->fetch_assoc()) {
            $ruang_list[] = $row;
        }
        $stmt->close();
    }
}
?>

<style>
.berita-acara-list {
    padding: 0;
}

.list-header {
    margin-bottom: 20px;
}

.list-header h2 {
    margin: 0 0 8px;
    font-size: 20px;
    font-weight: 600;
    color: #0f172a;
}

.list-header p {
    margin: 0;
    font-size: 13px;
    color: #64748b;
}

.ruang-card {
    background: white;
    border-radius: 16px;
    padding: 18px 20px;
    margin-bottom: 12px;
    box-shadow: 0 4px 12px rgba(15,23,42,0.08);
    transition: transform 0.2s ease, box-shadow 0.2s ease;
    cursor: pointer;
    border-left: 4px solid transparent;
}

.ruang-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 16px rgba(15,23,42,0.12);
}

.ruang-card.hari-1 {
    border-left-color: #0ea5e9;
}

.ruang-card.hari-2 {
    border-left-color: #10b981;
}

.ruang-card-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 8px;
}

.ruang-title {
    font-size: 16px;
    font-weight: 600;
    color: #0f172a;
    margin: 0;
}

.ruang-badge {
    background: linear-gradient(120deg, #00bcd4, #2979ff);
    color: #fff;
    padding: 4px 10px;
    border-radius: 8px;
    font-size: 11px;
    font-weight: 600;
}

.ruang-info {
    font-size: 13px;
    color: #64748b;
    margin: 4px 0 0;
}

.ruang-info strong {
    color: #475569;
}

.empty-state {
    text-align: center;
    padding: 40px 20px;
    color: #94a3b8;
}

.empty-state-icon {
    font-size: 48px;
    margin-bottom: 12px;
}
</style>

<div class="berita-acara-list">
    <div class="list-header">
        <h2>📋 Berita Acara Serah Terima</h2>
        <p>Pilih ruang untuk mengisi berita acara hasil ujian</p>
    </div>

    <?php if (empty($ruang_list)): ?>
        <div class="card">
            <div class="empty-state">
                <div class="empty-state-icon">📭</div>
                <p>Belum ada ruang yang ditugaskan untuk wasling ini.</p>
            </div>
        </div>
    <?php else: ?>
        <?php foreach ($ruang_list as $ruang): ?>
            <div class="ruang-card hari-<?php echo htmlspecialchars($ruang['hari']); ?>" 
                 onclick="loadPage('berita_acara.php?ruang=<?php echo htmlspecialchars($ruang['no_ruang']); ?>&hari=<?php echo htmlspecialchars($ruang['hari']); ?>')">
                <div class="ruang-card-header">
                    <h3 class="ruang-title">Ruang <?php echo htmlspecialchars($ruang['no_ruang']); ?></h3>
                    <span class="ruang-badge">Hari <?php echo htmlspecialchars($ruang['hari']); ?></span>
                </div>
                <p class="ruang-info">
                    <strong>Pengawas:</strong> <?php echo htmlspecialchars($ruang['nama_pengawas'] ?? 'N/A'); ?><br>
                    <strong>Lokasi:</strong> <?php echo htmlspecialchars($ruang['lokasi']); ?>
                </p>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

