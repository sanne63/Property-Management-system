<?php 
$role = $_SESSION['user_role'];
$nama = $_SESSION['user_nama'];
?>
<aside class="sidebar">
    <div class="sidebar-logo">
        <span class="logo-icon">🏠</span>
        <span class="logo-text">Griya Properti</span>
    </div>

    <nav class="sidebar-nav">
        <?php if ($role === 'manajer'): ?>
            <a href="/kontrakan/pages/manajer/dashboard.php" class="nav-item <?= basename($_SERVER['PHP_SELF']) === 'dashboard.php' ? 'active' : '' ?>">
                <i class="fas fa-chart-pie"></i> Dashboard
            </a>
            <a href="/kontrakan/pages/manajer/properti.php" class="nav-item <?= basename($_SERVER['PHP_SELF']) === 'properti.php' ? 'active' : '' ?>">
                <i class="fas fa-building"></i> Properti
            </a>
            <a href="/kontrakan/pages/manajer/kontrak.php" class="nav-item <?= basename($_SERVER['PHP_SELF']) === 'kontrak.php' ? 'active' : '' ?>">
                <i class="fas fa-file-contract"></i> Kontrak Sewa
            </a>
            <a href="/kontrakan/pages/manajer/tagihan.php" class="nav-item <?= basename($_SERVER['PHP_SELF']) === 'tagihan.php' ? 'active' : '' ?>">
                <i class="fas fa-receipt"></i> Tagihan
            </a>
            <a href="/kontrakan/pages/manajer/pengaduan.php" class="nav-item <?= basename($_SERVER['PHP_SELF']) === 'pengaduan.php' ? 'active' : '' ?>">
                <i class="fas fa-tools"></i> Pengaduan
            </a>
            <a href="/kontrakan/pages/manajer/teknisi.php" class="nav-item <?= basename($_SERVER['PHP_SELF']) === 'teknisi.php' ? 'active' : '' ?>">
                <i class="fas fa-hard-hat"></i> Teknisi
            </a>

        <?php elseif ($role === 'pemilik'): ?>
            <a href="/kontrakan/pages/pemilik/dashboard.php" class="nav-item active">
                <i class="fas fa-chart-pie"></i> Dashboard
            </a>

        <?php elseif ($role === 'penyewa'): ?>
            <a href="/kontrakan/pages/penyewa/dashboard.php" class="nav-item <?= basename($_SERVER['PHP_SELF']) === 'dashboard.php' ? 'active' : '' ?>">
                <i class="fas fa-chart-pie"></i> Dashboard
            </a>
            <a href="/kontrakan/pages/penyewa/tagihan.php" class="nav-item <?= basename($_SERVER['PHP_SELF']) === 'tagihan.php' ? 'active' : '' ?>">
                <i class="fas fa-receipt"></i> Tagihan Saya
            </a>
            <a href="/kontrakan/pages/penyewa/pengaduan.php" class="nav-item <?= basename($_SERVER['PHP_SELF']) === 'pengaduan.php' ? 'active' : '' ?>">
                <i class="fas fa-tools"></i> Pengaduan
            </a>

        <?php elseif ($role === 'teknisi'): ?>
            <a href="/kontrakan/pages/teknisi/dashboard.php" class="nav-item active">
                <i class="fas fa-hard-hat"></i> Tugas Saya
            </a>
        <?php endif; ?>
    </nav>

    <div class="sidebar-footer">
        <div class="user-info">
            <div class="user-avatar"><?= strtoupper(substr($nama, 0, 1)) ?></div>
            <div>
                <div class="user-name"><?= htmlspecialchars($nama) ?></div>
                <div class="user-role"><?= ucfirst($role) ?></div>
            </div>
        </div>
        <a href="/kontrakan/auth/logout.php" class="btn-logout">
            <i class="fas fa-sign-out-alt"></i>
        </a>
    </div>
</aside>