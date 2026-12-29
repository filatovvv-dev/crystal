/* ============ Каталоги: объекты из личного кабинета ============ */
(function () {
    "use strict";

    const $ = id => document.getElementById(id);
    const root = "../";

    /* Всё из фида выводим только как текст */
    function el(tag, className, content) {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (content) node.textContent = content;
        return node;
    }

    const grid = $("catalogGrid");
    const PLACEHOLDER = root + "images/" + grid.dataset.placeholder;
    const PERIOD = { month: " в месяц", day: " в сутки" };
    const price = o => o.price.toLocaleString("ru-RU") + (o.currency === "RUB" || o.currency === "RUR" ? " ₽" : " " + o.currency) + (PERIOD[o.period] || "");
    const photos = o => o.photos.length ? o.photos.map(p => root + p) : [PLACEHOLDER];

    function agentBlock(agent) {
        if (!agent) return null;
        const box = el("p", "item-card__agent", agent.name ? agent.name + ": " : "Агент: ");
        const link = el("a", "", agent.phone);
        if (agent.phoneEnc) window.kristallPhones.link(link, agent.phoneEnc);
        else link.href = "tel:" + agent.phone.replace(/[^\d+]/g, "");
        box.append(link);
        return box;
    }

    function params(list) {
        const ul = el("ul", "params");
        list.forEach(p => ul.append(el("li", "", p)));
        return ul;
    }

    function image(src, alt) {
        const img = el("img");
        img.alt = alt;
        img.width = 400;
        img.height = 200;
        img.loading = "lazy";
        img.src = src;
        return img;
    }

    let items = [];
    let current = null;
    const modal = $("objectModal");

    function card(o, i) {
        const article = el("article", "item-card");
        const media = el("div", "item-card__media");
        const img = image(photos(o)[0], o.photos.length ? o.title : "");
        // Первый ряд виден сразу: без отложенной загрузки, первое фото — в приоритете
        if (i < (window.innerWidth > 1024 ? 3 : window.innerWidth > 600 ? 2 : 1)) {
            img.loading = "eager";
            if (i === 0) img.fetchPriority = "high";
        }
        media.append(img);
        const body = el("div", "item-card__body");
        body.append(el("p", "item-card__price", price(o)), el("h3", "", o.title), el("p", "item-card__addr", o.address), params(o.params.slice(0, 3)));
        const agent = agentBlock(o.agent);
        if (agent) body.append(agent);
        const more = el("button", "link-btn", "Подробнее");
        more.type = "button";
        more.append(el("span", "sr-only", ": " + o.title));
        more.addEventListener("click", () => open(o));
        body.append(more);
        article.append(media, body);
        return article;
    }

    function render() {
        const district = $("district").value;
        const max = Number($("maxPrice").value);
        const sort = $("sortBy").value;
        const list = items
            .filter(o => (!district || o.district === district) && (!max || o.price <= max))
            .sort((a, b) => sort === "price-asc" ? a.price - b.price : sort === "price-desc" ? b.price - a.price : b.date.localeCompare(a.date));
        grid.replaceChildren(...list.map(card));
        $("catalogEmpty").hidden = list.length > 0 || items.length === 0;
    }

    function open(o) {
        current = o;
        $("mPhotos").replaceChildren(...photos(o).map((src, i) => image(src, o.photos.length ? `${o.title}, фото ${i + 1}` : "")));
        $("mPrice").textContent = price(o);
        $("mTitle").textContent = o.title;
        $("mAddr").textContent = o.address;
        $("mParams").replaceWith(Object.assign(params(o.params), { id: "mParams" }));
        $("mDesc").textContent = o.description;
        const agent = agentBlock(o.agent);
        $("mAgent").replaceChildren(...(agent ? [agent] : []));
        modal.showModal();
    }

    modal.addEventListener("click", e => {
        if (e.target === modal || e.target.closest("[data-close]")) modal.close();
    });
    $("mToForm").addEventListener("click", () => {
        modal.close();
        const form = $("leadForm");
        form.dataset.topic = "Объект из каталога";
        $("fType").value = "";
        $("fMsg").value = `Интересует объект №${current.id}: ${current.title}, ${current.address}, ${price(current)}`;
        $("contact").scrollIntoView();
        $("fName").focus({ preventScroll: true });
    });

    ["district", "maxPrice", "sortBy"].forEach(id => $(id).addEventListener("change", render));

    function status(message) {
        grid.classList.add("is-done");
        $("catalogStatus").textContent = message;
        $("catalogStatus").hidden = false;
    }

    const load = url => fetch(url, { cache: "no-cache" }).then(r => { if (!r.ok) throw new Error(r.status); return r.json(); });
    const source = grid.dataset.source + ".json";

    // Источник — личный кабинет (feeds/public/). Пока перенос объектов не выполнен (нет отметки exclusive),
    // добавляются прежние объекты из data/; совпадающие номера не повторяются.
    load(root + "feeds/public/" + source)
        // пока кабинет не перенёс фиды на новое место, читаем старое
        .catch(() => load(root + "lk/feeds/public/" + source)).catch(() => null)
        .then(own => {
            if (own && own.exclusive) return own;
            return load(root + "data/" + source).then(data => {
                if (!own) return data;
                const ids = new Set(own.items.map(o => o.id));
                return { generatedAt: data.generatedAt || own.generatedAt, items: [...own.items, ...data.items.filter(o => !ids.has(o.id))] };
            });
        })
        .then(data => {
            items = data.items.filter(o => o.status === "active");
            const show = window.kristallPhones.text;
            items.forEach(o => { o.title = show(o.title); o.address = show(o.address); o.description = show(o.description); o.params = o.params.map(show); });
            if (!items.length) {
                return status(data.generatedAt ? "Сейчас объектов в этом разделе нет. Позвоните нам — поможем с поиском." : "Каталог обновляется. Актуальные предложения уточняйте по телефону +7 8142 555-000.");
            }
            [...new Set(items.map(o => o.district).filter(Boolean))].sort((a, b) => a.localeCompare(b, "ru"))
                .forEach(d => $("district").add(new Option(d, d)));
            $("catalogControls").hidden = false;
            render();
        })
        .catch(() => status("Не удалось загрузить каталог. Обновите страницу или позвоните +7 8142 555-000."));
})();
