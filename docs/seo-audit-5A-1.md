# Технический SEO-аудит 5A-1 (28.12.2026)

Проверено на локальном Apache 2.4 с PHP 8.3. **Сервер 1gb.ru из среды разработки недоступен.**

## Результаты

| Проверка | Результат |
|---|---|
| Индексация | Мета `noindex` только у `404.html` и в ЛК (намеренно). `X-Robots-Tag: noindex` — только для тестового хоста (намеренно, PR #20) |
| `robots.txt` | 200; закрыты `/lk/` и `/xml/`, остальное (в том числе `/feeds/`) открыто |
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
- `areaServed`: Петрозаводск (`City`), Республика Карелия, Подпорожский и Лодейнопольский районы Ленинградской области (`AdministrativeArea`) — как в тексте главной.
- Фиды, JSON каталогов и фото перенесены из `lk/feeds/` в `feeds/` (раздел ниже).
- `alt` у фото специалистов на главной.

## Перенос фидов

| Старый адрес | Новый адрес |
|---|---|
| `/lk/feeds/<ключ>/yandex_<код>.xml` | `/feeds/<ключ>/yandex_<код>.xml` |
| `/lk/feeds/public/<каталог>.json` | `/feeds/public/<каталог>.json` |
| `/lk/feeds/photos/<объект>/<файл>.webp` | `/feeds/photos/<объект>/<файл>.webp` |

`<ключ>` — секретные 32 символа сотрудника (не менялся), `<код>` — `vvf`, `prav`, `svy`. Фидов ЦИАН нет: генератор есть только для Яндекса (в бэклоге).
JSON: `kvartiry`, `doma`, `uchastki`, `kommercheskaya`, `komnaty`, `arenda-kvartiry`, `arenda-kommercheskaya`, `garazhi`.

**Внешние системы:** следов передачи ссылок в Яндекс Вебмастер или ЦИАН в репозитории нет. Ссылки видны сотрудникам в «Выгрузке». `Allow: /lk/feeds/` не добавлялся.

**Как переезжают файлы.** Первый запрос к `/lk/` переносит их сам, перестраивает фиды и удаляет старые JSON. До этого каталоги читают старое место. 301 срабатывает, когда файла по старому адресу уже нет. База не менялась: пути фото в ней прежние (`feeds/photos/…`).

**Настроенные 301** (правило `^lk/feeds/(.+)$` → `/feeds/$1`):
- `/lk/feeds/<ключ>/yandex_vvf.xml`, `yandex_prav.xml`, `yandex_svy.xml` (у каждого сотрудника свой ключ);
- `/lk/feeds/public/kvartiry.json`, `doma.json`, `uchastki.json`, `kommercheskaya.json`, `komnaty.json`, `arenda-kvartiry.json`, `arenda-kommercheskaya.json`, `garazhi.json`;
- `/lk/feeds/photos/<объект>/<файл>.webp`.

**Повторный запуск и сбои** (PHP CLI, права на папки намеренно сняты):
- не переносится один файл или не пишется JSON — ошибка в `lk/data/error.log`, фото целы, старый JSON не удаляется, следующий запрос к `/lk/` повторяет перенос;
- после исправления прав перенос завершается; повторный запуск ничего не меняет;
- пока перенос не завершён, ещё не перенесённые фото не видны в кабинете (на сайте видны).

`noindex` тестового домена снят только с `/feeds/`; на публичных страницах он остался.

**Проверка на локальном Apache** (обновление поверх старой версии с 20 объектами; перенесено 366 файлов):

```
/feeds/<ключ>/yandex_prav.xml      200 application/xml, без X-Robots-Tag
/feeds/public/kvartiry.json        200 application/json, без X-Robots-Tag
/feeds/photos/1/<файл>.webp        200 image/webp, без X-Robots-Tag
/lk/feeds/… (те же три)            301 -> /feeds/…
/ (тестовый домен)                 X-Robots-Tag: noindex, nofollow
/lk/data/kristall.sqlite           403
/xml/…                             403
/feeds/, /feeds/public/, /feeds/<ключ>/   404 (листинга нет)
```

`/lk/` закрыт для обхода в `robots.txt` целиком, `/feeds/` открыт, `/xml/` закрыт (и отдаёт 403), в `sitemap.xml` фидов нет.

**Правки:** `lk/lib/{app,feeds,objects,migration}.php`, `lk/api/users.php`, `lk/index.php`, `lk/templates/{object,check}.php`, `js/catalog.js` (`?v=4`), `robots.txt`, `.htaccess`, `feeds/.htaccess`, `.gitignore`, `README.md`. `config.local.php`, `sitemap.xml` и «Выгрузку» править не пришлось: адреса в ней строит генератор.

## Чек-лист 5B
- [ ] Заменить домен (команда в README): страницы, `robots.txt`, `sitemap.xml`, JSON-LD.
- [ ] Обновить `site_url`, затем фиды: из него строятся адреса фидов и фото. Передать площадкам новые ссылки.
- [ ] 301: `www.кристалл-карелия.рф` → без www; `kristall-karelia.ru` → новый домен; http → https; затем HSTS.
- [ ] Снять `noindex` тестового домена: на боевом он не срабатывает; если тестовый адрес больше не нужен, удалить блок в `.htaccess`.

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
- [ ] **Официальные валидаторы не запускались:** validator.schema.org и Rich Results Test из среды разработки недоступны. Проверить `/` и `/o-kompanii.html`. Проверка по словарю Schema.org их не заменяет.

```
curl -I http://kristall-z6a.1gb.ru/
curl -I http://www.kristall-z6a.1gb.ru/
curl -I https://kristall-z6a.1gb.ru/
curl -I http://kristall-z6a.1gb.ru/index.html
curl -I http://kristall-z6a.1gb.ru/net-takoj
```

### Результат `curl -I` (прислал заказчик после мержа PR #21)
| Адрес | Ответ |
|---|---|
| без www | 200, `noindex` — верно |
| www | 200 **без** `X-Robots-Tag` — ошибка, исправлена в 5A-2 |
| https | 302 на http, cookie `gbdmnredir` — поведение хостинга |
| `/index.html` | 301 на `/` |
| `/net-takoj` | 404, `noindex` |

Корневой `.htaccess` на 1gb.ru применяется.

## Дальше
**5A-2**
- Core Web Vitals не измерялись.
- Страниц разделов `/uslugi/` и `/katalog/` нет — решить, нужны ли.
- Карточки каталогов строит JavaScript без `width`/`height`; высота задана в CSS. Отдельных адресов у объектов нет.
- Неиспользуемые JPG в `images/` (`pav`, `svy`, `vvf`, `door`, `interior`, `entrance`, около 1,25 МБ): страницы берут WebP. `og.png` и `og-image.jpg` остаются не в WebP намеренно.

**5B:** домен, HTTPS, 301 со старого сайта.

**Заказчику**
- Достаточно ли `areaServed` без районов Ленинградской области.
- Если ссылки на фиды уже передавались площадкам — заменить на новые из раздела «Выгрузка».
- Убедиться в Яндекс Вебмастере, что фиды загружаются.
- Калькулятор Домклик на iPhone в альбомной ориентации и в Safari на iPad (на узком телефоне он не встраивается).
