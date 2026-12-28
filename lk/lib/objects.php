<?php
declare(strict_types=1);

const TYPES = ['flat' => 'Квартира', 'room' => 'Комната', 'house' => 'Дом', 'cottage' => 'Коттедж', 'house_lot' => 'Дом с участком',
    'townhouse' => 'Таунхаус', 'land' => 'Участок', 'commercial' => 'Коммерческая', 'garage' => 'Гараж или паркинг'];
const DEALS = ['sale' => 'Продажа', 'rent' => 'Аренда'];
const STATUSES = ['draft' => 'Черновик', 'active' => 'Опубликован', 'reserved' => 'Зарезервирован', 'sold' => 'Продан', 'rented' => 'Сдан', 'archived' => 'Архив'];
const PLATFORMS = ['yandex' => 'Яндекс Недвижимость', 'cian' => 'ЦИАН', 'domclick' => 'Домклик', 'avito' => 'Авито', 'youla' => 'Юла', 'afy' => 'AFY', 'n1' => 'N1'];
const COMMERCIAL = ['office' => 'Офис', 'retail' => 'Торговое помещение', 'warehouse' => 'Склад', 'public catering' => 'Общепит', 'free purpose' => 'Свободное назначение',
    'manufacturing' => 'Производство', 'hotel' => 'Гостиница', 'auto repair' => 'Автосервис', 'business' => 'Готовый бизнес', 'land' => 'Участок'];
const LOT_TYPES = ['' => '—', 'ИЖС' => 'ИЖС', 'садоводство' => 'Садовый', 'ЛПХ' => 'ЛПХ'];
const GARAGE_TYPES = ['garage' => 'Гараж', 'box' => 'Бокс', 'parking place' => 'Машино-место'];
// дополнительные поля, которые хранятся в data_json: имя => предельная длина
const EXTRA = ['living_area' => 10, 'kitchen_area' => 10, 'built_year' => 4, 'renovation' => 60, 'building_type' => 40, 'cadastral' => 40,
    'lat' => 20, 'lon' => 20, 'video' => 200, 'commercial_type' => 30, 'lot_type' => 30, 'garage_type' => 30, 'contact_name' => 80, 'contact_phone' => 30, 'haggle' => 1,
    'county' => 80, 'garage_name' => 80, 'cellar' => 1, 'electricity' => 1];
const MAX_PHOTOS = 40;

/** Каталог публичного сайта или null, если такого раздела нет */
function catalog_of(array $o): ?string
{
    $rent = $o['deal'] === 'rent';
    return match ($o['type']) {
        'flat' => $rent ? 'arenda-kvartiry' : 'kvartiry',
        'commercial' => $rent ? 'arenda-kommercheskaya' : 'kommercheskaya',
        'room' => $rent ? null : 'komnaty',
        'house', 'cottage', 'house_lot', 'townhouse' => $rent ? null : 'doma',
        'land' => $rent ? null : 'uchastki',
        'garage' => $rent ? null : 'garazhi',
        default => null,
    };
}

function extra(array $o): array
{
    return json_decode($o['data_json'] ?? '{}', true) ?: [];
}

function format_number(float $v): string
{
    return rtrim(rtrim(number_format($v, 1, ',', ' '), '0'), ',');
}

function title_of(array $o): string
{
    $subject = match ($o['type']) {
        'flat' => $o['rooms'] ? "{$o['rooms']}-комнатная квартира" : 'Квартира',
        'commercial' => 'Коммерческое помещение',
        'land' => 'Земельный участок',
        'garage' => 'Гараж',
        default => TYPES[$o['type']] ?? 'Объект',
    };
    $size = $o['type'] === 'land'
        ? ($o['lot_area'] ? format_number((float) $o['lot_area']) . ' сот.' : '')
        : ($o['area'] ? format_number((float) $o['area']) . ' м²' : '');
    return $subject . ($size !== '' ? ", $size" : '');
}

function photos_of(int $objectId): array
{
    return q('SELECT * FROM object_photos WHERE object_id = ? ORDER BY sort_order, id', [$objectId])->fetchAll();
}

function find_object(int $id, array $user): array
{
    $o = q('SELECT * FROM objects WHERE id = ?', [$id])->fetch();
    if (!$o || ($user['role'] !== 'admin' && (int) $o['agent_id'] !== (int) $user['id'])) deny('Объект не найден.');
    return $o;
}

