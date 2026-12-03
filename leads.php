<?php
require __DIR__ . '/includes/bootstrap.php';
require_login();
$q = trim((string)($_GET['q'] ?? ''));
$status = trim((string)($_GET['status'] ?? ''));
$sql = 'SELECT id, business_name, category, city, phone, website, status, created_at FROM businesses WHERE 1=1';
$params = [];
if ($q !== '') {
    $sql .= ' AND (business_name LIKE ? OR category LIKE ? OR city LIKE ?)';
    $like = '%' . $q . '%'; array_push($params, $like, $like, $like);
}
if ($status !== '' && in_array($status, statuses(), true)) { $sql .= ' AND status = ?'; $params[] = $status; }
$sql .= ' ORDER BY updated_at DESC LIMIT 300';
$stmt = $pdo->prepare($sql); $stmt->execute($params); $rows = $stmt->fetchAll();
page_header('Daftar Prospek');
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2"><h1 class="h3 mb-0">Daftar prospek</h1><a class="btn btn-outline-primary" href="import-csv.php">Import CSV</a> <a class="btn btn-primary" href="lead-form.php">+ Tambah prospek</a></div>
<form class="card p-3 mb-3" method="get"><div class="row g-2">
<div class="col-md-6"><input class="form-control" name="q" value="<?= e($q) ?>" placeholder="Cari nama usaha, kategori, atau kota"></div>
<div class="col-md-4"><select class="form-select" name="status"><option value="">Semua status</option><?php foreach (statuses() as $s): ?><option value="<?= e($s) ?>" <?= $status === $s ? 'selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?></select></div>
<div class="col-md-2 d-grid"><button class="btn btn-outline-primary">Filter</button></div>
</div></form>
<div class="card p-3"><div class="table-responsive"><table class="table table-hover"><thead><tr><th>Usaha</th><th>Kategori</th><th>Kota</th><th>Kontak</th><th>Status</th><th></th></tr></thead><tbody>
<?php if (!$rows): ?><tr><td colspan="6" class="text-muted">Belum ada data yang cocok.</td></tr><?php endif; ?>
<?php foreach ($rows as $r): ?><tr><td><a href="lead-view.php?id=<?= (int)$r['id'] ?>"><?= e($r['business_name']) ?></a></td><td><?= e($r['category']) ?></td><td><?= e($r['city']) ?></td><td><?= e($r['phone']) ?></td><td><span class="badge text-bg-secondary"><?= e($r['status']) ?></span></td><td><a class="btn btn-sm btn-outline-secondary" href="lead-form.php?id=<?= (int)$r['id'] ?>">Edit</a></td></tr><?php endforeach; ?>
</tbody></table></div><div class="small text-muted">Menampilkan maksimal 300 prospek.</div></div>
<?php page_footer(); ?>
