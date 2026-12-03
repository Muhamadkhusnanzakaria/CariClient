<?php
function e(?string $value): string {
    return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function require_login(): void {
    if (empty($_SESSION['admin_id'])) {
        header('Location: login.php');
        exit;
    }
}

function csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verify_csrf(): void {
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
        http_response_code(403);
        exit('Permintaan tidak valid. Muat ulang halaman dan coba lagi.');
    }
}

function redirect(string $url): never {
    header('Location: ' . $url);
    exit;
}

function statuses(): array {
    return [
        'Belum dihubungi', 'Perlu verifikasi', 'Siap dihubungi', 'Sudah dihubungi',
        'Menunggu respons', 'Merespons', 'Follow-up', 'Negosiasi', 'Menjadi client',
        'Tidak tertarik', 'Tidak dapat dihubungi'
    ];
}

function page_header(string $title): void {
    global $config;
    $appName = $config['app_name'] ?? 'ACM Client Acquisition';
    echo '<!doctype html><html lang="id"><head><meta charset="utf-8">';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<title>' . e($title) . ' · ' . e($appName) . '</title>';
    echo '<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">';
    echo '<link href="assets/css/app.css" rel="stylesheet"></head><body>';
    echo '<nav class="navbar navbar-expand-lg navbar-dark bg-dark"><div class="container">';
    echo '<a class="navbar-brand" href="index.php">' . e($appName) . '</a>';
    if (!empty($_SESSION['admin_id'])) {
        echo '<div class="d-flex gap-2"><a class="btn btn-outline-light btn-sm" href="index.php">Dashboard</a>';
        echo '<a class="btn btn-outline-light btn-sm" href="leads.php">Prospek</a>
        <a class="btn btn-outline-light btn-sm" href="outreach.php">Outreach</a>
<a class="btn btn-outline-light btn-sm" href="outreach-history.php">Riwayat Outreach</a>
        <a class="btn btn-outline-light btn-sm" href="client-search.php">Cari Klien</a>
        <a class="btn btn-outline-light btn-sm" href="recommendations.php">Rekomendasi</a>
        <a class="btn btn-outline-light btn-sm" href="scoring.php">Skoring</a>
        <a class="btn btn-outline-light btn-sm" href="followups.php">Follow-up</a>';
        echo '<a class="btn btn-warning btn-sm" href="logout.php">Keluar</a></div>';
    }
    echo '</div></nav><main class="container py-4">';
}

function page_footer(): void {
    echo '</main><footer class="container pb-4 text-muted small">ACM Client Acquisition · MVP lokal</footer></body></html>';
}
