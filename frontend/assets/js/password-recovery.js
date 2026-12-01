const recoveryForm = document.getElementById("passwordRecoveryForm");
const recoveryFeedback = document.getElementById("passwordRecoveryFeedback");
const recoverySubmit = recoveryForm.querySelector('button[type="submit"]');
const resetting = recoveryForm.dataset.reset === "1";
const resetToken = new URLSearchParams(window.location.search).get("token");

function recoveryMessage(message, isError) {
    recoveryFeedback.textContent = message;
    recoveryFeedback.classList.toggle("fz-field-error", isError);
}

if (resetting && !resetToken) {
    recoverySubmit.disabled = true;
    recoveryMessage("Liên kết đặt lại mật khẩu không hợp lệ.", true);
}

recoveryForm.addEventListener("submit", async (event) => {
    event.preventDefault();
    if (recoverySubmit.disabled) return;
    const payload = Object.fromEntries(new FormData(recoveryForm));
    if (resetting) {
        payload.token = resetToken;
        if (payload.new_password !== payload.confirm_password) {
            const field = recoveryForm.elements.confirm_password;
            recoveryMessage("", false);
            FormErrors.show(field, "Hai mật khẩu chưa khớp.");
            field.focus();
            return;
        }
    }
    recoverySubmit.disabled = true;
    try {
        const endpoint = resetting ? "reset-password.php" : "forgot-password.php";
        const response = await fetch("../../../backend/api/auth/" + endpoint, {
            method: "POST",
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify(payload)
        });
        const result = await response.json();
        recoveryMessage(result.message, !response.ok || !result.success);
        if (response.ok && result.success) recoveryForm.reset();
        if (resetting && response.ok && result.success) {
            history.replaceState(null, "", window.location.pathname);
            return;
        }
    } catch {
        recoveryMessage("Không thể kết nối. Vui lòng thử lại.", true);
    }
    recoverySubmit.disabled = false;
});
