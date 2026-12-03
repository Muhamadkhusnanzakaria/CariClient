<?php
require __DIR__ . '/includes/bootstrap.php';
require_login();

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');

    try {
        if ($action === 'add') {
            $businessId = filter_var($_POST['business_id'] ?? '', FILTER_VALIDATE_INT);
            $title = trim((string)($_POST['task_title'] ?? ''));
            $dueInput = trim((string)($_POST['due_at'] ?? ''));
            $notes = trim((string)($_POST['notes'] ?? ''));

            if (!$businessId || $title === '' || strlen($title) > 200 || $dueInput === '') {
                throw new RuntimeException('Bisnis, judul tugas, dan tanggal jatuh tempo wajib diisi.');
            }

            $due = DateTime::createFromFormat('Y-m-d\TH:i', $dueInput);
            if (!$due || $due->format('Y-m-d\TH:i') !== $dueInput) {
                throw new RuntimeException('Format tanggal jatuh tempo tidak valid.');
            }

            $check = $pdo->prepare('SELECT id FROM businesses WHERE id = ?');
            $check->execute([$businessId]);
            if (!$check->fetch()) {
                throw new RuntimeException('Bisnis yang dipilih tidak ditemukan.');
            }

            $stmt = $pdo->prepare(
                "INSERT INTO followup_tasks (business_id, task_title, due_at, notes)
                 VALUES (?, ?, ?, ?)"
            );
            $stmt->execute([
                $businessId,
                $title,
                $due->format('Y-m-d H:i:s'),
                $notes !== '' ? $notes : null
            ]);

            redirect('followups.php?result=added');
        }

        if (in_array($action, ['complete', 'cancel'], true)) {
            $taskId = filter_var($_POST['task_id'] ?? '', FILTER_VALIDATE_INT);
            if (!$taskId) {
                throw new RuntimeException('ID tugas tidak valid.');
            }

            $newStatus = $action === 'complete' ? 'Selesai' : 'Dibatalkan';
            $stmt = $pdo->prepare(
                "UPDATE followup_tasks
                 SET task_status = ?
                 WHERE id = ? AND task_status = 'Belum selesai'"
            );
            $stmt->execute([$newStatus, $taskId]);

            redirect('followups.php?result=' . ($action === 'complete' ? 'completed' : 'cancelled'));
        }

        throw new RuntimeException('Aksi tidak dikenali.');
    } catch (Throwable $e) {
        if ($e instanceof RuntimeException) {
            $error = $e->getMessage();
        } else {
            error_log('Follow-up error: ' . $e->getMessage());
            $error = 'Operasi gagal. Periksa log server dan struktur database.';
        }
    }
}

$result = (string)($_GET['result'] ?? '');
if ($result === 'added') $message = 'Jadwal follow-up berhasil dibuat.';
if ($result === 'completed') $message = 'Tugas berhasil ditandai selesai.';
if ($result === 'cancelled') $message = 'Tugas berhasil dibatalkan.';

$businesses = $pdo->query(
    'SELECT id, business_name, city FROM businesses ORDER BY business_name ASC'
)->fetchAll();

$filter = (string)($_GET['filter'] ?? 'open');
$allowedFilters = ['open', 'overdue', 'today', 'done', 'all'];
if (!in_array($filter, $allowedFilters, true)) $filter = 'open';

$sql = 'SELECT t.id, t.business_id, t.task_title, t.due_at, t.task_status, t.notes,
               b.business_name, b.city
        FROM followup_tasks t
        INNER JOIN businesses b ON b.id = t.business_id';

if ($filter === 'open') {
    $sql .= " WHERE t.task_status = 'Belum selesai'";
} elseif ($filter === 'overdue') {
    $sql .= " WHERE t.task_status = 'Belum selesai' AND t.due_at < NOW()";
} elseif ($filter === 'today') {
    $sql .= " WHERE t.task_status = 'Belum selesai' AND DATE(t.due_at) = CURDATE()";
} elseif ($filter === 'done') {
    $sql .= " WHERE t.task_status IN ('Selesai', 'Dibatalkan')";
}

$sql .= " ORDER BY
    CASE WHEN t.task_status = 'Belum selesai' AND t.due_at < NOW() THEN 0
         WHEN t.task_status = 'Belum selesai' THEN 1 ELSE 2 END,
    t.due_at ASC LIMIT 500";

$tasks = $pdo->query($sql)->fetchAll();

page_header('Follow-up');
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h3 mb-0">Follow-up prospek</h1>
    <a class="btn btn-outline-secondary" href="leads.php">Kembali ke prospek</a>
</div>

<?php if ($message !== ''): ?>
<div class="alert alert-success"><?= e($message) ?></div>
<?php endif; ?>
<?php if ($error !== ''): ?>
<div class="alert alert-danger"><?= e($error) ?></div>
<?php endif; ?>

