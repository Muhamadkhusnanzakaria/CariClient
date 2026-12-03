<?php
require __DIR__ . '/includes/bootstrap.php';

$count = (int)$pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn();
if ($count > 0) {
    http_response_code(403);
    exit('Admin sudah dibuat. Hapus setup.php dan gunakan login.php.');
}
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    if (!preg_match('/^[a-zA-Z0-9_.-]{4,80}$/', $username)) {
        $error = 'Username harus 4–80 karakter dan hanya boleh berisi huruf, angka, titik, garis bawah, atau tanda hubung.';
    } elseif (strlen($password) < 12) {
        $error = 'Gunakan password minimal 12 karakter.';
    } else {
        $stmt = $pdo->prepare('INSERT INTO admins (username, password_hash) VALUES (?, ?)');
        $stmt->execute([$username, password_hash($password, PASSWORD_DEFAULT)]);
        redirect('login.php?created=1');
    }
}
page_header('Buat Admin');
?>
<div class="row justify-content-center"><div class="col-md-6"><div class="card p-4">
<h1 class="h4 mb-3">Buat akun admin pertama</h1>
<p class="text-muted">Halaman ini hanya untuk konfigurasi awal. Setelah berhasil, hapus file <code>setup.php</code>.</p>
<?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
<form method="post">
<input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
<div class="mb-3"><label class="form-label">Username</label><input class="form-control" name="username" required minlength="4" maxlength="80" autocomplete="username"></div>
<div class="mb-3"><label class="form-label">Password (minimal 12 karakter)</label><input class="form-control" type="password" name="password" required minlength="12" autocomplete="new-password"></div>
<button class="btn btn-primary">Buat admin</button>
</form></div></div></div>
<?php page_footer(); ?>
