<?php
declare(strict_types=1);

function site_url(): string
{
    return rtrim((string) config('site_url'), '/');
}

/** Имя файла фида: {площадка}_{код сотрудника}.xml */
function feed_name(array $user, string $platform = 'yandex'): string
{
    return "{$platform}_{$user['code']}.xml";
}

function feed_path(array $user, string $platform = 'yandex'): string
{
    return SITE_DIR . "/feeds/{$user['feed_token']}/" . feed_name($user, $platform);
}

function feed_url(array $user, string $platform = 'yandex'): string
{
    return site_url() . "/feeds/{$user['feed_token']}/" . feed_name($user, $platform);
}

/** Удаляет фиды Яндекса со старыми именами (после смены кода, ссылки или отключения) */
function drop_feeds(string $token, string $keep = ''): void
{
    $dir = SITE_DIR . "/feeds/$token";
    foreach (array_merge(glob("$dir/yandex_*.xml") ?: [], ["$dir/yandex.xml"]) as $file) {
        if (basename($file) !== $keep && is_file($file)) @unlink($file);
    }
}

function write_atomic(string $file, string $content): void
{
    is_dir(dirname($file)) || mkdir(dirname($file), 0755, true);
    $tmp = $file . '.' . bin2hex(random_bytes(4));
    if (file_put_contents($tmp, $content) === false || !rename($tmp, $file)) {
        @unlink($tmp);
        throw new RuntimeException("Не удалось записать $file");
    }
}

/** Имя для сайта и фида: «Фамилия Имя Отчество» → «Имя Фамилия» */
function public_contact(array $o, array $agent): array
{
    $data = extra($o);
    $parts = preg_split('~\s+~u', trim($agent['name']));
    $name = count($parts) === 3 ? "{$parts[1]} {$parts[0]}" : $agent['name'];
    $phone = ($data['contact_phone'] ?? '') ?: $agent['phone'];
    if (preg_match('~^\+?7(\d{3})(\d{3})(\d\d)(\d\d)$~', preg_replace('~[^\d+]~', '', $phone), $m)) $phone = "+7 $m[1] $m[2]-$m[3]-$m[4]";
    // адрес для входа в кабинет наружу не выводим
    return ['name' => ($data['contact_name'] ?? '') ?: $name, 'phone' => $phone, 'email' => ''];
}

function xml_node(string $name, mixed $value): string
{
    if ($value === null || $value === '') return '';
    $value = preg_replace('~[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]~u', '', (string) $value);
    return "<$name>" . htmlspecialchars((string) $value, ENT_QUOTES | ENT_XML1 | ENT_SUBSTITUTE, 'UTF-8') . "</$name>\n";
}

function xml_group(string $name, string $inner): string
{
    return $inner === '' ? '' : "<$name>\n$inner</$name>\n";
}

function xml_area(string $name, mixed $value, string $unit = 'кв. м'): string
{
    $value = str_replace(',', '.', (string) $value);
    return is_numeric($value) && $value > 0 ? xml_group($name, xml_node('value', (float) $value) . xml_node('unit', $unit)) : '';
}

