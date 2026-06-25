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
    SELECT k.id, k.properti_id
    FROM kontrak_sewa k
    WHERE k.penyewa_id = $user_id AND k.status = 'aktif'
    LIMIT 1
")->fetch_assoc();

// === UPLOAD BUKTI BAYAR ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'upload_bukti') {
        $tagihan_id  = (int)$_POST['tagihan_id'];
        $jumlah_bayar = (float)$_POST['jumlah_bayar'];
        $tanggal_bayar = $_POST['tanggal_bayar'];

        // Upload file
        $bukti_transfer = null;
        if (isset($_FILES['bukti_transfer']) && $_FILES['bukti_transfer']['error'] === 0) {
            $ext     = pathinfo($_FILES['bukti_transfer']['name'], PATHINFO_EXTENSION);
            $allowed = ['jpg','jpeg','png','pdf'];

            if (!in_array(strtolower($ext), $allowed)) {
                $error = 'Format file tidak didukung. Gunakan JPG, PNG, atau PDF.';
            } else {
                $upload_dir = '../../uploads/bukti/';
                if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);
                $filename = 'bukti_' . $user_id . '_' . $tagihan_id . '_' . time() . '.' . $ext;
                if (move_uploaded_file($_FILES['bukti_transfer']['tmp_name'], $upload_dir . $filename)) {
                    $bukti_transfer = $filename;
                } else {
                    $error = 'Gagal mengupload file.';
                }
            }
        } else {
            $error = 'Bukti transfer wajib diupload.';
        }

        if (!$error) {
            // Cek apakah sudah ada pembayaran pending
            $cek = $conn->prepare("SELECT id FROM pembayaran WHERE tagihan_id = ? AND status = 'menunggu'");
            $cek->bind_param("i", $tagihan_id);
            $cek->execute();

            if ($cek->get_result()->num_rows > 0) {
                // Update yang sudah ada
                $stmt = $conn->prepare("
                    UPDATE pembayaran SET jumlah_bayar=?, tanggal_bayar=?, bukti_transfer=?, status='menunggu'
                    WHERE tagihan_id=? AND penyewa_id=?
                ");
                $stmt->bind_param("dssii", $jumlah_bayar, $tanggal_bayar, $bukti_transfer, $tagihan_id, $user_id);
            } else {
                $stmt = $conn->prepare("
                    INSERT INTO pembayaran (tagihan_id, penyewa_id, jumlah_bayar, tanggal_bayar, bukti_transfer)
                    VALUES (?, ?, ?, ?, ?)
                ");
                $stmt->bind_param("iidss", $tagihan_id, $user_id, $jumlah_bayar, $tanggal_bayar, $bukti_transfer);
            }

            if ($stmt->execute()) {
                // Update status tagihan
                $upd = $conn->prepare("UPDATE tagihan SET status = 'menunggu_konfirmasi' WHERE id = ?");
                $upd->bind_param("i", $tagihan_id);
                $upd->execute();
                $success = 'Bukti pembayaran berhasil dikirim. Menunggu konfirmasi manajer.';
            } else {
                $error = 'Gagal menyimpan data pembayaran.';
            }
        }
    }

    // === AJUKAN PERPANJANGAN ===
    if ($_POST['action'] === 'perpanjangan') {
        $kontrak_id      = (int)$_POST['kontrak_id'];
        $tgl_mulai_baru  = $_POST['tanggal_mulai_baru'];
        $tgl_selesai_baru = $_POST['tanggal_selesai_baru'];
        $harga_baru      = (float)$_POST['harga_sewa_baru'];

        $stmt = $conn->prepare("
            INSERT INTO perpanjangan_kontrak
            (kontrak_id, penyewa_id, tanggal_mulai_baru, tanggal_selesai_baru, harga_sewa_baru)
            VALUES (?, ?, ?, ?, ?)
        ");
        $stmt->bind_param("iissd", $kontrak_id, $user_id, $tgl_mulai_baru, $tgl_selesai_baru, $harga_baru);

        if ($stmt->execute()) {
            $success = 'Pengajuan perpanjangan kontrak berhasil dikirim.';
        } else {
            $error = 'Gagal mengajukan perpanjangan.';
        }
    }
}

// === AMBIL SEMUA TAGIHAN ===
$tagihan_list = null;
if ($kontrak) {
    $tagihan_list = $conn->query("
        SELECT t.*,
               pb.id as pembayaran_id,
               pb.status as status_bayar,
               pb.jumlah_bayar,
               pb.tanggal_bayar,
               pb.bukti_transfer,
               pb.catatan_manajer
        FROM tagihan t
        LEFT JOIN pembayaran pb ON pb.tagihan_id = t.id
        WHERE t.kontrak_id = {$kontrak['id']}
        ORDER BY t.tahun DESC, t.bulan DESC
    ");
}

// Tagihan yang mau dibayar (dari URL)
$tagihan_bayar = null;
if (isset($_GET['bayar']) && $kontrak) {
    $tid = (int)$_GET['bayar'];
    $tagihan_bayar = $conn->query("
        SELECT * FROM tagihan WHERE id = $tid AND kontrak_id = {$kontrak['id']}
    ")->fetch_assoc();
}

// Info kontrak untuk perpanjangan
$info_kontrak = null;
if ($kontrak) {
    $info_kontrak = $conn->query("
        SELECT k.*, p.nama_unit
        FROM kontrak_sewa k
        JOIN properti p ON k.properti_id = p.id
        WHERE k.id = {$kontrak['id']}
    ")->fetch_assoc();
}

$bulan_indo = ['','Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
?>

<?php include '../../includes/header.php'; ?>

<div class="app-layout">
    <?php include '../../includes/sidebar.php'; ?>

    <main class="main-content">

        <div class="page-header">
            <div>
                <div class="page-title">Tagihan Saya</div>
                <div class="page-subtitle">Riwayat dan pembayaran tagihan sewa</div>
            </div>
            <div style="display:flex; gap:8px;">
                <?php if ($info_kontrak): ?>
                <button class="btn btn-outline" onclick="openModal('modal-perpanjangan')">
                    <i class="fas fa-sync-alt"></i> Ajukan Perpanjangan
                </button>
                <?php endif; ?>
            </div>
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
                    <i class="fas fa-receipt"></i>
                    <p>Tidak ada kontrak aktif</p>
                </div>
            </div>
        <?php else: ?>

        <!-- TABEL TAGIHAN -->
        <div class="card">
            <div class="card-header">
                <div class="card-title"><i class="fas fa-receipt"></i> Semua Tagihan</div>
            </div>
            <div class="table-wrap">
                <?php if ($tagihan_list && $tagihan_list->num_rows > 0): ?>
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
                            <th>Aksi</th>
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
                        'menunggu_konfirmasi' => 'Menunggu Konfirmasi',
                        'lunas'               => 'Lunas',
                        'terlambat'           => 'Terlambat'
                    ];
                    while ($t = $tagihan_list->fetch_assoc()):
                    ?>
                        <tr>
                            <td style="font-weight:600;">
                                <?= $bulan_indo[$t['bulan']] ?> <?= $t['tahun'] ?>
                            </td>
                            <td>Rp <?= number_format($t['jumlah_sewa'], 0, ',', '.') ?></td>
                            <td>Rp <?= number_format($t['tagihan_listrik'], 0, ',', '.') ?></td>
                            <td>Rp <?= number_format($t['tagihan_air'], 0, ',', '.') ?></td>
                            <td>
                                <?= $t['denda'] > 0
                                    ? '<span style="color:var(--danger); font-weight:600;">Rp ' . number_format($t['denda'], 0, ',', '.') . '</span>'
                                    : '—' ?>
                            </td>
                            <td style="font-weight:700; color:var(--primary-dark);">
                                Rp <?= number_format($t['total'], 0, ',', '.') ?>
                            </td>
                            <td><?= date('d/m/Y', strtotime($t['tanggal_jatuh_tempo'])) ?></td>
                            <td>
                                <span class="badge <?= $st_badge[$t['status']] ?>">
                                    <?= $st_label[$t['status']] ?>
                                </span>
                                <?php if ($t['catatan_manajer']): ?>
                                    <div style="font-size:0.72rem; color:var(--danger); margin-top:4px;">
                                        ⚠ <?= htmlspecialchars($t['catatan_manajer']) ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if (in_array($t['status'], ['belum_bayar','terlambat'])): ?>
                                    <button class="btn btn-primary btn-sm"
                                        onclick="openModalBayar(
                                            <?= $t['id'] ?>,
                                            '<?= $bulan_indo[$t['bulan']] ?> <?= $t['tahun'] ?>',
                                            <?= $t['total'] ?>
                                        )">
                                        <i class="fas fa-credit-card"></i> Bayar
                                    </button>
                                <?php elseif ($t['status'] === 'menunggu_konfirmasi'): ?>
                                    <span class="badge badge-blue">
                                        <i class="fas fa-clock"></i> Menunggu
                                    </span>
                                <?php else: ?>
                                    <span class="badge badge-green">
                                        <i class="fas fa-check"></i> Lunas
                                    </span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                    </tbody>
                </table>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-receipt"></i>
                        <p>Belum ada tagihan</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>

    </main>
</div>

<!-- MODAL UPLOAD BUKTI BAYAR -->
<div class="modal-overlay" id="modal-bayar">
    <div class="modal" style="max-width:480px;">
        <div class="modal-header">
            <div class="modal-title"><i class="fas fa-credit-card"></i> Upload Bukti Pembayaran</div>
            <button class="modal-close" onclick="closeModal('modal-bayar')">×</button>
        </div>
        <form method="POST" enctype="multipart/form-data">
            <input type="hidden" name="action" value="upload_bukti">
            <input type="hidden" name="tagihan_id" id="bayar-tid">
            <div class="modal-body">
                <div class="alert alert-info" style="margin-bottom:16px;">
                    <i class="fas fa-info-circle"></i>
                    <div>
                        Tagihan: <strong id="bayar-periode"></strong><br>
                        Total: <strong id="bayar-total"></strong>
                    </div>
                </div>
                <div class="form-grid cols-1">
                    <div class="form-group">
                        <label>Jumlah Dibayar (Rp)</label>
                        <input type="number" name="jumlah_bayar" id="bayar-jumlah" required>
                    </div>
                    <div class="form-group">
                        <label>Tanggal Bayar</label>
                        <input type="datetime-local" name="tanggal_bayar"
                               value="<?= date('Y-m-d\TH:i') ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Upload Bukti Transfer</label>
                        <input type="file" name="bukti_transfer" accept=".jpg,.jpeg,.png,.pdf" required
                               style="padding:8px; border:2px dashed var(--border); border-radius:8px; cursor:pointer;">
                        <div style="font-size:0.75rem; color:var(--text-muted); margin-top:4px;">
                            Format: JPG, PNG, atau PDF. Maks 2MB.
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('modal-bayar')">Batal</button>
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-paper-plane"></i> Kirim Bukti
                </button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL PERPANJANGAN -->
<?php if ($info_kontrak): ?>
<div class="modal-overlay" id="modal-perpanjangan">
    <div class="modal" style="max-width:500px;">
        <div class="modal-header">
            <div class="modal-title"><i class="fas fa-sync-alt"></i> Ajukan Perpanjangan Kontrak</div>
            <button class="modal-close" onclick="closeModal('modal-perpanjangan')">×</button>
        </div>
        <form method="POST">
            <input type="hidden" name="action" value="perpanjangan">
            <input type="hidden" name="kontrak_id" value="<?= $info_kontrak['id'] ?>">
            <div class="modal-body">
                <div class="alert alert-info" style="margin-bottom:16px;">
                    <i class="fas fa-info-circle"></i>
                    Unit: <strong><?= htmlspecialchars($info_kontrak['nama_unit']) ?></strong>
                    — Kontrak berakhir: <strong><?= date('d F Y', strtotime($info_kontrak['tanggal_selesai'])) ?></strong>
                </div>
                <div class="form-grid">
                    <div class="form-group">
                        <label>Tanggal Mulai Baru</label>
                        <input type="date" name="tanggal_mulai_baru"
                               value="<?= $info_kontrak['tanggal_selesai'] ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Tanggal Selesai Baru</label>
                        <input type="date" name="tanggal_selesai_baru" required>
                    </div>
                    <div class="form-group full-width">
                        <label>Harga Sewa Diajukan (Rp)</label>
                        <input type="number" name="harga_sewa_baru"
                               value="<?= $info_kontrak['harga_sewa_bulanan'] ?>" required>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('modal-perpanjangan')">Batal</button>
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-paper-plane"></i> Ajukan Perpanjangan
                </button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php include '../../includes/footer.php'; ?>

<script>
function openModalBayar(tid, periode, total) {
    document.getElementById('bayar-tid').value       = tid;
    document.getElementById('bayar-periode').textContent = periode;
    document.getElementById('bayar-total').textContent   = 'Rp ' + parseInt(total).toLocaleString('id-ID');
    document.getElementById('bayar-jumlah').value    = total;
    openModal('modal-bayar');
}
</script>