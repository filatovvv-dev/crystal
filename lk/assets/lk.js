"use strict";
document.addEventListener("click", e => {
    const ask = e.target.closest("[data-confirm]");
    if (ask && !confirm(ask.dataset.confirm)) e.preventDefault();
    const copy = e.target.closest("[data-copy]");
    if (copy) {
        const input = document.getElementById(copy.dataset.copy);
        input.select();
        const done = () => { copy.textContent = "Скопировано"; };
        // navigator.clipboard есть только на HTTPS; на тестовом HTTP-домене копируем по-старому
        if (navigator.clipboard) navigator.clipboard.writeText(input.value).then(done);
        else if (document.execCommand("copy")) done();
    }
});