<div class="card p-3 mb-4">
    <h2 class="h5">Buat jadwal follow-up</h2>
    <?php if (!$businesses): ?>
        <p class="mb-0">Tambahkan prospek terlebih dahulu sebelum membuat jadwal.</p>
    <?php else: ?>
    <form method="post">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="add">
        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label" for="business_id">Calon klien</label>
                <select class="form-select" id="business_id" name="business_id" required>
                    <option value="">Pilih bisnis</option>
                    <?php foreach ($businesses as $b): ?>
                    <option value="<?= (int)$b['id'] ?>">
                        <?= e($b['business_name']) ?><?= $b['city'] ? ' — ' . e($b['city']) : '' ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="task_title">Judul tugas</label>
                <input class="form-control" id="task_title" name="task_title"
                       maxlength="200" required placeholder="Contoh: Follow-up penawaran jasa">
            </div>
            <div class="col-md-6">
                <label class="form-label" for="due_at">Tanggal dan waktu</label>
                <input class="form-control" type="datetime-local" id="due_at"
                       name="due_at" required>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="notes">Catatan (opsional)</label>
                <input class="form-control" id="notes" name="notes"
                       maxlength="2000" placeholder="Catatan tindak lanjut">
            </div>
            <div class="col-12">
                <button class="btn btn-primary" type="submit">Simpan jadwal</button>
            </div>
        </div>
    </form>
    <?php endif; ?>
</div>

<div class="d-flex flex-wrap gap-2 mb-3">
    <a class="btn btn-sm <?= $filter === 'open' ? 'btn-primary' : 'btn-outline-primary' ?>" href="?filter=open">Belum selesai</a>
    <a class="btn btn-sm <?= $filter === 'overdue' ? 'btn-primary' : 'btn-outline-primary' ?>" href="?filter=overdue">Terlambat</a>
    <a class="btn btn-sm <?= $filter === 'today' ? 'btn-primary' : 'btn-outline-primary' ?>" href="?filter=today">Jatuh tempo hari ini</a>
    <a class="btn btn-sm <?= $filter === 'done' ? 'btn-primary' : 'btn-outline-primary' ?>" href="?filter=done">Selesai/dibatalkan</a>
    <a class="btn btn-sm <?= $filter === 'all' ? 'btn-primary' : 'btn-outline-primary' ?>" href="?filter=all">Semua</a>
</div>

<div class="card p-3">
    <div class="table-responsive">
    <table class="table table-hover align-middle">
        <thead><tr><th>Calon klien</th><th>Tugas</th><th>Jatuh tempo</th><th>Status</th><th>Aksi</th></tr></thead>
        <tbody>
        <?php if (!$tasks): ?>
            <tr><td colspan="5" class="text-muted">Belum ada jadwal pada filter ini.</td></tr>
        <?php endif; ?>
        <?php foreach ($tasks as $t):
            $overdue = $t['task_status'] === 'Belum selesai' && strtotime($t['due_at']) < time();
        ?>
            <tr>
                <td>
                    <a href="lead-view.php?id=<?= (int)$t['business_id'] ?>"><?= e($t['business_name']) ?></a>
                    <div class="small text-muted"><?= e($t['city']) ?></div>
                </td>
                <td>
                    <?= e($t['task_title']) ?>
                    <?php if ($t['notes']): ?><div class="small text-muted"><?= e($t['notes']) ?></div><?php endif; ?>
                </td>
                <td>
                    <?= e(date('d-m-Y H:i', strtotime($t['due_at']))) ?>
                    <?php if ($overdue): ?><div class="text-danger small">Terlambat</div><?php endif; ?>
                </td>
                <td><span class="badge <?= $t['task_status'] === 'Selesai' ? 'text-bg-success' : ($t['task_status'] === 'Dibatalkan' ? 'text-bg-secondary' : ($overdue ? 'text-bg-danger' : 'text-bg-warning')) ?>"><?= e($t['task_status']) ?></span></td>
                <td>
                    <?php if ($t['task_status'] === 'Belum selesai'): ?>
                    <div class="d-flex flex-wrap gap-1">
                        <form method="post">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="action" value="complete">
                            <input type="hidden" name="task_id" value="<?= (int)$t['id'] ?>">
                            <button class="btn btn-sm btn-success" type="submit">Selesai</button>
                        </form>
                        <form method="post" onsubmit="return confirm('Batalkan tugas ini?')">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="action" value="cancel">
                            <input type="hidden" name="task_id" value="<?= (int)$t['id'] ?>">
                            <button class="btn btn-sm btn-outline-danger" type="submit">Batalkan</button>
                        </form>
                    </div>
                    <?php else: ?>—<?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <div class="small text-muted">Menampilkan maksimal 500 tugas.</div>
</div>
<?php page_footer(); ?>