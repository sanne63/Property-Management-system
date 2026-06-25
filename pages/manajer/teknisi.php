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

    // === TAMBAH TEKNISI ===
    if ($_POST['action'] === 'tambah') {
        $nama      = trim($_POST['nama']);
        $email     = trim($_POST['email']);
        $password  = password_hash($_POST['password'], PASSWORD_DEFAULT);
        $telepon   = trim($_POST['no_telepon']);
        $alamat    = trim($_POST['alamat']);

        // Cek email duplikat
        $cek = $conn->prepare("SELECT id FROM users WHERE email = ?");
        $cek->bind_param("s", $email);
        $cek->execute();

        if ($cek->get_result()->num_rows > 0) {
            $error = 'Email sudah terdaftar.';
        } else {
            $stmt = $conn->prepare("
                INSERT INTO users (nama, email, password, role, no_telepon, alamat)
                VALUES (?, ?, ?, 'teknisi', ?, ?)
            ");
            $stmt->bind_param("sssss", $nama, $email, $password, $telepon, $alamat);
            if ($stmt->execute()) {
                $success = 'Teknisi berhasil ditambahkan.';
            } else {
                $error = 'Gagal menambahkan teknisi.';
            }
        }
    }

    // === EDIT TEKNISI ===
    if ($_POST['action'] === 'edit') {
        $id      = (int)$_POST['user_id'];
        $nama    = trim($_POST['nama']);
        $telepon = trim($_POST['no_telepon']);
        $alamat  = trim($_POST['alamat']);

        if (!empty($_POST['password'])) {
            $password = password_hash($_POST['password'], PASSWORD_DEFAULT);
            $stmt = $conn->prepare("UPDATE users SET nama=?, no_telepon=?, alamat=?, password=? WHERE id=?");
            $stmt->bind_param("ssssi", $nama, $telepon, $alamat, $password, $id);
        } else {
            $stmt = $conn->prepare("UPDATE users SET nama=?, no_telepon=?, alamat=? WHERE id=?");
            $stmt->bind_param("sssi", $nama, $telepon, $alamat, $id);
        }

        if ($stmt->execute()) {
            $success = 'Data teknisi berhasil diperbarui.';
        } else {
            $error = 'Gagal memperbarui data teknisi.';
        }
    }

    // === HAPUS TEKNISI ===
    if ($_POST['action'] === 'hapus') {
        $id   = (int)$_POST['user_id'];
        $stmt = $conn->prepare("DELETE FROM users WHERE id = ? AND role = 'teknisi'");
        $stmt->bind_param("i", $id);
        if ($stmt->execute()) {
            $success = 'Teknisi berhasil dihapus.';
        } else {
            $error = 'Gagal menghapus teknisi.';
        }
    }
}

