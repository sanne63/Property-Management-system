<?php
session_start();
require_once '../config/db.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = trim($_POST['email']);
    $password = trim($_POST['password']);

    $stmt = $conn->prepare("SELECT id, nama, email, password, role FROM users WHERE email = ?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 1) {
        $user = $result->fetch_assoc();
        if (password_verify($password, $user['password'])) {
            $_SESSION['user_id']   = $user['id'];
            $_SESSION['user_nama'] = $user['nama'];
            $_SESSION['user_role'] = $user['role'];

            // Redirect berdasarkan role
            switch ($user['role']) {
                case 'manajer':
                    header('Location: ../pages/manajer/dashboard.php');
                    break;
                case 'pemilik':
                    header('Location: ../pages/pemilik/dashboard.php');
                    break;
                case 'penyewa':
                    header('Location: ../pages/penyewa/dashboard.php');
                    break;
                case 'teknisi':
                    header('Location: ../pages/teknisi/dashboard.php');
                    break;
            }
            exit();
        } else {
            $error = 'Password salah.';
        }
    } else {
        $error = 'Email tidak ditemukan.';
    }
}
?>