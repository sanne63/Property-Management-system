<?php
session_start();
require_once '../../config/db.php';
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'manajer') {
    header('Location: ../../index.php');
    exit();
}

$success = '';
$error   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {

    // === TUGASKAN TEKNISI ===
    if ($_POST['action'] === 'tugaskan') {
        $pengaduan_id = (int)$_POST['pengaduan_id'];
        $teknisi_id   = (int)$_POST['teknisi_id'];
        $manajer_id   = $_SESSION['user_id'];

        // Cek apakah sudah ada penugasan
        $cek = $conn->prepare("SELECT id FROM penugasan_teknisi WHERE pengaduan_id = ?");
        $cek->bind_param("i", $pengaduan_id);
        $cek->execute();

        if ($cek->get_result()->num_rows > 0) {
            // Update penugasan yang ada
            $stmt = $conn->prepare("
                UPDATE penugasan_teknisi SET teknisi_id = ?, status = 'ditugaskan'
                WHERE pengaduan_id = ?
            ");
            $stmt->bind_param("ii", $teknisi_id, $pengaduan_id);
        } else {
            // Buat penugasan baru
            $stmt = $conn->prepare("
                INSERT INTO penugasan_teknisi (pengaduan_id, teknisi_id, manajer_id)
                VALUES (?, ?, ?)
            ");
            $stmt->bind_param("iii", $pengaduan_id, $teknisi_id, $manajer_id);
        }

        if ($stmt->execute()) {
            // Update status pengaduan
            $upd = $conn->prepare("UPDATE pengaduan SET status = 'ditugaskan' WHERE id = ?");
            $upd->bind_param("i", $pengaduan_id);
            $upd->execute();

            // Notifikasi ke teknisi
            $info = $conn->query("
                SELECT pg.judul, p.nama_unit
                FROM pengaduan pg
                JOIN kontrak_sewa k ON pg.kontrak_id = k.id
                JOIN properti p ON k.properti_id = p.id
                WHERE pg.id = $pengaduan_id
            ")->fetch_assoc();

            $pesan = "Anda ditugaskan untuk menangani pengaduan: {$info['judul']} di unit {$info['nama_unit']}.";
            $notif = $conn->prepare("INSERT INTO notifikasi (user_id, judul, pesan, tipe) VALUES (?, 'Penugasan Baru', ?, 'pengaduan')");
            $notif->bind_param("is", $teknisi_id, $pesan);
            $notif->execute();

            $success = 'Teknisi berhasil ditugaskan.';
        } else {
            $error = 'Gagal menugaskan teknisi.';
        }
    }

    // === UPDATE URGENSI ===
    if ($_POST['action'] === 'update_urgensi') {
        $pengaduan_id = (int)$_POST['pengaduan_id'];
        $urgensi      = $_POST['urgensi'];

        $stmt = $conn->prepare("UPDATE pengaduan SET urgensi = ? WHERE id = ?");
        $stmt->bind_param("si", $urgensi, $pengaduan_id);
        $stmt->execute();
        $success = 'Urgensi berhasil diperbarui.';
    }

    // === TUTUP TIKET ===
    if ($_POST['action'] === 'tutup_tiket') {
        $pengaduan_id = (int)$_POST['pengaduan_id'];

        $stmt = $conn->prepare("UPDATE pengaduan SET status = 'ditutup' WHERE id = ?");
        $stmt->bind_param("i", $pengaduan_id);
        $stmt->execute();
        $success = 'Tiket pengaduan berhasil ditutup.';
    }
}

// === AMBIL DATA ===
$filter_status = $_GET['status'] ?? '';
$filter_urgensi = $_GET['urgensi'] ?? '';

$where = "WHERE 1=1";
if ($filter_status)  $where .= " AND pg.status = '$filter_status'";
if ($filter_urgensi) $where .= " AND pg.urgensi = '$filter_urgensi'";

$pengaduan_list = $conn->query("
    SELECT pg.*,
           u.nama        as nama_penyewa,
           u.no_telepon  as telp_penyewa,
           p.nama_unit,
           pt.id         as penugasan_id,
           pt.status     as status_penugasan,
           pt.biaya,
           pt.hasil_perbaikan,
           tk.nama       as nama_teknisi
    FROM pengaduan pg
    JOIN kontrak_sewa k  ON pg.kontrak_id  = k.id
    JOIN users u         ON pg.penyewa_id  = u.id
    JOIN properti p      ON k.properti_id  = p.id
    LEFT JOIN penugasan_teknisi pt ON pt.pengaduan_id = pg.id
    LEFT JOIN users tk   ON pt.teknisi_id  = tk.id
    $where
    ORDER BY
        FIELD(pg.urgensi, 'tinggi','sedang','rendah'),
        pg.created_at DESC
");

// List teknisi
$teknisi_list = $conn->query("SELECT id, nama, no_telepon FROM users WHERE role = 'teknisi' ORDER BY nama");
?>

<?php include '../../includes/header.php'; ?>

<div class="app-layout">
    <?php include '../../includes/sidebar.php'; ?>

    <main class="main-content">

        <div class="page-header">
            <div>
                <div class="page-title">Kelola Pengaduan</div>
                <div class="page-subtitle">Terima, nilai, dan tugaskan teknisi untuk setiap laporan</div>
            </div>
        </div>

        <?php if ($success): ?>
            <div class="alert alert-success"><i class="fas fa-check-circle"></i> <?= $success ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-error"><i class="fas fa-times-circle"></i> <?= $error ?></div>
        <?php endif; ?>

        <!-- FILTER -->
        <div class="card" style="margin-bottom:16px;">
            <div class="card-body" style="padding:14px 20px;">
                <form method="GET" style="display:flex; gap:12px; align-items:center; flex-wrap:wrap;">
                    <select name="status"
                        style="padding:8px 12px; border:2px solid var(--border); border-radius:8px; font-size:0.85rem;">
                        <option value="">Semua Status</option>
                        <option value="baru"         <?= $filter_status === 'baru'         ? 'selected' : '' ?>>Baru</option>
                        <option value="ditugaskan"   <?= $filter_status === 'ditugaskan'   ? 'selected' : '' ?>>Ditugaskan</option>
                        <option value="dalam_proses" <?= $filter_status === 'dalam_proses' ? 'selected' : '' ?>>Dalam Proses</option>
                        <option value="selesai"      <?= $filter_status === 'selesai'      ? 'selected' : '' ?>>Selesai</option>
                        <option value="ditutup"      <?= $filter_status === 'ditutup'      ? 'selected' : '' ?>>Ditutup</option>
                    </select>
                    <select name="urgensi"
                        style="padding:8px 12px; border:2px solid var(--border); border-radius:8px; font-size:0.85rem;">
                        <option value="">Semua Urgensi</option>
                        <option value="tinggi" <?= $filter_urgensi === 'tinggi' ? 'selected' : '' ?>>🔴 Tinggi</option>
                        <option value="sedang" <?= $filter_urgensi === 'sedang' ? 'selected' : '' ?>>🟡 Sedang</option>
                        <option value="rendah" <?= $filter_urgensi === 'rendah' ? 'selected' : '' ?>>🟢 Rendah</option>
                    </select>
                    <button type="submit" class="btn btn-primary btn-sm">
                        <i class="fas fa-filter"></i> Filter
                    </button>
                    <a href="pengaduan.php" class="btn btn-outline btn-sm">Reset</a>
                </form>
            </div>
        </div>

        <!-- TABEL PENGADUAN -->
        <div class="card">
            <div class="card-header">
                <div class="card-title">
                    <i class="fas fa-tools"></i> Daftar Pengaduan
                </div>
                <span class="badge badge-teal"><?= $pengaduan_list->num_rows ?> laporan</span>
            </div>
            <div class="table-wrap">
                <?php if ($pengaduan_list->num_rows > 0): ?>
                <table>
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Laporan</th>
                            <th>Penyewa</th>
                            <th>Unit</th>
                            <th>Urgensi</th>
                            <th>Teknisi</th>
                            <th>Biaya</th>
                            <th>Status</th>
                            <th>Tgl Lapor</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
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
                    $no = 1;
                    while ($pg = $pengaduan_list->fetch_assoc()):
                    ?>
                        <tr>
                            <td><?= $no++ ?></td>
                            <td>
                                <div style="font-weight:600; max-width:180px;">
                                    <?= htmlspecialchars($pg['judul']) ?>
                                </div>
                                <div style="font-size:0.75rem; color:var(--text-muted); margin-top:2px;">
                                    <?= mb_strimwidth(htmlspecialchars($pg['deskripsi']), 0, 60, '...') ?>
                                </div>
                            </td>
                            <td>
                                <div><?= htmlspecialchars($pg['nama_penyewa']) ?></div>
                                <div style="font-size:0.75rem; color:var(--text-muted);">
                                    <?= $pg['telp_penyewa'] ?>
                                </div>
                            </td>
                            <td><?= htmlspecialchars($pg['nama_unit']) ?></td>
                            <td>
                                <span class="badge <?= $urgensi_badge[$pg['urgensi']] ?>">
                                    <?= ucfirst($pg['urgensi']) ?>
                                </span>
                            </td>
                            <td>
                                <?php if ($pg['nama_teknisi']): ?>
                                    <div style="font-size:0.82rem; font-weight:600;">
                                        <?= htmlspecialchars($pg['nama_teknisi']) ?>
                                    </div>
                                    <div style="font-size:0.72rem; color:var(--text-muted);">
                                        <?= $pg['status_penugasan'] ?>
                                    </div>
                                <?php else: ?>
                                    <span class="text-muted">Belum ditugaskan</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($pg['biaya'] > 0): ?>
                                    Rp <?= number_format($pg['biaya'], 0, ',', '.') ?>
                                <?php else: ?>
                                    <span class="text-muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge <?= $status_badge[$pg['status']] ?>">
                                    <?= $status_label[$pg['status']] ?>
                                </span>
                            </td>
                            <td><?= date('d/m/Y', strtotime($pg['created_at'])) ?></td>
                            <td>
                                <div style="display:flex; gap:6px; flex-wrap:wrap;">

                                    <?php if (in_array($pg['status'], ['baru','ditugaskan','dalam_proses'])): ?>
                                        <button class="btn btn-primary btn-sm"
                                            onclick="openModalTugaskan(
                                                <?= $pg['id'] ?>,
                                                '<?= htmlspecialchars($pg['judul']) ?>',
                                                <?= $pg['teknisi_id'] ?? 0 ?>
                                            )">
                                            <i class="fas fa-hard-hat"></i> Tugaskan
                                        </button>
                                    <?php endif; ?>

                                    <?php if ($pg['status'] === 'selesai'): ?>
                                        <form method="POST">
                                            <input type="hidden" name="action" value="tutup_tiket">
                                            <input type="hidden" name="pengaduan_id" value="<?= $pg['id'] ?>">
                                            <button type="submit" class="btn btn-success btn-sm">
                                                <i class="fas fa-lock"></i> Tutup Tiket
                                            </button>
                                        </form>
                                    <?php endif; ?>

                                    <!-- Detail -->
                                    <button class="btn btn-outline btn-sm"
                                        onclick="openModalDetail(
                                            '<?= htmlspecialchars($pg['judul']) ?>',
                                            '<?= htmlspecialchars($pg['deskripsi']) ?>',
                                            '<?= htmlspecialchars($pg['hasil_perbaikan'] ?? '') ?>',
                                            '<?= $pg['nama_teknisi'] ?? '' ?>'
                                        )">
                                        <i class="fas fa-eye"></i>
                                    </button>

                                </div>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                    </tbody>
                </table>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-smile"></i>
                        <p>Tidak ada pengaduan ditemukan</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>

    </main>
</div>

<!-- MODAL TUGASKAN TEKNISI -->
<div class="modal-overlay" id="modal-tugaskan">
    <div class="modal" style="max-width:460px;">
        <div class="modal-header">
            <div class="modal-title"><i class="fas fa-hard-hat"></i> Tugaskan Teknisi</div>
            <button class="modal-close" onclick="closeModal('modal-tugaskan')">×</button>
        </div>
        <form method="POST">
            <input type="hidden" name="action" value="tugaskan">
            <input type="hidden" name="pengaduan_id" id="tgs-pgid">
            <div class="modal-body">
                <div class="alert alert-info" style="margin-bottom:16px;">
                    <i class="fas fa-info-circle"></i>
                    <span id="tgs-judul"></span>
                </div>
                <div class="form-group">
                    <label>Pilih Teknisi</label>
                    <select name="teknisi_id" id="tgs-teknisi" required>
                        <option value="">-- Pilih Teknisi --</option>
                        <?php
                        $teknisi_list->data_seek(0);
                        while ($tk = $teknisi_list->fetch_assoc()):
                        ?>
                            <option value="<?= $tk['id'] ?>">
                                <?= htmlspecialchars($tk['nama']) ?>
                                (<?= $tk['no_telepon'] ?>)
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('modal-tugaskan')">Batal</button>
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-paper-plane"></i> Tugaskan
                </button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL DETAIL PENGADUAN -->
<div class="modal-overlay" id="modal-detail">
    <div class="modal" style="max-width:500px;">
        <div class="modal-header">
            <div class="modal-title"><i class="fas fa-eye"></i> Detail Pengaduan</div>
            <button class="modal-close" onclick="closeModal('modal-detail')">×</button>
        </div>
        <div class="modal-body">
            <div class="form-group">
                <label>Judul</label>
                <div id="detail-judul" style="padding:10px; background:var(--bg); border-radius:8px; font-weight:600;"></div>
            </div>
            <div class="form-group" style="margin-top:12px;">
                <label>Deskripsi Laporan</label>
                <div id="detail-deskripsi" style="padding:10px; background:var(--bg); border-radius:8px; line-height:1.6;"></div>
            </div>
            <div class="form-group" style="margin-top:12px;" id="wrap-hasil">
                <label>Hasil Perbaikan Teknisi</label>
                <div id="detail-hasil" style="padding:10px; background:var(--success-light); border-radius:8px; line-height:1.6; color:#065f46;"></div>
            </div>
            <div class="form-group" style="margin-top:12px;" id="wrap-teknisi">
                <label>Ditangani Oleh</label>
                <div id="detail-teknisi" style="padding:10px; background:var(--bg); border-radius:8px; font-weight:600;"></div>
            </div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-outline" onclick="closeModal('modal-detail')">Tutup</button>
        </div>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>

<script>
function openModalTugaskan(pgid, judul, teknisiId) {
    document.getElementById('tgs-pgid').value    = pgid;
    document.getElementById('tgs-judul').textContent = judul;
    if (teknisiId) {
        document.getElementById('tgs-teknisi').value = teknisiId;
    }
    openModal('modal-tugaskan');
}

function openModalDetail(judul, deskripsi, hasil, teknisi) {
    document.getElementById('detail-judul').textContent     = judul;
    document.getElementById('detail-deskripsi').textContent = deskripsi;

    const wrapHasil   = document.getElementById('wrap-hasil');
    const wrapTeknisi = document.getElementById('wrap-teknisi');

    if (hasil) {
        document.getElementById('detail-hasil').textContent   = hasil;
        wrapHasil.style.display = 'block';
    } else {
        wrapHasil.style.display = 'none';
    }

    if (teknisi) {
        document.getElementById('detail-teknisi').textContent = teknisi;
        wrapTeknisi.style.display = 'block';
    } else {
        wrapTeknisi.style.display = 'none';
    }

    openModal('modal-detail');
}
</script>