// === AMBIL DATA TEKNISI ===
$teknisi_list = $conn->query("
    SELECT u.*,
           COUNT(pt.id)                                          as total_tugas,
           SUM(pt.status = 'selesai')                           as tugas_selesai,
           SUM(pt.status IN ('ditugaskan','dalam_proses'))       as tugas_aktif
    FROM users u
    LEFT JOIN penugasan_teknisi pt ON pt.teknisi_id = u.id
    WHERE u.role = 'teknisi'
    GROUP BY u.id
    ORDER BY u.nama
");

// === RIWAYAT PENUGASAN ===
$riwayat = $conn->query("
    SELECT pt.*,
           tk.nama  as nama_teknisi,
           pg.judul as judul_pengaduan,
           pg.urgensi,
           p.nama_unit
    FROM penugasan_teknisi pt
    JOIN users tk          ON pt.teknisi_id   = tk.id
    JOIN pengaduan pg      ON pt.pengaduan_id = pg.id
    JOIN kontrak_sewa k    ON pg.kontrak_id   = k.id
    JOIN properti p        ON k.properti_id   = p.id
    ORDER BY pt.tanggal_ditugaskan DESC
    LIMIT 20
");
?>

<?php include '../../includes/header.php'; ?>

<div class="app-layout">
    <?php include '../../includes/sidebar.php'; ?>

    <main class="main-content">

        <div class="page-header">
            <div>
                <div class="page-title">Kelola Teknisi</div>
                <div class="page-subtitle">Manajemen data teknisi dan riwayat penugasan</div>
            </div>
            <button class="btn btn-primary" onclick="openModal('modal-tambah')">
                <i class="fas fa-plus"></i> Tambah Teknisi
            </button>
        </div>

        <?php if ($success): ?>
            <div class="alert alert-success"><i class="fas fa-check-circle"></i> <?= $success ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-error"><i class="fas fa-times-circle"></i> <?= $error ?></div>
        <?php endif; ?>

        <!-- KARTU TEKNISI -->
        <div style="display:grid; grid-template-columns:repeat(auto-fill, minmax(280px,1fr)); gap:16px; margin-bottom:24px;">
        <?php
        $teknisi_list->data_seek(0);
        while ($tk = $teknisi_list->fetch_assoc()):
        ?>
            <div class="card">
                <div class="card-body">
                    <div style="display:flex; align-items:center; gap:14px; margin-bottom:16px;">
                        <div class="user-avatar" style="width:48px; height:48px; font-size:1.1rem;">
                            <?= strtoupper(substr($tk['nama'], 0, 1)) ?>
                        </div>
                        <div>
                            <div style="font-weight:700; font-size:0.95rem;">
                                <?= htmlspecialchars($tk['nama']) ?>
                            </div>
                            <div style="font-size:0.78rem; color:var(--text-muted);">
                                <?= htmlspecialchars($tk['email']) ?>
                            </div>
                        </div>
                    </div>

                    <div style="display:flex; flex-direction:column; gap:6px; font-size:0.82rem; margin-bottom:16px;">
                        <div style="display:flex; align-items:center; gap:8px; color:var(--text-soft);">
                            <i class="fas fa-phone" style="width:14px; color:var(--primary);"></i>
                            <?= htmlspecialchars($tk['no_telepon'] ?? '-') ?>
                        </div>
                        <div style="display:flex; align-items:start; gap:8px; color:var(--text-soft);">
                            <i class="fas fa-map-marker-alt" style="width:14px; color:var(--primary); margin-top:2px;"></i>
                            <?= htmlspecialchars($tk['alamat'] ?? '-') ?>
                        </div>
                    </div>

                    <!-- Statistik Tugas -->
                    <div style="display:grid; grid-template-columns:1fr 1fr 1fr; gap:8px; margin-bottom:16px;">
                        <div style="text-align:center; padding:8px; background:var(--bg); border-radius:8px;">
                            <div style="font-weight:700; font-size:1rem; color:var(--primary);">
                                <?= $tk['total_tugas'] ?>
                            </div>
                            <div style="font-size:0.7rem; color:var(--text-muted);">Total</div>
                        </div>
                        <div style="text-align:center; padding:8px; background:var(--warning-light); border-radius:8px;">
                            <div style="font-weight:700; font-size:1rem; color:var(--warning);">
                                <?= $tk['tugas_aktif'] ?>
                            </div>
                            <div style="font-size:0.7rem; color:var(--text-muted);">Aktif</div>
                        </div>
                        <div style="text-align:center; padding:8px; background:var(--success-light); border-radius:8px;">
                            <div style="font-weight:700; font-size:1rem; color:var(--success);">
                                <?= $tk['tugas_selesai'] ?>
                            </div>
                            <div style="font-size:0.7rem; color:var(--text-muted);">Selesai</div>
                        </div>
                    </div>

                    <div style="display:flex; gap:8px;">
                        <button class="btn btn-outline btn-sm" style="flex:1;"
                            onclick="openModalEdit(
                                <?= $tk['id'] ?>,
                                '<?= htmlspecialchars($tk['nama']) ?>',
                                '<?= htmlspecialchars($tk['no_telepon'] ?? '') ?>',
                                '<?= htmlspecialchars($tk['alamat'] ?? '') ?>'
                            )">
                            <i class="fas fa-edit"></i> Edit
                        </button>
                        <form method="POST" onsubmit="return confirm('Hapus teknisi <?= htmlspecialchars($tk['nama']) ?>?')">
                            <input type="hidden" name="action" value="hapus">
                            <input type="hidden" name="user_id" value="<?= $tk['id'] ?>">
                            <button type="submit" class="btn btn-danger btn-sm btn-icon">
                                <i class="fas fa-trash"></i>
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        <?php endwhile; ?>

        <?php if ($teknisi_list->num_rows === 0): ?>
            <div class="card" style="grid-column:1/-1;">
                <div class="empty-state">
                    <i class="fas fa-hard-hat"></i>
                    <p>Belum ada teknisi terdaftar</p>
                </div>
            </div>
        <?php endif; ?>
        </div>

        <!-- RIWAYAT PENUGASAN -->
        <div class="card">
            <div class="card-header">
                <div class="card-title">
                    <i class="fas fa-history"></i> Riwayat Penugasan
                </div>
            </div>
            <div class="table-wrap">
                <?php if ($riwayat->num_rows > 0): ?>
                <table>
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Teknisi</th>
                            <th>Pengaduan</th>
                            <th>Unit</th>
                            <th>Urgensi</th>
                            <th>Tgl Ditugaskan</th>
                            <th>Tgl Selesai</th>
                            <th>Biaya</th>
                            <th>Status</th>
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
                        'ditugaskan'   => 'badge-yellow',
                        'dalam_proses' => 'badge-teal',
                        'selesai'      => 'badge-green'
                    ];
                    $no = 1;
                    while ($r = $riwayat->fetch_assoc()):
                    ?>
                        <tr>
                            <td><?= $no++ ?></td>
                            <td>
                                <div style="font-weight:600;">
                                    <?= htmlspecialchars($r['nama_teknisi']) ?>
                                </div>
                            </td>
                            <td>
                                <div style="max-width:180px;">
                                    <?= htmlspecialchars($r['judul_pengaduan']) ?>
                                </div>
                            </td>
                            <td><?= htmlspecialchars($r['nama_unit']) ?></td>
                            <td>
                                <span class="badge <?= $urgensi_badge[$r['urgensi']] ?>">
                                    <?= ucfirst($r['urgensi']) ?>
                                </span>
                            </td>
                            <td><?= date('d/m/Y', strtotime($r['tanggal_ditugaskan'])) ?></td>
                            <td>
                                <?= $r['tanggal_selesai']
                                    ? date('d/m/Y', strtotime($r['tanggal_selesai']))
                                    : '<span class="text-muted">—</span>' ?>
                            </td>
                            <td>
                                <?= $r['biaya'] > 0
                                    ? 'Rp ' . number_format($r['biaya'], 0, ',', '.')
                                    : '<span class="text-muted">—</span>' ?>
                            </td>
                            <td>
                                <span class="badge <?= $status_badge[$r['status']] ?>">
                                    <?= ucfirst(str_replace('_', ' ', $r['status'])) ?>
                                </span>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                    </tbody>
                </table>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-history"></i>
                        <p>Belum ada riwayat penugasan</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>

    </main>
