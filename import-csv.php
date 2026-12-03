<?php
require __DIR__ . '/includes/bootstrap.php';
require_login();

$message = '';
$errors = [];
$imported = 0;
$skipped = 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    if (!isset($_FILES['csv']) || $_FILES['csv']['error'] !== UPLOAD_ERR_OK) {
        $errors[] = 'Pilih file CSV yang valid.';
    } elseif ($_FILES['csv']['size'] > 2 * 1024 * 1024) {
        $errors[] = 'Ukuran file maksimal 2 MB.';
    } else {
        $handle = fopen($_FILES['csv']['tmp_name'], 'rb');

        if ($handle === false) {
            $errors[] = 'File CSV tidak dapat dibaca.';
        } else {
            $header = fgetcsv($handle, 0, ',');
            if (!$header) {
                $errors[] = 'File CSV kosong atau tidak memiliki header.';
            } else {
                $header = array_map(function ($v) {
                    $v = preg_replace('/^\xEF\xBB\xBF/', '', (string)$v);
                    return strtolower(trim($v));
                }, $header);

                $required = ['business_name'];
                if (array_diff($required, $header)) {
                    $errors[] = 'Kolom wajib: business_name.';
                } else {
                    $allowed = [
                        'business_name', 'category', 'address', 'city',
                        'phone', 'email', 'website', 'instagram_url',
                        'status', 'notes'
                    ];
                    $map = array_flip($header);
                    $insert = $pdo->prepare(
                        'INSERT INTO businesses
                        (business_name, category, address, city, phone, email,
                         website, instagram_url, status, notes)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                    );
                    $duplicate = $pdo->prepare(
                        'SELECT id FROM businesses
                         WHERE LOWER(TRIM(business_name)) = LOWER(TRIM(?))
                         AND LOWER(TRIM(COALESCE(city, ""))) = LOWER(TRIM(?))
                         LIMIT 1'
                    );

                    try {
                        $pdo->beginTransaction();
                        $line = 1;

                        while (($data = fgetcsv($handle, 0, ',')) !== false) {
                            $line++;
                            if (count($data) === 1 && trim((string)$data[0]) === '') {
                                continue;
                            }
                            if (count($data) !== count($header)) {
                                throw new RuntimeException("Jumlah kolom tidak sesuai pada baris $line.");
                            }

                            $row = [];
                            foreach ($allowed as $key) {
                                $row[$key] = isset($map[$key])
                                    ? trim((string)($data[$map[$key]] ?? ''))
                                    : '';
                            }

                            if ($row['business_name'] === '') {
                                throw new RuntimeException("Nama bisnis kosong pada baris $line.");
                            }

                            $status = $row['status'] !== '' ? $row['status'] : 'Perlu verifikasi';
                            if (!in_array($status, statuses(), true)) {
                                throw new RuntimeException("Status tidak valid pada baris $line.");
                            }

                            $duplicate->execute([$row['business_name'], $row['city']]);
                            if ($duplicate->fetch()) {
                                $skipped++;
                                continue;
                            }

                            $insert->execute([
                                $row['business_name'],
                                $row['category'] ?: null,
                                $row['address'] ?: null,
                                $row['city'] ?: null,
                                $row['phone'] ?: null,
                                $row['email'] ?: null,
                                $row['website'] ?: null,
                                $row['instagram_url'] ?: null,
                                $status,
                                $row['notes'] ?: null
                            ]);
                            $imported++;
                        }

                        $pdo->commit();
                        $message = "Import selesai: $imported prospek ditambahkan, $skipped duplikat dilewati.";
                    } catch (Throwable $e) {
                        if ($pdo->inTransaction()) {
                            $pdo->rollBack();
                        }
                        $imported = 0;
                        $skipped = 0;
                        $errors[] = $e instanceof RuntimeException
                            ? $e->getMessage()
                            : 'Import gagal. Tidak ada data dari proses ini yang disimpan.';
                        error_log('CSV import error: ' . $e->getMessage());
                    }
                }
            }
            fclose($handle);
        }
    }
}

page_header('Import Prospek CSV');
?>
<h1 class="h3 mb-3">Import prospek dari CSV</h1>
<p class="text-muted">Ukuran maksimal 2 MB. Format file harus CSV dengan pemisah koma dan header pada baris pertama.</p>

<?php if ($message): ?>
<div class="alert alert-success"><?= e($message) ?></div>
<?php endif; ?>

<?php foreach ($errors as $error): ?>
<div class="alert alert-danger"><?= e($error) ?></div>
<?php endforeach; ?>

<div class="card p-3 mb-3">
<h2 class="h5">Format kolom</h2>
<code>business_name,category,address,city,phone,email,website,instagram_url,status,notes</code>
<p class="small text-muted mt-2 mb-0">Kolom business_name wajib. Kolom lain opsional. Status kosong akan menjadi Perlu verifikasi.</p>
</div>

<form method="post" enctype="multipart/form-data" class="card p-3">
<input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
<div class="mb-3">
<label class="form-label" for="csv">File CSV</label>
<input class="form-control" type="file" id="csv" name="csv" accept=".csv,text/csv" required>
</div>
<div class="d-flex gap-2">
<button class="btn btn-primary" type="submit">Import CSV</button>
<a class="btn btn-outline-secondary" href="leads.php">Kembali</a>
</div>
</form>
<?php page_footer(); ?>