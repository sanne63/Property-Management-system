<?php
session_start();
require_once '../../config/db.php';
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'penyewa') {
    header('Location: ../../index.php');
    exit();
}

$user_id = $_SESSION['user_id'];

// === KONTRAK AKTIF ===
$kontrak = $conn->query("
    SELECT k.*,
           p.nama_unit, p.alamat, p.tipe, p.luas_m2,
           pm.nama as nama_pemilik,
           DATEDIFF(k.tanggal_selesai, CURDATE()) as sisa_hari,
           GROUP_CONCAT(f.nama_fasilitas SEPARATOR ', ') as fasilitas
    FROM kontrak_sewa k
    JOIN properti p    ON k.properti_id = p.id
    JOIN users pm      ON p.pemilik_id  = pm.id
    LEFT JOIN fasilitas f ON f.properti_id = p.id
    WHERE k.penyewa_id = $user_id AND k.status = 'aktif'
    GROUP BY k.id
    LIMIT 1
")->fetch_assoc();

// === TAGIHAN AKTIF ===
$tagihan_aktif = null;
$total_tunggakan = 0;
if ($kontrak) {
    $tagihan_aktif = $conn->query("
        SELECT t.*,
               pb.id as pembayaran_id,
               pb.status as status_bayar
        FROM tagihan t
        LEFT JOIN pembayaran pb ON pb.tagihan_id = t.id
        WHERE t.kontrak_id = {$kontrak['id']}
        AND t.status != 'lunas'
        ORDER BY t.tahun ASC, t.bulan ASC
        LIMIT 1
    ")->fetch_assoc();

    $tunggakan = $conn->query("
        SELECT COALESCE(SUM(total), 0) as total
        FROM tagihan
        WHERE kontrak_id = {$kontrak['id']}
        AND status IN ('belum_bayar', 'terlambat')
    ")->fetch_assoc();
    $total_tunggakan = $tunggakan['total'];
}

// === PENGADUAN AKTIF ===
$pengaduan_aktif = 0;
if ($kontrak) {
    $pengaduan_aktif = $conn->query("
        SELECT COUNT(*) as total FROM pengaduan
        WHERE kontrak_id = {$kontrak['id']}
        AND status NOT IN ('selesai','ditutup')
    ")->fetch_assoc()['total'];
}

// === NOTIFIKASI BELUM DIBACA ===
$notifikasi = $conn->query("
    SELECT * FROM notifikasi
    WHERE user_id = $user_id
    ORDER BY created_at DESC
    LIMIT 5
");

// === RIWAYAT TAGIHAN ===
$riwayat_tagihan = null;
if ($kontrak) {
    $riwayat_tagihan = $conn->query("
        SELECT t.*, pb.status as status_bayar, pb.tanggal_bayar
        FROM tagihan t
        LEFT JOIN pembayaran pb ON pb.tagihan_id = t.id
        WHERE t.kontrak_id = {$kontrak['id']}
        ORDER BY t.tahun DESC, t.bulan DESC
        LIMIT 6
    ");
}

$bulan_indo = ['','Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
?>

<?php include '../../includes/header.php'; ?>

<div class="app-layout">
    <?php include '../../includes/sidebar.php'; ?>

    <main class="main-content">

        <div class="page-header">
            <div>
                <div class="page-title">Dashboard Penyewa</div>
                <div class="page-subtitle">Halo, <?= htmlspecialchars($_SESSION['user_nama']) ?>! Selamat datang.</div>
            </div>
            <div style="font-size:0.85rem; color:var(--text-soft);">
                <i class="fas fa-calendar"></i> <?= date('d F Y') ?>
            </div>
        </div>

        <?php if (!$kontrak): ?>
            <!-- BELUM PUNYA KONTRAK -->
            <div class="card" style="text-align:center; padding:48px;">
                <div style="font-size:3rem; margin-bottom:16px;">🏠</div>
                <div style="font-size:1.1rem; font-weight:700; margin-bottom:8px;">Belum Ada Kontrak Aktif</div>
                <div style="color:var(--text-soft);">Hubungi manajer properti untuk informasi unit yang tersedia.</div>
            </div>
        <?php else: ?>

            <!-- STAT CARDS -->
            <div class="stats-grid" style="grid-template-columns:repeat(auto-fit, minmax(180px,1fr));">
                <div class="stat-card">
                    <div class="stat-icon teal"><i class="fas fa-home"></i></div>
                    <div class="stat-info">
                        <div class="stat-value" style="font-size:1rem;">
                            <?= htmlspecialchars($kontrak['nama_unit']) ?>
                        </div>
                        <div class="stat-label">Unit Disewa</div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon <?= $kontrak['sisa_hari'] <= 30 ? 'yellow' : 'green' ?>">
                        <i class="fas fa-calendar-alt"></i>
                    </div>
                    <div class="stat-info">
                        <div class="stat-value"><?= $kontrak['sisa_hari'] ?> hari</div>
                        <div class="stat-label">Sisa Kontrak</div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon <?= $total_tunggakan > 0 ? 'red' : 'green' ?>">
                        <i class="fas fa-receipt"></i>
                    </div>
                    <div class="stat-info">
                        <div class="stat-value" style="font-size:1rem;">
                            Rp <?= number_format($total_tunggakan, 0, ',', '.') ?>
                        </div>
                        <div class="stat-label">Total Tunggakan</div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon <?= $pengaduan_aktif > 0 ? 'yellow' : 'green' ?>">
                        <i class="fas fa-tools"></i>
                    </div>
                    <div class="stat-info">
                        <div class="stat-value"><?= $pengaduan_aktif ?></div>
                        <div class="stat-label">Pengaduan Aktif</div>
                    </div>
                </div>
            </div>

            <div style="display:grid; grid-template-columns:1fr 1fr; gap:16px;">

                <!-- INFO KONTRAK -->
                <div class="card">
                    <div class="card-header">
                        <div class="card-title">
                            <i class="fas fa-file-contract" style="color:var(--primary)"></i>
                            Detail Kontrak
                        </div>
                        <span class="badge badge-green">Aktif</span>
                    </div>
                    <div class="card-body">
                        <div style="display:flex; flex-direction:column; gap:12px;">
                            <div style="display:flex; justify-content:space-between; padding-bottom:10px; border-bottom:1px solid var(--border-light);">
                                <span style="color:var(--text-soft); font-size:0.85rem;">Unit</span>
                                <span style="font-weight:600;"><?= htmlspecialchars($kontrak['nama_unit']) ?></span>
                            </div>
                            <div style="display:flex; justify-content:space-between; padding-bottom:10px; border-bottom:1px solid var(--border-light);">
                                <span style="color:var(--text-soft); font-size:0.85rem;">Tipe</span>
                                <span><?= ucfirst($kontrak['tipe']) ?></span>
                            </div>
                            <div style="display:flex; justify-content:space-between; padding-bottom:10px; border-bottom:1px solid var(--border-light);">
                                <span style="color:var(--text-soft); font-size:0.85rem;">Luas</span>
                                <span><?= $kontrak['luas_m2'] ?> m²</span>
                            </div>
                            <div style="display:flex; justify-content:space-between; padding-bottom:10px; border-bottom:1px solid var(--border-light);">
                                <span style="color:var(--text-soft); font-size:0.85rem;">Harga Sewa</span>
                                <span style="font-weight:600; color:var(--primary);">
                                    Rp <?= number_format($kontrak['harga_sewa_bulanan'], 0, ',', '.') ?>/bln
                                </span>
                            </div>
                            <div style="display:flex; justify-content:space-between; padding-bottom:10px; border-bottom:1px solid var(--border-light);">
                                <span style="color:var(--text-soft); font-size:0.85rem;">Mulai</span>
                                <span><?= date('d F Y', strtotime($kontrak['tanggal_mulai'])) ?></span>
                            </div>
                            <div style="display:flex; justify-content:space-between; padding-bottom:10px; border-bottom:1px solid var(--border-light);">
                                <span style="color:var(--text-soft); font-size:0.85rem;">Berakhir</span>
                                <span><?= date('d F Y', strtotime($kontrak['tanggal_selesai'])) ?></span>
                            </div>
                            <div style="display:flex; justify-content:space-between;">
                                <span style="color:var(--text-soft); font-size:0.85rem;">Deposit</span>
                                <span>Rp <?= number_format($kontrak['deposit'], 0, ',', '.') ?></span>
                            </div>
                        </div>

                        <?php if ($kontrak['fasilitas']): ?>
                        <div style="margin-top:16px; padding-top:12px; border-top:1px solid var(--border-light);">
                            <div style="font-size:0.8rem; color:var(--text-soft); margin-bottom:8px;">Fasilitas</div>
                            <div style="display:flex; flex-wrap:wrap; gap:6px;">
                                <?php foreach (explode(', ', $kontrak['fasilitas']) as $fas): ?>
                                    <span class="badge badge-teal"><?= htmlspecialchars($fas) ?></span>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <?php endif; ?>

                        <?php if ($kontrak['sisa_hari'] <= 30): ?>
                        <div class="alert alert-warning" style="margin-top:16px;">
                            <i class="fas fa-exclamation-triangle"></i>
                            Kontrak Anda akan berakhir dalam <strong><?= $kontrak['sisa_hari'] ?> hari</strong>.
                            Segera hubungi manajer untuk perpanjangan.
                        </div>
                        <?php endif; ?>
                    </div>
                </div>

                <div style="display:flex; flex-direction:column; gap:16px;">

                    <!-- TAGIHAN AKTIF -->
                    <div class="card">
                        <div class="card-header">
                            <div class="card-title">
                                <i class="fas fa-receipt" style="color:var(--warning)"></i>
                                Tagihan Belum Dibayar
                            </div>
                            <a href="tagihan.php" class="btn btn-outline btn-sm">Lihat Semua</a>
                        </div>
                        <div class="card-body">
                            <?php if ($tagihan_aktif): ?>
                                <div style="display:flex; flex-direction:column; gap:10px;">
                                    <div style="display:flex; justify-content:space-between;">
                                        <span style="color:var(--text-soft); font-size:0.85rem;">Periode</span>
                                        <span style="font-weight:600;">
                                            <?= $bulan_indo[$tagihan_aktif['bulan']] ?> <?= $tagihan_aktif['tahun'] ?>
                                        </span>
                                    </div>
                                    <div style="display:flex; justify-content:space-between;">
                                        <span style="color:var(--text-soft); font-size:0.85rem;">Sewa</span>
                                        <span>Rp <?= number_format($tagihan_aktif['jumlah_sewa'], 0, ',', '.') ?></span>
                                    </div>
                                    <?php if ($tagihan_aktif['tagihan_listrik'] > 0): ?>
                                    <div style="display:flex; justify-content:space-between;">
                                        <span style="color:var(--text-soft); font-size:0.85rem;">⚡ Listrik</span>
                                        <span>Rp <?= number_format($tagihan_aktif['tagihan_listrik'], 0, ',', '.') ?></span>
                                    </div>
                                    <?php endif; ?>
                                    <?php if ($tagihan_aktif['tagihan_air'] > 0): ?>
                                    <div style="display:flex; justify-content:space-between;">
                                        <span style="color:var(--text-soft); font-size:0.85rem;">💧 Air</span>
                                        <span>Rp <?= number_format($tagihan_aktif['tagihan_air'], 0, ',', '.') ?></span>
                                    </div>
                                    <?php endif; ?>
                                    <?php if ($tagihan_aktif['denda'] > 0): ?>
                                    <div style="display:flex; justify-content:space-between;">
                                        <span style="color:var(--danger); font-size:0.85rem;">⚠ Denda</span>
                                        <span style="color:var(--danger);">Rp <?= number_format($tagihan_aktif['denda'], 0, ',', '.') ?></span>
                                    </div>
                                    <?php endif; ?>
                                    <div style="display:flex; justify-content:space-between; padding-top:10px; border-top:2px solid var(--border-light);">
                                        <span style="font-weight:700;">Total</span>
                                        <span style="font-weight:700; color:var(--primary); font-size:1.05rem;">
                                            Rp <?= number_format($tagihan_aktif['total'], 0, ',', '.') ?>
                                        </span>
                                    </div>
                                    <div style="display:flex; justify-content:space-between;">
                                        <span style="color:var(--text-soft); font-size:0.85rem;">Jatuh Tempo</span>
                                        <span style="color:var(--danger); font-weight:600;">
                                            <?= date('d F Y', strtotime($tagihan_aktif['tanggal_jatuh_tempo'])) ?>
                                        </span>
                                    </div>
                                </div>
                                <?php if ($tagihan_aktif['status'] === 'belum_bayar' || $tagihan_aktif['status'] === 'terlambat'): ?>
                                    <a href="tagihan.php?bayar=<?= $tagihan_aktif['id'] ?>"
                                       class="btn btn-primary w-full" style="margin-top:14px; justify-content:center;">
                                        <i class="fas fa-credit-card"></i> Bayar Sekarang
                                    </a>
                                <?php else: ?>
                                    <div class="alert alert-info" style="margin-top:14px;">
                                        <i class="fas fa-clock"></i> Bukti bayar sudah dikirim, menunggu konfirmasi manajer.
                                    </div>
                                <?php endif; ?>
                            <?php else: ?>
                                <div class="empty-state" style="padding:24px;">
                                    <i class="fas fa-check-circle" style="color:var(--success);"></i>
                                    <p>Semua tagihan sudah lunas!</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- NOTIFIKASI -->
                    <div class="card">
                        <div class="card-header">
                            <div class="card-title">
                                <i class="fas fa-bell" style="color:var(--primary)"></i>
                                Notifikasi
                            </div>
                        </div>
                        <div class="card-body" style="padding:0;">
                            <?php if ($notifikasi->num_rows > 0): ?>
                                <?php while ($n = $notifikasi->fetch_assoc()): ?>
                                <div style="padding:12px 16px; border-bottom:1px solid var(--border-light);
                                    <?= !$n['sudah_dibaca'] ? 'background:var(--primary-lighter);' : '' ?>">
                                    <div style="display:flex; justify-content:space-between; align-items:start; gap:8px;">
                                        <div>
                                            <div style="font-weight:600; font-size:0.85rem;">
                                                <?= htmlspecialchars($n['judul']) ?>
                                            </div>
                                            <div style="font-size:0.78rem; color:var(--text-soft); margin-top:2px;">
                                                <?= htmlspecialchars($n['pesan']) ?>
                                            </div>
                                        </div>
                                        <?php if (!$n['sudah_dibaca']): ?>
                                            <div style="width:8px; height:8px; background:var(--primary); border-radius:50%; flex-shrink:0; margin-top:4px;"></div>
                                        <?php endif; ?>
                                    </div>
                                    <div style="font-size:0.72rem; color:var(--text-muted); margin-top:4px;">
                                        <?= date('d/m/Y H:i', strtotime($n['created_at'])) ?>
                                    </div>
                                </div>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <div class="empty-state" style="padding:24px;">
                                    <i class="fas fa-bell-slash"></i>
                                    <p>Tidak ada notifikasi</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- RIWAYAT TAGIHAN -->
            <?php if ($riwayat_tagihan && $riwayat_tagihan->num_rows > 0): ?>
            <div class="card" style="margin-top:16px;">
                <div class="card-header">
                    <div class="card-title">
                        <i class="fas fa-history"></i> Riwayat Tagihan
                    </div>
                </div>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Periode</th>
                                <th>Sewa</th>
                                <th>Listrik</th>
                                <th>Air</th>
                                <th>Denda</th>
                                <th>Total</th>
                                <th>Jatuh Tempo</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php
                        $st_badge = [
                            'belum_bayar'         => 'badge-yellow',
                            'menunggu_konfirmasi' => 'badge-blue',
                            'lunas'               => 'badge-green',
                            'terlambat'           => 'badge-red'
                        ];
                        $st_label = [
                            'belum_bayar'         => 'Belum Bayar',
                            'menunggu_konfirmasi' => 'Menunggu',
                            'lunas'               => 'Lunas',
                            'terlambat'           => 'Terlambat'
                        ];
                        while ($r = $riwayat_tagihan->fetch_assoc()):
                        ?>
                            <tr>
                                <td><?= $bulan_indo[$r['bulan']] ?> <?= $r['tahun'] ?></td>
                                <td>Rp <?= number_format($r['jumlah_sewa'], 0, ',', '.') ?></td>
                                <td>Rp <?= number_format($r['tagihan_listrik'], 0, ',', '.') ?></td>
                                <td>Rp <?= number_format($r['tagihan_air'], 0, ',', '.') ?></td>
                                <td>
                                    <?= $r['denda'] > 0
                                        ? '<span style="color:var(--danger);">Rp ' . number_format($r['denda'], 0, ',', '.') . '</span>'
                                        : '—' ?>
                                </td>
                                <td style="font-weight:700;">Rp <?= number_format($r['total'], 0, ',', '.') ?></td>
                                <td><?= date('d/m/Y', strtotime($r['tanggal_jatuh_tempo'])) ?></td>
                                <td>
                                    <span class="badge <?= $st_badge[$r['status']] ?>">
                                        <?= $st_label[$r['status']] ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php endif; ?>

        <?php endif; ?>
    </main>
</div>

<?php include '../../includes/footer.php'; ?>