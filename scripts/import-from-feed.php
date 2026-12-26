<?php
/**
 * Импорт объектов из XML-фидов (формат Яндекс Недвижимости) в data/*.json.
 *
 *   php scripts/import-from-feed.php                      — три фида по адресам ниже
 *   php scripts/import-from-feed.php a.xml b.xml c.xml    — локальные копии или другие адреса
 *   php scripts/import-from-feed.php --no-photos ...      — без скачивания фото
 *
 * Если хотя бы один фид не прочитан, ничего не меняется.
 */
declare(strict_types=1);

const FEEDS = [
    'http://cdn.otys.ru/xml/uy/b22bbc20185e1e3a617971ef7a144bb7.xml',
    'http://cdn.otys.ru/xml/uy/4cbcc51a64cc10abd6ff3dbb27013978.xml',
    'http://cdn.otys.ru/xml/uy/4570fce14936d8b0fdb2d4f86cde33f3.xml',
];
const CATALOGS = ['kvartiry', 'doma', 'uchastki', 'kommercheskaya', 'komnaty', 'arenda-kvartiry', 'arenda-kommercheskaya', 'garazhi'];
const MAX_PHOTO_BYTES = 20_000_000;
const MAX_SIDE = 1280;
// в CRM одного сотрудника записывают по-разному: имя берём по номеру телефона
const STAFF = [
    '79217268530' => ['Андрей Приемышев', '+7 921 726-85-30'],
    '79114000580' => ['Владимир Филатов', '+7 911 400-05-80'],
    '79217260226' => ['Виталий Станиславский', '+7 921 726-02-26'],
];

if (PHP_SAPI !== 'cli') {
    exit("Запускается только из командной строки.\n");
}

$root = dirname(__DIR__);
$args = array_slice($argv, 1);
$withPhotos = !in_array('--no-photos', $args, true);
$sources = array_values(array_filter($args, fn($a) => $a !== '--no-photos')) ?: FEEDS;

function fail(string $message): never
{
    fwrite(STDERR, "ОШИБКА: $message\n");
    exit(1);
}

function fetch(string $source, int $limit): ?string
{
    if (!preg_match('~^https?://~i', $source)) {
        return is_file($source) ? (file_get_contents($source) ?: null) : null;
    }
    for ($try = 1; $try <= 3; $try++) {
        $body = '';
        $curl = curl_init($source);
        curl_setopt_array($curl, [
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_CONNECTTIMEOUT => 20,
            CURLOPT_TIMEOUT => 90,
            CURLOPT_WRITEFUNCTION => function ($c, string $chunk) use (&$body, $limit): int {
                $body .= $chunk;
                return strlen($body) > $limit ? 0 : strlen($chunk);
            },
        ]);
        $ok = curl_exec($curl);
        $code = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);
        if ($ok && $code === 200) {
            return $body;
        }
        sleep($try);
    }
    return null;
}

/** Текст вложенного узла по пути вида "price/value" */
function text(SimpleXMLElement $node, string $path): string
{
    foreach (explode('/', $path) as $name) {
        if (!isset($node->{$name}[0])) {
            return '';
        }
        $node = $node->{$name}[0];
    }
    return trim((string) $node);
}

function number(string $value): ?float
{
    $value = str_replace([' ', "\u{00A0}", ','], ['', '', '.'], $value);
    return is_numeric($value) && (float) $value > 0 ? (float) $value : null;
}

/** В какой каталог попадает объект; null — ни в один из восьми */
function catalogFor(string $type, string $category, string $commercialType): ?string
{
    $rent = (bool) preg_match('~аренда|rent~u', $type);
    if (preg_match('~гараж|паркинг|машино-?мест|garage|parking~u', $category)) {
        return $rent ? null : 'garazhi';
    }
    if ($commercialType !== '' || preg_match('~коммерч|commercial~u', $category)) {
        return $rent ? 'arenda-kommercheskaya' : 'kommercheskaya';
    }
    if (preg_match('~комнат|^room~u', $category)) {
        return $rent ? null : 'komnaty';
    }
    if (preg_match('~квартир|^flat|apartment|студи~u', $category)) {
        return $rent ? 'arenda-kvartiry' : 'kvartiry';
    }
    if (preg_match('~дом|коттедж|таунхаус|дач|дуплекс|house|cottage|townhouse~u', $category)) {
        return $rent ? null : 'doma';
    }
    if (preg_match('~участ|^lot|land~u', $category)) {
        return $rent ? null : 'uchastki';
    }
    return null;
}

