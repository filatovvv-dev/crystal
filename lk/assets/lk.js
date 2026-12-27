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

// Фото уменьшаются в браузере до отправки: лимит хостинга на файл бывает всего 2 МБ
const photos = document.querySelector("input[data-resize]");
if (photos) {
    const note = document.getElementById("photoNote");
    const save = photos.form.querySelector('button[value="save"]');
    const shrink = async file => {
        const bitmap = await createImageBitmap(file, { imageOrientation: "from-image" });
        const scale = Math.min(1, 1280 / Math.max(bitmap.width, bitmap.height));
        const canvas = document.createElement("canvas");
        canvas.width = Math.round(bitmap.width * scale);
        canvas.height = Math.round(bitmap.height * scale);
        const context = canvas.getContext("2d");
        context.fillStyle = "#fff";
        context.fillRect(0, 0, canvas.width, canvas.height);
        context.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
        const blob = await new Promise(resolve => canvas.toBlob(resolve, "image/jpeg", 0.85));
        return new File([blob], file.name.replace(/\.\w+$/, "") + ".jpg", { type: "image/jpeg" });
    };
    photos.addEventListener("change", async () => {
        save.disabled = true;
        note.textContent = "Готовим фото…";
        const result = new DataTransfer();
        // файл, который браузер не смог прочитать, уходит как есть: сервер объяснит причину отказа
        for (const file of photos.files) result.items.add(await shrink(file).catch(() => file));
        photos.files = result.files;
        const max = Number(photos.dataset.resize);
        note.textContent = result.files.length > max
            ? `За один раз сервер примет не больше ${max} фото: сохраните и добавьте остальные.`
            : `Готово к загрузке: ${result.files.length}.`;
        save.disabled = false;
    });
}
