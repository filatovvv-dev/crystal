<?php defined('LK_DIR') || exit;
$o = $object + ['locality' => 'Петрозаводск', 'district' => '', 'address' => '', 'price' => '', 'area' => '', 'lot_area' => '', 'rooms' => '', 'floor' => '', 'floors' => '', 'description' => ''];
$d = extra($o);
$input = function (string $name, string $label, mixed $value, string $attr = '') {
    echo '<label>' . e($label) . ' <input name="' . $name . '" value="' . e($value) . '" ' . $attr . '></label>';
};
$select = function (string $name, string $label, array $options, mixed $current) {
    echo '<label>' . e($label) . ' <select name="' . $name . '">';
    foreach ($options as $k => $v) echo '<option value="' . e($k) . '"' . ((string) $k === (string) $current ? ' selected' : '') . '>' . e($v) . '</option>';
    echo '</select></label>';
};
?>
<h1><?= $o['id'] ? 'Объект ' . e(public_id($o + ['external_id' => null])) : 'Новый объект' ?></h1>
<?php if ($errors): ?><div class="errors" role="alert"><?php foreach ($errors as $error): ?><p><?= e($error) ?></p><?php endforeach ?><p>Фотографии выберите ещё раз.</p></div><?php endif ?>
<form method="post" action="<?= $base ?>api/objects.php" enctype="multipart/form-data">
    <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $o['id'] ?>">
    <fieldset class="card grid"><legend>Основное</legend>
        <?php $select('type', 'Тип', TYPES, $o['type']); $select('deal', 'Сделка', DEALS, $o['deal']); $select('status', 'Статус', STATUSES, $o['status']);
        $input('price', 'Цена, ₽ (аренда — в месяц)', $o['price'], 'inputmode="numeric"'); ?>
        <label class="check"><input type="checkbox" name="haggle" value="1"<?= !empty($d['haggle']) ? ' checked' : '' ?>> Возможен торг</label>
        <?php if ($user['role'] === 'admin') $select('agent_id', 'Сотрудник', array_column(q('SELECT id, name FROM users WHERE is_active = 1 ORDER BY name')->fetchAll(), 'name', 'id'), $o['agent_id']); ?>
    </fieldset>
    <fieldset class="card grid"><legend>Адрес</legend>
        <?php $input('locality', 'Населённый пункт', $o['locality']); $input('district', 'Район города', $o['district'], 'placeholder="район Кукковка"');
        $input('county', 'Район республики (если не Петрозаводск)', $d['county'] ?? '', 'placeholder="Прионежский район"');
        $input('address', 'Улица и дом (без номера квартиры)', $o['address']); $input('cadastral', 'Кадастровый номер', $d['cadastral'] ?? '');
        $input('lat', 'Широта', $d['lat'] ?? ''); $input('lon', 'Долгота', $d['lon'] ?? ''); ?>
    </fieldset>
    <fieldset class="card grid"><legend>Параметры</legend>
        <?php $input('area', 'Площадь общая, м²', $o['area'], 'inputmode="decimal"'); $input('living_area', 'Жилая, м²', $d['living_area'] ?? '', 'inputmode="decimal"');
        $input('kitchen_area', 'Кухня, м²', $d['kitchen_area'] ?? '', 'inputmode="decimal"'); $input('lot_area', 'Участок, соток', $o['lot_area'], 'inputmode="decimal"');
        $input('rooms', 'Комнат', $o['rooms'], 'inputmode="numeric"'); $input('floor', 'Этаж', $o['floor'], 'inputmode="numeric"');
        $input('floors', 'Этажей в доме', $o['floors'], 'inputmode="numeric"'); $input('built_year', 'Год постройки', $d['built_year'] ?? '', 'inputmode="numeric"');
        $input('building_type', 'Тип дома (материал)', $d['building_type'] ?? ''); $input('renovation', 'Состояние, ремонт', $d['renovation'] ?? '');
        $select('commercial_type', 'Вид коммерческой', ['' => '—'] + COMMERCIAL, $d['commercial_type'] ?? '');
        $select('lot_type', 'Категория участка', LOT_TYPES, $d['lot_type'] ?? ''); $select('garage_type', 'Вид гаража', GARAGE_TYPES, $d['garage_type'] ?? 'garage');
        $input('garage_name', 'Гаражный кооператив / паркинг', $d['garage_name'] ?? ''); ?>
        <label class="check"><input type="checkbox" name="cellar" value="1"<?= !empty($d['cellar']) ? ' checked' : '' ?>> Гараж: есть подвал</label>
        <label class="check"><input type="checkbox" name="electricity" value="1"<?= !empty($d['electricity']) ? ' checked' : '' ?>> Гараж: есть электричество</label>
    </fieldset>
    <fieldset class="card"><legend>Описание и фото</legend>
        <label>Описание <textarea name="description" rows="8" maxlength="6000"><?= e($o['description']) ?></textarea></label>
        <?php $photos = $o['id'] ? photos_of((int) $o['id']) : []; if ($photos): ?>
        <div class="photos"><?php foreach ($photos as $i => $p): ?>
            <figure><img src="<?= $base . '../' . e($p['path']) ?>" alt="Фото <?= $i + 1 ?>" loading="lazy">
                <label class="check"><input type="radio" name="main_photo" value="<?= $p['id'] ?>"<?= $i === 0 ? ' checked' : '' ?>> главное</label>
                <label class="check"><input type="checkbox" name="delete_photos[]" value="<?= $p['id'] ?>"> удалить</label></figure>
        <?php endforeach ?></div>
        <?php endif ?>
        <label>Добавить фото (JPG, PNG, WebP; до <?= MAX_PHOTOS ?> на объект; перед отправкой уменьшаются автоматически)
            <input type="file" name="photos[]" multiple accept="image/jpeg,image/png,image/webp" data-resize="<?= (int) ini_get('max_file_uploads') ?>"
                data-max-file="<?= ini_parse_quantity(ini_get('upload_max_filesize')) ?>" data-max-total="<?= ini_parse_quantity(ini_get('post_max_size')) ?>"></label>
        <p id="photoNote" role="status"></p>
        <?php $input('video', 'Ссылка на видео', $d['video'] ?? '', 'type="url"'); ?>
    </fieldset>
    <fieldset class="card grid"><legend>Контакты в объявлении (если пусто — из карточки сотрудника)</legend>
        <?php $input('contact_name', 'Имя', $d['contact_name'] ?? ''); $input('contact_phone', 'Телефон', $d['contact_phone'] ?? '', 'type="tel"'); ?>
    </fieldset>
    <fieldset class="card grid"><legend>Выгрузка</legend>
        <?php foreach (PLATFORMS as $k => $v): ?>
        <label class="check"><input type="checkbox" name="platforms[]" value="<?= $k ?>"<?= in_array($k, $d['platforms'] ?? [], true) ? ' checked' : '' ?>> <?= e($v) ?><?= $k === 'yandex' ? '' : ' <small>(фид позже)</small>' ?></label>
        <?php endforeach ?>
    </fieldset>
    <button class="btn" name="action" value="save">Сохранить</button>
    <a href="<?= $base ?>index.php?page=objects">К списку</a>
</form>
