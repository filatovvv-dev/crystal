/* ============ Логика сайта «Северный Дом» ============ */
(function () {
    "use strict";

    /* ---------- Форматирование цены ---------- */
    function fmtPrice(n) {
        return n.toLocaleString("ru-RU") + " ₽";
    }
    function pricePerSqm(o) {
        if (!o.area || o.type === "land") return "";
        return Math.round(o.price / o.area).toLocaleString("ru-RU") + " ₽/м²";
    }

    /* ---------- Состояние каталога ---------- */
    let currentFilter = "all";
    let currentSort = "default";

    const grid = document.getElementById("catalogGrid");
    const emptyMsg = document.getElementById("catalogEmpty");

    /* Фоновые плейсхолдеры вместо фото (SVG data-uri) */
    const BG = {
        flat: "url('images/flats.svg')",
        house: "url('images/houses.svg')",
        land: "url('images/land.svg')",
        commerce: "url('images/commercial.svg')"
    };

    function getVisible() {
        let list = OBJECTS.filter(o => currentFilter === "all" || o.type === currentFilter);
        switch (currentSort) {
            case "price-asc":  list = [...list].sort((a, b) => a.price - b.price); break;
            case "price-desc": list = [...list].sort((a, b) => b.price - a.price); break;
            case "area-desc":  list = [...list].sort((a, b) => b.area - a.area); break;
            case "date-desc":  list = [...list].sort((a, b) => b.dateAdded.localeCompare(a.dateAdded)); break;
        }
        return list;
    }

    function renderCatalog() {
        const list = getVisible();
        grid.innerHTML = list.map(o => `
            <article class="item-card" data-id="${o.id}">
                <div class="item-card__media" style="background-image:${BG[o.type]}">
                    ${o.badge ? `<span class="badge ${o.badge === "Новое" ? "badge--new" : ""}">${o.badge}</span>` : ""}
                </div>
                <div class="item-card__body">
                    <div class="item-card__price">${fmtPrice(o.price)}</div>
                    <div class="item-card__psn">${pricePerSqm(o)} · ${TYPE_LABELS[o.type]}</div>
                    <h3 class="item-card__title">${o.title}</h3>
                    <p class="item-card__addr">📍 ${o.address}</p>
                    <div class="item-card__params">
                        ${o.params.slice(0, 3).map(p => `<span class="param">${p}</span>`).join("")}
                    </div>
                    <button class="item-card__btn" data-open="${o.id}">Подробнее и контакты агента</button>
                </div>
            </article>
        `).join("");
        emptyMsg.hidden = list.length > 0;
    }

    /* ---------- Фильтры ---------- */
    document.getElementById("filters").addEventListener("click", e => {
        const btn = e.target.closest(".filter-btn");
        if (!btn) return;
        document.querySelectorAll(".filter-btn").forEach(b => b.classList.remove("is-active"));
        btn.classList.add("is-active");
        currentFilter = btn.dataset.type;
        renderCatalog();
    });

    /* Быстрые ссылки из блока «Что мы продаём» */
    document.querySelectorAll(".category-card__link").forEach(link => {
        link.addEventListener("click", () => {
            const t = link.dataset.filter;
            const target = document.querySelector(`.filter-btn[data-type="${t}"]`);
            if (target) target.click();
        });
    });

    /* ---------- Сортировка ---------- */
    document.getElementById("sortBy").addEventListener("change", e => {
        currentSort = e.target.value;
        renderCatalog();
    });

    /* ---------- Модальное окно объекта ---------- */
    const modalHTML = `
        <div class="modal" id="objectModal" aria-hidden="true" role="dialog">
            <div class="modal__overlay" data-close></div>
            <div class="modal__window">
                <button class="modal__close" data-close aria-label="Закрыть">×</button>
                <div class="modal__media" id="mMedia"></div>
                <div class="modal__price" id="mPrice"></div>
                <h3 class="modal__title" id="mTitle"></h3>
                <p class="modal__addr" id="mAddr"></p>
                <div class="modal__params" id="mParams"></div>
                <p class="modal__desc" id="mDesc"></p>
                <div class="modal__cta">
                    <a class="btn btn--dark" href="tel:+78142550055">Позвонить: +7 (8142) 55-00-55</a>
                    <button class="btn btn--outline" id="mToForm">Оставить заявку</button>
                </div>
            </div>
        </div>`;
    document.body.insertAdjacentHTML("beforeend", modalHTML);
    const modal = document.getElementById("objectModal");

    function openModal(id) {
        const o = OBJECTS.find(x => x.id === Number(id));
        if (!o) return;
        document.getElementById("mMedia").style.backgroundImage = BG[o.type];
        document.getElementById("mPrice").textContent = fmtPrice(o.price);
        document.getElementById("mTitle").textContent = o.title + " — " + TYPE_LABELS[o.type];
        document.getElementById("mAddr").textContent = "📍 Петрозаводск и окрестности: " + o.address;
        document.getElementById("mParams").innerHTML =
            o.params.map(p => `<span class="param">${p}</span>`).join("") +
            (o.year ? `<span class="param">год постройки: ${o.year}</span>` : "") +
            (pricePerSqm(o) ? `<span class="param">${pricePerSqm(o)}</span>` : "");
        document.getElementById("mDesc").textContent = o.desc;
        modal.classList.add("is-open");
        modal.setAttribute("aria-hidden", "false");
        document.body.style.overflow = "hidden";
    }
    function closeModal() {
        modal.classList.remove("is-open");
        modal.setAttribute("aria-hidden", "true");
        document.body.style.overflow = "";
    }
    grid.addEventListener("click", e => {
        const btn = e.target.closest("[data-open]");
        if (btn) openModal(btn.dataset.open);
    });
    modal.addEventListener("click", e => {
        if (e.target.hasAttribute("data-close")) closeModal();
    });
    document.addEventListener("keydown", e => {
        if (e.key === "Escape") closeModal();
    });
    document.getElementById("mToForm").addEventListener("click", () => {
        closeModal();
        document.getElementById("contact").scrollIntoView({ behavior: "smooth" });
        const msg = document.getElementById("fMsg");
        setTimeout(() => msg.focus(), 500);
    });

    /* ---------- Бургер-меню ---------- */
    const burger = document.getElementById("burger");
    const nav = document.getElementById("nav");
    burger.addEventListener("click", () => {
        burger.classList.toggle("is-open");
        nav.classList.toggle("is-open");
    });
    nav.addEventListener("click", e => {
        if (e.target.tagName === "A") {
            burger.classList.remove("is-open");
            nav.classList.remove("is-open");
        }
    });

    /* ---------- Валидация формы ---------- */
    const form = document.getElementById("leadForm");
    const success = document.getElementById("formSuccess");

    function setError(input, on) {
        input.closest(".form__group").classList.toggle("has-error", on);
    }

    form.addEventListener("submit", e => {
        e.preventDefault();
        const name = document.getElementById("fName");
        const phone = document.getElementById("fPhone");
        let ok = true;

        if (name.value.trim().length < 2) { setError(name, true); ok = false; }
        else setError(name, false);

        const digits = phone.value.replace(/\D/g, "");
        if (digits.length < 10) { setError(phone, true); ok = false; }
        else setError(phone, false);

        if (!ok) return;

        // Демонстрационный сайт: имитация отправки
        console.log("Заявка:", {
            name: name.value.trim(),
            phone: phone.value.trim(),
            type: document.getElementById("fType").value,
            message: document.getElementById("fMsg").value.trim()
        });
        form.reset();
        success.hidden = false;
        setTimeout(() => (success.hidden = true), 6000);
    });

    /* Лёгкая маска телефона */
    document.getElementById("fPhone").addEventListener("input", function () {
        let d = this.value.replace(/\D/g, "");
        if (d.startsWith("8")) d = "7" + d.slice(1);
        if (d && !d.startsWith("7")) d = "7" + d;
        d = d.slice(0, 11);
        let out = "";
        if (d.length) out = "+7";
        if (d.length > 1) out += " (" + d.slice(1, 4);
        if (d.length >= 4) out += ") " + d.slice(4, 7);
        if (d.length >= 7) out += "-" + d.slice(7, 9);
        if (d.length >= 9) out += "-" + d.slice(9, 11);
        this.value = out;
    });

    /* ---------- Инициализация ---------- */
    renderCatalog();
})();
