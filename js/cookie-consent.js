/* Согласие на сторонние cookie. Выбор хранится в localStorage; нет доступа к нему — согласия нет.
   При изменении политики увеличьте VERSION: выбор спросят заново. */
(function () {
    "use strict";
    var KEY = "kristall_cookie_consent", VERSION = "2";
    var privacyUrl = new URL("../privacy.html", document.currentScript.src).href;
    var banner = null;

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
            '<p>Строго необходимые cookie используются для работы сайта. Калькулятор Домклик — сторонний сервис со своими cookie, ' +
            'он загружается только с вашего согласия. <a class="cookie__link">Подробнее</a></p>' +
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

    window.kristallConsent = { get: get, set: set };

    var bottom = document.querySelector(".footer__bottom");
    if (bottom) {
        var button = document.createElement("button");
        button.type = "button";
        button.className = "cookie-settings";
        button.textContent = "Настройки cookie";
        button.addEventListener("click", function () {
            open();
            banner.querySelector("button").focus();
        });
        bottom.appendChild(button);
    }
    window.addEventListener("resize", reserve);
    window.addEventListener("pageshow", function () { if (get()) close(); });
    if (!get()) open();
})();
