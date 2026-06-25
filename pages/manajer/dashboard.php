<?php
session_start();
require_once '../../config/db.php';
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'manajer') {
    header('Location: ../../index.php');
    exit();
}

// === STATISTIK ===
$total_properti   = $conn->query("SELECT COUNT(*) as total FROM properti")->fetch_assoc()['total'];
$tersedia         = $conn->query("SELECT COUNT(*) as total FROM properti WHERE status = 'tersedia'")->fetch_assoc()['total'];
$disewa           = $conn->query("SELECT COUNT(*) as total FROM properti WHERE status = 'disewa'")->fetch_assoc()['total'];
$perawatan        = $conn->query("SELECT COUNT(*) as total FROM properti WHERE status = 'perawatan'")->fetch_assoc()['total'];

$total_penyewa    = $conn->query("SELECT COUNT(*) as total FROM users WHERE role = 'penyewa'")->fetch_assoc()['total'];
$kontrak_aktif    = $conn->query("SELECT COUNT(*) as total FROM kontrak_sewa WHERE status = 'aktif'")->fetch_assoc()['total'];

$tagihan_belum    = $conn->query("SELECT COUNT(*) as total FROM tagihan WHERE status IN ('belum_bayar','terlambat')")->fetch_assoc()['total'];
$tagihan_konfirm  = $conn->query("SELECT COUNT(*) as total FROM tagihan WHERE status = 'menunggu_konfirmasi'")->fetch_assoc()['total'];

