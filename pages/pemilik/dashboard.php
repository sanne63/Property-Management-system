<?php
session_start();
require_once '../../config/db.php';
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'pemilik') {
    header('Location: ../../index.php');
    exit();
}

$user_id = $_SESSION['user_id'];

// === STATISTIK PROPERTI MILIK ===
$stats = $conn->query("
    SELECT
        COUNT(*)                          as total,
        SUM(status = 'tersedia')          as tersedia,
        SUM(status = 'disewa')            as disewa,
        SUM(status = 'perawatan')         as perawatan
    FROM properti
    WHERE pemilik_id = $user_id
")->fetch_assoc();

// === PENDAPATAN TOTAL (dari kontrak aktif) ===
$pendapatan = $conn->query("
    SELECT COALESCE(SUM(pb.jumlah_bayar), 0) as total
    FROM pembayaran pb
    JOIN tagihan t     ON pb.tagihan_id  = t.id
    JOIN kontrak_sewa k ON t.kontrak_id  = k.id
    JOIN properti p    ON k.properti_id  = p.id
    WHERE p.pemilik_id = $user_id
    AND pb.status = 'dikonfirmasi'
")->fetch_assoc();

// === PENDAPATAN BULAN INI ===
$pendapatan_bulan = $conn->query("
    SELECT COALESCE(SUM(pb.jumlah_bayar), 0) as total
    FROM pembayaran pb
    JOIN tagihan t      ON pb.tagihan_id  = t.id
    JOIN kontrak_sewa k ON t.kontrak_id   = k.id
    JOIN properti p     ON k.properti_id  = p.id
    WHERE p.pemilik_id = $user_id
    AND pb.status = 'dikonfirmasi'
    AND MONTH(pb.confirmed_at) = MONTH(CURDATE())
    AND YEAR(pb.confirmed_at)  = YEAR(CURDATE())
")->fetch_assoc();

// === DAFTAR PROPERTI + INFO KONTRAK ===
$properti_list = $conn->query("
    SELECT p.*,
           k.id            as kontrak_id,
           k.tanggal_mulai,
           k.tanggal_selesai,
           k.harga_sewa_bulanan,
           k.deposit,
           k.status        as status_kontrak,
           u.nama          as nama_penyewa,
           u.no_telepon    as telp_penyewa,
           DATEDIFF(k.tanggal_selesai, CURDATE()) as sisa_hari,
           GROUP_CONCAT(f.nama_fasilitas SEPARATOR ', ') as fasilitas
    FROM properti p
    LEFT JOIN kontrak_sewa k ON k.properti_id = p.id AND k.status = 'aktif'
    LEFT JOIN users u        ON k.penyewa_id  = u.id
    LEFT JOIN fasilitas f    ON f.properti_id = p.id
    WHERE p.pemilik_id = $user_id
    GROUP BY p.id
    ORDER BY p.status ASC, p.nama_unit ASC
");

// === RIWAYAT PEMBAYARAN PROPERTI MILIK ===
$riwayat_bayar = $conn->query("
    SELECT pb.jumlah_bayar, pb.confirmed_at,
           p.nama_unit,
           u.nama as nama_penyewa,
           t.bulan, t.tahun
    FROM pembayaran pb
    JOIN tagihan t      ON pb.tagihan_id  = t.id
    JOIN kontrak_sewa k ON t.kontrak_id   = k.id
    JOIN properti p     ON k.properti_id  = p.id
    JOIN users u        ON k.penyewa_id   = u.id
    WHERE p.pemilik_id = $user_id
    AND pb.status = 'dikonfirmasi'
    ORDER BY pb.confirmed_at DESC
    LIMIT 10
");

$bulan_indo = ['','Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
?>

<?php include '../../includes/header.php'; ?>

<div class="app-layout">
    <?php include '../../includes/sidebar.php'; ?>

    <main class="main-content">

        <div class="page-header">
            <div>
                <div class="page-title">Dashboard Pemilik</div>
                <div class="page-subtitle">Pantau properti dan pendapatan Anda</div>
            </div>
            <div style="font-size:0.85rem; color:var(--text-soft);">
                <i class="fas fa-calendar"></i> <?= date('d F Y') ?>
            </div>
        </div>

        <!-- STAT CARDS -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon teal"><i class="fas fa-building"></i></div>
                <div class="stat-info">
                    <div class="stat-value"><?= $stats['total'] ?></div>
                    <div class="stat-label">Total Properti</div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon green"><i class="fas fa-check-circle"></i></div>
                <div class="stat-info">
                    <div class="stat-value"><?= $stats['tersedia'] ?></div>
                    <div class="stat-label">Unit Tersedia</div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon blue"><i class="fas fa-users"></i></div>
                <div class="stat-info">
                    <div class="stat-value"><?= $stats['disewa'] ?></div>
                    <div class="stat-label">Unit Disewa</div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon yellow"><i class="fas fa-tools"></i></div>
                <div class="stat-info">
                    <div class="stat-value"><?= $stats['perawatan'] ?></div>
                    <div class="stat-label">Dalam Perawatan</div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon green"><i class="fas fa-money-bill-wave"></i></div>
                <div class="stat-info">
                    <div class="stat-value" style="font-size:1rem;">
                        Rp <?= number_format($pendapatan_bulan['total'], 0, ',', '.') ?>
                    </div>
                    <div class="stat-label">Pendapatan Bulan Ini</div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon teal"><i class="fas fa-coins"></i></div>
                <div class="stat-info">
                    <div class="stat-value" style="font-size:1rem;">
                        Rp <?= number_format($pendapatan['total'], 0, ',', '.') ?>
                    </div>
                    <div class="stat-label">Total Pendapatan</div>
                </div>
            </div>
        </div>

        <!-- DAFTAR PROPERTI -->
        <div class="card" style="margin-bottom:20px;">
            <div class="card-header">
                <div class="card-title">
                    <i class="fas fa-building" style="color:var(--primary)"></i>
                    Properti Saya
                </div>
                <span class="badge badge-teal"><?= $stats['total'] ?> unit</span>
            </div>
            <div class="card-body" style="padding:0;">
                <?php if ($properti_list->num_rows > 0): ?>
                    <?php
                    $st_badge = [
                        'tersedia'  => 'badge-green',
                        'disewa'    => 'badge-blue',
                        'perawatan' => 'badge-yellow'
                    ];
                    $st_label = [
                        'tersedia'  => 'Tersedia',
                        'disewa'    => 'Disewa',
                        'perawatan' => 'Perawatan'
                    ];
                    while ($p = $properti_list->fetch_assoc()):
                    ?>
                    <div style="padding:20px; border-bottom:1px solid var(--border-light);">
                        <div style="display:flex; justify-content:space-between; align-items:start; gap:16px; flex-wrap:wrap;">

                            <!-- Info Properti -->
                            <div style="flex:1; min-width:200px;">
                                <div style="display:flex; align-items:center; gap:10px; margin-bottom:6px; flex-wrap:wrap;">
                                    <span style="font-weight:700; font-size:0.95rem;">
                                        <?= htmlspecialchars($p['nama_unit']) ?>
                                    </span>
                                    <span class="badge <?= $st_badge[$p['status']] ?>">
                                        <?= $st_label[$p['status']] ?>
                                    </span>
                                    <span class="badge <?= $p['tipe'] === 'rumah' ? 'badge-blue' : 'badge-teal' ?>">
                                        <?= ucfirst($p['tipe']) ?>
                                    </span>
                                </div>
                                <div style="font-size:0.82rem; color:var(--text-muted); margin-bottom:6px;">
                                    <i class="fas fa-map-marker-alt"></i> <?= htmlspecialchars($p['alamat']) ?>
                                </div>
                                <div style="font-size:0.82rem; color:var(--text-soft);">
                                    <?= $p['luas_m2'] ?> m² &bull;
                                    <strong style="color:var(--primary);">
                                        Rp <?= number_format($p['harga_sewa'], 0, ',', '.') ?>/bln
                                    </strong>
                                </div>
                                <?php if ($p['fasilitas']): ?>
                                <div style="margin-top:8px; display:flex; flex-wrap:wrap; gap:4px;">
                                    <?php foreach (explode(', ', $p['fasilitas']) as $fas): ?>
                                        <span class="badge badge-gray" style="font-size:0.7rem;">
                                            <?= htmlspecialchars($fas) ?>
                                        </span>
                                    <?php endforeach; ?>
                                </div>
                                <?php endif; ?>
                            </div>

                            <!-- Info Penyewa (jika disewa) -->
                            <?php if ($p['status'] === 'disewa' && $p['nama_penyewa']): ?>
                            <div style="min-width:200px; background:var(--primary-lighter); border-radius:10px; padding:14px;">
                                <div style="font-size:0.75rem; font-weight:700; color:var(--primary-dark); margin-bottom:10px; text-transform:uppercase; letter-spacing:0.5px;">
                                    Info Penyewa
                                </div>
                                <div style="display:flex; align-items:center; gap:8px; margin-bottom:8px;">
                                    <div class="user-avatar" style="width:32px; height:32px; font-size:0.8rem;">
                                        <?= strtoupper(substr($p['nama_penyewa'], 0, 1)) ?>
                                    </div>
                                    <div>
                                        <div style="font-size:0.85rem; font-weight:600;">
                                            <?= htmlspecialchars($p['nama_penyewa']) ?>
                                        </div>
                                        <div style="font-size:0.75rem; color:var(--text-muted);">
                                            <?= $p['telp_penyewa'] ?>
                                        </div>
                                    </div>
                                </div>
                                <div style="font-size:0.78rem; color:var(--text-soft);">
                                    <div>Mulai: <?= date('d/m/Y', strtotime($p['tanggal_mulai'])) ?></div>
                                    <div>Berakhir: <?= date('d/m/Y', strtotime($p['tanggal_selesai'])) ?></div>
                                    <div style="margin-top:4px;">
                                        Sisa:
                                        <span class="badge <?= $p['sisa_hari'] <= 30 ? 'badge-yellow' : 'badge-green' ?>"
                                              style="font-size:0.7rem;">
                                            <?= $p['sisa_hari'] ?> hari
                                        </span>
                                    </div>
                                </div>
                            </div>
                            <?php else: ?>
                            <div style="min-width:200px; background:var(--bg); border-radius:10px; padding:14px; text-align:center;">
                                <i class="fas fa-door-open" style="font-size:1.5rem; color:var(--text-muted); margin-bottom:6px;"></i>
                                <div style="font-size:0.82rem; color:var(--text-muted);">
                                    <?= $p['status'] === 'perawatan' ? 'Sedang dalam perawatan' : 'Unit kosong, siap disewa' ?>
                                </div>
                            </div>
                            <?php endif; ?>

                        </div>
                    </div>
                    <?php endwhile; ?>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-building"></i>
                        <p>Belum ada properti terdaftar</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- RIWAYAT PEMBAYARAN -->
        <div class="card">
            <div class="card-header">
                <div class="card-title">
                    <i class="fas fa-history"></i> Riwayat Pembayaran Masuk
                </div>
            </div>
            <div class="table-wrap">
                <?php if ($riwayat_bayar->num_rows > 0): ?>
                <table>
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Unit</th>
                            <th>Penyewa</th>
                            <th>Periode</th>
                            <th>Jumlah</th>
                            <th>Tgl Konfirmasi</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php $no = 1; while ($r = $riwayat_bayar->fetch_assoc()): ?>
                        <tr>
                            <td><?= $no++ ?></td>
                            <td style="font-weight:600;"><?= htmlspecialchars($r['nama_unit']) ?></td>
                            <td><?= htmlspecialchars($r['nama_penyewa']) ?></td>
                            <td><?= $bulan_indo[$r['bulan']] ?> <?= $r['tahun'] ?></td>
                            <td style="font-weight:600; color:var(--success);">
                                Rp <?= number_format($r['jumlah_bayar'], 0, ',', '.') ?>
                            </td>
                            <td><?= date('d/m/Y', strtotime($r['confirmed_at'])) ?></td>
                        </tr>
                    <?php endwhile; ?>
                    </tbody>
                </table>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-money-bill-wave"></i>
                        <p>Belum ada riwayat pembayaran</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>

    </main>
</div>

<?php include '../../includes/footer.php'; ?>