function yandex_offer(array $o, array $agent): string
{
    $d = extra($o);
    $type = $o['type'];
    $contact = public_contact($o, $agent);
    $residential = !in_array($type, ['commercial', 'garage'], true);
    $category = ['flat' => 'квартира', 'room' => 'комната', 'house' => 'дом', 'cottage' => 'коттедж', 'house_lot' => 'дом с участком',
        'townhouse' => 'таунхаус', 'land' => 'участок', 'commercial' => 'коммерческая', 'garage' => 'гараж'][$type];

    $x = xml_node('type', $o['deal'] === 'rent' ? 'аренда' : 'продажа');
    if ($residential) $x .= xml_node('property-type', 'жилая');
    $x .= xml_node('category', $category);
    if ($type === 'commercial') $x .= xml_node('commercial-type', $d['commercial_type'] ?? '');
    if ($type === 'garage') $x .= xml_node('garage-type', ($d['garage_type'] ?? '') ?: 'garage');
    if ($type === 'land') $x .= xml_node('lot-type', $d['lot_type'] ?? '');
    $x .= xml_node('cadastral-number', $d['cadastral'] ?? '');
    $x .= xml_node('creation-date', $o['created_at']) . xml_node('last-update-date', $o['updated_at']);
    $x .= xml_group('location', xml_node('country', 'Россия') . xml_node('region', 'Республика Карелия') . xml_node('district', $d['county'] ?? '')
        . xml_node('locality-name', $o['locality']) . xml_node('sub-locality-name', $o['district'])
        . xml_node('address', $o['address']) . xml_node('latitude', $d['lat'] ?? '') . xml_node('longitude', $d['lon'] ?? ''));
    $x .= xml_group('sales-agent', xml_node('category', 'агентство') . xml_node('organization', 'Кристалл')
        . xml_node('url', site_url()) . xml_node('name', $contact['name']) . xml_node('phone', preg_replace('~[^\d+]~', '', $contact['phone'])));
    $x .= xml_group('price', xml_node('value', $o['price']) . xml_node('currency', 'RUR') . ($o['deal'] === 'rent' ? xml_node('period', 'месяц') : ''));
    if (!empty($d['haggle'])) $x .= xml_node('haggle', '1');
    if ($type !== 'land') $x .= xml_area('area', $o['area']);
    $x .= xml_area('living-space', $d['living_area'] ?? '') . xml_area('kitchen-space', $d['kitchen_area'] ?? '');
    $x .= xml_area('lot-area', $o['lot_area'], 'сотка');
    $x .= xml_node('rooms', $o['rooms']) . xml_node('floor', $o['floor']) . xml_node('floors-total', $o['floors']);
    $x .= xml_node('built-year', $d['built_year'] ?? '') . xml_node('building-type', $d['building_type'] ?? '');
    $x .= xml_node('renovation', $d['renovation'] ?? '');
    $x .= xml_group('video-review', xml_node(str_contains($d['video'] ?? '', 'youtu') ? 'youtube-video-review-url' : 'video-review-url', $d['video'] ?? ''));
    if ($type === 'garage') {
        $x .= xml_node('garage-name', $d['garage_name'] ?? '') . xml_node('cellar', empty($d['cellar']) ? '' : '1');
        if (!empty($d['electricity'])) $x .= xml_node('electricity-supply', '1');
    }
    // сведения из CRM, которых нет в форме: переносятся в фид, пока не изменён тип объекта
    if (($d['yandex_extra_type'] ?? '') === $type) {
        foreach ($d['yandex_extra'] ?? [] as $tag => $value) {
            if ($type === 'garage' && $tag === 'electricity-supply') continue;
            $x .= xml_node($tag, $value);
        }
    }
    $x .= xml_node('description', $o['description']);
    foreach (photos_of((int) $o['id']) as $photo) $x .= xml_node('image', site_url() . '/' . $photo['path']);

    return '<offer internal-id="' . e(public_id($o)) . "\">\n$x</offer>\n";
}

/** Перенесённые объекты сохраняют номер из CRM: для Яндекса это те же объявления */
function public_id(array $o): string
{
    return ($o['external_id'] ?? '') !== '' && $o['external_id'] !== null ? $o['external_id'] : 'lk-' . $o['id'];
}

/** Персональный фид: только опубликованные объекты сотрудника с отметкой «Яндекс» */
function rebuild_user_feed(int $userId): void
{
    $agent = q('SELECT * FROM users WHERE id = ?', [$userId])->fetch();
    if (!$agent) return;
    $file = feed_path($agent);
    if (!$agent['is_active']) {
        drop_feeds($agent['feed_token']);
        return;
    }
    $xml = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<realty-feed xmlns=\"http://webmaster.yandex.ru/schemas/feed/realty/2010-06\">\n"
        . xml_node('generation-date', date('c'));
    $rows = q("SELECT * FROM objects WHERE agent_id = ? AND status = 'active' AND export_yandex = 1 ORDER BY id", [$userId]);
    foreach ($rows->fetchAll() as $o) $xml .= yandex_offer($o, $agent);
    write_atomic($file, $xml . "</realty-feed>\n");
    @touch(dirname($file) . '/index.html');
    drop_feeds($agent['feed_token'], basename($file));
}

