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
        note.className = "";
        const result = new DataTransfer();
        const maxFile = Number(photos.dataset.maxFile);
        const maxCount = Number(photos.dataset.resize);
        // запас под остальные поля формы
        const maxTotal = Number(photos.dataset.maxTotal) - 100 * 1024;
        const mb = bytes => (bytes / 1048576).toFixed(1).replace(".", ",") + " МБ";
        const rejected = [];
        let total = 0;
        for (const original of photos.files) {
            // файл, который браузер не смог прочитать, проверяется и уходит как есть
            const file = await shrink(original).catch(() => original);
            if (maxFile && file.size > maxFile) {
                rejected.push(`${original.name}: ${mb(file.size)}, а сервер принимает файл не больше ${mb(maxFile)}. Сохраните фото в JPG меньшего размера.`);
            } else if (result.files.length >= maxCount || (maxTotal > 0 && total + file.size > maxTotal)) {
                rejected.push(`${original.name}: не помещается в одну отправку. Сохраните объект и добавьте это фото ещё раз.`);
            } else {
                result.items.add(file);
                total += file.size;
            }
        }
        photos.files = result.files;
        const lines = [`Готово к загрузке: ${result.files.length}.`];
        if (rejected.length) lines.push(`Не будут загружены: ${rejected.length}.`, ...rejected);
        note.textContent = lines.join("\n");
        note.className = rejected.length ? "errors" : "";
        save.disabled = false;
    });
}
