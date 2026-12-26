"use strict";
document.addEventListener("click", e => {
    const ask = e.target.closest("[data-confirm]");
    if (ask && !confirm(ask.dataset.confirm)) e.preventDefault();
    const copy = e.target.closest("[data-copy]");
    if (copy) {
        const input = document.getElementById(copy.dataset.copy);
        input.select();
        navigator.clipboard.writeText(input.value).then(() => { copy.textContent = "Скопировано"; });
    }
});