/** Текст описания без разметки */
function description(string $raw): string
{
    $plain = strip_tags(html_entity_decode($raw));
    return trim(preg_replace(['~[ \t]+~', '~[ \t]+\n~', '~\n{3,}~'], [' ', "\n", "\n\n"], str_replace("\r", '', $plain)));
}

function parseOffer(SimpleXMLElement $offer): array
{
    $id = preg_replace('~[^A-Za-z0-9_-]~', '-', trim((string) ($offer->attributes()['internal-id'] ?? '')));
    $lower = fn(string $path) => mb_strtolower(text($offer, $path));
    $category = $lower('category');
    $catalog = catalogFor($lower('type'), $category, $lower('commercial-type'));

    $state = $lower('deal-status') . ' ' . $lower('status');
    $status = preg_match('~\bsold\b|продан~u', $state) ? 'sold'
        : (preg_match('~\brented\b|сдан[оа]?(?![а-я])~u', $state) ? 'rented' : 'active');

    // Номер квартиры и ссылка на объявление намеренно не сохраняются
    $street = trim(preg_replace('~,?\s*(кв\.?|квартира)\s*\d+\w?~iu', '', text($offer, 'location/address')));
    $address = implode(', ', array_filter(array_unique([
        text($offer, 'location/locality-name'),
        text($offer, 'location/sub-locality-name'),
        $street,
    ])));
    $address = preg_replace('~(территория )?садовое некоммерческое товарищество~iu', 'СНТ', $address);
    $district = text($offer, 'location/sub-locality-name')
        ?: (text($offer, 'location/district') ?: text($offer, 'location/locality-name'));

    $price = number(text($offer, 'price/value'));
    $period = $lower('price/period');
    $area = number(text($offer, 'area/value'));
    $lot = number(text($offer, 'lot-area/value'));
    $lotUnit = $lower('lot-area/unit') ?: 'сотка';
    $lotLabel = preg_match('~га|hectare~u', $lotUnit) ? 'га' : (preg_match('~м|m~u', $lotUnit) ? 'м²' : 'сот.');
    $rooms = (int) text($offer, 'rooms');
    $floor = (int) text($offer, 'floor');
    $floors = (int) text($offer, 'floors-total');
    $num = fn(float $v) => rtrim(rtrim(number_format($v, 1, ',', ' '), '0'), ',');

    $params = [];
    if ($area) $params[] = $num($area) . ' м²';
    if ($lot) $params[] = 'участок ' . $num($lot) . ' ' . $lotLabel;
    if ($floor && $catalog !== 'uchastki' && $catalog !== 'doma') $params[] = $floor . ($floors ? "/$floors" : '') . ' этаж';
    if ($floors && $catalog === 'doma') $params[] = "этажей: $floors";
    if ($t = text($offer, 'building-type')) $params[] = $t;
    if ($t = text($offer, 'lot-type')) $params[] = $t;
    if ($catalog === 'garazhi') {
        if ($t = text($offer, 'garage-name')) $params[] = (text($offer, 'garage-type') === 'garage' ? 'ГСК ' : '') . "«{$t}»";
        if (text($offer, 'cellar') === '1') $params[] = 'подвал';
        if (text($offer, 'electricity-supply') === '1') $params[] = 'электричество';
    }

    $subject = match (true) {
        str_ends_with((string) $catalog, 'kvartiry') => $rooms ? "$rooms-комнатная квартира" : 'Квартира',
        str_ends_with((string) $catalog, 'kommercheskaya') => 'Коммерческое помещение',
        $catalog === 'komnaty' => 'Комната',
        $catalog === 'uchastki' => 'Земельный участок',
        default => mb_strtoupper(mb_substr($category, 0, 1)) . mb_substr($category, 1),
    };
    $size = $catalog === 'uchastki' ? ($lot ? $num($lot) . ' ' . $lotLabel : '') : ($area ? $num($area) . ' м²' : '');

    // Контакты частного собственника не публикуем: только агенты и агентства
    $agent = null;
    if (!preg_match('~owner|собственник|хозяин~u', $lower('sales-agent/category'))) {
        $phone = text($offer, 'sales-agent/phone');
        if ($phone !== '') {
            [$name, $phone] = STAFF[preg_replace('~\D~', '', $phone)] ?? [text($offer, 'sales-agent/name'), $phone];
            $agent = ['name' => $name, 'phone' => $phone, 'email' => text($offer, 'sales-agent/email')];
        }
    }

    $images = [];
    foreach ($offer->image as $image) {
        $url = trim((string) $image);
        if (preg_match('~^https?://~i', $url)) {
            $images[] = $url;
        }
    }

    return [
        'id' => $id,
        'catalog' => $catalog,
        'category' => $category,
        'status' => $status,
        'title' => $subject . ($size !== '' ? ", $size" : ''),
        'address' => $address,
        'district' => $district,
        'price' => $price,
        'currency' => text($offer, 'price/currency') ?: 'RUB',
        'period' => preg_match('~мес|month~u', $period) ? 'month' : (preg_match('~дн|сут|day~u', $period) ? 'day' : ''),
        'area' => $area,
        'lotArea' => $lot,
        'params' => $params,
        'cadastralNumber' => text($offer, 'cadastral-number'),
        'description' => description(text($offer, 'description')),
        'agent' => $agent,
        'date' => substr(text($offer, 'creation-date'), 0, 10),
        'updated' => text($offer, 'last-update-date') ?: text($offer, 'creation-date'),
        'images' => $images,
    ];
}

