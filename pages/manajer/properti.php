<?php
session_start();
require_once '../../config/db.php';
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'manajer') {
    header('Location: ../../index.php');
    exit();
}

$success = '';
$error   = '';

// === TAMBAH PROPERTI ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {

    if ($_POST['action'] === 'tambah') {
        $pemilik_id  = (int)$_POST['pemilik_id'];
        $nama_unit   = trim($_POST['nama_unit']);
        $alamat      = trim($_POST['alamat']);
        $tipe        = $_POST['tipe'];
        $luas        = (float)$_POST['luas_m2'];
        $harga       = (float)$_POST['harga_sewa'];
        $deskripsi   = trim($_POST['deskripsi']);
        $fasilitas   = $_POST['fasilitas'] ?? [];

        $stmt = $conn->prepare("
            INSERT INTO properti (pemilik_id, nama_unit, alamat, tipe, luas_m2, harga_sewa, deskripsi)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->bind_param('isssdds', $pemilik_id, $nama_unit, $alamat, $tipe, $luas_m2, $harga_sewa, $deskripsi);

        // fix: bind_param hanya 7 parameter
        $stmt = $conn->prepare("
            INSERT INTO properti (pemilik_id, nama_unit, alamat, tipe, luas_m2, harga_sewa, deskripsi)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->bind_param("isssdds", $pemilik_id, $nama_unit, $alamat, $tipe, $luas, $harga, $deskripsi);

        if ($stmt->execute()) {
            $properti_id = $conn->insert_id;
            // Insert fasilitas
            if (!empty($fasilitas)) {
                $stmt_fas = $conn->prepare("INSERT INTO fasilitas (properti_id, nama_fasilitas) VALUES (?, ?)");
                foreach ($fasilitas as $fas) {
                    $fas = trim($fas);
                    if ($fas !== '') {
                        $stmt_fas->bind_param("is", $properti_id, $fas);
                        $stmt_fas->execute();
                    }
                }
            }
            $success = 'Properti berhasil ditambahkan.';
        } else {
            $error = 'Gagal menambahkan properti.';
        }
    }

    if ($_POST['action'] === 'update_status') {
        $properti_id = (int)$_POST['properti_id'];
        $status      = $_POST['status'];
        $stmt = $conn->prepare("UPDATE properti SET status = ? WHERE id = ?");
        $stmt->bind_param("si", $status, $properti_id);
        $stmt->execute();
        $success = 'Status properti berhasil diupdate.';
    }

    if ($_POST['action'] === 'hapus') {
        $properti_id = (int)$_POST['properti_id'];
        $stmt = $conn->prepare("DELETE FROM properti WHERE id = ?");
        $stmt->bind_param("i", $properti_id);
        $stmt->execute();
        $success = 'Properti berhasil dihapus.';
    }
}

// === AMBIL DATA ===
$filter_status = $_GET['status'] ?? '';
$filter_tipe   = $_GET['tipe'] ?? '';

$where = "WHERE 1=1";
if ($filter_status) $where .= " AND pr.status = '$filter_status'";
if ($filter_tipe)   $where .= " AND pr.tipe = '$filter_tipe'";

$properti_list = $conn->query("
    SELECT pr.*, u.nama as nama_pemilik,
           GROUP_CONCAT(f.nama_fasilitas SEPARATOR ', ') as fasilitas
    FROM properti pr
    JOIN users u ON pr.pemilik_id = u.id
    LEFT JOIN fasilitas f ON f.properti_id = pr.id
    $where
    GROUP BY pr.id
    ORDER BY pr.created_at DESC
");

// Ambil list pemilik untuk form
$pemilik_list = $conn->query("SELECT id, nama FROM users WHERE role = 'pemilik' ORDER BY nama");
?>

<?php include '../../includes/header.php'; ?>

<div class="app-layout">
    <?php include '../../includes/sidebar.php'; ?>

    <main class="main-content">

        <div class="page-header">
            <div>
                <div class="page-title">Kelola Properti</div>
                <div class="page-subtitle">Daftar seluruh unit properti yang terdaftar</div>
            </div>
            <button class="btn btn-primary" onclick="openModal('modal-tambah')">
                <i class="fas fa-plus"></i> Tambah Properti
            </button>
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
                    <select name="status" class="form-control" style="padding:8px 12px; border:2px solid var(--border); border-radius:8px; font-size:0.85rem;">
                        <option value="">Semua Status</option>
                        <option value="tersedia"  <?= $filter_status === 'tersedia'  ? 'selected' : '' ?>>Tersedia</option>
                        <option value="disewa"    <?= $filter_status === 'disewa'    ? 'selected' : '' ?>>Disewa</option>
                        <option value="perawatan" <?= $filter_status === 'perawatan' ? 'selected' : '' ?>>Perawatan</option>
                    </select>
                    <select name="tipe" style="padding:8px 12px; border:2px solid var(--border); border-radius:8px; font-size:0.85rem;">
                        <option value="">Semua Tipe</option>
                        <option value="rumah" <?= $filter_tipe === 'rumah' ? 'selected' : '' ?>>Rumah</option>
                        <option value="kos"   <?= $filter_tipe === 'kos'   ? 'selected' : '' ?>>Kos</option>
                        <option value="apartemen" <?= $filter_tipe === 'apartemen' ? 'selected' : '' ?>>Apartemen</option>
                    </select>
                    <button type="submit" class="btn btn-primary btn-sm">
                        <i class="fas fa-filter"></i> Filter
                    </button>
                    <a href="properti.php" class="btn btn-outline btn-sm">Reset</a>
                </form>
            </div>
        </div>

        <!-- TABEL PROPERTI -->
        <div class="card">
            <div class="card-header">
                <div class="card-title"><i class="fas fa-building"></i> Daftar Properti</div>
                <span class="badge badge-teal"><?= $properti_list->num_rows ?> unit</span>
            </div>
            <div class="table-wrap">
                <?php if ($properti_list->num_rows > 0): ?>
                <table>
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Nama Unit</th>
                            <th>Pemilik</th>
                            <th>Tipe</th>
                            <th>Luas</th>
                            <th>Harga Sewa</th>
                            <th>Fasilitas</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php $no = 1; while ($p = $properti_list->fetch_assoc()): ?>
                        <tr>
                            <td><?= $no++ ?></td>
                            <td>
                                <div style="font-weight:600;"><?= htmlspecialchars($p['nama_unit']) ?></div>
                                <div style="font-size:0.75rem; color:var(--text-muted);">
                                    <i class="fas fa-map-marker-alt"></i>
                                    <?= htmlspecialchars($p['alamat']) ?>
                                </div>
                            </td>
                            <td><?= htmlspecialchars($p['nama_pemilik']) ?></td>
                            <td>
                                <span class="badge <?= $p['tipe'] === 'rumah' ? 'badge-blue' : ($p['tipe'] === 'kos' ? 'badge-teal' : 'badge-yellow') ?>">
    <?= ucfirst($p['tipe']) ?>
</span>
                            </td>
                            <td><?= $p['luas_m2'] ?> m²</td>
                            <td>Rp <?= number_format($p['harga_sewa'], 0, ',', '.') ?>/bln</td>
                            <td style="max-width:180px; font-size:0.78rem; color:var(--text-soft);">
                                <?= htmlspecialchars($p['fasilitas'] ?? '-') ?>
                            </td>
                            <td>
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
                                ?>
                                <span class="badge <?= $st_badge[$p['status']] ?>">
                                    <?= $st_label[$p['status']] ?>
                                </span>
                            </td>
                            <td>
                                <div style="display:flex; gap:6px;">
                                    <!-- Ubah Status -->
                                    <form method="POST" style="display:inline;">
                                        <input type="hidden" name="action" value="update_status">
                                        <input type="hidden" name="properti_id" value="<?= $p['id'] ?>">
                                        <select name="status" onchange="this.form.submit()"
                                            style="padding:5px 8px; border:2px solid var(--border); border-radius:6px; font-size:0.78rem; cursor:pointer;">
                                            <option value="tersedia"  <?= $p['status'] === 'tersedia'  ? 'selected' : '' ?>>Tersedia</option>
                                            <option value="disewa"    <?= $p['status'] === 'disewa'    ? 'selected' : '' ?>>Disewa</option>
                                            <option value="perawatan" <?= $p['status'] === 'perawatan' ? 'selected' : '' ?>>Perawatan</option>
                                        </select>
                                    </form>
                                    <!-- Hapus -->
                                    <form method="POST" onsubmit="return confirm('Hapus properti ini?')">
                                        <input type="hidden" name="action" value="hapus">
                                        <input type="hidden" name="properti_id" value="<?= $p['id'] ?>">
                                        <button type="submit" class="btn btn-danger btn-sm btn-icon">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                    </tbody>
                </table>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-building"></i>
                        <p>Belum ada properti terdaftar</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>

    </main>
</div>

<!-- MODAL TAMBAH PROPERTI -->
<div class="modal-overlay" id="modal-tambah">
    <div class="modal" style="max-width:640px;">
        <div class="modal-header">
            <div class="modal-title"><i class="fas fa-plus-circle"></i> Tambah Properti Baru</div>
            <button class="modal-close" onclick="closeModal('modal-tambah')">×</button>
        </div>
        <form method="POST">
            <input type="hidden" name="action" value="tambah">
            <div class="modal-body">
                <div class="form-grid">
                    <div class="form-group">
                        <label>Pemilik Properti</label>
                        <select name="pemilik_id" required>
                            <option value="">-- Pilih Pemilik --</option>
                            <?php while ($pm = $pemilik_list->fetch_assoc()): ?>
                                <option value="<?= $pm['id'] ?>"><?= htmlspecialchars($pm['nama']) ?></option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Nama Unit</label>
                        <input type="text" name="nama_unit" placeholder="cth: Kontrakan Medokan A3" required>
                    </div>
                    <div class="form-group full-width">
                        <label>Alamat Lengkap</label>
                        <input type="text" name="alamat" placeholder="Jl. Contoh No.1, Surabaya" required>
                    </div>
                    <div class="form-group">
                        <label>Tipe</label>
                        <select name="tipe" required>
                            <option value="rumah">Rumah</option>
                            <option value="kos">Kos</option>
                            <option value="apartemen">Apartemen</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Luas (m²)</label>
                        <input type="number" name="luas_m2" step="0.1" placeholder="72">
                    </div>
                    <div class="form-group">
                        <label>Harga Sewa / Bulan (Rp)</label>
                        <input type="number" name="harga_sewa" placeholder="1500000" required>
                    </div>
                    <div class="form-group full-width">
                        <label>Deskripsi</label>
                        <textarea name="deskripsi" placeholder="Deskripsi singkat properti..."></textarea>
                    </div>
                    <div class="form-group full-width">
                        <label>Fasilitas (pisahkan dengan koma)</label>
                        <input type="text" id="input-fasilitas" placeholder="cth: AC, WiFi, Dapur, Carport">
                        <input type="hidden" name="fasilitas[]" id="hidden-fasilitas">
                        <div style="font-size:0.75rem; color:var(--text-muted); margin-top:4px;">
                            Ketik fasilitas dipisah koma, contoh: AC, WiFi, Dapur
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('modal-tambah')">Batal</button>
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-save"></i> Simpan Properti
                </button>
            </div>
        </form>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>

<script>
// Handle fasilitas input
document.querySelector('form [name="action"][value="tambah"]')
    ?.closest('form')
    ?.addEventListener('submit', function() {
        const raw = document.getElementById('input-fasilitas').value;
        const items = raw.split(',').map(s => s.trim()).filter(s => s !== '');
        // Hapus hidden input lama
        document.querySelectorAll('[name="fasilitas[]"]').forEach(el => el.remove());
        // Tambah baru
        items.forEach(item => {
            const inp = document.createElement('input');
            inp.type  = 'hidden';
            inp.name  = 'fasilitas[]';
            inp.value = item;
            this.appendChild(inp);
        });
    });
</script>