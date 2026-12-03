<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_login();

$city = trim((string)($_GET['city'] ?? ''));
$category = trim((string)($_GET['category'] ?? 'all'));
$radius = (int)($_GET['radius'] ?? 10);
$search = (string)($_GET['search'] ?? '') === '1';
$error = '';
$results = [];
$saved = (string)($_GET['saved'] ?? '') === '1';

$categories = [
    'all' => 'Semua usaha',
    'food' => 'Kuliner dan makanan',
    'retail' => 'Toko dan retail',
    'manufacturing' => 'Produsen dan manufaktur',
    'beauty' => 'Kecantikan dan perawatan',
    'health' => 'Kesehatan',
    'education' => 'Pendidikan',
    'accommodation' => 'Hotel dan penginapan',
    'agriculture' => 'Pertanian dan perkebunan',
    'professional' => 'Jasa dan profesional'
];

function acm_http_json(string $url): array {
    $context = stream_context_create([
        'http' => [
            'method' => 'GET',
            'timeout' => 30,
            'ignore_errors' => true,
            'header' => "User-Agent: ACMClientAcquisition/1.0\r\nAccept: application/json\r\n"
        ]
    ]);

    $body = @file_get_contents($url, false, $context);
    if ($body === false) {
        throw new RuntimeException(
            'Tidak dapat menghubungi sumber data. Periksa koneksi internet dan dukungan HTTPS PHP.'
        );
    }

    $data = json_decode($body, true);
    if (!is_array($data)) {
        throw new RuntimeException('Sumber data mengembalikan respons yang tidak dapat dibaca.');
    }

    return $data;
}

function acm_osm_query(string $category, int $radius, float $lat, float $lon): string {
    $r = $radius * 1000;
    $area = '(around:' . $r . ',' . $lat . ',' . $lon . ')';

    $selectors = [
        'all' => [
            '["name"]'
        ],
        'food' => [
            '["amenity"~"restaurant|cafe|fast_food|food_court|ice_cream"]',
            '["shop"~"bakery|confectionery|deli|beverages"]',
            '["craft"~"bakery|caterer"]'
        ],
        'retail' => [
            '["shop"]'
        ],
        'manufacturing' => [
            '["craft"]',
            '["industrial"]',
            '["man_made"="works"]'
        ],
        'beauty' => [
            '["shop"~"beauty|hairdresser|cosmetics"]',
            '["beauty"]',
            '["amenity"="beauty_salon"]'
        ],
        'health' => [
            '["amenity"~"clinic|dentist|doctors|pharmacy"]'
        ],
        'education' => [
            '["amenity"~"school|college|university|language_school|training"]'
        ],
        'accommodation' => [
            '["tourism"~"hotel|guest_house|hostel|motel|apartment"]'
        ],
        'agriculture' => [
            '["landuse"~"orchard|farmland|plant_nursery"]',
            '["craft"~"agricultural_engines|sawmill"]',
            '["shop"="agrarian"]'
        ],
        'professional' => [
            '["office"]',
            '["craft"~"computer|electronics|photographer|printing|web_design"]'
        ]
    ];

    $parts = [];
    foreach ($selectors[$category] as $selector) {
        $parts[] = 'nwr' . $area . $selector . '["name"];';
    }

    return '[out:json][timeout:25];(' . implode('', $parts) .
        ');out center tags 100;';
}

function acm_tag(array $tags, array $keys): string {
    foreach ($keys as $key) {
        if (isset($tags[$key]) && is_scalar($tags[$key])) {
            $value = trim((string)$tags[$key]);
            if ($value !== '') return $value;
        }
    }
    return '';
}

function acm_distance(float $lat1, float $lon1, float $lat2, float $lon2): float {
    $earth = 6371.0;
    $dLat = deg2rad($lat2 - $lat1);
    $dLon = deg2rad($lon2 - $lon1);
    $a = sin($dLat / 2) ** 2 +
        cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
        sin($dLon / 2) ** 2;
    return $earth * 2 * atan2(sqrt($a), sqrt(max(0, 1 - $a)));
}

