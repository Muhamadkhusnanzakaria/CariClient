<?php
require __DIR__ . '/includes/bootstrap.php';
require_login();
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id) { http_response_code(400); exit('ID prospek tidak valid.'); }
$stmt = $pdo->prepare('SELECT * FROM businesses WHERE id = ?'); $stmt->execute([$id]); $lead = $stmt->fetch();
if (!$lead) { http_response_code(404); exit('Prospek tidak ditemukan.'); }
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'source') {
        $url = trim((string)($_POST['source_url'] ?? ''));
        $type = trim((string)($_POST['source_type'] ?? ''));
        $notes = trim((string)($_POST['evidence_notes'] ?? ''));
        $verified = isset($_POST['verified']) ? 1 : 0;
        if (!filter_var($url, FILTER_VALIDATE_URL) || !in_array(parse_url($url, PHP_URL_SCHEME), ['http','https'], true)) {
            $error = 'Masukkan URL sumber HTTP/HTTPS yang valid.';
        } else {
            $stmt = $pdo->prepare('INSERT INTO lead_sources (business_id, source_url, source_type, evidence_notes, checked_at, verified) VALUES (?, ?, ?, ?, NOW(), ?)');
            $stmt->execute([$id, $url, $type ?: null, $notes ?: null, $verified]);
            redirect('lead-view.php?id='.$id);
        }
    } elseif ($action === 'interaction') {
        $channel = (string)($_POST['channel'] ?? 'Lainnya');
        $type = (string)($_POST['interaction_type'] ?? 'Catatan');
        $details = trim((string)($_POST['details'] ?? ''));
        $validChannels = ['WhatsApp','Instagram','Email','Telepon','Lainnya'];
        $validTypes = ['Catatan','Pesan dikirim','Respons diterima','Meeting'];
        if (!in_array($channel, $validChannels, true) || !in_array($type, $validTypes, true) || $details === '') {
            $error = 'Periksa kanal, jenis interaksi, dan detail catatan.';
        } else {
            $stmt = $pdo->prepare('INSERT INTO interactions (business_id, channel, interaction_type, details) VALUES (?, ?, ?, ?)');
            $stmt->execute([$id, $channel, $type, $details]);
            if ($type === 'Pesan dikirim') {
                $stmt = $pdo->prepare("UPDATE businesses SET status = 'Sudah dihubungi' WHERE id = ? AND status IN ('Belum dihubungi','Siap dihubungi','Perlu verifikasi')");
                $stmt->execute([$id]);
            } elseif ($type === 'Respons diterima') {
                $stmt = $pdo->prepare("UPDATE businesses SET status = 'Merespons' WHERE id = ?");
                $stmt->execute([$id]);
            }
            redirect('lead-view.php?id='.$id);
        }
    } elseif ($action === 'delete') {
        $stmt = $pdo->prepare('DELETE FROM businesses WHERE id = ?'); $stmt->execute([$id]);
        redirect('leads.php?deleted=1');
    }
}
$stmt = $pdo->prepare('SELECT * FROM lead_sources WHERE business_id = ? ORDER BY created_at DESC'); $stmt->execute([$id]); $sources = $stmt->fetchAll();
$stmt = $pdo->prepare('SELECT * FROM interactions WHERE business_id = ? ORDER BY interaction_date DESC'); $stmt->execute([$id]); $interactions = $stmt->fetchAll();
page_header('Detail prospek');
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2"><div><a href="leads.php" class="small">← Kembali ke prospek</a><h1 class="h3 mt-2 mb-1"><?= e($lead['business_name']) ?></h1><span class="badge text-bg-secondary"><?= e($lead['status']) ?></span></div><a class="btn btn-outline-primary" href="lead-form.php?id=<?= (int)$id ?>">Edit</a></div>
<?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
<?php if (isset($_GET['created'])): ?><div class="alert alert-success">Prospek berhasil ditambahkan.</div><?php endif; ?>
<?php if (isset($_GET['saved'])): ?><div class="alert alert-success">Perubahan berhasil disimpan.</div><?php endif; ?>
<div class="row g-3">
<div class="col-lg-5"><div class="card p-3 mb-3"><h2 class="h5">Informasi usaha</h2>
<dl class="row mb-0">
<?php foreach (['Kategori'=>'category','Kota'=>'city','Alamat'=>'address','Telepon'=>'phone','Email'=>'email','Website'=>'website','Instagram'=>'instagram_url','Catatan'=>'notes'] as $label=>$field): ?>
<dt class="col-sm-4"><?= e($label) ?></dt><dd class="col-sm-8"><?php if (in_array($field,['website','instagram_url'],true) && $lead[$field]): ?><a href="<?= e($lead[$field]) ?>" target="_blank" rel="noopener noreferrer"><?= e($lead[$field]) ?></a><?php else: ?><?= nl2br(e($lead[$field])) ?><?php endif; ?></dd>
<?php endforeach; ?>
</dl></div>
<div class="card p-3"><h2 class="h5">Tambah bukti sumber</h2><form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="source">
<div class="mb-2"><label class="form-label">URL sumber</label><input class="form-control" type="url" name="source_url" required placeholder="https://"></div>
<div class="mb-2"><label class="form-label">Jenis sumber</label><input class="form-control" name="source_type" placeholder="Website resmi, direktori publik, dll."></div>
<div class="mb-2"><label class="form-label">Catatan bukti</label><textarea class="form-control" name="evidence_notes" rows="2"></textarea></div>
<div class="form-check mb-3"><input class="form-check-input" type="checkbox" name="verified" id="verified"><label class="form-check-label" for="verified">Saya sudah memeriksa sumber ini</label></div>
<button class="btn btn-outline-primary">Simpan sumber</button></form></div></div>
<div class="col-lg-7"><div class="card p-3 mb-3"><h2 class="h5">Riwayat komunikasi</h2><form method="post" class="mb-3"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="interaction">
<div class="row g-2"><div class="col-md-6"><label class="form-label">Kanal</label><select class="form-select" name="channel"><?php foreach (['WhatsApp','Instagram','Email','Telepon','Lainnya'] as $v): ?><option><?= e($v) ?></option><?php endforeach; ?></select></div>
<div class="col-md-6"><label class="form-label">Jenis aktivitas</label><select class="form-select" name="interaction_type"><?php foreach (['Catatan','Pesan dikirim','Respons diterima','Meeting'] as $v): ?><option><?= e($v) ?></option><?php endforeach; ?></select></div>
<div class="col-12"><label class="form-label">Detail</label><textarea class="form-control" name="details" required rows="2" placeholder="Catat apa yang benar-benar terjadi."></textarea></div>
<div class="col-12"><button class="btn btn-primary">Catat aktivitas</button></div></div></form>
<?php if (!$interactions): ?><p class="text-muted">Belum ada aktivitas.</p><?php else: ?><div class="list-group list-group-flush"><?php foreach ($interactions as $i): ?><div class="list-group-item px-0"><div class="d-flex justify-content-between gap-2"><strong><?= e($i['interaction_type']) ?> · <?= e($i['channel']) ?></strong><small class="text-muted"><?= e($i['interaction_date']) ?></small></div><div><?= nl2br(e($i['details'])) ?></div>
<?php if (!empty($i['next_action_date'])): ?>
<div class="small text-primary mt-2"><strong>Jadwal follow-up:</strong> <?= e($i['next_action_date']) ?></div>
<?php endif; ?>
</div><?php endforeach; ?></div><?php endif; ?>
</div>
<div class="card p-3"><h2 class="h5">Bukti sumber tersimpan</h2>
<?php if (!$sources): ?><p class="text-muted mb-0">Belum ada sumber bukti.</p><?php else: ?><div class="list-group list-group-flush"><?php foreach ($sources as $s): ?><div class="list-group-item px-0"><a href="<?= e($s['source_url']) ?>" target="_blank" rel="noopener noreferrer"><?= e($s['source_url']) ?></a><div class="small text-muted"><?= e($s['source_type']) ?> · Diperiksa: <?= e($s['checked_at']) ?> · <?= $s['verified'] ? 'Ditandai terverifikasi' : 'Belum diverifikasi' ?></div><?php if ($s['evidence_notes']): ?><div><?= nl2br(e($s['evidence_notes'])) ?></div><?php endif; ?></div><?php endforeach; ?></div><?php endif; ?>
</div>
</div></div>
<div class="card p-3 mt-3 border border-danger-subtle"><h2 class="h6 text-danger">Zona berbahaya</h2><p class="small text-muted">Menghapus prospek juga menghapus sumber dan riwayat terkait. Tindakan ini tidak dapat dibatalkan.</p><form method="post" onsubmit="return confirm('Yakin ingin menghapus prospek ini beserta riwayatnya?');"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="delete"><button class="btn btn-outline-danger btn-sm">Hapus prospek</button></form></div>
<?php page_footer(); ?>
