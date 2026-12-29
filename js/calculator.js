/* Калькулятор Домклик: загружается только с согласия и только на компьютере
   (мышь или тачпад и ширина от 1024 px). На телефонах и планшетах — ссылки на банки.
   Пока условия не выполнены, к серверам Домклик запросов нет. */
(function () {
    "use strict";
    var BASE = "https://ipoteka.domclick.ru/calc-reg/";
    var desktop = window.matchMedia("(hover: hover) and (pointer: fine) and (min-width: 1024px)");
    var wrap = document.getElementById("calculatorWrap");
    var consentNote = document.getElementById("calculatorConsent");
    var mobileNote = document.getElementById("calculatorPhone");
    var saveError = document.getElementById("calculatorSaveError");
    var loaded = false;

    function load() {
        var frame = document.createElement("iframe");
        frame.id = "calculator-iframe";
        frame.title = "Ипотечный калькулятор Домклик";
        frame.setAttribute("frameborder", "no");
        frame.setAttribute("scrolling", "no");
        frame.width = "100%";
        frame.height = "600";
        frame.loading = "lazy";
        frame.src = BASE + "calculator.html";
        wrap.appendChild(frame);
        var script = document.createElement("script");
        script.src = BASE + "calculator-injector.js";
        document.body.appendChild(script);
        loaded = true;
    }
    function accepted() {
        return window.kristallConsent.get() === "accepted";
    }
    function update() {
        var show = desktop.matches && accepted();
        if (show && !loaded) load();
        wrap.hidden = !show;
        consentNote.hidden = !desktop.matches || accepted();
        mobileNote.hidden = desktop.matches;
    }

    document.getElementById("calculatorAccept").addEventListener("click", function () {
        window.kristallConsent.set("accepted");
    });
    document.addEventListener("kristall:consent", function (e) {
        if (!e.detail.saved) { saveError.hidden = false; return; }
        /* По заданию: согласие на этой странице — перезагрузка; отзыв — тоже, чтобы выгрузить чужой скрипт. */
        if (e.detail.value === "accepted" ? desktop.matches && !loaded : loaded) location.reload();
        else update();
    });
    function sync() {
        if (loaded && !accepted()) location.reload();
        else update();
    }
    window.addEventListener("storage", sync);
    window.addEventListener("pageshow", function (e) { if (e.persisted) sync(); });
    if (desktop.addEventListener) desktop.addEventListener("change", update);
    else desktop.addListener(update);
    update();
})();
