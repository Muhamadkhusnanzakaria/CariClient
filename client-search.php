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
    'herbal_manufacturer' => 'Produsen Jamu Tradisional',
    'education' => 'Pendidikan',
    'accommodation' => 'Hotel dan penginapan',
    'agriculture' => 'Pertanian dan perkebunan',
    'professional' => 'Jasa dan profesional'
];

function acm_http_json(string $url): array {
    if (!function_exists('curl_init')) {
        throw new RuntimeException('Ekstensi PHP cURL belum tersedia.');
    }

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_TIMEOUT => 25,
        CURLOPT_USERAGENT => 'ACMClientAcquisition/1.0',
        CURLOPT_HTTPHEADER => ['Accept: application/json'],
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2
    ]);

    $body = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $errno = curl_errno($ch);
    $curlError = curl_error($ch);
    curl_close($ch);

    if ($body === false || $errno !== 0) {
        throw new RuntimeException(
            'Koneksi sumber data gagal (cURL ' . $errno . '): ' .
            ($curlError !== '' ? $curlError : 'Tidak ada respons.')
        );
    }

    if ($status < 200 || $status >= 300) {
        throw new RuntimeException(
            'Sumber data sedang tidak tersedia (HTTP ' . $status . ').'
        );
    }

    $data = json_decode($body, true);
    if (!is_array($data)) {
        throw new RuntimeException(
            'Respons sumber data bukan JSON yang valid.'
        );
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
        'herbal_manufacturer' => [
            '["industrial"]',
            '["man_made"="works"]',
            '["craft"~"food|brewery|distillery"]',
            '["name"~"jamu|herbal|produsen jamu|pabrik jamu|industri jamu|obat tradisional|minuman herbal|ekstrak herbal",i]'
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
    $facebook = acm_tag($tags, ['contact:facebook', 'facebook']);
    $phone = acm_tag($tags, ['phone', 'contact:phone']);
    $hours = acm_tag($tags, ['opening_hours']);
    $description = acm_tag($tags, ['description', 'note']);
    $cuisine = acm_tag($tags, ['cuisine']);
    $delivery = acm_tag($tags, ['delivery']);
    $takeaway = acm_tag($tags, ['takeaway']);
    $payment = acm_tag($tags, ['payment:cash', 'payment:cards', 'payment:qris']);
    $kind = strtolower(acm_tag(
        $tags,
        ['shop', 'amenity', 'craft', 'office', 'tourism', 'industrial', 'landuse']
    ));

    $food = preg_match(
        '/restaurant|cafe|fast_food|food_court|bakery|confectionery|beverages|deli/',
        $kind
    );
    $stay = preg_match('/hotel|guest_house|hostel|motel|apartment/', $kind);
    $professional = preg_match('/office|computer|web_design|photographer|printing/', $kind);
    $maker = preg_match('/craft|industrial|orchard|farmland|plant_nursery|works/', $kind);
    $healthEducation = preg_match('/clinic|dentist|doctors|pharmacy|school|college|university/', $kind);

    if ($website === '') {
        $opportunities[] =
            'Website belum tercatat di OpenStreetMap. Verifikasi keberadaan website sebelum menawarkan pembuatan website.';
    } else {
        $opportunities[] =
            'Website tercatat pada sumber. Periksa kecepatan, tampilan ponsel, informasi produk, dan kemudahan kontak sebelum merekomendasikan perbaikan.';
    }

    if ($instagram === '' && $facebook === '') {
        $opportunities[] =
            'Akun Instagram/Facebook belum tercatat pada sumber. Cari akun resmi terlebih dahulu sebelum menawarkan pengelolaan media sosial.';
    } else {
        $opportunities[] =
            'Setidaknya satu akun media sosial tercatat. Audit konsistensi konten, identitas merek, dan ajakan menghubungi usaha sebelum menawarkan layanan.';
    }

    if ($description === '') {
        $opportunities[] =
            'Deskripsi usaha belum tercatat pada sumber. Informasi produk, keunggulan, dan target pelanggan perlu diverifikasi.';
    }

    if ($food) {
        $service = 'konten foto/video produk, katalog digital, dan promosi media sosial';
        if ($cuisine !== '') {
            $opportunities[] = 'Jenis kuliner yang tercatat: ' . $cuisine . '. Ini dapat menjadi bahan untuk ide konten menu yang spesifik.';
        }
        if ($delivery === '' && $takeaway === '') {
            $opportunities[] =
                'Informasi layanan pesan antar/bawa pulang belum tercatat. Konfirmasi layanan yang tersedia sebelum membuat materi promosi.';
        }
        if ($hours === '') {
            $opportunities[] =
                'Jam operasional belum tercatat. Informasi ini dapat membantu calon pelanggan jika dikonfirmasi dan ditampilkan secara digital.';
        }
    } elseif ($stay) {
        $service = 'foto/video fasilitas, website profil, dan promosi digital';
        if ($hours === '') {
            $opportunities[] =
                'Informasi waktu layanan/check-in belum tercatat. Verifikasi informasi penting bagi calon tamu.';
        }
    } elseif ($maker) {
        $service = 'katalog produk, video proses/produk, dan branding usaha';
        $opportunities[] =
            'Materi visual produk, proses produksi, variasi, dan informasi pemesanan dapat dievaluasi sebagai bahan katalog atau video setelah dikonfirmasi.';
    } elseif ($healthEducation) {
        $service = 'website profil, konten informatif, dan penyajian informasi layanan';
        $opportunities[] =
            'Kejelasan layanan, jadwal, lokasi, dan informasi resmi dapat dievaluasi untuk memudahkan masyarakat menemukan informasi.';
    } elseif ($professional) {
        $service = 'website portofolio, branding, dan konten media sosial';
        $opportunities[] =
            'Portofolio, contoh hasil kerja, dan cara meminta penawaran dapat diperiksa untuk menemukan peluang perbaikan komunikasi digital.';
    } else {
        $service = 'branding, konten media sosial, website, dan pemasaran digital sesuai kebutuhan yang terverifikasi';
        $opportunities[] =
            'Tinjau cara usaha menampilkan produk/jasa, keunggulan, dan kontak pemesanan untuk menemukan peluang yang benar-benar relevan.';
    }

    if ($phone === '') {
        $opportunities[] =
            'Nomor telepon belum tercatat pada sumber. Cari kontak bisnis publik sebelum melakukan outreach.';
    }

    if ($payment === '' && $food) {
        $opportunities[] =
            'Metode pembayaran belum tercatat pada sumber. Konfirmasi dahulu; jangan menganggap usaha belum menerima pembayaran digital.';
    }

    return [$opportunities, $service];
}

function acm_message(array $business): string {
    $name = trim((string)($business['name'] ?? 'usaha ini'));
    $category = strtolower(trim((string)($business['category'] ?? '')));
    $service = trim((string)($business['service'] ?? 'pemasaran digital'));
    $kind = 'usaha';

    if (preg_match('/restaurant|cafe|fast_food|food_court|bakery|confectionery|beverages|deli/', $category)) {
        $kind = 'usaha kuliner';
    } elseif (preg_match('/hotel|guest_house|hostel|motel|apartment/', $category)) {
        $kind = 'usaha akomodasi';
    } elseif (preg_match('/clinic|dentist|doctors|pharmacy|school|college|university/', $category)) {
        $kind = 'usaha layanan';
    } elseif (preg_match('/craft|industrial|orchard|farmland|plant_nursery|works/', $category)) {
        $kind = 'usaha produk/produksi';
    } elseif (preg_match('/shop|supermarket|convenience/', $category)) {
        $kind = 'usaha retail';
    }

    return "Halo, Kak! Perkenalkan, kami dari PT Algoritma Cipta Media.\n\n" .
        "Kami sedang mengenal pelaku usaha lokal dan menemukan " . $name .
        ", yang tampaknya bergerak di bidang " . $kind . ".\n\n" .
        "Kami ingin menawarkan diskusi mengenai " . $service .
        ". Kami ingin memahami kebutuhan dan cara promosi yang saat ini digunakan terlebih dahulu agar saran kami benar-benar sesuai.\n\n" .
        "Apakah Kakak berkenan jika kami berdiskusi singkat? Terima kasih!";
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
            $photonTerms = [
    'all' => ['restaurant', 'shop', 'office', 'school', 'hotel'],
    'food' => ['restaurant', 'cafe', 'bakery'],
    'retail' => ['shop', 'supermarket', 'convenience store'],
    'manufacturing' => ['factory', 'manufacturer', 'workshop'],
    'beauty' => ['beauty salon', 'hairdresser', 'cosmetics'],
    'health' => ['clinic', 'pharmacy', 'dentist'],
    'herbal_manufacturer' => ['jamu', 'herbal medicine', 'herbal products'],
    'education' => ['school', 'college', 'university'],
    'accommodation' => ['hotel', 'guest house', 'hostel'],
    'agriculture' => ['farm', 'agriculture', 'plant nursery'],
    'professional' => ['office', 'printing', 'computer services']
];

$terms = $photonTerms[$category] ?? $photonTerms['all'];
$photon = ['features' => []];
$seenPhoton = [];

foreach ($terms as $term) {
    $photonUrl = 'https://photon.komoot.io/api/?' . http_build_query([
        'q' => $term . ' ' . $city . ' Indonesia',
        'limit' => 20,
        'lat' => $lat,
        'lon' => $lon,
        'lang' => 'en'
    ]);

    $part = acm_http_json($photonUrl);

    if (!isset($part['features']) || !is_array($part['features'])) {
        continue;
    }

    foreach ($part['features'] as $candidate) {
        $props = $candidate['properties'] ?? [];

        // Hanya tampilkan objek yang memiliki kategori usaha yang relevan.
        // Nama kota, kecamatan, desa, jalan, dan wilayah bukan calon klien.
        $osmKey = strtolower(trim((string)($props['osm_key'] ?? '')));
        $osmValue = strtolower(trim((string)($props['osm_value'] ?? '')));

        $businessKeys = [
            'shop', 'amenity', 'office', 'craft', 'tourism',
            'healthcare', 'leisure', 'industrial', 'landuse',
            'man_made', 'club', 'sport'
        ];

        if (!in_array($osmKey, $businessKeys, true)) {
            continue;
        }

        $coords = $candidate['geometry']['coordinates'] ?? [];
        if (!isset($coords[0], $coords[1])) {
            continue;
        }

        $candidateName = trim((string)($props['name'] ?? ''));
        if ($candidateName === '') {
            continue;
        }

        $osmType = (string)($props['osm_type'] ?? '');
        $osmId = (string)($props['osm_id'] ?? '');

        if ($osmType !== '' && $osmId !== '') {
            $dedupeKey = $osmType . ':' . $osmId;
        } else {
            $dedupeKey = strtolower($candidateName) . ':' .
                round((float)$coords[0], 5) . ':' .
                round((float)$coords[1], 5);
        }

        if (isset($seenPhoton[$dedupeKey])) {
            continue;
        }

        $seenPhoton[$dedupeKey] = true;
        $photon['features'][] = $candidate;
    }
}
foreach ($photon['features'] as $feature) {
    $properties = $feature['properties'] ?? [];
    $coordinates = $feature['geometry']['coordinates'] ?? [];

    if (!isset($coordinates[0], $coordinates[1])) {
        continue;
    }

    $tags = [];
    $osmKey = trim((string)($properties['osm_key'] ?? ''));
    $osmValue = trim((string)($properties['osm_value'] ?? ''));

    if ($osmKey !== '' && $osmValue !== '') {
        $tags[$osmKey] = $osmValue;
    }

    $name = trim((string)($properties['name'] ?? ''));
    if ($name !== '') {
        $tags['name'] = $name;
    }

    foreach ([
        'street' => 'addr:street',
        'housenumber' => 'addr:housenumber',
        'postcode' => 'addr:postcode',
        'city' => 'addr:city',
        'district' => 'addr:suburb',
        'website' => 'website',
        'phone' => 'phone',
        'opening_hours' => 'opening_hours'
    ] as $property => $tagName) {
        if (isset($properties[$property]) && is_scalar($properties[$property])) {
            $value = trim((string)$properties[$property]);
            if ($value !== '') {
                $tags[$tagName] = $value;
            }
        }
    }

    $osmType = strtoupper((string)($properties['osm_type'] ?? 'N'));
    $elementType = ['N' => 'node', 'W' => 'way', 'R' => 'relation'][$osmType] ?? 'node';

    $response['elements'][] = [
        'type' => $elementType,
        'id' => (int)($properties['osm_id'] ?? 0),
        'lat' => (float)$coordinates[1],
        'lon' => (float)$coordinates[0],
        'tags' => $tags
    ];
}

if (!is_array($response['elements'])) {
    throw new RuntimeException('Hasil pencarian tempat tidak valid.');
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
    <section class="mb-4">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
            <div>
                <h2 class="h5 mb-1">Calon klien yang ditemukan</h2>
                <p class="text-muted mb-0">
                    Kategori <strong><?= e($categories[$category] ?? $category) ?></strong>
                    di <strong><?= e($city) ?></strong>,
                    radius <?= (int)$radius ?> km.
                </p>
            </div>
            <span class="badge text-bg-primary">
                <?= count($results) ?> kandidat
            </span>
        </div>

        <p class="small text-muted">
            Kandidat diperoleh dari Photon/OpenStreetMap. Data kontak yang tidak tersedia
            tidak berarti usaha tersebut tidak memilikinya. Verifikasi informasi sebelum menghubungi calon klien.
        </p>

        <?php if (empty($results)): ?>
            <div class="alert alert-info">
                Belum ada kandidat yang cocok dari sumber data. Coba lokasi atau kategori lain.
                Hasil kosong tidak berarti tidak ada usaha di wilayah tersebut.
            </div>
        <?php else: ?>
            <div class="row g-3">
                <?php foreach ($results as $result): ?>
                    <?php
                    $opportunities = $result['opportunities'] ?? [];
                    $message = acm_message($result);
                    $businessName = trim((string)($result['name'] ?? ''));
                    $resultCategory = trim((string)($result['category'] ?? ''));
                    $resultCity = trim((string)($result['city'] ?? $city));
                    $resultAddress = trim((string)($result['address'] ?? ''));
                    $resultPhone = trim((string)($result['phone'] ?? ''));
                    $resultWebsite = trim((string)($result['website'] ?? ''));
                    $resultSource = trim((string)($result['source_url'] ?? ''));
                    $resultMaps = trim((string)($result['maps_url'] ?? ''));
                    $resultNotes = "Analisis peluang ACM:\n- " .
                        implode("\n- ", $opportunities) .
                        "\nLayanan yang dapat ditawarkan: " .
                        (string)($result['service'] ?? 'pemasaran digital') .
                        "\n\nPesan penawaran yang disiapkan:\n" . $message;
                    ?>
                    <div class="col-12">
                        <article class="card h-100">
                            <div class="card-body">
                                <div class="d-flex flex-wrap justify-content-between gap-2">
                                    <div>
                                        <h3 class="h5 mb-1"><?= e($businessName) ?></h3>
                                        <div class="text-muted small">
                                            <?= e($resultCategory !== '' ? $resultCategory : ($categories[$category] ?? $category)) ?>
                                            · <?= e($resultCity) ?>
                                            · <?= number_format((float)($result['distance'] ?? 0), 2, ',', '.') ?> km
                                        </div>
                                    </div>
                                    <?php if ($resultMaps !== ''): ?>
                                        <a class="btn btn-sm btn-outline-primary"
                                           href="<?= e($resultMaps) ?>"
                                           target="_blank" rel="noopener noreferrer">
                                            Lihat di Google Maps
                                        </a>
                                    <?php endif; ?>
                                </div>

                                <?php if ($resultAddress !== ''): ?>
                                    <p class="small mt-2 mb-1">
                                        <strong>Alamat:</strong> <?= e($resultAddress) ?>
                                    </p>
                                <?php endif; ?>

                                <div class="row g-2 mt-2">
                                    <div class="col-md-6">
                                        <div class="border rounded p-3 h-100">
                                            <h4 class="h6">Peluang ACM</h4>
                                            <?php if (!empty($opportunities)): ?>
                                                <ul class="small mb-2">
                                                    <?php foreach ($opportunities as $opportunity): ?>
                                                        <li><?= e($opportunity) ?></li>
                                                    <?php endforeach; ?>
                                                </ul>
                                            <?php else: ?>
                                                <p class="small text-muted mb-2">
                                                    Belum ada cukup informasi untuk mengidentifikasi peluang spesifik.
                                                </p>
                                            <?php endif; ?>
                                            <p class="small mb-0">
                                                <strong>Layanan yang relevan:</strong>
                                                <?= e((string)($result['service'] ?? 'Pemasaran digital')) ?>
                                            </p>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="border rounded p-3 h-100">
                                            <h4 class="h6">Pesan penawaran</h4>
                                            <textarea class="form-control form-control-sm"
                                                      rows="6" readonly><?= e($message) ?></textarea>
                                            <p class="small text-muted mt-2 mb-0">
                                                Tinjau dan sesuaikan pesan sebelum menghubungi usaha.
                                            </p>
                                        </div>
                                    </div>
                                </div>

                                <form method="post" class="mt-3">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="action" value="save_lead">
                                    <input type="hidden" name="search_city" value="<?= e($city) ?>">
                                    <input type="hidden" name="search_category" value="<?= e($category) ?>">
                                    <input type="hidden" name="search_radius" value="<?= (int)$radius ?>">
                                    <input type="hidden" name="business_name" value="<?= e($businessName) ?>">
                                    <input type="hidden" name="lead_category"
                                           value="<?= e($categories[$category] ?? $resultCategory) ?>">
                                    <input type="hidden" name="lead_city" value="<?= e($resultCity) ?>">
                                    <input type="hidden" name="address" value="<?= e($resultAddress) ?>">
                                    <input type="hidden" name="phone" value="<?= e($resultPhone) ?>">
                                    <input type="hidden" name="website" value="<?= e($resultWebsite) ?>">
                                    <input type="hidden" name="source_url" value="<?= e($resultSource !== '' ? $resultSource : $resultMaps) ?>">
                                    <input type="hidden" name="maps_url" value="<?= e($resultMaps) ?>">
                                    <input type="hidden" name="notes" value="<?= e($resultNotes) ?>">

                                    <button class="btn btn-success" type="submit">
                                        Simpan calon klien ke CRM
                                    </button>
                                </form>
                            </div>
                        </article>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
<?php endif; ?>
<?php page_footer(); ?>