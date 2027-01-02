/* ============ Логика сайта агентства «Кристалл» ============ */
(function () {
    "use strict";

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

    /* ---------- Форма заявки: отправка на api/lead.php (без JavaScript — обычным POST) ---------- */
    const form = $("leadForm");
    const defaultTopic = (form && form.dataset.topic) || "Консультация";

    if (form) {
        const result = $("formResult");
        const alertBox = $("formAlert");
        const button = form.querySelector("button[type=submit]");
        const buttonText = button.textContent;
        let sending = false;
        // свои сообщения об ошибках вместо браузерных (без JavaScript остаются браузерные)
        form.noValidate = true;
        document.querySelectorAll('a[href="#contact"]').forEach(a =>
            a.addEventListener("click", () => { form.dataset.topic = a.dataset.topic || defaultTopic; }));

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

        function fail(message) {
            $("formAlertText").textContent = message;
            alertBox.hidden = false;
        }

        function busy(state) {
            sending = state;
            button.disabled = state;
            button.textContent = state ? "Отправляем…" : buttonText;
        }

        form.addEventListener("submit", e => {
            e.preventDefault();
            if (sending) return;
            alertBox.hidden = true;
            result.hidden = true;
            const name = $("fName"), contact = $("fContact"), agree = $("fAgree");
            const invalid = [
                [name, name.value.trim().length >= 2 ? "" : "Укажите имя: не менее двух букв"],
                [contact, contactError(contact.value.trim())],
                [agree, agree.checked ? "" : "Отметьте согласие: без него мы не можем принять заявку"]
            ].filter(([input, error]) => !check(input, error));
            if (invalid.length) { invalid[0][0].focus(); return; }
            if (performance.now() < MIN_FILL_MS) return fail("Форма заполнена слишком быстро. Подождите пару секунд и нажмите кнопку ещё раз.");

            form.elements.topic.value = form.dataset.topic || defaultTopic;
            form.elements.elapsed.value = Math.round(performance.now());
            busy(true);
            const abort = new AbortController();
            const timer = setTimeout(() => abort.abort(), 40000);
            fetch(form.getAttribute("action"), {
                method: "POST",
                headers: { Accept: "application/json" },
                body: new URLSearchParams(new FormData(form)),
                signal: abort.signal
            })
                .then(response => response.json())
                .then(data => {
                    if (!data.ok) return fail(data.error || "Не удалось отправить заявку.");
                    form.reset();
                    result.hidden = false;
                })
                .catch(() => fail("Не удалось отправить заявку. Проверьте связь и попробуйте ещё раз."))
                .finally(() => { clearTimeout(timer); busy(false); });
        });
        form.addEventListener("input", () => { result.hidden = true; alertBox.hidden = true; });
    }
})();
