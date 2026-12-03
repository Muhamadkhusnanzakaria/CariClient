<?php
require __DIR__ . '/includes/bootstrap.php';
require_login();

$q = trim((string)($_GET['q'] ?? ''));
$priority = (string)($_GET['priority'] ?? 'all');
$allowedPriorities = ['all', 'high', 'medium', 'low'];
if (!in_array($priority, $allowedPriorities, true)) {
    $priority = 'all';
}

$sql = 'SELECT id, business_name, category, city, phone, email, website,
               instagram_url, status, created_at
        FROM businesses';
$params = [];

if ($q !== '') {
    $sql .= ' WHERE (business_name LIKE ? OR category LIKE ? OR city LIKE ?)';
    $like = '%' . $q . '%';
    $params = [$like, $like, $like];
}

$sql .= ' ORDER BY updated_at DESC LIMIT 1000';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$businesses = $stmt->fetchAll();

$scored = [];
foreach ($businesses as $b) {
    $score = 0;

    if (trim((string)$b['phone']) !== '') $score += 15;
    if (trim((string)$b['email']) !== '') $score += 10;
    if (trim((string)$b['website']) !== '') $score += 15;
    if (trim((string)$b['instagram_url']) !== '') $score += 15;
    if (trim((string)$b['category']) !== '') $score += 10;
    if (trim((string)$b['city']) !== '') $score += 10;

    if (in_array($b['status'], ['Siap dihubungi', 'Merespons', 'Follow-up', 'Negosiasi'], true)) {
        $score += 25;
    } elseif (in_array($b['status'], ['Perlu verifikasi', 'Belum dihubungi'], true)) {
        $score += 15;
    } elseif ($b['status'] === 'Menjadi client') {
        $score += 25;
    }

    $b['score'] = min(100, $score);
    $b['priority'] = $score >= 70 ? 'Tinggi' : ($score >= 40 ? 'Sedang' : 'Rendah');

    if ($priority === 'high' && $b['priority'] !== 'Tinggi') continue;
    if ($priority === 'medium' && $b['priority'] !== 'Sedang') continue;
    if ($priority === 'low' && $b['priority'] !== 'Rendah') continue;

    $scored[] = $b;
}

usort($scored, function ($a, $b) {
    if ($a['score'] !== $b['score']) return $b['score'] <=> $a['score'];
    return strcmp($a['business_name'], $b['business_name']);
});

page_header('Skoring Calon Klien');
?>
<h1 class="h3 mb-2">Skoring calon klien</h1>
<p class="text-muted">Prioritas dihitung dari kelengkapan data kontak dan status prospek. Skor adalah indikator awal, bukan jaminan konversi.</p>

<form class="card p-3 mb-3" method="get">
    <div class="row g-2">
        <div class="col-md-6">
            <label class="form-label" for="q">Cari bisnis</label>
            <input class="form-control" id="q" name="q" value="<?= e($q) ?>" placeholder="Nama, kategori, atau kota">
        </div>
        <div class="col-md-4">
            <label class="form-label" for="priority">Prioritas</label>
            <select class="form-select" id="priority" name="priority">
                <option value="all" <?= $priority === 'all' ? 'selected' : '' ?>>Semua prioritas</option>
                <option value="high" <?= $priority === 'high' ? 'selected' : '' ?>>Tinggi</option>
                <option value="medium" <?= $priority === 'medium' ? 'selected' : '' ?>>Sedang</option>
                <option value="low" <?= $priority === 'low' ? 'selected' : '' ?>>Rendah</option>
            </select>
        </div>
        <div class="col-md-2 d-grid align-self-end">
            <button class="btn btn-outline-primary">Terapkan</button>
        </div>
    </div>
</form>

<div class="alert alert-info">
    <strong>Panduan skor:</strong>
    Tinggi 70–100, Sedang 40–69, Rendah 0–39.
    Bisnis yang sudah menjadi klien tetap diberi skor berdasarkan kelengkapan data, jadi periksa statusnya sebelum melakukan outreach.
</div>

<div class="card p-3">
    <div class="table-responsive">
        <table class="table table-hover align-middle">
            <thead>
                <tr><th>Bisnis</th><th>Kota</th><th>Kontak</th><th>Status</th><th>Skor</th><th>Prioritas</th></tr>
            </thead>
            <tbody>
            <?php if (!$scored): ?>
                <tr><td colspan="6" class="text-muted">Tidak ada prospek yang cocok.</td></tr>
            <?php endif; ?>
            <?php foreach ($scored as $b):
                $badge = $b['priority'] === 'Tinggi' ? 'text-bg-success' :
                    ($b['priority'] === 'Sedang' ? 'text-bg-warning' : 'text-bg-secondary');
            ?>
                <tr>
                    <td>
                        <a href="lead-view.php?id=<?= (int)$b['id'] ?>"><?= e($b['business_name']) ?></a>
                        <div class="small text-muted"><?= e($b['category']) ?></div>
                    </td>
                    <td><?= e($b['city']) ?></td>
                    <td>
                        <?php if ($b['phone']): ?><div><?= e($b['phone']) ?></div><?php endif; ?>
                        <?php if ($b['email']): ?><div class="small"><?= e($b['email']) ?></div><?php endif; ?>
                        <?php if (!$b['phone'] && !$b['email']): ?><span class="text-muted">Belum ada kontak</span><?php endif; ?>
                    </td>
                    <td><?= e($b['status']) ?></td>
                    <td><strong><?= (int)$b['score'] ?>/100</strong></td>
                    <td><span class="badge <?= $badge ?>"><?= e($b['priority']) ?></span></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div class="small text-muted">Maksimal 1.000 prospek per pencarian.</div>
</div>
<?php page_footer(); ?>