/** Скачивает фото объекта в WebP; уже скачанные повторно не загружает */
function savePhotos(string $root, array $item, array &$failed): array
{
    $dir = "images/objects/{$item['id']}";
    $manifestFile = "$root/$dir/manifest.json";
    $old = is_file($manifestFile) ? (json_decode(file_get_contents($manifestFile), true) ?: []) : [];
    $manifest = [];
    $photos = [];
    foreach ($item['images'] as $url) {
        $name = substr(sha1($url), 0, 16) . '.webp';
        $number = sprintf('%02d.webp', count($photos) + 1);
        $tmp = "$root/$dir/.$name";
        is_dir("$root/$dir") || mkdir("$root/$dir", 0755, true);
        $known = array_search($name, $old, true);
        if ($known !== false && is_file("$root/$dir/$known")) {
            copy("$root/$dir/$known", $tmp);
        } else {
            $data = fetch($url, MAX_PHOTO_BYTES);
            $size = $data ? @getimagesizefromstring($data) : false;
            $image = $size && $size[0] * $size[1] <= 40_000_000 ? @imagecreatefromstring($data) : false;
            if (!$image) {
                $failed[] = ['id' => $item['id'], 'url' => $url];
                continue;
            }
            if ($size[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
                $exif = @exif_read_data('data://image/jpeg;base64,' . base64_encode($data));
                $angle = [3 => 180, 6 => -90, 8 => 90][$exif['Orientation'] ?? 0] ?? 0;
                if ($angle) $image = imagerotate($image, $angle, 0);
            }
            $scale = min(1, MAX_SIDE / max(imagesx($image), imagesy($image)));
            if ($scale < 1) $image = imagescale($image, (int) round(imagesx($image) * $scale));
            imagepalettetotruecolor($image);
            imagewebp($image, $tmp, 78);
            imagedestroy($image);
        }
        $manifest[$number] = $name;
        $photos[] = "$dir/$number";
    }
    foreach (glob("$root/$dir/*.webp") ?: [] as $file) unlink($file);
    foreach ($manifest as $number => $name) rename("$root/$dir/.$name", "$root/$dir/$number");
    // одинаковые ссылки дают один временный файл: оставляем только реально созданные
    $photos = array_values(array_filter($photos, fn($p) => is_file("$root/$p")));
    if ($manifest) file_put_contents($manifestFile, json_encode($manifest));
    return $photos;
}

function removeDir(string $dir): void
{
    foreach (array_merge(glob("$dir/*") ?: [], glob("$dir/.*.webp") ?: []) as $file) {
        if (is_file($file)) unlink($file);
    }
    @rmdir($dir);
}

/* ---------- Чтение фидов ---------- */
$items = [];
$report = ['feeds' => [], 'duplicates' => [], 'skipped' => [], 'failedPhotos' => []];
foreach ($sources as $source) {
    $body = fetch($source, 50_000_000) ?? fail("не удалось прочитать фид $source");
    $xml = @simplexml_load_string($body, SimpleXMLElement::class, LIBXML_NONET);
    if (!$xml || $xml->getName() !== 'realty-feed') fail("это не фид Яндекс Недвижимости: $source");
    // пространство имён по умолчанию мешает читать вложенные узлы напрямую
    $ns = $xml->getDocNamespaces()[''] ?? null;
    $offers = $ns ? $xml->children($ns)->offer : $xml->offer;
    $count = 0;
    foreach ($offers as $offer) {
        $count++;
        $item = parseOffer($offer);
        $id = $item['id'];
        if ($id === '') {
            $report['skipped'][] = ['id' => '', 'reason' => 'нет internal-id', 'title' => $item['title']];
            continue;
        }
        if (isset($items[$id])) {
            $first = $items[$id];
            $same = $first['catalog'] === $item['catalog'] && $first['address'] === $item['address'];
            $report['duplicates'][] = ['id' => $id, 'merged' => $same, 'first' => $first['title'] . ' — ' . $first['address'], 'second' => $item['title'] . ' — ' . $item['address']];
            if ($same) {
                $newer = strcmp($item['updated'], $first['updated']) > 0 ? $item : $first;
                $newer['images'] = array_values(array_unique(array_merge($first['images'], $item['images'])));
                $items[$id] = $newer;
                continue;
            }
            // один номер у разных объектов: не теряем ни один
            for ($k = 2; isset($items["$id-$k"]); $k++);
            $item['id'] = $id = "$id-$k";
        }
        $items[$id] = $item;
    }
    $report['feeds'][] = ['source' => preg_match('~^https?://~', $source) ? $source : basename($source), 'offers' => $count];
}
if (!$items) fail('во всех фидах нет объектов');

/* ---------- Раскладка по каталогам ---------- */
$lists = array_fill_keys(CATALOGS, []);
foreach ($items as $item) {
    if ($item['catalog'] === null || $item['price'] === null) {
        $report['skipped'][] = ['id' => $item['id'], 'reason' => $item['price'] === null ? 'нет цены' : "нет подходящего каталога ({$item['category']})", 'title' => $item['title']];
        continue;
    }
    $item['photos'] = [];
    if ($item['status'] === 'active') {
        // без скачивания оставляем то, что уже лежит на диске
        $item['photos'] = $withPhotos
            ? savePhotos($root, $item, $report['failedPhotos'])
            : array_map(fn($f) => substr($f, strlen($root) + 1), glob("$root/images/objects/{$item['id']}/*.webp") ?: []);
    }
    $catalog = $item['catalog'];
    unset($item['images'], $item['catalog'], $item['category'], $item['updated']);
    $lists[$catalog][] = $item;
}

// фото объектов, которых в фидах больше нет
if ($withPhotos) {
    $keep = [];
    foreach ($lists as $list) foreach ($list as $item) if ($item['status'] === 'active') $keep[$item['id']] = true;
    foreach (glob("$root/images/objects/*", GLOB_ONLYDIR) ?: [] as $dir) {
        if (!isset($keep[basename($dir)])) removeDir($dir);
    }
}

is_dir("$root/data") || mkdir("$root/data", 0755, true);
$flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_INVALID_UTF8_SUBSTITUTE;
$report['generatedAt'] = date('c');
$report['catalogs'] = [];
foreach ($lists as $name => $list) {
    usort($list, fn($a, $b) => strcmp($b['date'], $a['date']));
    file_put_contents("$root/data/$name.json", json_encode(['generatedAt' => $report['generatedAt'], 'items' => $list], $flags) . "\n");
    $hidden = count(array_filter($list, fn($i) => $i['status'] !== 'active'));
    $report['catalogs'][$name] = ['total' => count($list), 'shown' => count($list) - $hidden, 'hidden' => $hidden];
}
file_put_contents("$root/data/import-report.json", json_encode($report, $flags) . "\n");

echo "Объектов в фидах: " . array_sum(array_column($report['feeds'], 'offers')) . "\n";
foreach ($report['catalogs'] as $name => $c) echo sprintf("  %-22s всего %3d, показано %3d, скрыто %d\n", $name, $c['total'], $c['shown'], $c['hidden']);
echo "Повторов internal-id: " . count($report['duplicates']) . "\n";
echo "Пропущено: " . count($report['skipped']) . "\n";
echo "Не скачано фото: " . count($report['failedPhotos']) . "\n";
