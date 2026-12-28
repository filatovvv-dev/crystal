# Технический SEO-аудит 5A-1 (28.12.2026)

Проверено на локальном Apache 2.4 с PHP 8.3. **Сервер 1gb.ru из среды разработки недоступен.**

## Результаты

| Проверка | Результат |
|---|---|
| Индексация | Мета `noindex` только у `404.html` и в ЛК (намеренно). `X-Robots-Tag: noindex` — только для тестового хоста (намеренно, PR #20) |
| `robots.txt` | 200; открыты страницы, `lk/feeds/public/`, `lk/feeds/photos/`; закрыты `/lk/`, `/xml/`, XML-фиды |
| `sitemap.xml` | 200; 19 адресов = canonical всех страниц, кроме 404; дублей нет |
| 404 | отдаётся с кодом 404 через `ErrorDocument`; добавлены ссылки «Услуги», «Объекты», «Контакты» |
| Внутренние ссылки, файлы, якоря | 886 проверено, битых нет |
| JSON-LD | 19 блоков, типы и свойства соответствуют словарю Schema.org; крошки совпадают с видимыми |
| `alt`, `width`/`height` | у всех `<img>` в HTML есть |
| `curl_close()` | в коде ЛК вызовов нет, менять нечего |
| Секреты | `lk/config.local.php` в Git нет |

## Исправлено
- `/index.html` → `/` (301); `*.html/` → `*.html` (301); внутренние ссылки ведут на `/`.
- Папки без своей страницы (`/uslugi/`, `/katalog/`, `/images/` и т. п.) отдают 404.
- Подключена страница 404.
- `*.md` и `docs/` с сайта не отдаются.
- Организация (`RealEstateAgent`, подтип LocalBusiness) — на главной и «О компании»; `name` — юридическое название.
- `areaServed`: Петрозаводск, Республика Карелия (по заданию). Убраны районы, включая Подпорожский и Лодейнопольский Ленинградской обл.; они остаются в тексте главной.
- `alt` у фото специалистов на главной.

## Проверенные адреса
200: `/`, `/o-kompanii.html`, `/privacy.html`, `/404.html`, `/robots.txt`, `/sitemap.xml`;
`/uslugi/` + `prodazha-kvartir`, `prodazha-domov`, `prodazha-uchastkov`, `slozhnye-sdelki`, `alternativnye-sdelki`, `kommercheskaya-nedvizhimost`, `ipoteka`, `strahovanie` (`.html`);
`/katalog/` + `kvartiry`, `doma`, `uchastki`, `kommercheskaya`, `komnaty`, `arenda-kvartiry`, `arenda-kommercheskaya`, `garazhi` (`.html`).

301: `/index.html`, `/o-kompanii.html/`, `/uslugi/ipoteka.html/`, `/lk`. 404: `/uslugi`, `/uslugi/`, `/katalog/`, `/images/`, `/net-takoj`. 403: `/README.md`, `/xml/…`, `lk/config.local.php`, база.

`?utm_…` отдаёт 200, canonical ведёт на чистый адрес — поведение не менялось.

## Не проверено — нужен сервер
- [ ] Применяется ли корневой `.htaccess` на 1gb.ru (команды ниже). Если сайт отвечает 500 или 403, удалить блок `mod_rewrite`.
- [ ] `www` и http/https на тестовом домене; цепочки и циклы. Наши правила хост и схему не меняют.
- [ ] `lk/config.local.php`: `site_url = http://kristall-z6a.1gb.ru`, строк `telegram_*` нет.
- [ ] Внешние ссылки: Т-Банк, ВТБ, Газпромбанк, Совкомбанк, Домклик, `t.me/kristall_karelia_bot`, `vk.ru/kristall_karelia`, Яндекс Карты, 2ГИС.
- [ ] Rich Results Test / validator.schema.org (проверка по словарю их не заменяет).

```
curl -I http://kristall-z6a.1gb.ru/
curl -I http://www.kristall-z6a.1gb.ru/
curl -I https://kristall-z6a.1gb.ru/
curl -I http://kristall-z6a.1gb.ru/index.html
curl -I http://kristall-z6a.1gb.ru/net-takoj
```

## Дальше
**5A-2**
- Core Web Vitals не измерялись.
- Страниц разделов `/uslugi/` и `/katalog/` нет — решить, нужны ли.
- Карточки каталогов строит JavaScript без `width`/`height`; высота задана в CSS. Отдельных адресов у объектов нет.
- Неиспользуемые JPG в `images/` (`pav`, `svy`, `vvf`, `door`, `interior`, `entrance`, около 1,25 МБ): страницы берут WebP. `og.png` и `og-image.jpg` остаются не в WebP намеренно.

**5B:** домен, HTTPS, 301 со старого сайта.

**Заказчику**
- Достаточно ли `areaServed` без районов Ленинградской области.
- Проверить в Яндекс Вебмастере, загружаются ли XML-фиды при `Disallow: /lk/`; если нет — добавить `Allow: /lk/feeds/`.
- Калькулятор Домклик на iPhone в альбомной ориентации и в Safari на iPad (на узком телефоне он не встраивается).
