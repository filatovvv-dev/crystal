/* Переключатель темы. Саму тему до отрисовки ставит короткий скрипт в <head>. */
(function () {
    "use strict";
    var KEY = "kristall_theme";
    var root = document.documentElement;
    var system = window.matchMedia("(prefers-color-scheme: dark)");
    var meta = document.querySelector('meta[name="theme-color"]');
    var lightColor = meta && meta.content;
    var buttons = [], reset = null;

    function read() {
        try {
            var v = localStorage.getItem(KEY);
            return v === "dark" || v === "light" ? v : null;
        } catch (e) { return null; }
    }
    var choice = read();

    function apply() {
        var theme = choice || (system.matches ? "dark" : "light");
        root.setAttribute("data-theme", theme);
        if (meta) meta.content = theme === "dark" ? "#1e2228" : lightColor;
        var label = theme === "dark" ? "Светлая тема" : "Тёмная тема";
        buttons.forEach(function (b) {
            b.setAttribute("aria-label", "Включить: " + label.toLowerCase());
            b.title = label;
            b.querySelector("span").textContent = label;
        });
        if (reset) reset.hidden = !choice;
    }
    function choose(value) {
        choice = value;
        try {
            if (value) localStorage.setItem(KEY, value);
            else localStorage.removeItem(KEY);
        } catch (e) { /* без хранилища выбор действует до перехода на другую страницу */ }
        apply();
    }
    function makeButton(className) {
        var b = document.createElement("button");
        b.type = "button";
        b.className = "theme-toggle " + className;
        /* Луна в светлой теме, солнце в тёмной: что включится по нажатию */
        b.innerHTML = '<svg class="theme-toggle__moon" viewBox="0 0 24 24" aria-hidden="true"><path d="M20 14.5A8.5 8.5 0 0 1 9.5 4a8.5 8.5 0 1 0 10.5 10.5z"/></svg>' +
            '<svg class="theme-toggle__sun" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3M5 5l2 2M17 17l2 2M19 5l-2 2M7 17l-2 2"/></svg><span></span>';
        b.addEventListener("click", function () {
            choose(root.getAttribute("data-theme") === "dark" ? "light" : "dark");
        });
        buttons.push(b);
        return b;
    }

    var header = document.querySelector(".header__inner");
    var burger = document.getElementById("burger");
    var nav = document.getElementById("nav");
    if (header && burger) header.insertBefore(makeButton("theme-toggle--header"), burger);
    if (nav) nav.appendChild(makeButton("theme-toggle--menu"));

    var bottom = document.querySelector(".footer__bottom");
    if (bottom) {
        reset = document.createElement("button");
        reset.type = "button";
        reset.className = "cookie-settings";
        reset.textContent = "Тема как в системе";
        reset.addEventListener("click", function () { choose(null); });
        bottom.appendChild(reset);
    }

    var onSystem = function () { if (!choice) apply(); };
    if (system.addEventListener) system.addEventListener("change", onSystem);
    else system.addListener(onSystem);
    window.addEventListener("storage", function () { choice = read(); apply(); });
    window.addEventListener("pageshow", function (e) { if (e.persisted) { choice = read(); apply(); } });
    apply();
})();
