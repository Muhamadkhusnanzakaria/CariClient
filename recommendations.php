<?php
require __DIR__ . '/includes/bootstrap.php';
require_login();

$saved = (string)($_GET['saved'] ?? '') === '1';
$saveError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'quick_lead') {
    verify_csrf();

    $businessName = trim((string)($_POST['business_name'] ?? ''));
    $newCategory = trim((string)($_POST['new_category'] ?? ''));
    $newCity = trim((string)($_POST['new_city'] ?? ''));
    $phone = trim((string)($_POST['phone'] ?? ''));
    $email = trim((string)($_POST['email'] ?? ''));
    $website = trim((string)($_POST['website'] ?? ''));
    $instagram = trim((string)($_POST['instagram_url'] ?? ''));
    $sourceUrl = trim((string)($_POST['source_url'] ?? ''));
    $notes = trim((string)($_POST['notes'] ?? ''));

    if ($businessName === '' || strlen($businessName) > 200) {
        $saveError = 'Nama bisnis wajib diisi dan maksimal 200 karakter.';
    } elseif (strlen($newCategory) > 100 || strlen($newCity) > 100 ||
              strlen($phone) > 50 || strlen($email) > 150 ||
              strlen($website) > 500 || strlen($instagram) > 500) {
        $saveError = 'Salah satu kolom melebihi batas panjang yang diizinkan.';
    } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $saveError = 'Format email tidak valid.';
    } else {
        foreach ([
            'Website' => $website,
            'Instagram' => $instagram,
            'URL sumber' => $sourceUrl
        ] as $label => $url) {
            if ($url !== '' && (!filter_var($url, FILTER_VALIDATE_URL) ||
                !in_array(strtolower((string)parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true))) {
                $saveError = 'URL ' . $label . ' harus menggunakan http atau https.';
                break;
            }
        }

        if ($saveError === '') {
            try {
                $pdo->beginTransaction();

                $duplicate = $pdo->prepare(
                    "SELECT id FROM businesses
                     WHERE LOWER(TRIM(business_name)) = LOWER(TRIM(?))
                     AND LOWER(TRIM(COALESCE(city, ''))) = LOWER(TRIM(?))
                     LIMIT 1"
                );
                $duplicate->execute([$businessName, $newCity]);

                if ($duplicate->fetch()) {
                    throw new RuntimeException('Bisnis dengan nama dan kota tersebut sudah ada di CRM.');
                }

                $insert = $pdo->prepare(
                    "INSERT INTO businesses
                     (business_name, category, city, phone, email, website,
                      instagram_url, status, notes)
                     VALUES (?, ?, ?, ?, ?, ?, ?, 'Perlu verifikasi', ?)"
                );
                $insert->execute([
                    $businessName,
                    $newCategory !== '' ? $newCategory : null,
                    $newCity !== '' ? $newCity : null,
                    $phone !== '' ? $phone : null,
                    $email !== '' ? $email : null,
                    $website !== '' ? $website : null,
                    $instagram !== '' ? $instagram : null,
                    $notes !== '' ? $notes : null
                ]);

                $businessId = (int)$pdo->lastInsertId();

                if ($sourceUrl !== '') {
                    $source = $pdo->prepare(
                        "INSERT INTO lead_sources
                         (business_id, source_url, source_type, evidence_notes, checked_at, verified)
                         VALUES (?, ?, ?, ?, NOW(), 0)"
                    );
                    $source->execute([
                        $businessId,
                        $sourceUrl,
                        'Pencarian internet',
                        'Sumber ditambahkan saat pencatatan prospek cepat; belum diverifikasi.'
                    ]);
                }

                $pdo->commit();

                $redirectCity = trim((string)($_POST['search_city'] ?? ''));
                $redirectCategory = trim((string)($_POST['search_category'] ?? ''));
                redirect('recommendations.php?' . http_build_query([
                    'city' => $redirectCity,
                    'category' => $redirectCategory,
                    'saved' => '1'
                ]));
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if ($e instanceof RuntimeException) {
                    $saveError = $e->getMessage();
                } else {
                    error_log('Quick lead save error: ' . $e->getMessage());
                    $saveError = 'Prospek gagal disimpan. Periksa log server.';
                }
            }
        }
    }
}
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

<?php if ($saved): ?>
<div class="alert alert-success">Prospek berhasil disimpan ke CRM.</div>
<?php endif; ?>
<?php if ($saveError !== ''): ?>
<div class="alert alert-danger"><?= e($saveError) ?></div>
<?php endif; ?>

<div class="card p-3 mb-4">
    <h2 class="h5">Tambah prospek cepat</h2>
    <p class="small text-muted">Isi data yang tersedia dari hasil pencarian bisnis. Nama bisnis wajib diisi.</p>
    <form method="post">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="quick_lead">
        <input type="hidden" name="search_city" value="<?= e($city) ?>">
        <input type="hidden" name="search_category" value="<?= e($category) ?>">
        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label" for="business_name">Nama bisnis *</label>
                <input class="form-control" id="business_name" name="business_name" maxlength="200" required>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="new_category">Kategori</label>
                <input class="form-control" id="new_category" name="new_category" maxlength="100" value="<?= e($category) ?>" placeholder="Contoh: Jamu">
            </div>
            <div class="col-md-6">
                <label class="form-label" for="new_city">Kota</label>
                <input class="form-control" id="new_city" name="new_city" maxlength="100" value="<?= e($city) ?>" placeholder="Contoh: Purwokerto">
            </div>
            <div class="col-md-6">
                <label class="form-label" for="phone">Telepon / WhatsApp</label>
                <input class="form-control" id="phone" name="phone" maxlength="50">
            </div>
            <div class="col-md-6">
                <label class="form-label" for="email">Email</label>
                <input class="form-control" type="email" id="email" name="email" maxlength="150">
            </div>
            <div class="col-md-6">
                <label class="form-label" for="website">Website</label>
                <input class="form-control" type="url" id="website" name="website" maxlength="500" placeholder="https://">
            </div>
            <div class="col-md-6">
                <label class="form-label" for="instagram_url">Instagram</label>
                <input class="form-control" type="url" id="instagram_url" name="instagram_url" maxlength="500" placeholder="https://instagram.com/...">
            </div>
            <div class="col-md-6">
                <label class="form-label" for="source_url">URL sumber bisnis</label>
                <input class="form-control" type="url" id="source_url" name="source_url" placeholder="URL Google Maps atau website" maxlength="1000">
            </div>
            <div class="col-12">
                <label class="form-label" for="notes">Catatan</label>
                <textarea class="form-control" id="notes" name="notes" rows="2" maxlength="5000"></textarea>
            </div>
            <div class="col-12">
                <button class="btn btn-success" type="submit">Simpan prospek ke CRM</button>
            </div>
        </div>
    </form>
</div>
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