$pendapatan_bulan = $conn->query("
    SELECT COALESCE(SUM(p.jumlah_bayar), 0) as total
    FROM pembayaran p
    WHERE p.status = 'dikonfirmasi'
    AND MONTH(p.confirmed_at) = MONTH(CURDATE())
    AND YEAR(p.confirmed_at) = YEAR(CURDATE())
")->fetch_assoc()['total'];

$pengaduan_baru   = $conn->query("SELECT COUNT(*) as total FROM pengaduan WHERE status IN ('baru','ditugaskan','dalam_proses')")->fetch_assoc()['total'];

// === TAGIHAN MENUNGGU KONFIRMASI ===
$tagihan_pending = $conn->query("
    SELECT t.id, t.bulan, t.tahun, t.total, t.status,
           u.nama as nama_penyewa,
           p.nama_unit,
           pb.tanggal_bayar, pb.id as pembayaran_id
    FROM tagihan t
    JOIN kontrak_sewa k ON t.kontrak_id = k.id
    JOIN users u ON k.penyewa_id = u.id
    JOIN properti p ON k.properti_id = p.id
    LEFT JOIN pembayaran pb ON pb.tagihan_id = t.id AND pb.status = 'menunggu'
    WHERE t.status = 'menunggu_konfirmasi'
    ORDER BY pb.tanggal_bayar ASC
    LIMIT 5
");

// === PENGADUAN TERBARU ===
$pengaduan_terbaru = $conn->query("
    SELECT pg.id, pg.judul, pg.urgensi, pg.status, pg.created_at,
           u.nama as nama_penyewa,
           p.nama_unit
    FROM pengaduan pg
    JOIN kontrak_sewa k ON pg.kontrak_id = k.id
    JOIN users u ON pg.penyewa_id = u.id
    JOIN properti p ON k.properti_id = p.id
    ORDER BY pg.created_at DESC
    LIMIT 5
");

// === KONTRAK HAMPIR BERAKHIR (30 hari ke depan) ===
$kontrak_mau_habis = $conn->query("
    SELECT k.id, k.tanggal_selesai,
           u.nama as nama_penyewa,
           p.nama_unit,
           DATEDIFF(k.tanggal_selesai, CURDATE()) as sisa_hari
    FROM kontrak_sewa k
    JOIN users u ON k.penyewa_id = u.id
    JOIN properti p ON k.properti_id = p.id
    WHERE k.status = 'aktif'
    AND DATEDIFF(k.tanggal_selesai, CURDATE()) BETWEEN 0 AND 30
    ORDER BY sisa_hari ASC
");

$bulan_indo = ['', 'Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
?>

<?php include '../../includes/header.php'; ?>

<div class="app-layout">
    <?php include '../../includes/sidebar.php'; ?>

    <main class="main-content">

        <!-- PAGE HEADER -->
        <div class="page-header">
            <div>
                <div class="page-title">Dashboard</div>
                <div class="page-subtitle">Selamat datang, <?= htmlspecialchars($_SESSION['user_nama']) ?>! Ini ringkasan hari ini.</div>
            </div>
            <div style="font-size:0.85rem; color:var(--text-soft);">
                <i class="fas fa-calendar"></i>
                <?= date('d F Y') ?>
            </div>
        </div>

        <!-- STAT CARDS -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon teal"><i class="fas fa-building"></i></div>
                <div class="stat-info">
                    <div class="stat-value"><?= $total_properti ?></div>
                    <div class="stat-label">Total Properti</div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon green"><i class="fas fa-check-circle"></i></div>
                <div class="stat-info">
                    <div class="stat-value"><?= $tersedia ?></div>
                    <div class="stat-label">Unit Tersedia</div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon blue"><i class="fas fa-users"></i></div>
                <div class="stat-info">
                    <div class="stat-value"><?= $disewa ?></div>
                    <div class="stat-label">Unit Disewa</div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon yellow"><i class="fas fa-receipt"></i></div>
                <div class="stat-info">
                    <div class="stat-value"><?= $tagihan_belum ?></div>
                    <div class="stat-label">Tagihan Belum Bayar</div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon red"><i class="fas fa-tools"></i></div>
                <div class="stat-info">
                    <div class="stat-value"><?= $pengaduan_baru ?></div>
                    <div class="stat-label">Pengaduan Aktif</div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon green"><i class="fas fa-money-bill-wave"></i></div>
                <div class="stat-info">
                    <div class="stat-value" style="font-size:1.1rem;">
                        Rp <?= number_format($pendapatan_bulan, 0, ',', '.') ?>
                    </div>
                    <div class="stat-label">Pendapatan Bulan Ini</div>
                </div>
            </div>
        </div>

        <!-- STATUS PROPERTI -->
        <div style="display:grid; grid-template-columns:1fr 1fr; gap:16px; margin-bottom:20px;">

            <!-- TAGIHAN MENUNGGU KONFIRMASI -->
            <div class="card">
                <div class="card-header">
                    <div class="card-title">
                        <i class="fas fa-clock" style="color:var(--warning)"></i>
                        Menunggu Konfirmasi Bayar
                    </div>
                    <?php if ($tagihan_konfirm > 0): ?>
                        <span class="badge badge-yellow"><?= $tagihan_konfirm ?> pending</span>
                    <?php endif; ?>
                </div>
                <div class="table-wrap">
                    <?php if ($tagihan_pending->num_rows > 0): ?>
                    <table>
                        <thead>
                            <tr>
                                <th>Penyewa</th>
                                <th>Unit</th>
                                <th>Periode</th>
                                <th>Total</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php while ($t = $tagihan_pending->fetch_assoc()): ?>
                            <tr>
                                <td><?= htmlspecialchars($t['nama_penyewa']) ?></td>
                                <td><?= htmlspecialchars($t['nama_unit']) ?></td>
                                <td><?= $bulan_indo[$t['bulan']] ?> <?= $t['tahun'] ?></td>
                                <td>Rp <?= number_format($t['total'], 0, ',', '.') ?></td>
                                <td>
                                    <a href="tagihan.php?konfirmasi=<?= $t['pembayaran_id'] ?>"
                                       class="btn btn-success btn-sm">
                                        <i class="fas fa-check"></i> Konfirmasi
                                    </a>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                        </tbody>
                    </table>
                    <?php else: ?>
                        <div class="empty-state">
                            <i class="fas fa-check-circle"></i>
                            <p>Semua tagihan sudah dikonfirmasi</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- KONTRAK HAMPIR BERAKHIR -->
            <div class="card">
                <div class="card-header">
                    <div class="card-title">
                        <i class="fas fa-exclamation-triangle" style="color:var(--warning)"></i>
                        Kontrak Hampir Berakhir
                    </div>
                </div>
                <div class="table-wrap">
                    <?php if ($kontrak_mau_habis->num_rows > 0): ?>
                    <table>
                        <thead>
                            <tr>
                                <th>Penyewa</th>
                                <th>Unit</th>
                                <th>Sisa Hari</th>
                                <th>Tgl Selesai</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php while ($k = $kontrak_mau_habis->fetch_assoc()): ?>
                            <tr>
                                <td><?= htmlspecialchars($k['nama_penyewa']) ?></td>
                                <td><?= htmlspecialchars($k['nama_unit']) ?></td>
                                <td>
                                    <span class="badge <?= $k['sisa_hari'] <= 7 ? 'badge-red' : 'badge-yellow' ?>">
                                        <?= $k['sisa_hari'] ?> hari
                                    </span>
                                </td>
                                <td><?= date('d/m/Y', strtotime($k['tanggal_selesai'])) ?></td>
                            </tr>
                        <?php endwhile; ?>
                        </tbody>
                    </table>
                    <?php else: ?>
                        <div class="empty-state">
                            <i class="fas fa-file-contract"></i>
                            <p>Tidak ada kontrak yang akan berakhir</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- PENGADUAN TERBARU -->
        <div class="card">
            <div class="card-header">
                <div class="card-title">
                    <i class="fas fa-tools" style="color:var(--primary)"></i>
                    Pengaduan Terbaru
                </div>
                <a href="pengaduan.php" class="btn btn-outline btn-sm">Lihat Semua</a>
            </div>
            <div class="table-wrap">
                <?php if ($pengaduan_terbaru->num_rows > 0): ?>
                <table>
                    <thead>
                        <tr>
                            <th>Judul</th>
                            <th>Penyewa</th>
                            <th>Unit</th>
                            <th>Urgensi</th>
                            <th>Status</th>
                            <th>Tanggal</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php while ($pg = $pengaduan_terbaru->fetch_assoc()): ?>
                        <tr>
                            <td><?= htmlspecialchars($pg['judul']) ?></td>
                            <td><?= htmlspecialchars($pg['nama_penyewa']) ?></td>
                            <td><?= htmlspecialchars($pg['nama_unit']) ?></td>
                            <td>
                                <?php
                                $urgensi_badge = [
                                    'rendah' => 'badge-green',
                                    'sedang' => 'badge-yellow',
                                    'tinggi' => 'badge-red'
                                ];
                                ?>
                                <span class="badge <?= $urgensi_badge[$pg['urgensi']] ?>">
                                    <?= ucfirst($pg['urgensi']) ?>
                                </span>
                            </td>
                            <td>
                                <?php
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
                                ?>
                                <span class="badge <?= $status_badge[$pg['status']] ?>">
                                    <?= $status_label[$pg['status']] ?>
                                </span>
                            </td>
                            <td><?= date('d/m/Y', strtotime($pg['created_at'])) ?></td>
                        </tr>
                    <?php endwhile; ?>
                    </tbody>
                </table>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-smile"></i>
                        <p>Tidak ada pengaduan aktif</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>

    </main>
</div>

<?php include '../../includes/footer.php'; ?>