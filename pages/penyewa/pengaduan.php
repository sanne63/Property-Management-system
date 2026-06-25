<?php
session_start();
require_once '../../config/db.php';
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'penyewa') {
    header('Location: ../../index.php');
    exit();
}

$user_id = $_SESSION['user_id'];
$success = '';
$error   = '';

// Ambil kontrak aktif
$kontrak = $conn->query("
    SELECT k.id, p.nama_unit
    FROM kontrak_sewa k
    JOIN properti p ON k.properti_id = p.id
    WHERE k.penyewa_id = $user_id AND k.status = 'aktif'
    LIMIT 1
")->fetch_assoc();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {

    // === AJUKAN PENGADUAN ===
    if ($_POST['action'] === 'ajukan') {
        $kontrak_id = (int)$_POST['kontrak_id'];
        $judul      = trim($_POST['judul']);
        $deskripsi  = trim($_POST['deskripsi']);
        $urgensi    = $_POST['urgensi'];

        $stmt = $conn->prepare("
            INSERT INTO pengaduan (kontrak_id, penyewa_id, judul, deskripsi, urgensi)
            VALUES (?, ?, ?, ?, ?)
        ");
        $stmt->bind_param("iisss", $kontrak_id, $user_id, $judul, $deskripsi, $urgensi);

        if ($stmt->execute()) {
            // Notifikasi ke manajer
            $manajer = $conn->query("SELECT id FROM users WHERE role = 'manajer' LIMIT 1")->fetch_assoc();
            if ($manajer) {
                $pesan = "Penyewa mengajukan pengaduan baru: $judul di unit {$kontrak['nama_unit']}.";
                $notif = $conn->prepare("
                    INSERT INTO notifikasi (user_id, judul, pesan, tipe)
                    VALUES (?, 'Pengaduan Baru', ?, 'pengaduan')
                ");
                $notif->bind_param("is", $manajer['id'], $pesan);
                $notif->execute();
            }
            $success = 'Pengaduan berhasil diajukan. Manajer akan segera menindaklanjuti.';
        } else {
            $error = 'Gagal mengajukan pengaduan.';
        }
    }

    // === KONFIRMASI SELESAI ===
    if ($_POST['action'] === 'konfirmasi_selesai') {
        $pengaduan_id = (int)$_POST['pengaduan_id'];

        $stmt = $conn->prepare("UPDATE pengaduan SET status = 'selesai' WHERE id = ? AND penyewa_id = ?");
        $stmt->bind_param("ii", $pengaduan_id, $user_id);

        if ($stmt->execute()) {
            $success = 'Terima kasih! Pengaduan telah dikonfirmasi selesai.';
        } else {
            $error = 'Gagal mengkonfirmasi pengaduan.';
        }
    }
}

// === AMBIL DATA PENGADUAN ===
$filter = $_GET['status'] ?? '';
$where  = "WHERE pg.penyewa_id = $user_id";
if ($filter) $where .= " AND pg.status = '$filter'";

$pengaduan_list = $conn->query("
    SELECT pg.*,
           p.nama_unit,
           tk.nama       as nama_teknisi,
           pt.status     as status_teknisi,
           pt.hasil_perbaikan,
           pt.biaya,
           pt.tanggal_selesai
    FROM pengaduan pg
    JOIN kontrak_sewa k     ON pg.kontrak_id  = k.id
    JOIN properti p         ON k.properti_id  = p.id
    LEFT JOIN penugasan_teknisi pt ON pt.pengaduan_id = pg.id
    LEFT JOIN users tk      ON pt.teknisi_id  = tk.id
    $where
    ORDER BY pg.created_at DESC
");
?>

<?php include '../../includes/header.php'; ?>

<div class="app-layout">
    <?php include '../../includes/sidebar.php'; ?>

    <main class="main-content">

        <div class="page-header">
            <div>
                <div class="page-title">Pengaduan Saya</div>
                <div class="page-subtitle">Laporkan kerusakan atau keluhan unit Anda</div>
            </div>
            <?php if ($kontrak): ?>
            <button class="btn btn-primary" onclick="openModal('modal-ajukan')">
                <i class="fas fa-plus"></i> Ajukan Pengaduan
            </button>
            <?php endif; ?>
        </div>

        <?php if ($success): ?>
            <div class="alert alert-success"><i class="fas fa-check-circle"></i> <?= $success ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-error"><i class="fas fa-times-circle"></i> <?= $error ?></div>
        <?php endif; ?>

        <?php if (!$kontrak): ?>
            <div class="card">
                <div class="empty-state">
                    <i class="fas fa-tools"></i>
                    <p>Tidak ada kontrak aktif untuk mengajukan pengaduan</p>
                </div>
            </div>
        <?php else: ?>

        <!-- FILTER -->
        <div style="display:flex; gap:8px; margin-bottom:16px; flex-wrap:wrap;">
            <a href="pengaduan.php"
               class="btn <?= $filter === '' ? 'btn-primary' : 'btn-outline' ?> btn-sm">Semua</a>
            <a href="?status=baru"
               class="btn <?= $filter === 'baru' ? 'btn-primary' : 'btn-outline' ?> btn-sm">Baru</a>
            <a href="?status=ditugaskan"
               class="btn <?= $filter === 'ditugaskan' ? 'btn-primary' : 'btn-outline' ?> btn-sm">Ditugaskan</a>
            <a href="?status=dalam_proses"
               class="btn <?= $filter === 'dalam_proses' ? 'btn-primary' : 'btn-outline' ?> btn-sm">Dalam Proses</a>
            <a href="?status=selesai"
               class="btn <?= $filter === 'selesai' ? 'btn-primary' : 'btn-outline' ?> btn-sm">Selesai</a>
            <a href="?status=ditutup"
               class="btn <?= $filter === 'ditutup' ? 'btn-primary' : 'btn-outline' ?> btn-sm">Ditutup</a>
        </div>

        <!-- LIST PENGADUAN -->
        <?php if ($pengaduan_list->num_rows > 0): ?>
            <?php
            $urgensi_badge = [
                'rendah' => 'badge-green',
                'sedang' => 'badge-yellow',
                'tinggi' => 'badge-red'
            ];
            $status_badge = [
                'baru'         => 'badge-blue',
                'ditugaskan'   => 'badge-yellow',
                'dalam_proses' => 'badge-teal',
                'selesai'      => 'badge-green',
                'ditutup'      => 'badge-gray'
            ];
            $status_label = [
                'baru'         => 'Baru',
                'ditugaskan'   => 'Ditugaskan',
                'dalam_proses' => 'Dalam Proses',
                'selesai'      => 'Selesai',
                'ditutup'      => 'Ditutup'
            ];
            while ($pg = $pengaduan_list->fetch_assoc()):
            ?>
            <div class="card" style="margin-bottom:12px;">
                <div class="card-body">
                    <div style="display:flex; justify-content:space-between; align-items:start; gap:12px; flex-wrap:wrap;">

                        <!-- Info Utama -->
                        <div style="flex:1; min-width:200px;">
                            <div style="display:flex; align-items:center; gap:10px; margin-bottom:8px; flex-wrap:wrap;">
                                <span style="font-weight:700; font-size:1rem;">
                                    <?= htmlspecialchars($pg['judul']) ?>
                                </span>
                                <span class="badge <?= $urgensi_badge[$pg['urgensi']] ?>">
                                    <?= ucfirst($pg['urgensi']) ?>
                                </span>
                                <span class="badge <?= $status_badge[$pg['status']] ?>">
                                    <?= $status_label[$pg['status']] ?>
                                </span>
                            </div>

                            <div style="color:var(--text-soft); font-size:0.85rem; line-height:1.6; margin-bottom:10px;">
                                <?= nl2br(htmlspecialchars($pg['deskripsi'])) ?>
                            </div>

                            <div style="display:flex; gap:16px; font-size:0.78rem; color:var(--text-muted); flex-wrap:wrap;">
                                <span><i class="fas fa-building"></i> <?= htmlspecialchars($pg['nama_unit']) ?></span>
                                <span><i class="fas fa-calendar"></i> <?= date('d/m/Y H:i', strtotime($pg['created_at'])) ?></span>
                            </div>
                        </div>

                        <!-- Status Penanganan -->
                        <div style="min-width:200px; background:var(--bg); border-radius:10px; padding:14px;">
                            <div style="font-size:0.78rem; font-weight:700; color:var(--text-soft); margin-bottom:10px; text-transform:uppercase; letter-spacing:0.5px;">
                                Status Penanganan
                            </div>

                            <?php if ($pg['nama_teknisi']): ?>
                                <div style="display:flex; align-items:center; gap:8px; margin-bottom:8px;">
                                    <div class="user-avatar" style="width:32px; height:32px; font-size:0.8rem;">
                                        <?= strtoupper(substr($pg['nama_teknisi'], 0, 1)) ?>
                                    </div>
                                    <div>
                                        <div style="font-size:0.82rem; font-weight:600;">
                                            <?= htmlspecialchars($pg['nama_teknisi']) ?>
                                        </div>
                                        <div style="font-size:0.72rem; color:var(--text-muted);">Teknisi</div>
                                    </div>
                                </div>

                                <?php if ($pg['status_teknisi'] === 'selesai'): ?>
                                    <div style="font-size:0.78rem; color:var(--text-soft); margin-bottom:6px;">
                                        Selesai: <?= date('d/m/Y', strtotime($pg['tanggal_selesai'])) ?>
                                    </div>
                                <?php endif; ?>

                                <?php if ($pg['biaya'] > 0): ?>
                                    <div style="font-size:0.82rem; margin-bottom:8px;">
                                        <span style="color:var(--text-soft);">Biaya: </span>
                                        <span style="font-weight:600;">Rp <?= number_format($pg['biaya'], 0, ',', '.') ?></span>
                                    </div>
                                <?php endif; ?>

                                <?php if ($pg['hasil_perbaikan']): ?>
                                    <div style="font-size:0.78rem; background:var(--success-light); color:#065f46; padding:8px; border-radius:6px; margin-bottom:8px;">
                                        <strong>Hasil:</strong> <?= htmlspecialchars($pg['hasil_perbaikan']) ?>
                                    </div>
                                <?php endif; ?>

                            <?php else: ?>
                                <div style="font-size:0.82rem; color:var(--text-muted); font-style:italic;">
                                    Menunggu penugasan teknisi...
                                </div>
                            <?php endif; ?>

                            <!-- Tombol Konfirmasi Selesai -->
                            <?php if ($pg['status'] === 'dalam_proses' && $pg['hasil_perbaikan']): ?>
                                <form method="POST" style="margin-top:10px;">
                                    <input type="hidden" name="action" value="konfirmasi_selesai">
                                    <input type="hidden" name="pengaduan_id" value="<?= $pg['id'] ?>">
                                    <button type="submit" class="btn btn-success btn-sm w-full"
                                        onclick="return confirm('Konfirmasi masalah sudah selesai?')">
                                        <i class="fas fa-check-circle"></i> Konfirmasi Selesai
                                    </button>
                                </form>
                            <?php endif; ?>
                        </div>

                    </div>
                </div>
            </div>
            <?php endwhile; ?>

        <?php else: ?>
            <div class="card">
                <div class="empty-state">
                    <i class="fas fa-smile"></i>
                    <p>Tidak ada pengaduan ditemukan</p>
                </div>
            </div>
        <?php endif; ?>

        <?php endif; ?>
    </main>
</div>

<!-- MODAL AJUKAN PENGADUAN -->
<?php if ($kontrak): ?>
<div class="modal-overlay" id="modal-ajukan">
    <div class="modal" style="max-width:540px;">
        <div class="modal-header">
            <div class="modal-title"><i class="fas fa-tools"></i> Ajukan Pengaduan</div>
            <button class="modal-close" onclick="closeModal('modal-ajukan')">×</button>
        </div>
        <form method="POST">
            <input type="hidden" name="action" value="ajukan">
            <input type="hidden" name="kontrak_id" value="<?= $kontrak['id'] ?>">
            <div class="modal-body">
                <div class="alert alert-info" style="margin-bottom:16px;">
                    <i class="fas fa-home"></i>
                    Unit: <strong><?= htmlspecialchars($kontrak['nama_unit']) ?></strong>
                </div>
                <div class="form-grid cols-1">
                    <div class="form-group">
                        <label>Judul Pengaduan</label>
                        <input type="text" name="judul"
                               placeholder="cth: Atap bocor kamar utama" required>
                    </div>
                    <div class="form-group">
                        <label>Tingkat Urgensi</label>
                        <select name="urgensi" required>
                            <option value="rendah">🟢 Rendah — Tidak mengganggu aktivitas</option>
                            <option value="sedang" selected>🟡 Sedang — Perlu segera ditangani</option>
                            <option value="tinggi">🔴 Tinggi — Darurat / berbahaya</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Deskripsi Lengkap</label>
                        <textarea name="deskripsi" rows="5"
                                  placeholder="Jelaskan masalah secara detail: lokasi, kondisi, kapan mulai terjadi..."
                                  required></textarea>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('modal-ajukan')">Batal</button>
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-paper-plane"></i> Kirim Pengaduan
                </button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php include '../../includes/footer.php'; ?>