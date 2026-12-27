/* ============ Логика сайта агентства «Кристалл» ============ */
(function () {
    "use strict";

    const EMAIL = "mail@kristall-karelia.ru";
    const MIN_FILL_MS = 3000;
    const $ = id => document.getElementById(id);

    /* ---------- Меню ---------- */
    const burger = $("burger");
    const nav = $("nav");
    function toggleMenu(open) {
        burger.classList.toggle("is-open", open);
        nav.classList.toggle("is-open", open);
        burger.setAttribute("aria-expanded", String(open));
    }
    burger.addEventListener("click", () => toggleMenu(!nav.classList.contains("is-open")));
    nav.addEventListener("click", e => { if (e.target.closest("a")) toggleMenu(false); });
    document.addEventListener("keydown", e => { if (e.key === "Escape") toggleMenu(false); });

    $("year").textContent = new Date().getFullYear();

    /* ---------- Форма заявки (письмо из почтовой программы посетителя) ---------- */
    const form = $("leadForm");
    const defaultTopic = (form && form.dataset.topic) || "Консультация";

    if (form) {
        const result = $("formResult");
        let letter = "";
        document.querySelectorAll('a[href="#contact"]').forEach(a =>
            a.addEventListener("click", () => { form.dataset.topic = a.dataset.topic || defaultTopic; }));

        const alertBox = $("formAlert");
        function check(input, error) {
            const group = input.closest(".form__group");
            group.classList.toggle("has-error", Boolean(error));
            input.setAttribute("aria-invalid", String(Boolean(error)));
            if (error) group.querySelector(".form__error").textContent = error;
            return !error;
        }

        function contactError(value) {
            if (!value) return "Укажите телефон, e-mail или ник в Telegram";
            if (value.startsWith("@")) return /^@\w{5,32}$/.test(value) ? "" : "Ник в Telegram: от 5 латинских букв, цифр или _ после @";
            if (value.includes("@")) return /^\S+@\S+\.\S+$/.test(value) ? "" : "Проверьте e-mail: например, name@mail.ru";
            if (!/^[\d\s()+-]+$/.test(value)) return "Введите номер телефона, e-mail или @ник в Telegram";
            return value.replace(/\D/g, "").length >= 10 ? "" : "В номере телефона должно быть не менее 10 цифр";
        }

        function stop(message) {
            alertBox.textContent = message;
            alertBox.hidden = false;
        }

        form.addEventListener("submit", e => {
            e.preventDefault();
            alertBox.hidden = true;
            result.hidden = true;
            const name = $("fName"), contact = $("fContact"), agree = $("fAgree");
            const value = contact.value.trim();
            const invalid = [
                [name, name.value.trim().length >= 2 ? "" : "Укажите имя: не менее двух букв"],
                [contact, contactError(value)],
                [agree, agree.checked ? "" : "Отметьте согласие: без него мы не можем принять заявку"]
            ].filter(([input, error]) => !check(input, error));
            if (invalid.length) { invalid[0][0].focus(); return; }

            /* Защита от автоматического заполнения: скрытое поле и минимальная задержка */
            if ($("fTrap").value) return stop("Заполнено служебное поле. Обновите страницу или позвоните нам: +7 8142 555-000.");
            if (performance.now() < MIN_FILL_MS) return stop("Форма заполнена слишком быстро. Подождите пару секунд и нажмите кнопку ещё раз.");

            const topic = form.dataset.topic || defaultTopic;
            const subject = "Заявка с сайта: " + topic;
            letter = [
                "Имя: " + name.value.trim(),
                "Связаться: " + value,
                "Тема: " + topic,
                ($("fType").dataset.letter || "Что планирую продать") + ": " + ($("fType").value || "не указано"),
                "Комментарий: " + ($("fMsg").value.trim() || "—"),
                "",
                "Даю согласие на обработку персональных данных (https://kristall-karelia.ru/privacy.html)."
            ].join("\n");

            result.hidden = false;
            window.location.href = `mailto:${EMAIL}?subject=${encodeURIComponent(subject)}&body=${encodeURIComponent(letter)}`;
        });
        form.addEventListener("input", () => { result.hidden = true; alertBox.hidden = true; });

        $("copyLetter").addEventListener("click", e => {
            const done = text => { e.target.textContent = text; };
            if (!navigator.clipboard) return done("Не удалось скопировать");
            navigator.clipboard.writeText(letter).then(
                () => done("Текст скопирован"),
                () => done("Не удалось скопировать"));
        });
    }
})();