function acm_opportunity(array $tags): array {
    $opportunities = [];
    $website = acm_tag($tags, ['website', 'contact:website']);
    $instagram = acm_tag($tags, ['contact:instagram', 'instagram']);
    $phone = acm_tag($tags, ['phone', 'contact:phone']);

    if ($website === '') {
        $opportunities[] = 'Website belum ditemukan pada data OpenStreetMap; verifikasi sebelum menawarkan website.';
    }
    if ($instagram === '') {
        $opportunities[] = 'Instagram belum ditemukan pada data sumber; periksa akun resmi dan kualitas kontennya.';
    }
    if ($phone === '') {
        $opportunities[] = 'Nomor telepon belum tercatat pada data sumber; cari kontak bisnis publik.';
    }

    $kind = strtolower(
        acm_tag($tags, ['shop', 'amenity', 'craft', 'office', 'tourism', 'industrial', 'landuse'])
    );

    $service = 'branding, konten media sosial, dan pemasaran digital sesuai kebutuhan yang terverifikasi';
    if (preg_match('/restaurant|cafe|food|bakery|confectionery|beverages|supermarket|convenience/', $kind)) {
        $service = 'konten produk, katalog digital, dan promosi media sosial';
    } elseif (preg_match('/hotel|guest_house|hostel|motel|attraction/', $kind)) {
        $service = 'konten visual, branding, dan promosi digital';
    } elseif (preg_match('/clinic|dentist|doctors|pharmacy|school|college|university/', $kind)) {
        $service = 'website profil, informasi layanan, dan pengelolaan konten';
    } elseif (preg_match('/craft|industrial|orchard|farmland|plant_nursery/', $kind)) {
        $service = 'katalog produk, video produk, dan branding usaha';
    }

    if (!$opportunities) {
        $opportunities[] = 'Informasi digital cukup tercatat pada data sumber; audit website dan konten secara manual untuk menemukan peluang nyata.';
    }

    return [$opportunities, $service];
}

/* Simpan hanya usaha yang dipilih pengguna ke CRM. */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_lead') {
    try {
        verify_csrf();

        $name = trim((string)($_POST['business_name'] ?? ''));
        $leadCategory = trim((string)($_POST['lead_category'] ?? ''));
        $leadCity = trim((string)($_POST['lead_city'] ?? ''));
        $address = trim((string)($_POST['address'] ?? ''));
        $phone = trim((string)($_POST['phone'] ?? ''));
        $website = trim((string)($_POST['website'] ?? ''));
        $sourceUrl = trim((string)($_POST['source_url'] ?? ''));
        $mapsUrl = trim((string)($_POST['maps_url'] ?? ''));
        $notes = trim((string)($_POST['notes'] ?? ''));

        if ($name === '' || strlen($name) > 200) {
            throw new RuntimeException('Nama usaha tidak valid.');
        }

        foreach (['website' => $website, 'URL sumber' => $sourceUrl, 'Google Maps' => $mapsUrl] as $label => $url) {
            if ($url !== '' && (
                !filter_var($url, FILTER_VALIDATE_URL) ||
                !in_array(strtolower((string)parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true)
            )) {
                throw new RuntimeException('URL ' . $label . ' tidak valid.');
            }
        }

        $pdo->beginTransaction();

        $duplicate = $pdo->prepare(
            "SELECT id FROM businesses
             WHERE LOWER(TRIM(business_name)) = LOWER(TRIM(?))
             AND LOWER(TRIM(COALESCE(city, ''))) = LOWER(TRIM(?))
             LIMIT 1"
        );
        $duplicate->execute([$name, $leadCity]);

        if ($duplicate->fetch()) {
            throw new RuntimeException('Usaha dengan nama dan kota tersebut sudah ada di CRM.');
        }

        $insert = $pdo->prepare(
            "INSERT INTO businesses
             (business_name, category, address, city, phone, website, status, notes)
             VALUES (?, ?, ?, ?, ?, ?, 'Perlu verifikasi', ?)"
        );
        $insert->execute([
            $name,
            $leadCategory ?: null,
            $address ?: null,
            $leadCity ?: null,
            $phone ?: null,
            $website ?: null,
            $notes ?: null
        ]);

        $businessId = (int)$pdo->lastInsertId();
        $source = $pdo->prepare(
            "INSERT INTO lead_sources
             (business_id, source_url, source_type, evidence_notes, checked_at, verified)
             VALUES (?, ?, ?, ?, NOW(), 0)"
        );
        $source->execute([
            $businessId,
            $sourceUrl,
            'OpenStreetMap',
            'Ditemukan melalui pencarian publik. Periksa kembali identitas, kontak, dan peluang layanan sebelum outreach.' .
                ($mapsUrl !== '' ? ' Google Maps: ' . $mapsUrl : '')
        ]);

        $pdo->commit();

        redirect('client-search.php?' . http_build_query([
            'city' => trim((string)($_POST['search_city'] ?? '')),
            'category' => trim((string)($_POST['search_category'] ?? 'all')),
            'radius' => (int)($_POST['search_radius'] ?? 10),
            'saved' => '1'
        ]));
    } catch (Throwable $e) {
        if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error = $e instanceof RuntimeException
            ? $e->getMessage()
            : 'Gagal menyimpan usaha ke CRM. Periksa struktur tabel dan koneksi database.';
    }
}