/** Объекты кабинета для публичных каталогов: feeds/public/<каталог>.json */
function rebuild_public_catalogs(): void
{
    $lists = array_fill_keys(['kvartiry', 'doma', 'uchastki', 'kommercheskaya', 'komnaty', 'arenda-kvartiry', 'arenda-kommercheskaya', 'garazhi'], []);
    $agents = [];
    foreach (q('SELECT * FROM users')->fetchAll() as $u) $agents[$u['id']] = $u;
    foreach (q("SELECT * FROM objects WHERE status = 'active' ORDER BY id DESC")->fetchAll() as $o) {
        $catalog = catalog_of($o);
        if (!$catalog) continue;
        $d = extra($o);
        $params = [];
        if ($o['area']) $params[] = format_number((float) $o['area']) . ' м²';
        if ($o['lot_area']) $params[] = 'участок ' . format_number((float) $o['lot_area']) . ' сот.';
        if ($o['floor'] && !in_array($catalog, ['uchastki', 'doma'], true)) $params[] = $o['floor'] . ($o['floors'] ? "/{$o['floors']}" : '') . ' этаж';
        if ($o['floors'] && $catalog === 'doma') $params[] = "этажей: {$o['floors']}";
        if (!empty($d['building_type'])) $params[] = $d['building_type'];
        if (!empty($d['lot_type'])) $params[] = $d['lot_type'];
        if ($o['type'] === 'garage') {
            if (!empty($d['garage_name'])) $params[] = (($d['garage_type'] ?? 'garage') === 'garage' ? 'ГСК ' : '') . "«{$d['garage_name']}»";
            if (!empty($d['cellar'])) $params[] = 'подвал';
            if (!empty($d['electricity'])) $params[] = 'электричество';
        }
        $lists[$catalog][] = [
            'id' => public_id($o),
            'status' => 'active',
            'title' => hide_phones_in_text(title_of($o)),
            'address' => hide_phones_in_text(implode(', ', array_filter([$o['locality'], $o['district'], $o['address']]))),
            'district' => $o['district'] ?: (($d['county'] ?? '') ?: $o['locality']),
            'price' => (int) $o['price'],
            'currency' => 'RUB',
            'period' => $o['deal'] === 'rent' ? 'month' : '',
            'area' => $o['area'],
            'lotArea' => $o['lot_area'],
            'params' => array_map(fn($v) => hide_phones_in_text((string) $v), $params),
            'cadastralNumber' => $d['cadastral'] ?? '',
            'description' => hide_phones_in_text((string) $o['description']),
            'agent' => hide_contact(public_contact($o, $agents[$o['agent_id']])),
            'date' => substr($o['created_at'], 0, 10),
            'photos' => array_map(fn($p) => $p['path'], photos_of((int) $o['id'])),
        ];
    }
    // после переноса объектов кабинет — единственный источник: каталоги больше не читают data/
    $exclusive = setting('migrated') === '1';
    foreach ($lists as $name => $items) {
        write_atomic(SITE_DIR . "/feeds/public/$name.json", json_encode(['generatedAt' => date('c'), 'exclusive' => $exclusive, 'items' => $items],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
    }
}

/** Вызывается после любого изменения объекта или сотрудника */
function rebuild_user_feeds(int ...$userIds): bool
{
    try {
        foreach (array_unique($userIds) as $id) rebuild_user_feed($id);
        rebuild_public_catalogs();
        return true;
    } catch (Throwable $error) {
        log_error('Фиды: ' . $error->getMessage());
        return false;
    }
}

/**
 * Разовое обновление после смены формата или папки фидов: переносит lk/feeds/ в feeds/ и перестраивает JSON.
 * Старые JSON удаляются только после успешной перестройки; при ошибке повторит следующий запрос.
 */
function upgrade_feeds(): void
{
    if (setting('public_format') === '3') return;
    $lock = @fopen(LK_DIR . '/data/upgrade.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX)) return;
    try {
        if (setting('public_format') === '3') return;
        move_old_feeds(LK_DIR . '/feeds', SITE_DIR . '/feeds');
        rebuild_public_catalogs();
        foreach (q('SELECT id FROM users')->fetchAll() as $u) rebuild_user_feed((int) $u['id']);
        foreach (glob(LK_DIR . '/feeds/public/*.json') ?: [] as $file) @unlink($file);
        q("INSERT INTO settings (name, value) VALUES ('public_format', '3') ON CONFLICT(name) DO UPDATE SET value = excluded.value");
    } catch (Throwable $error) {
        log_error('Перенос фидов: ' . $error->getMessage());
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

/** Переносит фото и персональные фиды; заглушки index.html и публичные JSON остаются */
function move_old_feeds(string $from, string $to): void
{
    foreach (glob("$from/*", GLOB_ONLYDIR) ?: [] as $dir) {
        if (basename($dir) === 'public') continue;
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($files as $file) {
            if ($file->isDir()) {
                @rmdir($file->getPathname());
                continue;
            }
            $target = $to . substr($file->getPathname(), strlen($from));
            is_dir(dirname($target)) || mkdir(dirname($target), 0755, true);
            if (is_file($target)) @unlink($file->getPathname());
            elseif (!rename($file->getPathname(), $target)) throw new RuntimeException("не перенесён $target");
        }
        @rmdir($dir);
    }
}
