<?php
declare(strict_types=1);

/**
 * Разовый перенос объектов сайта (data/*.json и images/objects/) в кабинет.
 * Повторный запуск пропускает уже перенесённые объекты по external_id.
 */
function run_migration(): string
{
    @set_time_limit(300);
    ignore_user_abort(true);
    $root = LK_DIR . '/..';
    $extra = json_decode((string) @file_get_contents(__DIR__ . '/migration-extra.json'), true) ?: [];

    $items = [];
    foreach (['kvartiry', 'doma', 'uchastki', 'kommercheskaya', 'komnaty', 'arenda-kvartiry', 'arenda-kommercheskaya', 'garazhi'] as $catalog) {
        $data = json_decode((string) @file_get_contents("$root/data/$catalog.json"), true);
        if (!is_array($data)) return "Перенос не выполнен: не читается data/$catalog.json.";
        foreach ($data['items'] ?? [] as $item) $items[(string) $item['id']] = $item + ['catalog' => $catalog];
    }
    if (!$items) return 'Перенос не выполнен: в data/ нет объектов.';

    $users = q('SELECT * FROM users ORDER BY is_active DESC, id')->fetchAll();
    $byPhone = [];
    foreach ($users as $u) $byPhone[substr(preg_replace('~\D~', '', $u['phone']), -10)] ??= $u;

    $added = $skipped = 0;
    $problems = [];
    foreach ($items as $id => $item) {
        $id = (string) $id;
        if (q('SELECT 1 FROM objects WHERE external_id = ?', [$id])->fetchColumn()) {
            $skipped++;
            continue;
        }
        $agent = $byPhone[substr(preg_replace('~\D~', '', $item['agent']['phone'] ?: phone_show($item['agent']['phoneEnc'] ?? '')), -10)] ?? null;
        if (!$agent) {
            $problems[] = "объект $id: не найден сотрудник с телефоном из объявления.";
            continue;
        }
        $created = [];
        db()->exec('BEGIN IMMEDIATE');
        try {
            $objectId = insert_migrated($id, $item, $extra[$id] ?? [], (int) $agent['id']);
            $order = 0;
            foreach ($item['photos'] ?? [] as $photo) {
                if (!preg_match('~^images/objects/[\w-]+/[\w-]+\.webp$~', $photo) || !is_file("$root/$photo")) {
                    $problems[] = "объект $id: нет файла $photo.";
                    continue;
                }
                $path = 'feeds/photos/' . $objectId . '/' . bin2hex(random_bytes(8)) . '.webp';
                is_dir(dirname(SITE_DIR . "/$path")) || mkdir(dirname(SITE_DIR . "/$path"), 0755, true);
                if (!copy("$root/$photo", SITE_DIR . "/$path")) throw new RuntimeException("не скопировано фото $photo");
                $created[] = SITE_DIR . "/$path";
                @touch(dirname(SITE_DIR . "/$path") . '/index.html');
                q('INSERT INTO object_photos (object_id, path, sort_order) VALUES (?, ?, ?)', [$objectId, $path, ++$order]);
            }
            @touch(SITE_DIR . '/feeds/photos/index.html');
            db()->exec('COMMIT');
            $added++;
        } catch (Throwable $error) {
            db()->exec('ROLLBACK');
            array_map('unlink', $created);
            log_error("Перенос $id: " . $error->getMessage());
            $problems[] = "объект $id не перенесён: " . $error->getMessage() . '.';
        }
    }

    $done = 0;
    foreach (array_keys($items) as $id) {
        $done += (int) (bool) q('SELECT 1 FROM objects WHERE external_id = ?', [(string) $id])->fetchColumn();
    }
    if ($done === count($items)) q("INSERT OR IGNORE INTO settings (name, value) VALUES ('migrated', '1')");
    $ok = rebuild_user_feeds(...array_map(fn($u) => (int) $u['id'], $users));

    $message = "Перенесено: $added, уже были в кабинете: $skipped, всего на сайте было: " . count($items) . '.';
    if (!$ok) $message .= ' Фиды обновить не удалось.';
    return $problems ? $message . ' Замечания: ' . implode(' ', $problems) : $message;
}

function insert_migrated(string $id, array $item, array $x, int $agentId): int
{
    $catalog = $item['catalog'];
    $type = $x['type'] ?? ['kvartiry' => 'flat', 'arenda-kvartiry' => 'flat', 'komnaty' => 'room', 'doma' => 'house', 'uchastki' => 'land',
        'kommercheskaya' => 'commercial', 'arenda-kommercheskaya' => 'commercial', 'garazhi' => 'garage'][$catalog];
    $num = fn(string $key, mixed $fallback = null) => is_numeric($x[$key] ?? null) && $x[$key] > 0 ? (float) $x[$key] : $fallback;

    $locality = $x['locality'] ?? '';
    $locality = preg_replace('~(территория )?садовое некоммерческое товарищество~iu', 'СНТ', $locality);
    $address = trim(preg_replace('~,?\s*(кв\.?|квартира)\s*\d+\w?~iu', '', $x['street'] ?? $item['address']));

    $data = ['platforms' => ['yandex'], 'cadastral' => $item['cadastralNumber'] ?? ''];
    foreach (['county', 'lat', 'lon', 'living_area', 'kitchen_area', 'built_year', 'renovation', 'building_type', 'commercial_type',
        'lot_type', 'garage_type', 'garage_name', 'cellar', 'electricity', 'haggle', 'video'] as $key) {
        $data[$key] = in_array($key, ['haggle', 'cellar', 'electricity'], true) ? (($x[$key] ?? '') === '1' ? '1' : '') : ($x[$key] ?? '');
    }
    $data['yandex_extra'] = $x['yandex_extra'] ?? [];
    $data['yandex_extra_type'] = $type;

    $fields = [
        'external_id' => $id,
        'type' => $type,
        'deal' => $x['deal'] ?? (str_starts_with($catalog, 'arenda') ? 'rent' : 'sale'),
        'status' => isset(STATUSES[$item['status']]) ? $item['status'] : 'active',
        'locality' => $locality,
        'district' => $x['district'] ?? '',
        'address' => $address,
        'price' => (int) $item['price'],
        'area' => $num('area', $item['area'] ?: null),
        'lot_area' => $num('lot_area', $item['lotArea'] ?: null),
        'rooms' => $num('rooms'),
        'floor' => $num('floor'),
        'floors' => $num('floors'),
        'description' => (string) $item['description'],
        'data_json' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
        'export_yandex' => 1,
        'agent_id' => $agentId,
        'created_at' => ($x['created'] ?? '') ?: $item['date'] . 'T00:00:00+03:00',
        'updated_at' => ($x['updated'] ?? '') ?: date('c'),
    ];
    q('INSERT INTO objects (' . implode(', ', array_keys($fields)) . ') VALUES (' . implode(', ', array_fill(0, count($fields), '?')) . ')', array_values($fields));
    return (int) db()->lastInsertId();
}