</div>

<!-- MODAL TAMBAH TEKNISI -->
<div class="modal-overlay" id="modal-tambah">
    <div class="modal" style="max-width:500px;">
        <div class="modal-header">
            <div class="modal-title"><i class="fas fa-plus-circle"></i> Tambah Teknisi Baru</div>
            <button class="modal-close" onclick="closeModal('modal-tambah')">×</button>
        </div>
        <form method="POST">
            <input type="hidden" name="action" value="tambah">
            <div class="modal-body">
                <div class="form-grid">
                    <div class="form-group">
                        <label>Nama Lengkap</label>
                        <input type="text" name="nama" placeholder="Ahmad Fauzi" required>
                    </div>
                    <div class="form-group">
                        <label>Email</label>
                        <input type="email" name="email" placeholder="teknisi@griya.com" required>
                    </div>
                    <div class="form-group">
                        <label>Password</label>
                        <input type="password" name="password" placeholder="Min. 6 karakter" required>
                    </div>
                    <div class="form-group">
                        <label>No. Telepon</label>
                        <input type="text" name="no_telepon" placeholder="081234567890">
                    </div>
                    <div class="form-group full-width">
                        <label>Alamat</label>
                        <textarea name="alamat" placeholder="Alamat lengkap teknisi..."></textarea>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('modal-tambah')">Batal</button>
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-save"></i> Simpan
                </button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL EDIT TEKNISI -->
<div class="modal-overlay" id="modal-edit">
    <div class="modal" style="max-width:500px;">
        <div class="modal-header">
            <div class="modal-title"><i class="fas fa-edit"></i> Edit Data Teknisi</div>
            <button class="modal-close" onclick="closeModal('modal-edit')">×</button>
        </div>
        <form method="POST">
            <input type="hidden" name="action" value="edit">
            <input type="hidden" name="user_id" id="edit-id">
            <div class="modal-body">
                <div class="form-grid">
                    <div class="form-group">
                        <label>Nama Lengkap</label>
                        <input type="text" name="nama" id="edit-nama" required>
                    </div>
                    <div class="form-group">
                        <label>No. Telepon</label>
                        <input type="text" name="no_telepon" id="edit-telepon">
                    </div>
                    <div class="form-group full-width">
                        <label>Alamat</label>
                        <textarea name="alamat" id="edit-alamat"></textarea>
                    </div>
                    <div class="form-group full-width">
                        <label>Password Baru <span style="color:var(--text-muted); font-weight:400;">(kosongkan jika tidak diganti)</span></label>
                        <input type="password" name="password" placeholder="Isi jika ingin ganti password">
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('modal-edit')">Batal</button>
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-save"></i> Update
                </button>
            </div>
        </form>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>

<script>
function openModalEdit(id, nama, telepon, alamat) {
    document.getElementById('edit-id').value      = id;
    document.getElementById('edit-nama').value    = nama;
    document.getElementById('edit-telepon').value = telepon;
    document.getElementById('edit-alamat').value  = alamat;
    openModal('modal-edit');
}
</script>