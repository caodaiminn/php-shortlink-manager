document.querySelectorAll("[data-copy]").forEach((button) => {
    button.hidden = false;
    button.addEventListener("click", async () => {
        const input = document.getElementById(button.dataset.copy);
        const feedback = button.closest(".result").querySelector("[data-copy-status]");

        try {
            await navigator.clipboard.writeText(input.value);
            feedback.textContent = "短链接已复制";
        } catch {
            input.focus();
            input.select();
            feedback.textContent = document.execCommand("copy")
                ? "短链接已复制"
                : "已选中短链接，请手动复制";
        }
    });
});
