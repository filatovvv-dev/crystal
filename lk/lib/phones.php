<?php
declare(strict_types=1);

/** Мобильные номера в публичном JSON прячутся от сборщиков; расшифровка — js/phones.js */
const PHONE_KEY = 'kristall';
const MOBILE_RE = '~(?<![\d])(?:\+?7|8)[\s()\-\x{00A0}]*9\d\d[\s()\-\x{00A0}]*\d{3}[\s\-\x{00A0}]*\d\d[\s\-\x{00A0}]*\d\d(?![\d])~u';

function phone_hide(string $phone): string
{
    $digits = preg_replace('~\D~', '', $phone);
    if (strlen($digits) === 11) $digits = '7' . substr($digits, 1);
    return base64_encode($digits ^ str_pad('', strlen($digits), PHONE_KEY));
}

function phone_show(string $hidden): string
{
    $raw = (string) base64_decode($hidden);
    return $raw ^ str_pad('', strlen($raw), PHONE_KEY);
}

/** Мобильные внутри свободного текста заменяются на [[p:...]] */
function hide_phones_in_text(string $text): string
{
    return preg_replace_callback(MOBILE_RE, fn($m) => '[[p:' . phone_hide($m[0]) . ']]', $text) ?? $text;
}

/** Контакт для публичного JSON: офисный номер открыт, мобильный — только в phoneEnc */
function hide_contact(array $contact): array
{
    if (preg_match(MOBILE_RE, $contact['phone'])) {
        $contact['phoneEnc'] = phone_hide($contact['phone']);
        $contact['phone'] = '';
    }
    $contact['name'] = hide_phones_in_text($contact['name']);
    return $contact;
}