/** Данные формы → [поля таблицы, ошибки] */
function object_from_post(array $user): array
{
    $errors = [];
    $choice = fn(string $key, array $list) => isset($list[post($key)]) ? post($key) : (string) array_key_first($list);
    $number = function (string $key, string $label, bool $integer = false) use (&$errors): int|float|null {
        $raw = str_replace([' ', "\u{00A0}", ','], ['', '', '.'], post($key, 20));
        if ($raw === '') return null;
        if (!is_numeric($raw) || (float) $raw <= 0 || (float) $raw > 1e11) {
            $errors[] = "«{$label}»: введите положительное число.";
            return null;
        }
        return $integer ? (int) round((float) $raw) : (float) $raw;
    };

    $data = [];
    foreach (EXTRA as $key => $max) $data[$key] = post($key, $max);
    $platforms = array_values(array_intersect(array_keys(PLATFORMS), (array) ($_POST['platforms'] ?? [])));
    $data['platforms'] = $platforms;

    $o = [
        'type' => $choice('type', TYPES),
        'deal' => $choice('deal', DEALS),
        'status' => $choice('status', STATUSES),
        'locality' => post('locality', 100),
        'district' => post('district', 100),
        // номер квартиры на сайт и в фид не выводится
        'address' => trim(preg_replace('~,?\s*(кв\.|квартира)\s*\d+\w?~iu', '', post('address', 200)) ?? ''),
        'price' => $number('price', 'Цена', true),
        'area' => $number('area', 'Площадь'),
        'lot_area' => $number('lot_area', 'Площадь участка'),
        'rooms' => $number('rooms', 'Комнат', true),
        'floor' => $number('floor', 'Этаж', true),
        'floors' => $number('floors', 'Этажей в доме', true),
        'description' => str_replace("\r", '', post('description', 6000)),
        'export_yandex' => in_array('yandex', $platforms, true) ? 1 : 0,
        'agent_id' => $user['role'] === 'admin' ? (int) post('agent_id') : (int) $user['id'],
    ];
    $o['data_json'] = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

    if (!q('SELECT 1 FROM users WHERE id = ? AND is_active = 1', [$o['agent_id']])->fetchColumn()) $errors[] = 'Выберите действующего сотрудника.';
    if ($o['status'] === 'active') {
        if (!$o['price']) $errors[] = 'Для публикации нужна цена.';
        if ($o['locality'] === '') $errors[] = 'Для публикации нужен населённый пункт.';
        if ($o['address'] === '' && $o['type'] !== 'land') $errors[] = 'Для публикации нужна улица и дом.';
        if ($o['type'] === 'land' && !$o['lot_area']) $errors[] = 'Для участка нужна площадь в сотках.';
        if ($o['type'] !== 'land' && !$o['area']) $errors[] = 'Для публикации нужна площадь.';
        if ($o['type'] === 'commercial' && !isset(COMMERCIAL[$data['commercial_type']])) $errors[] = 'Укажите вид коммерческой недвижимости.';
    }
    return [$o, $errors];
}

/** Перекодирует загруженные фото в WebP; возвращает сообщения об отклонённых */
function add_photos(int $objectId, array $files): array
{
    $errors = [];
    $count = count(photos_of($objectId));
    foreach ((array) ($files['tmp_name'] ?? []) as $i => $tmp) {
        $code = $files['error'][$i];
        if ($code === UPLOAD_ERR_NO_FILE) continue;
        $name = cut((string) $files['name'][$i], 80);
        if ($code === UPLOAD_ERR_INI_SIZE || $code === UPLOAD_ERR_FORM_SIZE) {
            $errors[] = "Фото «{$name}» не загружено: оно больше лимита сервера (" . ini_get('upload_max_filesize') . ' на файл).';
            continue;
        }
        if ($code !== UPLOAD_ERR_OK || !is_uploaded_file($tmp)) {
            $errors[] = "Фото «{$name}» не загружено: ошибка передачи (код $code). Попробуйте ещё раз.";
            continue;
        }
        if ($count >= MAX_PHOTOS) {
            $errors[] = "$name: не больше " . MAX_PHOTOS . ' фото на объект.';
            continue;
        }
        $size = @getimagesize($tmp);
        if (!$size || !in_array($size[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true) || $size[0] * $size[1] > 25_000_000) {
            $errors[] = "$name: нужен JPG, PNG или WebP до 25 мегапикселей.";
            continue;
        }
        $image = @imagecreatefromstring((string) file_get_contents($tmp));
        if (!$image) {
            $errors[] = "$name: файл повреждён.";
            continue;
        }
        $scale = min(1, 1280 / max(imagesx($image), imagesy($image)));
        if ($scale < 1) $image = imagescale($image, (int) round(imagesx($image) * $scale));
        if ($size[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $angle = [3 => 180, 6 => -90, 8 => 90][@exif_read_data($tmp)['Orientation'] ?? 0] ?? 0;
            if ($angle) $image = imagerotate($image, $angle, 0);
        }
        imagepalettetotruecolor($image);
        // случайное имя: фото черновиков нельзя угадать по номеру объекта
        $path = 'feeds/photos/' . $objectId . '/' . bin2hex(random_bytes(8)) . '.webp';
        is_dir(dirname(SITE_DIR . "/$path")) || mkdir(dirname(SITE_DIR . "/$path"), 0755, true);
        @touch(SITE_DIR . '/feeds/photos/index.html');
        @touch(dirname(SITE_DIR . "/$path") . '/index.html');
        if (!imagewebp($image, SITE_DIR . "/$path", 78)) {
            $errors[] = "$name: не удалось сохранить (проверьте права на feeds).";
            continue;
        }
        $order = (int) q('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM object_photos WHERE object_id = ?', [$objectId])->fetchColumn();
        q('INSERT INTO object_photos (object_id, path, sort_order) VALUES (?, ?, ?)', [$objectId, $path, $order]);
        $count++;
    }
    return $errors;
}

function update_photos(int $objectId, array $delete, int $main): void
{
    foreach (photos_of($objectId) as $photo) {
        if (in_array((string) $photo['id'], $delete, true)) {
            @unlink(SITE_DIR . '/' . $photo['path']);
            q('DELETE FROM object_photos WHERE id = ?', [$photo['id']]);
        } elseif ((int) $photo['id'] === $main) {
            q('UPDATE object_photos SET sort_order = 0 WHERE id = ?', [$photo['id']]);
        } elseif ((int) $photo['sort_order'] === 0 && $main) {
            q('UPDATE object_photos SET sort_order = 1 WHERE id = ?', [$photo['id']]);
        }
    }
}
