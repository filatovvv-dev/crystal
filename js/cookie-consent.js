/* Согласие на сторонние cookie, Яндекс Метрика (только после «Принять»). Выбор хранится в localStorage; нет доступа к нему — согласия нет.
   При изменении политики увеличьте VERSION: выбор спросят заново. */
(function () {
    "use strict";
    var KEY = "kristall_cookie_consent", VERSION = "3";
    var privacyUrl = new URL("../privacy.html", document.currentScript.src).href;
    var METRIKA_ID = 838414;
    var banner = null, counting = false;

    function startMetrika() {
        if (counting) return;
        counting = true;
        window.ym = window.ym || function () { (window.ym.a = window.ym.a || []).push(arguments); };
        window.ym.l = Date.now();
        var script = document.createElement("script");
        script.async = true;
        script.src = "https://mc.yandex.ru/metrika/tag.js";
        document.head.appendChild(script);
        // Вебвизор не включаем: он записывает действия посетителя, включая ввод в форму
        window.ym(METRIKA_ID, "init", { clickmap: true, trackLinks: true, accurateTrackBounce: true });
    }
    /* Отзыв согласия: запретить счётчик, удалить его cookie и записи, перезагрузить страницу без него */
    function stopMetrika() {
        if (!counting) return;
        window["disableYaCounter" + METRIKA_ID] = true;
        var parts = location.hostname.split(".");
        var domains = [""].concat(parts.map(function (_, i) { return "; domain=." + parts.slice(i).join("."); }));
        document.cookie.split(";").forEach(function (pair) {
            var name = pair.split("=")[0].trim();
            // cookie самих доменов Яндекса (там же обычно yandexuid и yuidss) из скрипта сайта удалить нельзя
            if (name.indexOf("_ym") !== 0 && name !== "yandexuid" && name !== "yuidss") return;
            domains.forEach(function (domain) { document.cookie = name + "=; max-age=0; path=/" + domain; });
        });
        try {
            Object.keys(localStorage).forEach(function (key) { if (key.indexOf("_ym") === 0) localStorage.removeItem(key); });
        } catch (e) { /* хранилище недоступно */ }
        location.reload();
    }

    function get() {
        try {
            if (localStorage.getItem(KEY + "_version") !== VERSION) return null;
            var v = localStorage.getItem(KEY);
            return v === "accepted" || v === "declined" ? v : null;
        } catch (e) { return null; }
    }
    function set(value) {
        var saved = true;
        try {
            localStorage.setItem(KEY, value);
            localStorage.setItem(KEY + "_version", VERSION);
            localStorage.setItem(KEY + "_date", new Date().toISOString());
        } catch (e) { saved = false; }
        close();
        document.dispatchEvent(new CustomEvent("kristall:consent", { detail: { value: value, saved: saved } }));
        if (value === "accepted") startMetrika();
        else stopMetrika();
    }
    function close() {
        if (!banner) return;
        banner.remove();
        banner = null;
        document.body.style.paddingBottom = "";
    }
    function reserve() {
        if (banner) document.body.style.paddingBottom = banner.offsetHeight + "px";
    }
    function open() {
        if (banner) return;
        banner = document.createElement("div");
        banner.className = "cookie";
        banner.setAttribute("role", "dialog");
        banner.setAttribute("aria-label", "Согласие на использование cookie");
        banner.innerHTML =
            '<p>Строго необходимые cookie используются для работы сайта. С вашего согласия подключаются аналитика Яндекс Метрика ' +
            'и калькулятор Домклик на компьютерах — сторонние сервисы со своими cookie. <a class="cookie__link">Подробнее</a></p>' +
            '<div class="cookie__actions"><button type="button" data-value="accepted">Принять</button>' +
            '<button type="button" data-value="declined">Отклонить</button></div>';
        banner.querySelector("a").href = privacyUrl;
        banner.addEventListener("click", function (e) {
            var value = e.target.getAttribute("data-value");
            if (value) set(value);
        });
        document.body.insertBefore(banner, document.body.firstChild);
        reserve();
    }

    function show() {
        open();
        banner.querySelector("button").focus();
    }

    window.kristallConsent = { get: get, set: set, open: show };

    var bottom = document.querySelector(".footer__bottom");
    if (bottom) {
        var button = document.createElement("button");
        button.type = "button";
        button.className = "cookie-settings";
        button.textContent = "Настройки cookie";
        button.addEventListener("click", show);
        bottom.appendChild(button);
    }
    window.addEventListener("resize", reserve);
    // согласие отозвано в другой вкладке или до возврата по кнопке «Назад»
    function sync() { if (get() !== "accepted") stopMetrika(); }
    window.addEventListener("storage", sync);
    window.addEventListener("pageshow", function () { sync(); if (get()) close(); });
    if (!get()) open();
    if (get() === "accepted") startMetrika();
})();