if ($search && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    if ($city === '') {
        $error = 'Masukkan daerah pencarian terlebih dahulu.';
    } elseif (!isset($categories[$category])) {
        $error = 'Kategori usaha tidak valid.';
    } elseif ($radius < 1 || $radius > 50) {
        $error = 'Radius harus antara 1 sampai 50 km.';
    } else {
        try {
            $geoUrl = 'https://nominatim.openstreetmap.org/search?' .
                http_build_query(['q' => $city, 'format' => 'jsonv2', 'limit' => 1]);
            $geo = acm_http_json($geoUrl);

            if (!$geo || !isset($geo[0]['lat'], $geo[0]['lon'])) {
                throw new RuntimeException('Daerah tidak ditemukan. Coba masukkan nama kecamatan, kota, atau kabupaten yang lebih lengkap.');
            }

            $lat = (float)$geo[0]['lat'];
            $lon = (float)$geo[0]['lon'];
            $query = acm_osm_query($category, $radius, $lat, $lon);

            $response = acm_http_json('https://overpass-api.de/api/interpreter?' .
                http_build_query(['data' => $query]));

            if (!isset($response['elements']) || !is_array($response['elements'])) {
                throw new RuntimeException('Sumber data tidak mengembalikan daftar usaha. Coba lagi nanti.');
            }

            foreach ($response['elements'] as $element) {
                $tags = $element['tags'] ?? [];
                $name = trim((string)($tags['name'] ?? ''));
                if ($name === '') continue;

                $itemLat = isset($element['lat']) ? (float)$element['lat'] :
                    (float)($element['center']['lat'] ?? 0);
                $itemLon = isset($element['lon']) ? (float)$element['lon'] :
                    (float)($element['center']['lon'] ?? 0);

                if (!$itemLat || !$itemLon) continue;

                $distance = acm_distance($lat, $lon, $itemLat, $itemLon);
                if ($distance > $radius) continue;

                $addressParts = array_filter([
                    acm_tag($tags, ['addr:street']),
                    acm_tag($tags, ['addr:housenumber']),
                    acm_tag($tags, ['addr:suburb', 'addr:neighbourhood']),
                    acm_tag($tags, ['addr:city', 'addr:town', 'addr:village']),
                    acm_tag($tags, ['addr:postcode'])
                ]);

                $type = (string)($element['type'] ?? 'node');
                $osmId = (int)($element['id'] ?? 0);
                $sourceUrl = 'https://www.openstreetmap.org/' . rawurlencode($type) . '/' . $osmId;
                $mapsUrl = 'https://www.google.com/maps/search/?api=1&query=' .
                    rawurlencode($name . ' ' . $city) . '&query_place_id=';

                $website = acm_tag($tags, ['website', 'contact:website']);
                if ($website !== '' && !preg_match('~^https?://~i', $website)) {
                    $website = 'https://' . $website;
                }

                [$opportunities, $service] = acm_opportunity($tags);

                $results[] = [
                    'name' => $name,
                    'category' => acm_tag($tags, ['shop', 'amenity', 'craft', 'office', 'tourism', 'industrial', 'landuse']),
                    'address' => implode(', ', $addressParts),
                    'city' => acm_tag($tags, ['addr:city', 'addr:town', 'addr:village']) ?: $city,
                    'phone' => acm_tag($tags, ['phone', 'contact:phone']),
                    'website' => $website,
                    'source_url' => $sourceUrl,
                    'maps_url' => $mapsUrl,
                    'distance' => $distance,
                    'lat' => $itemLat,
                    'lon' => $itemLon,
                    'opportunities' => $opportunities,
                    'service' => $service
                ];
            }

            usort($results, fn($a, $b) => $a['distance'] <=> $b['distance']);
        } catch (Throwable $e) {
            $error = $e instanceof RuntimeException
                ? $e->getMessage()
                : 'Pencarian gagal. Periksa koneksi internet atau coba lagi beberapa saat.';
        }
    }
}

