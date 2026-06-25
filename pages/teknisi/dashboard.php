<?php
session_start();
require_once '../../config/db.php';
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'teknisi') {
    header('Location: ../../index.php');
    exit();
}

$user_id = $_SESSION['user_id'];
$success = '';
$error   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {

    // === MULAI KERJAKAN ===
    if ($_POST['action'] === 'mulai') {
        $penugasan_id = (int)$_POST['penugasan_id'];
        $pengaduan_id = (int)$_POST['pengaduan_id'];

        $stmt = $conn->prepare("UPDATE penugasan_teknisi SET status = 'dalam_proses' WHERE id = ? AND teknisi_id = ?");
        $stmt->bind_param("ii", $penugasan_id, $user_id);
        $stmt->execute();

        $upd = $conn->prepare("UPDATE pengaduan SET status = 'dalam_proses' WHERE id = ?");
        $upd->bind_param("i", $pengaduan_id);
        $upd->execute();

        $success = 'Status pekerjaan diperbarui ke Dalam Proses.';
    }

    // === SELESAIKAN + LAPORAN ===
    if ($_POST['action'] === 'selesai') {
        $penugasan_id    = (int)$_POST['penugasan_id'];
        $pengaduan_id    = (int)$_POST['pengaduan_id'];
        $hasil_perbaikan = trim($_POST['hasil_perbaikan']);
        $biaya           = (float)$_POST['biaya'];

        $stmt = $conn->prepare("
            UPDATE penugasan_teknisi
            SET status = 'selesai', hasil_perbaikan = ?, biaya = ?, tanggal_selesai = NOW()
            WHERE id = ? AND teknisi_id = ?
        ");
        $stmt->bind_param("sdii", $hasil_perbaikan, $biaya, $penugasan_id, $user_id);

        if ($stmt->execute()) {
            // Notifikasi ke penyewa & manajer
            $info = $conn->query("
                SELECT pg.judul, pg.penyewa_id, p.nama_unit, k.manajer_id
                FROM penugasan_teknisi pt
                JOIN pengaduan pg   ON pt.pengaduan_id = pg.id
                JOIN kontrak_sewa k ON pg.kontrak_id   = k.id
                JOIN properti p     ON k.properti_id   = p.id
                WHERE pt.id = $penugasan_id
            ")->fetch_assoc();

            $pesan_penyewa = "Perbaikan untuk pengaduan '{$info['judul']}' di unit {$info['nama_unit']} telah selesai. Silakan konfirmasi.";
            $pesan_manajer = "Teknisi telah menyelesaikan perbaikan: {$info['judul']} di unit {$info['nama_unit']}.";

            $notif = $conn->prepare("INSERT INTO notifikasi (user_id, judul, pesan, tipe) VALUES (?, 'Perbaikan Selesai', ?, 'pengaduan')");
            $notif->bind_param("is", $info['penyewa_id'], $pesan_penyewa);
            $notif->execute();

            $notif->bind_param("is", $info['manajer_id'], $pesan_manajer);
            $notif->execute();

            $success = 'Perbaikan berhasil dilaporkan.';
        } else {
            $error = 'Gagal menyimpan laporan perbaikan.';
        }
    }
}

// === AMBIL TUGAS AKTIF ===
$tugas_aktif = $conn->query("
    SELECT pt.*,
           pg.judul, pg.deskripsi, pg.urgensi, pg.created_at as tgl_lapor,
           p.nama_unit, p.alamat,
           u.nama as nama_penyewa, u.no_telepon as telp_penyewa
    FROM penugasan_teknisi pt
    JOIN pengaduan pg    ON pt.pengaduan_id = pg.id
    JOIN kontrak_sewa k  ON pg.kontrak_id   = k.id
    JOIN properti p      ON k.properti_id   = p.id
    JOIN users u         ON pg.penyewa_id   = u.id
    WHERE pt.teknisi_id = $user_id
    AND pt.status IN ('ditugaskan','dalam_proses')
    ORDER BY FIELD(pg.urgensi,'tinggi','sedang','rendah'), pt.tanggal_ditugaskan ASC
");

// === AMBIL RIWAYAT SELESAI ===
$riwayat = $conn->query("
    SELECT pt.*,
           pg.judul, pg.urgensi,
           p.nama_unit
    FROM penugasan_teknisi pt
    JOIN pengaduan pg   ON pt.pengaduan_id = pg.id
    JOIN kontrak_sewa k ON pg.kontrak_id   = k.id
    JOIN properti p     ON k.properti_id   = p.id
    WHERE pt.teknisi_id = $user_id
    AND pt.status = 'selesai'
    ORDER BY pt.tanggal_selesai DESC
    LIMIT 10
");

// === STATISTIK ===
$stats = $conn->query("
    SELECT
        COUNT(*) as total,
        SUM(status = 'selesai') as selesai,
        SUM(status IN ('ditugaskan','dalam_proses')) as aktif,
        COALESCE(SUM(biaya), 0) as total_biaya
    FROM penugasan_teknisi
    WHERE teknisi_id = $user_id
")->fetch_assoc();

$urgensi_badge = [
    'rendah' => 'badge-green',
    'sedang' => 'badge-yellow',
    'tinggi' => 'badge-red'
];
?>

<?php include '../../includes/header.php'; ?>

<div class="app-layout">
    <?php include '../../includes/sidebar.php'; ?>

    <main class="main-content">

        <div class="page-header">
            <div>
                <div class="page-title">Dashboard Teknisi</div>
                <div class="page-subtitle">Halo, <?= htmlspecialchars($_SESSION['user_nama']) ?>! Kelola tugas perbaikan Anda.</div>
            </div>
            <div style="font-size:0.85rem; color:var(--text-soft);">
                <i class="fas fa-calendar"></i> <?= date('d F Y') ?>
            </div>
        </div>

        <?php if ($success): ?>
            <div class="alert alert-success"><i class="fas fa-check-circle"></i> <?= $success ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-error"><i class="fas fa-times-circle"></i> <?= $error ?></div>
        <?php endif; ?>

        <!-- STAT CARDS -->
        <div class="stats-grid" style="grid-template-columns:repeat(auto-fit,minmax(160px,1fr));">
            <div class="stat-card">
                <div class="stat-icon teal"><i class="fas fa-clipboard-list"></i></div>
                <div class="stat-info">
                    <div class="stat-value"><?= $stats['total'] ?></div>
                    <div class="stat-label">Total Tugas</div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon yellow"><i class="fas fa-hard-hat"></i></div>
                <div class="stat-info">
                    <div class="stat-value"><?= $stats['aktif'] ?></div>
                    <div class="stat-label">Tugas Aktif</div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon green"><i class="fas fa-check-double"></i></div>
                <div class="stat-info">
                    <div class="stat-value"><?= $stats['selesai'] ?></div>
                    <div class="stat-label">Selesai</div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon blue"><i class="fas fa-money-bill-wave"></i></div>
                <div class="stat-info">
                    <div class="stat-value" style="font-size:1rem;">
                        Rp <?= number_format($stats['total_biaya'], 0, ',', '.') ?>
                    </div>
                    <div class="stat-label">Total Biaya Perbaikan</div>
                </div>
            </div>
        </div>

        <!-- TUGAS AKTIF -->
        <div class="card" style="margin-bottom:20px;">
            <div class="card-header">
                <div class="card-title">
                    <i class="fas fa-hard-hat" style="color:var(--warning)"></i>
                    Tugas Aktif
                </div>
                <span class="badge badge-yellow"><?= $tugas_aktif->num_rows ?> tugas</span>
            </div>
            <div class="card-body" style="padding:0;">
                <?php if ($tugas_aktif->num_rows > 0): ?>
                    <?php while ($t = $tugas_aktif->fetch_assoc()): ?>
                    <div style="padding:20px; border-bottom:1px solid var(--border-light);">
                        <div style="display:flex; justify-content:space-between; align-items:start; gap:16px; flex-wrap:wrap;">

                            <!-- Info Tugas -->
                            <div style="flex:1; min-width:220px;">
                                <div style="display:flex; align-items:center; gap:8px; margin-bottom:8px; flex-wrap:wrap;">
                                    <span style="font-weight:700; font-size:0.95rem;">
                                        <?= htmlspecialchars($t['judul']) ?>
                                    </span>
                                    <span class="badge <?= $urgensi_badge[$t['urgensi']] ?>">
                                        <?= ucfirst($t['urgensi']) ?>
                                    </span>
                                    <span class="badge <?= $t['status'] === 'dalam_proses' ? 'badge-teal' : 'badge-yellow' ?>">
                                        <?= $t['status'] === 'dalam_proses' ? 'Dalam Proses' : 'Ditugaskan' ?>
                                    </span>
                                </div>

                                <div style="color:var(--text-soft); font-size:0.85rem; line-height:1.6; margin-bottom:10px;">
                                    <?= nl2br(htmlspecialchars($t['deskripsi'])) ?>
                                </div>

                                <div style="display:flex; gap:16px; font-size:0.78rem; color:var(--text-muted); flex-wrap:wrap;">
                                    <span><i class="fas fa-building"></i> <?= htmlspecialchars($t['nama_unit']) ?></span>
                                    <span><i class="fas fa-map-marker-alt"></i> <?= htmlspecialchars($t['alamat']) ?></span>
                                    <span><i class="fas fa-user"></i> <?= htmlspecialchars($t['nama_penyewa']) ?></span>
                                    <span><i class="fas fa-phone"></i> <?= $t['telp_penyewa'] ?></span>
                                    <span><i class="fas fa-calendar"></i> Dilaporkan <?= date('d/m/Y', strtotime($t['tgl_lapor'])) ?></span>
                                </div>
                            </div>

                            <!-- Aksi -->
                            <div style="display:flex; flex-direction:column; gap:8px; min-width:160px;">
                                <?php if ($t['status'] === 'ditugaskan'): ?>
                                    <form method="POST">
                                        <input type="hidden" name="action" value="mulai">
                                        <input type="hidden" name="penugasan_id" value="<?= $t['id'] ?>">
                                        <input type="hidden" name="pengaduan_id" value="<?= $t['pengaduan_id'] ?>">
                                        <button type="submit" class="btn btn-primary w-full">
                                            <i class="fas fa-play"></i> Mulai Kerjakan
                                        </button>
                                    </form>
                                <?php endif; ?>

                                <?php if ($t['status'] === 'dalam_proses'): ?>
                                    <button class="btn btn-success w-full"
                                        onclick="openModalSelesai(
                                            <?= $t['id'] ?>,
                                            <?= $t['pengaduan_id'] ?>,
                                            '<?= htmlspecialchars($t['judul']) ?>'
                                        )">
                                        <i class="fas fa-check"></i> Laporkan Selesai
                                    </button>
                                <?php endif; ?>

                                <a href="tel:<?= $t['telp_penyewa'] ?>" class="btn btn-outline w-full">
                                    <i class="fas fa-phone"></i> Hubungi Penyewa
                                </a>
                            </div>

                        </div>
                    </div>
                    <?php endwhile; ?>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-coffee"></i>
                        <p>Tidak ada tugas aktif saat ini</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- RIWAYAT SELESAI -->
        <div class="card">
            <div class="card-header">
                <div class="card-title">
                    <i class="fas fa-history"></i> Riwayat Pekerjaan Selesai
                </div>
            </div>
            <div class="table-wrap">
                <?php if ($riwayat->num_rows > 0): ?>
                <table>
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Pengaduan</th>
                            <th>Unit</th>
                            <th>Urgensi</th>
                            <th>Tgl Ditugaskan</th>
                            <th>Tgl Selesai</th>
                            <th>Biaya</th>
                            <th>Hasil</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php $no = 1; while ($r = $riwayat->fetch_assoc()): ?>
                        <tr>
                            <td><?= $no++ ?></td>
                            <td style="font-weight:600;"><?= htmlspecialchars($r['judul']) ?></td>
                            <td><?= htmlspecialchars($r['nama_unit']) ?></td>
                            <td>
                                <span class="badge <?= $urgensi_badge[$r['urgensi']] ?>">
                                    <?= ucfirst($r['urgensi']) ?>
                                </span>
                            </td>
                            <td><?= date('d/m/Y', strtotime($r['tanggal_ditugaskan'])) ?></td>
                            <td><?= $r['tanggal_selesai'] ? date('d/m/Y', strtotime($r['tanggal_selesai'])) : '—' ?></td>
                            <td>
                                <?= $r['biaya'] > 0
                                    ? 'Rp ' . number_format($r['biaya'], 0, ',', '.')
                                    : '—' ?>
                            </td>
                            <td style="max-width:200px; font-size:0.82rem; color:var(--text-soft);">
                                <?= htmlspecialchars($r['hasil_perbaikan'] ?? '—') ?>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                    </tbody>
                </table>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-history"></i>
                        <p>Belum ada riwayat pekerjaan</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>

    </main>
</div>

<!-- MODAL LAPORAN SELESAI -->
<div class="modal-overlay" id="modal-selesai">
    <div class="modal" style="max-width:500px;">
        <div class="modal-header">
            <div class="modal-title"><i class="fas fa-check-circle" style="color:var(--success)"></i> Laporan Perbaikan Selesai</div>
            <button class="modal-close" onclick="closeModal('modal-selesai')">×</button>
        </div>
        <form method="POST">
            <input type="hidden" name="action" value="selesai">
            <input type="hidden" name="penugasan_id" id="sel-pid">
            <input type="hidden" name="pengaduan_id" id="sel-pgid">
            <div class="modal-body">
                <div class="alert alert-info" style="margin-bottom:16px;">
                    <i class="fas fa-tools"></i>
                    <span id="sel-judul"></span>
                </div>
                <div class="form-grid cols-1">
                    <div class="form-group">
                        <label>Hasil Perbaikan</label>
                        <textarea name="hasil_perbaikan" rows="4"
                            placeholder="Jelaskan apa yang sudah diperbaiki, material yang digunakan, dan kondisi akhir..." required></textarea>
                    </div>
                    <div class="form-group">
                        <label>Biaya Perbaikan (Rp)</label>
                        <input type="number" name="biaya" placeholder="0" value="0">
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('modal-selesai')">Batal</button>
                <button type="submit" class="btn btn-success">
                    <i class="fas fa-paper-plane"></i> Kirim Laporan
                </button>
            </div>
        </form>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>

<script>
function openModalSelesai(pid, pgid, judul) {
    document.getElementById('sel-pid').value        = pid;
    document.getElementById('sel-pgid').value       = pgid;
    document.getElementById('sel-judul').textContent = judul;
    openModal('modal-selesai');
}
</script>