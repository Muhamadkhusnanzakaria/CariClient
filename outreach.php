<?php
require __DIR__ . '/includes/bootstrap.php';
require_login();

$businessId = filter_var($_GET['id'] ?? '', FILTER_VALIDATE_INT);
$channel = (string)($_GET['channel'] ?? 'whatsapp');
$service = (string)($_GET['service'] ?? 'social_media');
$tone = (string)($_GET['tone'] ?? 'professional');

$channels = ['whatsapp', 'instagram', 'email'];
$services = [
    'social_media' => 'pengelolaan media sosial',
    'branding' => 'branding dan pengembangan identitas merek',
    'video' => 'produksi konten video promosi',
    'website' => 'pembuatan dan pengembangan website',
    'marketing' => 'strategi digital marketing',
    'affiliate' => 'strategi affiliate marketing'
];
$tones = ['professional', 'friendly'];

if (!in_array($channel, $channels, true)) $channel = 'whatsapp';
if (!array_key_exists($service, $services)) $service = 'social_media';
if (!in_array($tone, $tones, true)) $tone = 'professional';

$businesses = $pdo->query(
    "SELECT id, business_name, category, city, email, phone, website, instagram_url
     FROM businesses ORDER BY business_name ASC LIMIT 1000"
)->fetchAll();

$selected = null;
foreach ($businesses as $b) {
    if ($businessId && (int)$b['id'] === $businessId) {
        $selected = $b;
        break;
    }
}

$draft = '';
$subject = '';
if ($selected) {
    $name = $selected['business_name'];
    $category = trim((string)$selected['category']);
    $serviceName = $services[$service];
    $greeting = $tone === 'friendly' ? 'Halo, Kak!' : 'Yth. Tim ' . $name . ',';
    $context = $category !== ''
        ? 'Saya melihat ' . $name . ' bergerak di bidang ' . $category . '.'
        : 'Saya menemukan bisnis ' . $name . ' dan tertarik mengenal usahanya lebih lanjut.';

    if ($channel === 'whatsapp') {
        $draft = $greeting . "\n\nPerkenalkan, saya dari PT Algoritma Cipta Media. " .
            $context . "\n\nKami membantu bisnis mengembangkan " . $serviceName .
            ". Apakah berkenan jika saya mengirimkan informasi singkat mengenai layanan yang mungkin relevan untuk bisnis Anda?\n\nTerima kasih.";
    } elseif ($channel === 'instagram') {
        $draft = $greeting . "\n\nPerkenalkan, kami dari PT Algoritma Cipta Media. " .
            $context . " Kami membantu bisnis dalam " . $serviceName .
            ". Apakah boleh kami berbagi beberapa ide yang mungkin cocok untuk bisnis Anda?\n\nTerima kasih!";
    } else {
        $subject = 'Penawaran Kerja Sama ' . $serviceName . ' untuk ' . $name;
        $draft = $greeting . "\n\nPerkenalkan, kami dari PT Algoritma Cipta Media, penyedia layanan digital marketing dan pengembangan konten.\n\n" .
            $context . " Kami ingin menawarkan diskusi singkat mengenai peluang pengembangan bisnis melalui " .
            $serviceName . ".\n\nApabila berkenan, kami dapat mengirimkan informasi layanan dan mendiskusikan kebutuhan yang sesuai. Kami akan menyesuaikan pendekatan berdasarkan kebutuhan bisnis Anda.\n\nTerima kasih atas waktu dan perhatiannya.\n\nHormat kami,\nPT Algoritma Cipta Media";
    }
}

page_header('Template Outreach');
?>
<h1 class="h3 mb-2">Generator template outreach</h1>
<p class="text-muted">Buat draf pendekatan calon klien berdasarkan data CRM. Periksa dan sesuaikan pesan sebelum mengirim.</p>

