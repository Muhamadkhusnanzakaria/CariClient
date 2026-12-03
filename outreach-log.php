<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_login();

$success = '';
$error = '';

function outreach_enum_values(PDO $pdo, string $column): array {
    $allowed = ['channel', 'interaction_type'];
    if (!in_array($column, $allowed, true)) return [];

    $stmt = $pdo->query("SHOW COLUMNS FROM interactions LIKE " . $pdo->quote($column));
    $info = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$info || stripos($info['Type'], 'enum(') !== 0) return [];

    preg_match_all("/'((?:[^'\\\\]|\\\\.)*)'/", $info['Type'], $matches);
    return $matches[1] ?? [];
}

$channelEnums = outreach_enum_values($pdo, 'channel');
$channelOptions = $channelEnums ?: [
    'WhatsApp', 'Instagram DM', 'Email', 'Telepon', 'Pertemuan'
];

$typeEnums = outreach_enum_values($pdo, 'interaction_type');
$interactionType = 'outreach';
if ($typeEnums) {
    $preferredTypes = ['Pesan dikirim', 'outreach', 'message', 'contact'];
    foreach ($preferredTypes as $preferred) {
        foreach ($typeEnums as $candidate) {
            if (strcasecmp($candidate, $preferred) === 0 ||
                (in_array($preferred, ['outreach', 'message', 'contact'], true) &&
                 stripos($candidate, $preferred) !== false)) {
                $interactionType = $candidate;
                break 2;
            }
        }
    }
    if ($interactionType === 'outreach') {
        $interactionType = $typeEnums[0];
    }
}

try {
    $businesses = $pdo->query(
        "SELECT id, business_name, city FROM businesses ORDER BY business_name ASC"
    )->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $businesses = [];
    $error = 'Gagal mengambil data prospek. Periksa tabel businesses.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verify_csrf();

        $businessId = filter_var($_POST['business_id'] ?? '', FILTER_VALIDATE_INT);
        $channel = trim($_POST['channel'] ?? '');
        $message = trim($_POST['details'] ?? '');
        $nextActionDate = trim($_POST['next_action_date'] ?? '');

        if (!$businessId) throw new RuntimeException('Pilih prospek terlebih dahulu.');
        if (!in_array($channel, $channelOptions, true)) {
            throw new RuntimeException('Channel komunikasi tidak valid.');
        }
        if ($message === '') throw new RuntimeException('Isi pesan yang dikirim wajib diisi.');

        $check = $pdo->prepare('SELECT id FROM businesses WHERE id = ?');
        $check->execute([$businessId]);
        if (!$check->fetch()) throw new RuntimeException('Prospek tidak ditemukan.');

        if ($nextActionDate !== '') {
            $date = DateTime::createFromFormat('Y-m-d', $nextActionDate);
            if (!$date || $date->format('Y-m-d') !== $nextActionDate) {
                throw new RuntimeException('Tanggal follow-up tidak valid.');
            }
        } else {
            $nextActionDate = null;
        }

        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare(
                'INSERT INTO interactions
                 (business_id, channel, interaction_type, interaction_date, details, next_action_date)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $businessId,
                $channel,
                $interactionType,
                date('Y-m-d'),
                $message,
                $nextActionDate
            ]);

            $interactionId = (int) $pdo->lastInsertId();

            if ($nextActionDate !== null) {
                $dueAt = $nextActionDate . ' 09:00:00';
                $taskTitle = 'Follow-up outreach via ' . $channel;
                $taskNotes = 'Tindak lanjut dari catatan outreach #' .
                    $interactionId . '. Catatan outreach: ' . $message;

                $taskStmt = $pdo->prepare(
                    'INSERT INTO followup_tasks
                     (business_id, task_title, due_at, notes)
                     VALUES (?, ?, ?, ?)'
                );
                $taskStmt->execute([
                    $businessId,
                    $taskTitle,
                    $dueAt,
                    $taskNotes
                ]);
            }

            $pdo->commit();

            $success = $nextActionDate !== null
                ? 'Riwayat outreach dan tugas follow-up berhasil disimpan.'
                : 'Aktivitas outreach berhasil dicatat ke riwayat prospek.';
        } catch (Throwable $transactionError) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $transactionError;
        }
    } catch (Throwable $e) {
        $error = $e instanceof RuntimeException
            ? $e->getMessage()
            : 'Gagal menyimpan aktivitas. Periksa struktur tabel interactions.';
    }
}

page_header('Catat Outreach');
?>

<div class="container py-4">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <div>
      <h2 class="mb-1">Catat Outreach</h2>
      <p class="text-muted mb-0">Catat pesan yang benar-benar sudah dikirim.</p>
    </div>
    <a class="btn btn-outline-secondary" href="outreach.php">Kembali ke Outreach</a>
  </div>

  <?php if ($success): ?>
    <div class="alert alert-success"><?= e($success) ?></div>
  <?php endif; ?>

  <?php if ($error): ?>
    <div class="alert alert-danger"><?= e($error) ?></div>
  <?php endif; ?>

  <?php if (!$businesses): ?>
    <div class="alert alert-warning">Belum ada prospek atau data prospek tidak dapat dimuat.</div>
  <?php else: ?>
    <div class="card shadow-sm">
      <div class="card-body">
        <form method="post">
          <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

          <div class="mb-3">
            <label for="business_id" class="form-label">Prospek</label>
            <select class="form-select" id="business_id" name="business_id" required>
              <option value="">Pilih bisnis...</option>
              <?php foreach ($businesses as $business): ?>
                <option value="<?= (int)$business['id'] ?>"
                  <?= (string)($_POST['business_id'] ?? '') === (string)$business['id'] ? 'selected' : '' ?>>
                  <?= e($business['business_name']) ?><?= $business['city'] ? ' — ' . e($business['city']) : '' ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="mb-3">
            <label for="channel" class="form-label">Channel komunikasi</label>
            <select class="form-select" id="channel" name="channel" required>
              <?php foreach ($channelOptions as $option): ?>
                <option value="<?= e($option) ?>"
                  <?= ($_POST['channel'] ?? '') === $option ? 'selected' : '' ?>>
                  <?= e(ucwords(str_replace('_', ' ', $option))) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="mb-3">
            <label for="details" class="form-label">Isi pesan yang dikirim</label>
            <textarea class="form-control" id="details" name="details" rows="6"
              maxlength="10000" required
              placeholder="Tempelkan pesan yang benar-benar sudah dikirim..."><?= e($_POST['details'] ?? '') ?></textarea>
            <div class="form-text">Simpan isi pesan agar riwayat komunikasi mudah ditinjau.</div>
          </div>

          <div class="mb-3">
            <label for="next_action_date" class="form-label">Tanggal follow-up (opsional)</label>
            <input class="form-control" type="date" id="next_action_date"
              name="next_action_date"
              value="<?= e($_POST['next_action_date'] ?? '') ?>">
          </div>

          <button class="btn btn-primary" type="submit">Simpan Riwayat Outreach</button>
        </form>
      </div>
    </div>
  <?php endif; ?>
</div>

<?php page_footer(); ?>