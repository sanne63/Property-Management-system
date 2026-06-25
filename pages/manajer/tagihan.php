<?php
session_start();
require_once '../../config/db.php';
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'manajer') {
    header('Location: ../../index.php');
    exit();
}

$success = '';
$error   = '';

// === GENERATE TAGIHAN BULANAN ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {

    if ($_POST['action'] === 'generate_tagihan') {
        $kontrak_id      = (int)$_POST['kontrak_id'];
        $bulan           = (int)$_POST['bulan'];
        $tahun           = (int)$_POST['tahun'];
        $jumlah_sewa     = (float)$_POST['jumlah_sewa'];
        $tagihan_listrik = (float)$_POST['tagihan_listrik'];
        $tagihan_air     = (float)$_POST['tagihan_air'];
        $jatuh_tempo     = $_POST['tanggal_jatuh_tempo'];

        // Cek duplikat
        $cek = $conn->prepare("SELECT id FROM tagihan WHERE kontrak_id = ? AND bulan = ? AND tahun = ?");
        $cek->bind_param("iii", $kontrak_id, $bulan, $tahun);
        $cek->execute();

        if ($cek->get_result()->num_rows > 0) {
            $error = 'Tagihan untuk periode ini sudah ada.';
        } else {
            $stmt = $conn->prepare("
                INSERT INTO tagihan
                (kontrak_id, bulan, tahun, jumlah_sewa, tagihan_listrik, tagihan_air, tanggal_jatuh_tempo)
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->bind_param("iiiddds", $kontrak_id, $bulan, $tahun, $jumlah_sewa, $tagihan_listrik, $tagihan_air, $jatuh_tempo);

            if ($stmt->execute()) {
                // Ambil penyewa untuk notifikasi
                $info = $conn->query("
                    SELECT u.id as penyewa_id, p.nama_unit
                    FROM kontrak_sewa k
                    JOIN users u ON k.penyewa_id = u.id
                    JOIN properti p ON k.properti_id = p.id
                    WHERE k.id = $kontrak_id
                ")->fetch_assoc();

                $bulan_indo = ['','Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
                $total = $jumlah_sewa + $tagihan_listrik + $tagihan_air;
                $pesan = "Tagihan bulan {$bulan_indo[$bulan]} {$tahun} untuk unit {$info['nama_unit']} sebesar Rp " . number_format($total, 0, ',', '.') . " telah diterbitkan. Jatuh tempo: $jatuh_tempo.";

                $notif = $conn->prepare("INSERT INTO notifikasi (user_id, judul, pesan, tipe) VALUES (?, 'Tagihan Baru Diterbitkan', ?, 'tagihan')");
                $notif->bind_param("is", $info['penyewa_id'], $pesan);
                $notif->execute();

                $success = 'Tagihan berhasil digenerate.';
            } else {
                $error = 'Gagal membuat tagihan.';
            }
        }
    }

    if ($_POST['action'] === 'konfirmasi_bayar') {
        $pembayaran_id = (int)$_POST['pembayaran_id'];
        $tagihan_id    = (int)$_POST['tagihan_id'];

        $stmt = $conn->prepare("UPDATE pembayaran SET status = 'dikonfirmasi', confirmed_at = NOW() WHERE id = ?");
        $stmt->bind_param("i", $pembayaran_id);
        $stmt->execute();

        $stmt2 = $conn->prepare("UPDATE tagihan SET status = 'lunas' WHERE id = ?");
        $stmt2->bind_param("i", $tagihan_id);
        $stmt2->execute();

        $success = 'Pembayaran berhasil dikonfirmasi.';
    }

    if ($_POST['action'] === 'tolak_bayar') {
        $pembayaran_id = (int)$_POST['pembayaran_id'];
        $tagihan_id    = (int)$_POST['tagihan_id'];
        $catatan       = trim($_POST['catatan_manajer']);

        $stmt = $conn->prepare("UPDATE pembayaran SET status = 'ditolak', catatan_manajer = ? WHERE id = ?");
        $stmt->bind_param("si", $catatan, $pembayaran_id);
        $stmt->execute();

        $stmt2 = $conn->prepare("UPDATE tagihan SET status = 'belum_bayar' WHERE id = ?");
        $stmt2->bind_param("i", $tagihan_id);
        $stmt2->execute();

        $success = 'Pembayaran ditolak. Penyewa perlu upload ulang bukti bayar.';
    }

    if ($_POST['action'] === 'tambah_denda') {
        $tagihan_id = (int)$_POST['tagihan_id'];
        $denda      = (float)$_POST['denda'];

        $stmt = $conn->prepare("UPDATE tagihan SET denda = ?, status = 'terlambat' WHERE id = ?");
        $stmt->bind_param("di", $denda, $tagihan_id);
        $stmt->execute();

        $success = 'Denda berhasil ditambahkan.';
    }
}

// === HANDLE KONFIRMASI DARI DASHBOARD ===
if (isset($_GET['konfirmasi'])) {
    $pembayaran_id = (int)$_GET['konfirmasi'];
    $pb = $conn->query("SELECT * FROM pembayaran WHERE id = $pembayaran_id")->fetch_assoc();
    if ($pb) {
        $conn->query("UPDATE pembayaran SET status = 'dikonfirmasi', confirmed_at = NOW() WHERE id = $pembayaran_id");
        $conn->query("UPDATE tagihan SET status = 'lunas' WHERE id = {$pb['tagihan_id']}");
        $success = 'Pembayaran berhasil dikonfirmasi.';
    }
}

// === AMBIL DATA ===
$filter_status = $_GET['status'] ?? '';

$where = "WHERE 1=1";
if ($filter_status) $where .= " AND t.status = '$filter_status'";

$tagihan_list = $conn->query("
    SELECT t.*,
           u.nama   as nama_penyewa,
           p.nama_unit,
           pb.id    as pembayaran_id,
           pb.jumlah_bayar,
           pb.tanggal_bayar,
           pb.bukti_transfer,
           pb.status as status_bayar,
           pb.catatan_manajer
    FROM tagihan t
    JOIN kontrak_sewa k ON t.kontrak_id = k.id
    JOIN users u ON k.penyewa_id = u.id
    JOIN properti p ON k.properti_id = p.id
    LEFT JOIN pembayaran pb ON pb.tagihan_id = t.id
    $where
    ORDER BY t.tahun DESC, t.bulan DESC
");

// Kontrak aktif untuk generate tagihan
$kontrak_aktif = $conn->query("
    SELECT k.id, k.harga_sewa_bulanan,
           u.nama as nama_penyewa,
           p.nama_unit
    FROM kontrak_sewa k
    JOIN users u ON k.penyewa_id = u.id
    JOIN properti p ON k.properti_id = p.id
    WHERE k.status = 'aktif'
    ORDER BY p.nama_unit
");

$bulan_indo = ['','Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
?>

<?php include '../../includes/header.php'; ?>

<div class="app-layout">
    <?php include '../../includes/sidebar.php'; ?>

    <main class="main-content">

        <div class="page-header">
            <div>
                <div class="page-title">Manajemen Tagihan</div>
                <div class="page-subtitle">Generate tagihan, konfirmasi pembayaran, dan kelola denda</div>
            </div>
            <button class="btn btn-primary" onclick="openModal('modal-generate')">
                <i class="fas fa-plus"></i> Generate Tagihan
            </button>
        </div>

        <?php if ($success): ?>
            <div class="alert alert-success"><i class="fas fa-check-circle"></i> <?= $success ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-error"><i class="fas fa-times-circle"></i> <?= $error ?></div>
        <?php endif; ?>

        <!-- FILTER -->
        <div style="display:flex; gap:8px; margin-bottom:16px; flex-wrap:wrap;">
            <a href="tagihan.php"
               class="btn <?= $filter_status === '' ? 'btn-primary' : 'btn-outline' ?> btn-sm">Semua</a>
            <a href="?status=belum_bayar"
               class="btn <?= $filter_status === 'belum_bayar' ? 'btn-primary' : 'btn-outline' ?> btn-sm">Belum Bayar</a>
            <a href="?status=menunggu_konfirmasi"
               class="btn <?= $filter_status === 'menunggu_konfirmasi' ? 'btn-primary' : 'btn-outline' ?> btn-sm">Menunggu Konfirmasi</a>
            <a href="?status=lunas"
               class="btn <?= $filter_status === 'lunas' ? 'btn-primary' : 'btn-outline' ?> btn-sm">Lunas</a>
            <a href="?status=terlambat"
               class="btn <?= $filter_status === 'terlambat' ? 'btn-primary' : 'btn-outline' ?> btn-sm">Terlambat</a>
        </div>

        <!-- TABEL TAGIHAN -->
        <div class="card">
            <div class="card-header">
                <div class="card-title"><i class="fas fa-receipt"></i> Daftar Tagihan</div>
                <span class="badge badge-teal"><?= $tagihan_list->num_rows ?> tagihan</span>
            </div>
            <div class="table-wrap">
                <?php if ($tagihan_list->num_rows > 0): ?>
                <table>
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Penyewa</th>
                            <th>Unit</th>
                            <th>Periode</th>
                            <th>Sewa</th>
                            <th>Listrik/Air</th>
                            <th>Denda</th>
                            <th>Total</th>
                            <th>Jatuh Tempo</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php $no = 1; while ($t = $tagihan_list->fetch_assoc()): ?>
                        <tr>
                            <td><?= $no++ ?></td>
                            <td><?= htmlspecialchars($t['nama_penyewa']) ?></td>
                            <td><?= htmlspecialchars($t['nama_unit']) ?></td>
                            <td><?= $bulan_indo[$t['bulan']] ?> <?= $t['tahun'] ?></td>
                            <td>Rp <?= number_format($t['jumlah_sewa'], 0, ',', '.') ?></td>
                            <td>
                                <div style="font-size:0.78rem;">
                                    <span style="color:var(--warning);">⚡ Rp <?= number_format($t['tagihan_listrik'], 0, ',', '.') ?></span><br>
                                    <span style="color:var(--info);">💧 Rp <?= number_format($t['tagihan_air'], 0, ',', '.') ?></span>
                                </div>
                            </td>
                            <td>
                                <?php if ($t['denda'] > 0): ?>
                                    <span style="color:var(--danger); font-weight:600;">
                                        Rp <?= number_format($t['denda'], 0, ',', '.') ?>
                                    </span>
                                <?php else: ?>
                                    <span class="text-muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td style="font-weight:700; color:var(--primary-dark);">
                                Rp <?= number_format($t['total'], 0, ',', '.') ?>
                            </td>
                            <td>
                                <?php
                                $jt = strtotime($t['tanggal_jatuh_tempo']);
                                $lewat = $jt < time() && $t['status'] !== 'lunas';
                                ?>
                                <span style="color:<?= $lewat ? 'var(--danger)' : 'var(--text-mid)' ?>; font-weight:<?= $lewat ? '600' : 'normal' ?>;">
                                    <?= date('d/m/Y', $jt) ?>
                                </span>
                            </td>
                            <td>
                                <?php
                                $st_badge = [
                                    'belum_bayar'          => 'badge-yellow',
                                    'menunggu_konfirmasi'  => 'badge-blue',
                                    'lunas'                => 'badge-green',
                                    'terlambat'            => 'badge-red'
                                ];
                                $st_label = [
                                    'belum_bayar'          => 'Belum Bayar',
                                    'menunggu_konfirmasi'  => 'Menunggu Konfirmasi',
                                    'lunas'                => 'Lunas',
                                    'terlambat'            => 'Terlambat'
                                ];
                                ?>
                                <span class="badge <?= $st_badge[$t['status']] ?>">
                                    <?= $st_label[$t['status']] ?>
                                </span>
                            </td>
                            <td>
                                <div style="display:flex; gap:6px; flex-wrap:wrap;">
                                    <?php if ($t['status'] === 'menunggu_konfirmasi' && $t['pembayaran_id']): ?>
                                        <button class="btn btn-success btn-sm"
                                            onclick="openModalKonfirmasi(<?= $t['pembayaran_id'] ?>, <?= $t['id'] ?>, '<?= htmlspecialchars($t['nama_penyewa']) ?>', <?= $t['jumlah_bayar'] ?>)">
                                            <i class="fas fa-check"></i> Konfirmasi
                                        </button>
                                        <button class="btn btn-danger btn-sm"
                                            onclick="openModalTolak(<?= $t['pembayaran_id'] ?>, <?= $t['id'] ?>)">
                                            <i class="fas fa-times"></i> Tolak
                                        </button>
                                    <?php endif; ?>

                                    <?php if ($t['status'] === 'terlambat' || ($t['status'] === 'belum_bayar' && strtotime($t['tanggal_jatuh_tempo']) < time())): ?>
                                        <button class="btn btn-outline btn-sm"
                                            onclick="openModalDenda(<?= $t['id'] ?>, <?= $t['denda'] ?>)">
                                            <i class="fas fa-exclamation-triangle"></i> Denda
                                        </button>
                                    <?php endif; ?>

                                    <?php if ($t['bukti_transfer']): ?>
                                        <a href="../../uploads/bukti/<?= $t['bukti_transfer'] ?>"
                                           target="_blank" class="btn btn-outline btn-sm">
                                            <i class="fas fa-image"></i> Bukti
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                    </tbody>
                </table>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-receipt"></i>
                        <p>Tidak ada tagihan ditemukan</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>

    </main>
</div>

<!-- MODAL GENERATE TAGIHAN -->
<div class="modal-overlay" id="modal-generate">
    <div class="modal">
        <div class="modal-header">
            <div class="modal-title"><i class="fas fa-plus-circle"></i> Generate Tagihan Bulanan</div>
            <button class="modal-close" onclick="closeModal('modal-generate')">×</button>
        </div>
        <form method="POST">
            <input type="hidden" name="action" value="generate_tagihan">
            <div class="modal-body">
                <div class="form-grid">
                    <div class="form-group full-width">
                        <label>Kontrak / Penyewa</label>
                        <select name="kontrak_id" required onchange="isiSewa(this)">
                            <option value="">-- Pilih Kontrak Aktif --</option>
                            <?php while ($ka = $kontrak_aktif->fetch_assoc()): ?>
                                <option value="<?= $ka['id'] ?>"
                                        data-harga="<?= $ka['harga_sewa_bulanan'] ?>">
                                    <?= htmlspecialchars($ka['nama_unit']) ?>
                                    — <?= htmlspecialchars($ka['nama_penyewa']) ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Bulan</label>
                        <select name="bulan" required>
                            <?php for ($i = 1; $i <= 12; $i++): ?>
                                <option value="<?= $i ?>" <?= $i == date('n') ? 'selected' : '' ?>>
                                    <?= $bulan_indo[$i] ?>
                                </option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Tahun</label>
                        <input type="number" name="tahun" value="<?= date('Y') ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Jumlah Sewa (Rp)</label>
                        <input type="number" name="jumlah_sewa" id="inp-sewa" placeholder="1500000" required>
                    </div>
                    <div class="form-group">
                        <label>Tagihan Listrik (Rp)</label>
                        <input type="number" name="tagihan_listrik" value="0">
                    </div>
                    <div class="form-group">
                        <label>Tagihan Air (Rp)</label>
                        <input type="number" name="tagihan_air" value="0">
                    </div>
                    <div class="form-group full-width">
                        <label>Tanggal Jatuh Tempo</label>
                        <input type="date" name="tanggal_jatuh_tempo" required
                               value="<?= date('Y-m-') . (date('n') == 12 ? (date('Y')+1) . '-01' : date('Y') . '-' . sprintf('%02d', date('n')+1)) ?>10">
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('modal-generate')">Batal</button>
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-paper-plane"></i> Generate Tagihan
                </button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL KONFIRMASI BAYAR -->
<div class="modal-overlay" id="modal-konfirmasi">
    <div class="modal" style="max-width:480px;">
        <div class="modal-header">
            <div class="modal-title"><i class="fas fa-check-circle" style="color:var(--success)"></i> Konfirmasi Pembayaran</div>
            <button class="modal-close" onclick="closeModal('modal-konfirmasi')">×</button>
        </div>
        <form method="POST">
            <input type="hidden" name="action" value="konfirmasi_bayar">
            <input type="hidden" name="pembayaran_id" id="konfirm-pid">
            <input type="hidden" name="tagihan_id" id="konfirm-tid">
            <div class="modal-body">
                <div class="alert alert-info">
                    <i class="fas fa-info-circle"></i>
                    <div>
                        Konfirmasi pembayaran dari <strong id="konfirm-nama"></strong>
                        sebesar <strong id="konfirm-jumlah"></strong>?
                        <br>Status tagihan akan berubah menjadi <strong>Lunas</strong>.
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('modal-konfirmasi')">Batal</button>
                <button type="submit" class="btn btn-success">
                    <i class="fas fa-check"></i> Ya, Konfirmasi
                </button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL TOLAK BAYAR -->
<div class="modal-overlay" id="modal-tolak">
    <div class="modal" style="max-width:480px;">
        <div class="modal-header">
            <div class="modal-title"><i class="fas fa-times-circle" style="color:var(--danger)"></i> Tolak Pembayaran</div>
            <button class="modal-close" onclick="closeModal('modal-tolak')">×</button>
        </div>
        <form method="POST">
            <input type="hidden" name="action" value="tolak_bayar">
            <input type="hidden" name="pembayaran_id" id="tolak-pid">
            <input type="hidden" name="tagihan_id" id="tolak-tid">
            <div class="modal-body">
                <div class="form-group">
                    <label>Alasan Penolakan</label>
                    <textarea name="catatan_manajer" placeholder="Jelaskan alasan penolakan pembayaran..." required></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('modal-tolak')">Batal</button>
                <button type="submit" class="btn btn-danger">
                    <i class="fas fa-times"></i> Tolak Pembayaran
                </button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL DENDA -->
<div class="modal-overlay" id="modal-denda">
    <div class="modal" style="max-width:420px;">
        <div class="modal-header">
            <div class="modal-title"><i class="fas fa-exclamation-triangle" style="color:var(--warning)"></i> Tambah Denda</div>
            <button class="modal-close" onclick="closeModal('modal-denda')">×</button>
        </div>
        <form method="POST">
            <input type="hidden" name="action" value="tambah_denda">
            <input type="hidden" name="tagihan_id" id="denda-tid">
            <div class="modal-body">
                <div class="form-group">
                    <label>Jumlah Denda (Rp)</label>
                    <input type="number" name="denda" id="denda-nominal" placeholder="50000" required>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('modal-denda')">Batal</button>
                <button type="submit" class="btn btn-warning" style="background:var(--warning); color:white; border:none;">
                    <i class="fas fa-save"></i> Simpan Denda
                </button>
            </div>
        </form>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>

<script>
function isiSewa(sel) {
    const harga = sel.options[sel.selectedIndex].dataset.harga;
    if (harga) document.getElementById('inp-sewa').value = harga;
}

function openModalKonfirmasi(pid, tid, nama, jumlah) {
    document.getElementById('konfirm-pid').value   = pid;
    document.getElementById('konfirm-tid').value   = tid;
    document.getElementById('konfirm-nama').textContent   = nama;
    document.getElementById('konfirm-jumlah').textContent = 'Rp ' + parseInt(jumlah).toLocaleString('id-ID');
    openModal('modal-konfirmasi');
}

function openModalTolak(pid, tid) {
    document.getElementById('tolak-pid').value = pid;
    document.getElementById('tolak-tid').value = tid;
    openModal('modal-tolak');
}

function openModalDenda(tid, dendaSaat) {
    document.getElementById('denda-tid').value     = tid;
    document.getElementById('denda-nominal').value = dendaSaat > 0 ? dendaSaat : '';
    openModal('modal-denda');
}
</script>