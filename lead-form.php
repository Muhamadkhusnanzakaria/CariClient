<?php
require __DIR__ . '/includes/bootstrap.php';
require_login();
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: null;
$lead = ['business_name'=>'','category'=>'','address'=>'','city'=>'','phone'=>'','email'=>'','website'=>'','instagram_url'=>'','status'=>'Perlu verifikasi','notes'=>''];
if ($id) {
    $stmt = $pdo->prepare('SELECT * FROM businesses WHERE id = ?');
    $stmt->execute([$id]); $found = $stmt->fetch();
    if (!$found) { http_response_code(404); exit('Prospek tidak ditemukan.'); }
    $lead = $found;
}
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    foreach (array_keys($lead) as $key) {
        if (isset($_POST[$key]) && is_string($_POST[$key])) $lead[$key] = trim($_POST[$key]);
    }
    if ($lead['business_name'] === '') $error = 'Nama usaha wajib diisi.';
    elseif (!in_array($lead['status'], statuses(), true)) $error = 'Status tidak valid.';
    else {
        $fields = ['business_name','category','address','city','phone','email','website','instagram_url','status','notes'];
        $values = []; foreach ($fields as $f) $values[] = ($lead[$f] === '') ? null : $lead[$f];
        if ($id) {
            $set = implode(', ', array_map(fn($f) => "$f = ?", $fields));
            $values[] = $id;
            $stmt = $pdo->prepare("UPDATE businesses SET $set WHERE id = ?");
            $stmt->execute($values);
            redirect('lead-view.php?id=' . $id . '&saved=1');
        } else {
            $cols = implode(', ', $fields); $marks = implode(', ', array_fill(0, count($fields), '?'));
            $stmt = $pdo->prepare("INSERT INTO businesses ($cols) VALUES ($marks)");
            $stmt->execute($values);
            redirect('lead-view.php?id=' . (int)$pdo->lastInsertId() . '&created=1');
        }
    }
}
page_header($id ? 'Edit prospek' : 'Tambah prospek');
?>
<div class="row justify-content-center"><div class="col-lg-9"><div class="card p-4">
<h1 class="h4 mb-3"><?= $id ? 'Edit prospek' : 'Tambah prospek' ?></h1>
<?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
<form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
<div class="row g-3">
<div class="col-md-6"><label class="form-label required">Nama usaha</label><input class="form-control" name="business_name" required maxlength="200" value="<?= e($lead['business_name']) ?>"></div>
<div class="col-md-6"><label class="form-label">Kategori</label><input class="form-control" name="category" maxlength="100" value="<?= e($lead['category']) ?>" placeholder="Contoh: jamu, kuliner, manufaktur"></div>
<div class="col-md-6"><label class="form-label">Kota/kabupaten</label><input class="form-control" name="city" maxlength="100" value="<?= e($lead['city']) ?>"></div>
<div class="col-md-6"><label class="form-label">Telepon bisnis yang dipublikasikan</label><input class="form-control" name="phone" maxlength="50" value="<?= e($lead['phone']) ?>"></div>
<div class="col-md-6"><label class="form-label">Email bisnis</label><input class="form-control" type="email" name="email" maxlength="150" value="<?= e($lead['email']) ?>"></div>
<div class="col-md-6"><label class="form-label">Website</label><input class="form-control" type="url" name="website" maxlength="500" value="<?= e($lead['website']) ?>" placeholder="https://"></div>
<div class="col-md-6"><label class="form-label">Instagram URL</label><input class="form-control" type="url" name="instagram_url" maxlength="500" value="<?= e($lead['instagram_url']) ?>" placeholder="https://instagram.com/..."></div>
<div class="col-md-6"><label class="form-label">Status CRM</label><select class="form-select" name="status"><?php foreach (statuses() as $s): ?><option <?= $lead['status'] === $s ? 'selected' : '' ?> value="<?= e($s) ?>"><?= e($s) ?></option><?php endforeach; ?></select></div>
<div class="col-12"><label class="form-label">Alamat</label><textarea class="form-control" name="address" rows="2"><?= e($lead['address']) ?></textarea></div>
<div class="col-12"><label class="form-label">Catatan</label><textarea class="form-control" name="notes" rows="3" placeholder="Catat kebutuhan yang sudah diverifikasi, bukan dugaan sebagai fakta."><?= e($lead['notes']) ?></textarea></div>
</div><div class="mt-4 d-flex gap-2"><button class="btn btn-primary">Simpan prospek</button><a class="btn btn-outline-secondary" href="<?= $id ? 'lead-view.php?id='.(int)$id : 'leads.php' ?>">Batal</a></div>
</form></div></div></div>
<?php page_footer(); ?>
