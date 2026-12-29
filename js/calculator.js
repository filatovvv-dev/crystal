/* Калькулятор Домклик: загружается только с согласия и при ширине от 768 px.
   Пока условия не выполнены, к серверам Домклик запросов нет. */
(function () {
    "use strict";
    var BASE = "https://ipoteka.domclick.ru/calc-reg/";
    var wide = window.matchMedia("(min-width: 768px)");
    var wrap = document.getElementById("calculatorWrap");
    var consentNote = document.getElementById("calculatorConsent");
    var phoneNote = document.getElementById("calculatorPhone");
    var saveError = document.getElementById("calculatorSaveError");
    var loaded = false;

    function load() {
        var frame = document.createElement("iframe");
        frame.id = "calculator-iframe";
        frame.title = "Ипотечный калькулятор Домклик";
        frame.setAttribute("frameborder", "no");
        // На сенсорных экранах прокрутку не запрещаем: если Домклик не подгонит высоту, низ не пропадёт
        if (!window.matchMedia("(pointer: coarse)").matches) frame.setAttribute("scrolling", "no");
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
        var show = wide.matches && accepted();
        if (show && !loaded) load();
        wrap.hidden = !show;
        consentNote.hidden = !wide.matches || accepted();
        phoneNote.hidden = wide.matches;
    }

    document.getElementById("calculatorAccept").addEventListener("click", function () {
        window.kristallConsent.set("accepted");
    });
    document.addEventListener("kristall:consent", function (e) {
        if (!e.detail.saved) { saveError.hidden = false; return; }
        /* По заданию: согласие на этой странице — перезагрузка; отзыв — тоже, чтобы выгрузить чужой скрипт. */
        if (e.detail.value === "accepted" ? wide.matches && !loaded : loaded) location.reload();
        else update();
    });
    function sync() {
        if (loaded && !accepted()) location.reload();
        else update();
    }
    window.addEventListener("storage", sync);
    window.addEventListener("pageshow", function (e) { if (e.persisted) sync(); });
    if (wide.addEventListener) wide.addEventListener("change", update);
    else wide.addListener(update);
    update();
})();
