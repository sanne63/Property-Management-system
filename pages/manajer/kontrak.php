<?php
session_start();
require_once '../../config/db.php';
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'manajer') {
    header('Location: ../../index.php');
    exit();
}

$success = '';
$error   = '';

// === BUAT KONTRAK BARU ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {

    if ($_POST['action'] === 'buat_kontrak') {
        $properti_id   = (int)$_POST['properti_id'];
        $penyewa_id    = (int)$_POST['penyewa_id'];
        $manajer_id    = $_SESSION['user_id'];
        $tgl_mulai     = $_POST['tanggal_mulai'];
        $tgl_selesai   = $_POST['tanggal_selesai'];
        $harga_bulanan = (float)$_POST['harga_sewa_bulanan'];
        $deposit       = (float)$_POST['deposit'];
        $catatan       = trim($_POST['catatan']);

        // Cek apakah unit masih tersedia
        $cek = $conn->prepare("SELECT status FROM properti WHERE id = ?");
        $cek->bind_param("i", $properti_id);
        $cek->execute();
        $unit = $cek->get_result()->fetch_assoc();

        if ($unit['status'] !== 'tersedia') {
            $error = 'Unit tidak tersedia untuk disewa saat ini.';
        } else {
            $stmt = $conn->prepare("
                INSERT INTO kontrak_sewa
                (properti_id, penyewa_id, manajer_id, tanggal_mulai, tanggal_selesai, harga_sewa_bulanan, deposit, catatan)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->bind_param("iiiissds", $properti_id, $penyewa_id, $manajer_id, $tgl_mulai, $tgl_selesai, $harga_bulanan, $deposit, $catatan);

            if ($stmt->execute()) {
                // Update status properti jadi disewa
                $upd = $conn->prepare("UPDATE properti SET status = 'disewa' WHERE id = ?");
                $upd->bind_param("i", $properti_id);
                $upd->execute();

                // Kirim notifikasi ke penyewa
                $kontrak_id = $conn->insert_id;
                $prop = $conn->query("SELECT nama_unit FROM properti WHERE id = $properti_id")->fetch_assoc();
                $pesan = "Kontrak sewa untuk unit {$prop['nama_unit']} telah dibuat. Masa sewa: $tgl_mulai s/d $tgl_selesai.";
                $notif = $conn->prepare("INSERT INTO notifikasi (user_id, judul, pesan, tipe) VALUES (?, 'Kontrak Sewa Dibuat', ?, 'kontrak')");
                $notif->bind_param("is", $penyewa_id, $pesan);
                $notif->execute();

                $success = 'Kontrak sewa berhasil dibuat.';
            } else {
                $error = 'Gagal membuat kontrak.';
            }
        }
    }

    if ($_POST['action'] === 'selesaikan') {
        $kontrak_id  = (int)$_POST['kontrak_id'];
        $properti_id = (int)$_POST['properti_id'];

        $stmt = $conn->prepare("UPDATE kontrak_sewa SET status = 'selesai' WHERE id = ?");
        $stmt->bind_param("i", $kontrak_id);
        $stmt->execute();

        $upd = $conn->prepare("UPDATE properti SET status = 'tersedia' WHERE id = ?");
        $upd->bind_param("i", $properti_id);
        $upd->execute();

        $success = 'Kontrak berhasil diselesaikan. Unit kembali ke status tersedia.';
    }

    if ($_POST['action'] === 'setujui_perpanjangan') {
        $perpanjangan_id  = (int)$_POST['perpanjangan_id'];
        $kontrak_id       = (int)$_POST['kontrak_id'];
        $tgl_mulai_baru   = $_POST['tanggal_mulai_baru'];
        $tgl_selesai_baru = $_POST['tanggal_selesai_baru'];
        $harga_baru       = (float)$_POST['harga_sewa_baru'];

        // Update status perpanjangan
        $stmt = $conn->prepare("UPDATE perpanjangan_kontrak SET status = 'disetujui' WHERE id = ?");
        $stmt->bind_param("i", $perpanjangan_id);
        $stmt->execute();

        // Update kontrak lama
        $upd = $conn->prepare("
            UPDATE kontrak_sewa
            SET tanggal_selesai = ?, harga_sewa_bulanan = ?
            WHERE id = ?
        ");
        $upd->bind_param("sdi", $tgl_selesai_baru, $harga_baru, $kontrak_id);
        $upd->execute();

        $success = 'Perpanjangan kontrak berhasil disetujui.';
    }

    if ($_POST['action'] === 'tolak_perpanjangan') {
        $perpanjangan_id = (int)$_POST['perpanjangan_id'];
        $stmt = $conn->prepare("UPDATE perpanjangan_kontrak SET status = 'ditolak' WHERE id = ?");
        $stmt->bind_param("i", $perpanjangan_id);
        $stmt->execute();
        $success = 'Perpanjangan kontrak ditolak.';
    }
}

// === AMBIL DATA ===
$filter = $_GET['status'] ?? 'aktif';

$kontrak_list = $conn->query("
    SELECT k.*,
           u.nama  as nama_penyewa,
           u.no_telepon as telp_penyewa,
           p.nama_unit, p.alamat, p.tipe,
           pm.nama as nama_pemilik,
           DATEDIFF(k.tanggal_selesai, CURDATE()) as sisa_hari
    FROM kontrak_sewa k
    JOIN users u  ON k.penyewa_id  = u.id
    JOIN properti p ON k.properti_id = p.id
    JOIN users pm ON p.pemilik_id  = pm.id
    WHERE k.status = '$filter'
    ORDER BY k.created_at DESC
");

// Perpanjangan pending
$perpanjangan_pending = $conn->query("
    SELECT pp.*, k.properti_id,
           u.nama as nama_penyewa,
           p.nama_unit
    FROM perpanjangan_kontrak pp
    JOIN kontrak_sewa k ON pp.kontrak_id = k.id
    JOIN users u ON pp.penyewa_id = u.id
    JOIN properti p ON k.properti_id = p.id
    WHERE pp.status = 'diajukan'
    ORDER BY pp.tanggal_pengajuan ASC
");

// Data untuk form
$properti_tersedia = $conn->query("SELECT id, nama_unit, alamat, harga_sewa FROM properti WHERE status = 'tersedia'");
$penyewa_list      = $conn->query("SELECT id, nama, no_telepon FROM users WHERE role = 'penyewa' ORDER BY nama");

$bulan_indo = ['','Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
?>

<?php include '../../includes/header.php'; ?>

<div class="app-layout">
    <?php include '../../includes/sidebar.php'; ?>

    <main class="main-content">

        <div class="page-header">
            <div>
                <div class="page-title">Kontrak Sewa</div>
                <div class="page-subtitle">Kelola kontrak sewa seluruh unit properti</div>
            </div>
            <button class="btn btn-primary" onclick="openModal('modal-kontrak')">
                <i class="fas fa-plus"></i> Buat Kontrak
            </button>
        </div>

        <?php if ($success): ?>
            <div class="alert alert-success"><i class="fas fa-check-circle"></i> <?= $success ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-error"><i class="fas fa-times-circle"></i> <?= $error ?></div>
        <?php endif; ?>

        <!-- PERPANJANGAN PENDING -->
        <?php if ($perpanjangan_pending->num_rows > 0): ?>
        <div class="card" style="margin-bottom:16px; border-left:4px solid var(--warning);">
            <div class="card-header">
                <div class="card-title">
                    <i class="fas fa-clock" style="color:var(--warning)"></i>
                    Pengajuan Perpanjangan Kontrak
                </div>
                <span class="badge badge-yellow"><?= $perpanjangan_pending->num_rows ?> pengajuan</span>
            </div>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Penyewa</th>
                            <th>Unit</th>
                            <th>Periode Baru</th>
                            <th>Harga Baru</th>
                            <th>Tgl Pengajuan</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php while ($pp = $perpanjangan_pending->fetch_assoc()): ?>
                        <tr>
                            <td><?= htmlspecialchars($pp['nama_penyewa']) ?></td>
                            <td><?= htmlspecialchars($pp['nama_unit']) ?></td>
                            <td>
                                <?= date('d/m/Y', strtotime($pp['tanggal_mulai_baru'])) ?>
                                — <?= date('d/m/Y', strtotime($pp['tanggal_selesai_baru'])) ?>
                            </td>
                            <td>Rp <?= number_format($pp['harga_sewa_baru'], 0, ',', '.') ?>/bln</td>
                            <td><?= date('d/m/Y', strtotime($pp['tanggal_pengajuan'])) ?></td>
                            <td>
                                <div style="display:flex; gap:6px;">
                                    <form method="POST">
                                        <input type="hidden" name="action" value="setujui_perpanjangan">
                                        <input type="hidden" name="perpanjangan_id" value="<?= $pp['id'] ?>">
                                        <input type="hidden" name="kontrak_id" value="<?= $pp['kontrak_id'] ?>">
                                        <input type="hidden" name="tanggal_mulai_baru" value="<?= $pp['tanggal_mulai_baru'] ?>">
                                        <input type="hidden" name="tanggal_selesai_baru" value="<?= $pp['tanggal_selesai_baru'] ?>">
                                        <input type="hidden" name="harga_sewa_baru" value="<?= $pp['harga_sewa_baru'] ?>">
                                        <button type="submit" class="btn btn-success btn-sm">
                                            <i class="fas fa-check"></i> Setujui
                                        </button>
                                    </form>
                                    <form method="POST">
                                        <input type="hidden" name="action" value="tolak_perpanjangan">
                                        <input type="hidden" name="perpanjangan_id" value="<?= $pp['id'] ?>">
                                        <button type="submit" class="btn btn-danger btn-sm">
                                            <i class="fas fa-times"></i> Tolak
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>

        <!-- FILTER TAB -->
        <div style="display:flex; gap:8px; margin-bottom:16px;">
            <a href="?status=aktif"
               class="btn <?= $filter === 'aktif' ? 'btn-primary' : 'btn-outline' ?> btn-sm">
                <i class="fas fa-circle"></i> Aktif
            </a>
            <a href="?status=selesai"
               class="btn <?= $filter === 'selesai' ? 'btn-primary' : 'btn-outline' ?> btn-sm">
                <i class="fas fa-check"></i> Selesai
            </a>
            <a href="?status=dibatalkan"
               class="btn <?= $filter === 'dibatalkan' ? 'btn-primary' : 'btn-outline' ?> btn-sm">
                <i class="fas fa-ban"></i> Dibatalkan
            </a>
        </div>

        <!-- TABEL KONTRAK -->
        <div class="card">
            <div class="card-header">
                <div class="card-title"><i class="fas fa-file-contract"></i> Daftar Kontrak</div>
                <span class="badge badge-teal"><?= $kontrak_list->num_rows ?> kontrak</span>
            </div>
            <div class="table-wrap">
                <?php if ($kontrak_list->num_rows > 0): ?>
                <table>
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Penyewa</th>
                            <th>Unit</th>
                            <th>Periode Sewa</th>
                            <th>Harga/Bulan</th>
                            <th>Deposit</th>
                            <th>Sisa Hari</th>
                            <th>Status</th>
                            <?php if ($filter === 'aktif'): ?>
                            <th>Aksi</th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                    <?php $no = 1; while ($k = $kontrak_list->fetch_assoc()): ?>
                        <tr>
                            <td><?= $no++ ?></td>
                            <td>
                                <div style="font-weight:600;"><?= htmlspecialchars($k['nama_penyewa']) ?></div>
                                <div style="font-size:0.75rem; color:var(--text-muted);">
                                    <?= htmlspecialchars($k['telp_penyewa']) ?>
                                </div>
                            </td>
                            <td>
                                <div style="font-weight:600;"><?= htmlspecialchars($k['nama_unit']) ?></div>
                                <div style="font-size:0.75rem; color:var(--text-muted);">
                                    <?= ucfirst($k['tipe']) ?>
                                </div>
                            </td>
                            <td>
                                <div><?= date('d/m/Y', strtotime($k['tanggal_mulai'])) ?></div>
                                <div style="font-size:0.75rem; color:var(--text-muted);">
                                    s/d <?= date('d/m/Y', strtotime($k['tanggal_selesai'])) ?>
                                </div>
                            </td>
                            <td>Rp <?= number_format($k['harga_sewa_bulanan'], 0, ',', '.') ?></td>
                            <td>Rp <?= number_format($k['deposit'], 0, ',', '.') ?></td>
                            <td>
                                <?php if ($k['status'] === 'aktif'): ?>
                                    <?php if ($k['sisa_hari'] <= 7): ?>
                                        <span class="badge badge-red"><?= $k['sisa_hari'] ?> hari</span>
                                    <?php elseif ($k['sisa_hari'] <= 30): ?>
                                        <span class="badge badge-yellow"><?= $k['sisa_hari'] ?> hari</span>
                                    <?php else: ?>
                                        <span class="badge badge-green"><?= $k['sisa_hari'] ?> hari</span>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="text-muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php
                                $st = [
                                    'aktif'      => 'badge-green',
                                    'selesai'    => 'badge-gray',
                                    'dibatalkan' => 'badge-red'
                                ];
                                ?>
                                <span class="badge <?= $st[$k['status']] ?>">
                                    <?= ucfirst($k['status']) ?>
                                </span>
                            </td>
                            <?php if ($filter === 'aktif'): ?>
                            <td>
                                <form method="POST"
                                      onsubmit="return confirm('Selesaikan kontrak ini? Unit akan kembali ke status tersedia.')">
                                    <input type="hidden" name="action" value="selesaikan">
                                    <input type="hidden" name="kontrak_id" value="<?= $k['id'] ?>">
                                    <input type="hidden" name="properti_id" value="<?= $k['properti_id'] ?>">
                                    <button type="submit" class="btn btn-outline btn-sm">
                                        <i class="fas fa-flag-checkered"></i> Selesaikan
                                    </button>
                                </form>
                            </td>
                            <?php endif; ?>
                        </tr>
                    <?php endwhile; ?>
                    </tbody>
                </table>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-file-contract"></i>
                        <p>Tidak ada kontrak dengan status ini</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>

    </main>
</div>

<!-- MODAL BUAT KONTRAK -->
<div class="modal-overlay" id="modal-kontrak">
    <div class="modal" style="max-width:620px;">
        <div class="modal-header">
            <div class="modal-title"><i class="fas fa-file-contract"></i> Buat Kontrak Sewa Baru</div>
            <button class="modal-close" onclick="closeModal('modal-kontrak')">×</button>
        </div>
        <form method="POST">
            <input type="hidden" name="action" value="buat_kontrak">
            <div class="modal-body">
                <div class="form-grid">
                    <div class="form-group">
                        <label>Unit Properti (Tersedia)</label>
                        <select name="properti_id" id="sel-properti" required onchange="isiHarga(this)">
                            <option value="">-- Pilih Unit --</option>
                            <?php while ($pr = $properti_tersedia->fetch_assoc()): ?>
                                <option value="<?= $pr['id'] ?>"
                                        data-harga="<?= $pr['harga_sewa'] ?>">
                                    <?= htmlspecialchars($pr['nama_unit']) ?>
                                    (Rp <?= number_format($pr['harga_sewa'], 0, ',', '.') ?>/bln)
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Penyewa</label>
                        <select name="penyewa_id" required>
                            <option value="">-- Pilih Penyewa --</option>
                            <?php while ($py = $penyewa_list->fetch_assoc()): ?>
                                <option value="<?= $py['id'] ?>">
                                    <?= htmlspecialchars($py['nama']) ?>
                                    (<?= $py['no_telepon'] ?>)
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Tanggal Mulai</label>
                        <input type="date" name="tanggal_mulai" required>
                    </div>
                    <div class="form-group">
                        <label>Tanggal Selesai</label>
                        <input type="date" name="tanggal_selesai" required>
                    </div>
                    <div class="form-group">
                        <label>Harga Sewa / Bulan (Rp)</label>
                        <input type="number" name="harga_sewa_bulanan" id="inp-harga" placeholder="1500000" required>
                    </div>
                    <div class="form-group">
                        <label>Deposit (Rp)</label>
                        <input type="number" name="deposit" placeholder="3000000" required>
                    </div>
                    <div class="form-group full-width">
                        <label>Catatan Tambahan</label>
                        <textarea name="catatan" placeholder="Catatan khusus kontrak (opsional)..."></textarea>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('modal-kontrak')">Batal</button>
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-save"></i> Buat Kontrak
                </button>
            </div>
        </form>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>

<script>
function isiHarga(sel) {
    const harga = sel.options[sel.selectedIndex].dataset.harga;
    if (harga) {
        document.getElementById('inp-harga').value = harga;
    }
}
</script>