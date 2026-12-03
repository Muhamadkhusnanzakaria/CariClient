<?php
require __DIR__ . '/includes/bootstrap.php';
require_login();

$city = trim((string)($_GET['city'] ?? ''));
$category = trim((string)($_GET['category'] ?? ''));

$sql = "SELECT id, business_name, category, city, phone, email, website,
               instagram_url, status
        FROM businesses WHERE 1=1";
$params = [];

if ($city !== '') {
    $sql .= " AND city LIKE ?";
    $params[] = '%' . $city . '%';
}
if ($category !== '') {
    $sql .= " AND category LIKE ?";
    $params[] = '%' . $category . '%';
}

$sql .= " ORDER BY updated_at DESC LIMIT 200";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

foreach ($rows as &$row) {
    $score = 0;
    if (!empty($row['phone'])) $score += 15;
    if (!empty($row['email'])) $score += 10;
    if (!empty($row['website'])) $score += 15;
    if (!empty($row['instagram_url'])) $score += 15;
    if (!empty($row['category'])) $score += 10;
    if (!empty($row['city'])) $score += 10;
    if (in_array($row['status'], ['Siap dihubungi', 'Merespons', 'Follow-up', 'Negosiasi'], true)) {
        $score += 25;
    } elseif (in_array($row['status'], ['Perlu verifikasi', 'Belum dihubungi'], true)) {
        $score += 15;
    }
    $row['score'] = min(100, $score);
}
unset($row);

usort($rows, function ($a, $b) {
    return $b['score'] <=> $a['score'];
});

$googleQuery = trim(($category !== '' ? $category : 'bisnis') . ' di ' . ($city !== '' ? $city : 'Indonesia') . ' kontak resmi');
$googleUrl = 'https://www.google.com/search?q=' . rawurlencode($googleQuery);
$mapsQuery = trim(($category !== '' ? $category : 'bisnis') . ' di ' . ($city !== '' ? $city : 'Indonesia'));
$mapsUrl = 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($mapsQuery);

page_header('Rekomendasi Calon Klien');
?>
<h1 class="h3 mb-2">Rekomendasi calon klien</h1>
<p class="text-muted">Cari prospek dari CRM dan telusuri bisnis baru melalui mesin pencari.</p>

<div class="card p-3 mb-4">
    <form method="get" class="row g-2">
        <div class="col-md-5">
            <label class="form-label" for="city">Kota atau wilayah</label>
            <input class="form-control" id="city" name="city" value="<?= e($city) ?>" placeholder="Contoh: Purwokerto">
        </div>
        <div class="col-md-5">
            <label class="form-label" for="category">Kategori bisnis</label>
            <input class="form-control" id="category" name="category" value="<?= e($category) ?>" placeholder="Contoh: jamu">
        </div>
        <div class="col-md-2 d-grid align-self-end">
            <button class="btn btn-primary">Cari CRM</button>
        </div>
    </form>
    <div class="d-flex flex-wrap gap-2 mt-3">
        <a class="btn btn-outline-primary" href="<?= e($googleUrl) ?>" target="_blank" rel="noopener noreferrer">Cari bisnis di Google</a>
        <a class="btn btn-outline-primary" href="<?= e($mapsUrl) ?>" target="_blank" rel="noopener noreferrer">Cari di Google Maps</a>
    </div>
    <p class="small text-muted mt-2 mb-0">Hasil pencarian internet dibuka di tab baru dan belum otomatis dimasukkan ke CRM.</p>
</div>

<div class="card p-3">
    <div class="table-responsive">
        <table class="table table-hover align-middle">
            <thead><tr><th>Bisnis</th><th>Kota</th><th>Kontak</th><th>Status</th><th>Skor</th></tr></thead>
            <tbody>
            <?php if (!$rows): ?>
                <tr><td colspan="5" class="text-muted">Tidak ada prospek yang cocok.</td></tr>
            <?php endif; ?>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td><a href="lead-view.php?id=<?= (int)$r['id'] ?>"><?= e($r['business_name']) ?></a><div class="small text-muted"><?= e($r['category']) ?></div></td>
                    <td><?= e($r['city']) ?></td>
                    <td><?= e($r['phone']) ?><div class="small"><?= e($r['email']) ?></div></td>
                    <td><?= e($r['status']) ?></td>
                    <td><strong><?= (int)$r['score'] ?>/100</strong></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <p class="small text-muted mb-0">Maksimal 200 prospek. Skor mengukur kelengkapan data dan status, bukan jaminan konversi.</p>
</div>
<?php page_footer(); ?>