<div class="card p-3 mb-4">
    <form method="get" class="row g-3">
        <div class="col-md-6">
            <label class="form-label" for="id">Pilih calon klien</label>
            <select class="form-select" name="id" id="id" required>
                <option value="">Pilih bisnis</option>
                <?php foreach ($businesses as $b): ?>
                <option value="<?= (int)$b['id'] ?>" <?= $businessId === (int)$b['id'] ? 'selected' : '' ?>>
                    <?= e($b['business_name']) ?><?= $b['city'] ? ' — ' . e($b['city']) : '' ?>
                </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-6">
            <label class="form-label" for="service">Layanan yang ditawarkan</label>
            <select class="form-select" name="service" id="service">
                <?php foreach ($services as $key => $label): ?>
                <option value="<?= e($key) ?>" <?= $service === $key ? 'selected' : '' ?>><?= e(ucfirst($label)) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-6">
            <label class="form-label" for="channel">Saluran komunikasi</label>
            <select class="form-select" name="channel" id="channel">
                <option value="whatsapp" <?= $channel === 'whatsapp' ? 'selected' : '' ?>>WhatsApp</option>
                <option value="instagram" <?= $channel === 'instagram' ? 'selected' : '' ?>>Instagram DM</option>
                <option value="email" <?= $channel === 'email' ? 'selected' : '' ?>>Email</option>
            </select>
        </div>
        <div class="col-md-6">
            <label class="form-label" for="tone">Gaya bahasa</label>
            <select class="form-select" name="tone" id="tone">
                <option value="professional" <?= $tone === 'professional' ? 'selected' : '' ?>>Profesional</option>
                <option value="friendly" <?= $tone === 'friendly' ? 'selected' : '' ?>>Ramah dan santai</option>
            </select>
        </div>
        <div class="col-12">
            <button class="btn btn-primary" type="submit">Buat draf pesan</button>
        </div>
    </form>
</div>

<?php if ($selected): ?>
<div class="card p-3">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h2 class="h5 mb-0">Draf untuk <?= e($selected['business_name']) ?></h2>
        <a class="btn btn-sm btn-outline-secondary" href="lead-view.php?id=<?= (int)$selected['id'] ?>">Lihat prospek</a>
    </div>
    <?php if ($channel === 'email'): ?>
    <label class="form-label" for="subject">Subjek email</label>
    <div class="input-group mb-3">
        <input class="form-control" id="subject" readonly value="<?= e($subject) ?>">
        <button class="btn btn-outline-secondary" type="button" onclick="copyField('subject')">Salin subjek</button>
    </div>
    <?php endif; ?>
    <label class="form-label" for="draft">Isi pesan</label>
    <textarea class="form-control mb-3" id="draft" rows="12" readonly><?= e($draft) ?></textarea>
    <div class="d-flex flex-wrap gap-2">
        <button class="btn btn-success" type="button" onclick="copyField('draft')">Salin pesan</button>
        <?php if ($channel === 'whatsapp' && $selected['phone']): ?>
        <a class="btn btn-outline-success" href="https://wa.me/<?= e(preg_replace('/\D+/', '', (string)$selected['phone'])) ?>" target="_blank" rel="noopener noreferrer">Buka WhatsApp</a>
        <?php endif; ?>
        <?php if ($channel === 'instagram' && $selected['instagram_url']): ?>
        <a class="btn btn-outline-primary" href="<?= e($selected['instagram_url']) ?>" target="_blank" rel="noopener noreferrer">Buka Instagram</a>
        <?php endif; ?>
        <?php if ($channel === 'email' && $selected['email']): ?>
        <a class="btn btn-outline-primary" href="<?= e('mailto:' . $selected['email'] . '?subject=' . rawurlencode($subject) . '&body=' . rawurlencode($draft)) ?>">Buka email</a>
        <?php endif; ?>
    </div>
    <p class="small text-muted mt-3 mb-0">Pesan belum dikirim otomatis. Periksa nama, relevansi penawaran, kontak, dan gaya bahasa sebelum mengirim.</p>
</div>
<?php else: ?>
<div class="alert alert-info">Pilih calon klien, lalu klik Buat draf pesan. Jika daftar kosong, tambahkan prospek terlebih dahulu.</div>
<?php endif; ?>

<script>
function copyField(id) {
    const field = document.getElementById(id);
    field.focus();
    field.select();
    if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(field.value);
    } else {
        document.execCommand('copy');
    }
}
</script>
<?php page_footer(); ?>