<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_login();

$q = trim($_GET['q'] ?? '');
$channel = trim($_GET['channel'] ?? '');
$error = '';
$rows = [];
$channels = [];

try {
    $channels = $pdo->query(
        "SELECT DISTINCT channel FROM interactions
         WHERE channel IS NOT NULL AND channel <> ''
         ORDER BY channel"
    )->fetchAll(PDO::FETCH_COLUMN);

    $sql = "SELECT i.id, i.business_id, i.channel, i.interaction_type,
                   i.interaction_date, i.details, i.next_action_date,
                   b.business_name, b.city
            FROM interactions i
            LEFT JOIN businesses b ON b.id = i.business_id
            WHERE 1=1";
    $params = [];

    if ($q !== '') {
        $sql .= " AND (b.business_name LIKE ? OR i.details LIKE ?)";
        $params[] = '%' . $q . '%';
        $params[] = '%' . $q . '%';
    }

    if ($channel !== '') {
        $sql .= " AND i.channel = ?";
        $params[] = $channel;
    }

    $sql .= " ORDER BY i.interaction_date DESC, i.id DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $error = 'Data riwayat tidak dapat dimuat. Pastikan struktur tabel interactions sesuai dengan aplikasi.';
}

page_header('Riwayat Outreach');
?>

<div class="container py-4">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
      <h2 class="mb-1">Riwayat Outreach</h2>
      <p class="text-muted mb-0">Catatan komunikasi dengan calon klien ACM.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
      <a class="btn btn-outline-secondary" href="outreach.php">Buat Draft Pesan</a>
      <a class="btn btn-primary" href="outreach-log.php">Catat Outreach</a>
    </div>
  </div>

  <?php if ($error): ?>
    <div class="alert alert-danger"><?= e($error) ?></div>
  <?php else: ?>
    <div class="card mb-3">
      <div class="card-body">
        <form method="get" class="row g-2">
          <div class="col-md-6">
            <label for="q" class="form-label">Cari bisnis atau isi pesan</label>
            <input class="form-control" id="q" name="q"
              value="<?= e($q) ?>" placeholder="Contoh: Toko Jamu">
          </div>
          <div class="col-md-4">
            <label for="channel" class="form-label">Channel</label>
            <select class="form-select" id="channel" name="channel">
              <option value="">Semua channel</option>
              <?php foreach ($channels as $c): ?>
                <option value="<?= e($c) ?>" <?= $channel === $c ? 'selected' : '' ?>>
                  <?= e($c) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-2 d-flex align-items-end gap-2">
            <button class="btn btn-primary" type="submit">Cari</button>
            <a class="btn btn-outline-secondary" href="outreach-history.php">Reset</a>
          </div>
        </form>
      </div>
    </div>

    <p class="text-muted">Jumlah catatan ditemukan: <?= count($rows) ?></p>

    <?php if (!$rows): ?>
      <div class="alert alert-info">Belum ada catatan yang sesuai dengan pencarian.</div>
    <?php else: ?>
      <div class="d-flex flex-column gap-3">
        <?php foreach ($rows as $row): ?>
          <div class="card shadow-sm">
            <div class="card-body">
              <div class="d-flex flex-wrap justify-content-between gap-2 mb-2">
                <div>
                  <h5 class="mb-1"><?= e($row['business_name'] ?: 'Prospek tidak ditemukan') ?></h5>
                  <div class="text-muted small">
                    <?= e($row['city'] ?? '') ?>
                    <?= !empty($row['city']) ? ' · ' : '' ?>
                    <?= e($row['channel'] ?? '-') ?>
                  </div>
                </div>
                <div class="text-md-end">
                  <span class="badge text-bg-secondary"><?= e($row['interaction_type'] ?? '-') ?></span>
                  <div class="small text-muted mt-1">
                    <?= e($row['interaction_date'] ?? '-') ?>
                  </div>
                </div>
              </div>

              <div class="border rounded p-3 mb-2" style="white-space: pre-wrap; overflow-wrap: anywhere;"><?= e($row['details'] ?? '') ?></div>

              <div class="small">
                <strong>Jadwal follow-up:</strong>
                <?= e($row['next_action_date'] ?: 'Belum dijadwalkan') ?>
              </div>

              <div class="mt-3">
                <a class="btn btn-sm btn-outline-primary"
                  href="lead-view.php?id=<?= (int)$row['business_id'] ?>">
                  Lihat Prospek
                </a>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  <?php endif; ?>
</div>

<?php page_footer(); ?>