page_header('Cari Klien');
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h3 mb-1">Cari Calon Klien</h1>
        <p class="text-muted mb-0">Temukan usaha lokal, evaluasi peluang, lalu siapkan pesan penawaran ACM.</p>
    </div>
    <a class="btn btn-outline-secondary" href="leads.php">Buka CRM</a>
</div>

<?php if ($saved): ?>
    <div class="alert alert-success">Usaha berhasil disimpan ke CRM. Silakan verifikasi data sebelum menghubungi calon klien.</div>
<?php endif; ?>
<?php if ($error): ?>
    <div class="alert alert-danger"><?= e($error) ?></div>
<?php endif; ?>

<div class="card p-3 mb-4">
    <form method="get" class="row g-3">
        <input type="hidden" name="search" value="1">
        <div class="col-md-5">
            <label class="form-label" for="city">Daerah pencarian</label>
            <input class="form-control" id="city" name="city" required maxlength="200"
                   value="<?= e($city) ?>" placeholder="Contoh: Purwokerto, Banyumas, Jawa Tengah">
        </div>
        <div class="col-md-4">
            <label class="form-label" for="category">Kategori usaha</label>
            <select class="form-select" id="category" name="category">
                <?php foreach ($categories as $key => $label): ?>
                    <option value="<?= e($key) ?>" <?= $category === $key ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label" for="radius">Radius (km)</label>
            <select class="form-select" id="radius" name="radius">
                <?php foreach ([1, 3, 5, 10, 20, 30, 50] as $km): ?>
                    <option value="<?= $km ?>" <?= $radius === $km ? 'selected' : '' ?>><?= $km ?> km</option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-12">
            <button class="btn btn-primary" type="submit">Cari Usaha</button>
            <span class="small text-muted ms-2">Menggunakan data terbuka OpenStreetMap; hasil dapat tidak lengkap.</span>
        </div>
    </form>
</div>

