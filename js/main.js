/* ============ Логика сайта агентства «Кристалл» ============ */
(function () {
    "use strict";

    const EMAIL = "mail@kristall-karelia.ru";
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
    let topic = defaultTopic;

    if (form) {
        const result = $("formResult");
        let letter = "";
        document.querySelectorAll('a[href="#contact"]').forEach(a =>
            a.addEventListener("click", () => { topic = a.dataset.topic || defaultTopic; }));

        function check(input, ok) {
            input.closest(".form__group").classList.toggle("has-error", !ok);
            input.setAttribute("aria-invalid", String(!ok));
            return ok;
        }

        form.addEventListener("submit", e => {
            e.preventDefault();
            const name = $("fName"), contact = $("fContact"), agree = $("fAgree");
            const value = contact.value.trim();
            const invalid = [
                [name, name.value.trim().length >= 2],
                [contact, /^\S+@\S+\.\S+$/.test(value) || (/^[\d\s()+-]+$/.test(value) && value.replace(/\D/g, "").length >= 10)],
                [agree, agree.checked]
            ].filter(([input, ok]) => !check(input, ok));
            if (invalid.length) { invalid[0][0].focus(); return; }

            const subject = "Заявка с сайта: " + topic;
            letter = [
                "Имя: " + name.value.trim(),
                "Связаться: " + value,
                "Тема: " + topic,
                ...($("fType") ? ["Что планирую продать: " + ($("fType").value || "не указано")] : []),
                "Комментарий: " + ($("fMsg").value.trim() || "—"),
                "",
                "Даю согласие на обработку персональных данных (https://kristall-karelia.ru/privacy.html)."
            ].join("\n");

            result.hidden = false;
            window.location.href = `mailto:${EMAIL}?subject=${encodeURIComponent(subject)}&body=${encodeURIComponent(letter)}`;
        });
        form.addEventListener("input", () => { result.hidden = true; });

        $("copyLetter").addEventListener("click", e => {
            const done = text => { e.target.textContent = text; };
            if (!navigator.clipboard) return done("Не удалось скопировать");
            navigator.clipboard.writeText(letter).then(
                () => done("Текст скопирован"),
                () => done("Не удалось скопировать"));
        });
    }

    /* Каталог есть только на главной */
    const grid = $("catalogGrid");
    if (!grid) return;

    /* ---------- Каталог ---------- */
    const PLACEHOLDER = {
        flat: "images/flats.svg",
        house: "images/houses.svg",
        land: "images/land.svg",
        commerce: "images/commercial.svg"
    };
    const state = { type: "all", district: "", maxPrice: 0, sort: "date-desc" };

    const fmt = n => n.toLocaleString("ru-RU");
    const unitPrice = o => fmt(Math.round(o.price / o.area)) + (o.type === "land" ? " ₽ за сотку" : " ₽/м²");
    const photos = o => (o.photos && o.photos.length ? o.photos : [PLACEHOLDER[o.type]]);
    const comparators = {
        "date-desc": (a, b) => b.dateAdded.localeCompare(a.dateAdded),
        "price-asc": (a, b) => a.price - b.price,
        "price-desc": (a, b) => b.price - a.price
    };

    function render() {
        const list = OBJECTS
            .filter(o => (state.type === "all" || o.type === state.type) &&
                         (!state.district || o.district === state.district) &&
                         (!state.maxPrice || o.price <= state.maxPrice))
            .sort(comparators[state.sort]);

        grid.innerHTML = list.map(o => `
            <article class="item-card">
                <div class="item-card__media">
                    <img src="${photos(o)[0]}" alt="${o.photos ? o.title : ""}" loading="lazy">
                    ${DEMO_MODE ? '<span class="badge">Пример</span>' : ""}
                </div>
                <div class="item-card__body">
                    <p class="item-card__price">${fmt(o.price)} ₽</p>
                    <p class="item-card__unit">${unitPrice(o)}</p>
                    <h3>${o.title}</h3>
                    <p class="item-card__addr">${o.address}</p>
                    <ul class="params">${o.params.slice(0, 3).map(p => `<li>${p}</li>`).join("")}</ul>
                    <button type="button" class="link-btn" data-open="${o.id}">Подробнее<span class="sr-only">: ${o.title}</span></button>
                </div>
            </article>`).join("");
        $("catalogEmpty").hidden = list.length > 0;
    }

    function setType(type) {
        state.type = type;
        document.querySelectorAll(".filter-btn").forEach(b => {
            const active = b.dataset.type === type;
            b.classList.toggle("is-active", active);
            b.setAttribute("aria-pressed", String(active));
        });
        render();
    }

    [...new Set(OBJECTS.map(o => o.district))].sort((a, b) => a.localeCompare(b, "ru"))
        .forEach(d => $("district").add(new Option(d, d)));
    $("demoNote").hidden = !DEMO_MODE;

    $("filters").addEventListener("click", e => {
        const btn = e.target.closest(".filter-btn");
        if (btn) setType(btn.dataset.type);
    });
    document.querySelectorAll("[data-filter]").forEach(a =>
        a.addEventListener("click", () => {
            state.district = ""; state.maxPrice = 0;
            $("district").value = ""; $("maxPrice").value = "";
            setType(a.dataset.filter);
        }));
    $("district").addEventListener("change", e => { state.district = e.target.value; render(); });
    $("maxPrice").addEventListener("change", e => { state.maxPrice = Number(e.target.value); render(); });
    $("sortBy").addEventListener("change", e => { state.sort = e.target.value; render(); });

    /* ---------- Карточка объекта ---------- */
    const modal = $("objectModal");
    let current = null;

    grid.addEventListener("click", e => {
        const btn = e.target.closest("[data-open]");
        if (!btn) return;
        current = OBJECTS.find(o => o.id === Number(btn.dataset.open));
        $("mPhotos").innerHTML = photos(current)
            .map(src => `<img src="${src}" alt="${current.photos ? current.title : ""}">`).join("");
        $("mPrice").textContent = fmt(current.price) + " ₽";
        $("mTitle").textContent = current.title;
        $("mAddr").textContent = TYPE_LABELS[current.type] + " · " + current.address + (DEMO_MODE ? " · пример объявления" : "");
        $("mParams").innerHTML = [...current.params, unitPrice(current)].map(p => `<li>${p}</li>`).join("");
        $("mDesc").textContent = current.desc;
        modal.showModal();
    });
    modal.addEventListener("click", e => {
        if (e.target === modal || e.target.closest("[data-close]")) modal.close();
    });
    $("mToForm").addEventListener("click", () => {
        modal.close();
        topic = "Объект из каталога";
        $("fType").value = "";
        $("fMsg").value = `Интересует объект: ${current.title}, ${current.address}, ${fmt(current.price)} ₽`;
        $("contact").scrollIntoView();
        $("fName").focus({ preventScroll: true });
    });

    render();
})();
