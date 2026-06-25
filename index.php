<?php
// Buat folder uploads jika belum ada
if (!is_dir('uploads/bukti')) {
    mkdir('uploads/bukti', 0755, true);
}
?>

<?php
session_start();
if (isset($_SESSION['user_id'])) {
    header('Location: /kontrakan/pages/' . $_SESSION['user_role'] . '/dashboard.php');
    exit();
}
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_once 'config/db.php';
    $email    = trim($_POST['email']);
    $password = trim($_POST['password']);
    $stmt = $conn->prepare("SELECT id, nama, password, role FROM users WHERE email = ?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows === 1) {
        $user = $result->fetch_assoc();
        if (password_verify($password, $user['password'])) {
            $_SESSION['user_id']   = $user['id'];
            $_SESSION['user_nama'] = $user['nama'];
            $_SESSION['user_role'] = $user['role'];
            header('Location: /kontrakan/pages/' . $user['role'] . '/dashboard.php');
            exit();
        } else { $error = 'Password salah.'; }
    } else { $error = 'Email tidak ditemukan.'; }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login — Griya Properti</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', sans-serif;
            min-height: 100vh;
            background: linear-gradient(135deg, #e0f7fa 0%, #aeeaf2 50%, #e0f2f1 100%);
            display: flex; align-items: center; justify-content: center;
        }
        .login-wrapper {
            display: flex;
            background: white;
            border-radius: 20px;
            overflow: hidden;
            box-shadow: 0 20px 60px rgba(0,0,0,0.12);
            width: 900px;
            min-height: 540px;
        }
        .login-left {
            background: linear-gradient(160deg, #0891b2, #06b6d4, #70e1ed);
            flex: 1;
            padding: 60px 40px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            color: white;
        }
        .login-left .logo { font-size: 2rem; font-weight: 700; margin-bottom: 16px; }
        .login-left .logo span { font-size: 2.5rem; }
        .login-left h2 { font-size: 1.6rem; margin-bottom: 12px; font-weight: 600; }
        .login-left p { font-size: 0.95rem; opacity: 0.85; line-height: 1.6; }
        .login-left .features { margin-top: 32px; display: flex; flex-direction: column; gap: 12px; }
        .login-left .feature-item { display: flex; align-items: center; gap: 10px; font-size: 0.9rem; opacity: 0.9; }
        .login-right {
            flex: 1;
            padding: 60px 48px;
            display: flex;
            flex-direction: column;
            justify-content: center;
        }
        .login-right h3 { font-size: 1.5rem; font-weight: 700; color: #0f172a; margin-bottom: 6px; }
        .login-right p { color: #64748b; font-size: 0.9rem; margin-bottom: 32px; }
        .form-group { margin-bottom: 20px; }
        .form-group label { display: block; font-size: 0.875rem; font-weight: 600; color: #374151; margin-bottom: 8px; }
        .input-wrap { position: relative; }
        .input-wrap i { position: absolute; left: 14px; top: 50%; transform: translateY(-50%); color: #9ca3af; }
        .form-group input {
            width: 100%;
            padding: 12px 14px 12px 40px;
            border: 2px solid #e5e7eb;
            border-radius: 10px;
            font-size: 0.95rem;
            transition: border-color 0.2s;
            outline: none;
        }
        .form-group input:focus { border-color: #0891b2; }
        .btn-login {
            width: 100%;
            padding: 13px;
            background: linear-gradient(135deg, #0891b2, #06b6d4);
            color: white;
            border: none;
            border-radius: 10px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            transition: opacity 0.2s;
            margin-top: 8px;
        }
        .btn-login:hover { opacity: 0.9; }
        .alert-error {
            background: #fef2f2;
            color: #dc2626;
            padding: 12px 16px;
            border-radius: 8px;
            border-left: 4px solid #dc2626;
            margin-bottom: 20px;
            font-size: 0.875rem;
        }
        .demo-accounts {
            margin-top: 24px;
            padding: 16px;
            background: #f0fdfa;
            border-radius: 10px;
            font-size: 0.8rem;
            color: #0f766e;
        }
        .demo-accounts strong { display: block; margin-bottom: 8px; }
        .demo-accounts span { display: block; margin-bottom: 4px; }
    </style>
</head>
<body>
<div class="login-wrapper">
    <div class="login-left">
        <div class="logo"><span>🏠</span> Griya Properti</div>
        <h2>Kelola Properti Anda dengan Mudah</h2>
        <p>Satu platform untuk mengelola seluruh operasional properti sewa Anda secara efisien.</p>
        <div class="features">
            <div class="feature-item"><i class="fas fa-check-circle"></i> Pantau tagihan & pembayaran</div>
            <div class="feature-item"><i class="fas fa-check-circle"></i> Kelola laporan kerusakan</div>
            <div class="feature-item"><i class="fas fa-check-circle"></i> Notifikasi kontrak otomatis</div>
            <div class="feature-item"><i class="fas fa-check-circle"></i> Laporan keuangan real-time</div>
        </div>
    </div>
    <div class="login-right">
        <h3>Selamat Datang</h3>
        <p>Masuk ke akun Anda untuk melanjutkan</p>

        <?php if ($error): ?>
            <div class="alert-error"><i class="fas fa-exclamation-circle"></i> <?= $error ?></div>
        <?php endif; ?>

        <form method="POST">
            <div class="form-group">
                <label>Email</label>
                <div class="input-wrap">
                    <i class="fas fa-envelope"></i>
                    <input type="email" name="email" placeholder="email@griya.com" required>
                </div>
            </div>
            <div class="form-group">
                <label>Password</label>
                <div class="input-wrap">
                    <i class="fas fa-lock"></i>
                    <input type="password" name="password" placeholder="••••••••" required>
                </div>
            </div>
            <button type="submit" class="btn-login">
                <i class="fas fa-sign-in-alt"></i> Masuk
            </button>
        </form>

        <div class="demo-accounts">
            <strong>🔑 Akun Demo (password: password)</strong>
            <span>Manajer: manajer@griya.com</span>
            <span>Pemilik: pemilik1@griya.com</span>
            <span>Penyewa: penyewa1@griya.com</span>
            <span>Teknisi: teknisi1@griya.com</span>
        </div>
    </div>
</div>
</body>
</html>