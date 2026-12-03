<?php
require __DIR__ . '/includes/bootstrap.php';
require_login();
$total = (int)$pdo->query('SELECT COUNT(*) FROM businesses')->fetchColumn();
$contacted = (int)$pdo->query("SELECT COUNT(*) FROM businesses WHERE status IN ('Sudah dihubungi','Menunggu respons','Merespons','Follow-up','Negosiasi','Menjadi client','Tidak tertarik','Tidak dapat dihubungi')")->fetchColumn();
$clients = (int)$pdo->query("SELECT COUNT(*) FROM businesses WHERE status = 'Menjadi client'")->fetchColumn();
$verify = (int)$pdo->query("SELECT COUNT(*) FROM businesses WHERE status = 'Perlu verifikasi'")->fetchColumn();
$recent = $pdo->query('SELECT id, business_name, category, city, status, created_at FROM businesses ORDER BY created_at DESC LIMIT 8')->fetchAll();
page_header('Dashboard');
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
<div><h1 class="h3 mb-1">Dashboard</h1><p class="text-muted mb-0">Selamat datang, <?= e($_SESSION['admin_username'] ?? 'Admin') ?>.</p></div>
<a class="btn btn-primary" href="lead-form.php">+ Tambah prospek</a>
</div>
<div class="row g-3 mb-4">
<?php foreach ([['Total prospek',$total],['Sudah masuk tahap kontak',$contacted],['Perlu verifikasi',$verify],['Menjadi client',$clients]] as [$label,$value]): ?>
<div class="col-6 col-lg-3"><div class="card p-3 h-100"><div class="text-muted small"><?= e($label) ?></div><div class="display-6 fw-semibold"><?= (int)$value ?></div></div></div>
<?php endforeach; ?>
</div>
<div class="card p-3">
<div class="d-flex justify-content-between align-items-center mb-3"><h2 class="h5 mb-0">Prospek terbaru</h2><a href="leads.php">Lihat semua</a></div>
<?php if (!$recent): ?><p class="text-muted mb-0">Belum ada prospek. Tambahkan prospek pertama untuk mulai menggunakan CRM.</p><?php else: ?>
<div class="table-responsive"><table class="table table-hover"><thead><tr><th>Nama usaha</th><th>Kategori</th><th>Kota</th><th>Status</th></tr></thead><tbody>
<?php foreach ($recent as $r): ?><tr><td><a href="lead-view.php?id=<?= (int)$r['id'] ?>"><?= e($r['business_name']) ?></a></td><td><?= e($r['category']) ?></td><td><?= e($r['city']) ?></td><td><span class="badge text-bg-secondary"><?= e($r['status']) ?></span></td></tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?>
</div>
<?php page_footer(); ?>