<?php if ($search && !$error): ?>
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3">
        <h2 class="h5 mb-0">Hasil pencarian</h2>
        <span class="text-muted small"><?= count($results) ?> usaha ditemukan dalam radius <?= (int)$radius ?> km</span>
    </div>

    <?php if (!$results): ?>
        <div class="alert alert-info">
            Belum ditemukan usaha yang cocok. Coba kategori Semua usaha, perluas radius, atau gunakan nama daerah yang lebih spesifik.
        </div>
    <?php endif; ?>

    <?php foreach ($results as $r): ?>
        <div class="card p-3 mb-3">
            <div class="d-flex flex-wrap justify-content-between gap-2">
                <div>
                    <h3 class="h5 mb-1"><?= e($r['name']) ?></h3>
                    <div class="small text-muted">
                        <?= e($r['category'] ?: 'Kategori belum tercatat') ?> ·
                        <?= number_format($r['distance'], 1, ',', '.') ?> km dari pusat daerah pencarian
                    </div>
                    <div class="mt-2"><?= e($r['address'] ?: 'Alamat lengkap belum tercatat pada sumber') ?></div>
                    <div class="small mt-1">
                        <?php if ($r['phone']): ?>Telepon: <?= e($r['phone']) ?><?php else: ?>Telepon belum tercatat pada sumber.<?php endif; ?>
                        <?php if ($r['website']): ?> · <a href="<?= e($r['website']) ?>" target="_blank" rel="noopener noreferrer">Website</a><?php endif; ?>
                    </div>
                </div>
                <div class="d-flex flex-wrap align-content-start gap-2">
                    <a class="btn btn-sm btn-outline-primary" href="<?= e($r['maps_url']) ?>" target="_blank" rel="noopener noreferrer">Buka Google Maps</a>
                    <a class="btn btn-sm btn-outline-secondary" href="<?= e($r['source_url']) ?>" target="_blank" rel="noopener noreferrer">Sumber OSM</a>
                </div>
            </div>

            <hr>
            <h4 class="h6">Peluang layanan ACM yang perlu diverifikasi</h4>
            <ul class="small mb-2">
                <?php foreach ($r['opportunities'] as $opportunity): ?>
                    <li><?= e($opportunity) ?></li>
                <?php endforeach; ?>
            </ul>
            <div class="small mb-3"><strong>Layanan yang bisa dipertimbangkan:</strong> <?= e($r['service']) ?>.</div>

            <details class="mb-3">
                <summary class="fw-semibold">Buat template pesan penawaran</summary>
                <div class="mt-3">
                    <label class="form-label">Pesan WhatsApp / Instagram</label>
                    <textarea class="form-control" rows="6" readonly><?= e(
                        "Halo, Kak! Perkenalkan, kami dari PT Algoritma Cipta Media.\n\n" .
                        "Kami menemukan usaha " . $r['name'] .
                        " dan ingin menawarkan diskusi mengenai pengembangan " . $r['service'] .
                        ". Kami ingin memahami kebutuhan promosi usaha Kakak terlebih dahulu agar rekomendasi yang kami berikan sesuai.\n\n" .
                        "Jika berkenan, bolehkah kami berdiskusi singkat? Terima kasih!"
                    ) ?></textarea>
                    <div class="small text-muted mt-1">Sesuaikan pesan setelah memeriksa usaha dan pastikan peluang yang disebutkan memang relevan.</div>
                </div>
            </details>

            <form method="post" class="border-top pt-3">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="save_lead">
                <input type="hidden" name="business_name" value="<?= e($r['name']) ?>">
                <input type="hidden" name="lead_category" value="<?= e($r['category']) ?>">
                <input type="hidden" name="lead_city" value="<?= e($r['city']) ?>">
                <input type="hidden" name="address" value="<?= e($r['address']) ?>">
                <input type="hidden" name="phone" value="<?= e($r['phone']) ?>">
                <input type="hidden" name="website" value="<?= e($r['website']) ?>">
                <input type="hidden" name="source_url" value="<?= e($r['source_url']) ?>">
                <input type="hidden" name="maps_url" value="<?= e($r['maps_url']) ?>">
                <input type="hidden" name="notes" value="<?= e(implode(' ', $r['opportunities']) . ' Layanan yang dapat dipertimbangkan: ' . $r['service']) ?>">
                <input type="hidden" name="search_city" value="<?= e($city) ?>">
                <input type="hidden" name="search_category" value="<?= e($category) ?>">
                <input type="hidden" name="search_radius" value="<?= (int)$radius ?>">
                <button class="btn btn-sm btn-success" type="submit">Simpan usaha ke CRM</button>
            </form>
        </div>
    <?php endforeach; ?>

    <p class="small text-muted">
        Data bersumber dari OpenStreetMap dan kontributor. Hasil pencarian bukan daftar usaha yang dijamin lengkap.
        Verifikasi nama, lokasi, kontak, dan kebutuhan bisnis sebelum melakukan outreach.
    </p>
<?php endif; ?>

<?php page_footer(); ?>