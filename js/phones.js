/* Мобильные телефоны не лежат на сайте открытым текстом: здесь они собираются в браузере.
   Это защита от простых сборщиков, а не шифрование. */
(function () {
    "use strict";
    var KEY = "kristall";

    /* base64(XOR) -> номер с пробелами и дефисами */
    function decode(value) {
        var raw = atob(value), out = "";
        for (var i = 0; i < raw.length; i++) out += String.fromCharCode(raw.charCodeAt(i) ^ KEY.charCodeAt(i % KEY.length));
        return out.replace(/^7(\d{3})(\d{3})(\d\d)(\d\d)$/, "+7\u00a0$1\u00a0$2-$3-$4");
    }
    /* номера внутри текста объявления: [[p:...]] */
    function text(value) {
        return String(value || "").replace(/\[\[p:([A-Za-z0-9+\/=]+)\]\]/g, function (_, v) { return decode(v); });
    }
    function link(a, value) {
        var phone = decode(value);
        a.textContent = phone;
        a.href = "tel:" + phone.replace(/[^\d+]/g, "");
    }

    window.kristallPhones = { decode: decode, text: text, link: link };
    document.querySelectorAll("a[data-p]").forEach(function (a) { link(a, a.getAttribute("data-p")); });
})();
