const recoveryForm = document.getElementById("passwordRecoveryForm");
const recoveryFeedback = document.getElementById("passwordRecoveryFeedback");
const recoveryAction = document.getElementById("passwordRecoveryAction");
const recoverySubmit = recoveryForm?.querySelector('button[type="submit"]');
const resetting = recoveryForm?.dataset.reset === "1";
const resetToken = new URLSearchParams(window.location.search).get("token");

document.querySelectorAll(".toggle-password").forEach((btn) => {
    btn.addEventListener("click", () => {
        const input = document.getElementById(btn.dataset.target);
        if (!input) return;
        const isPassword = input.type === "password";
        input.type = isPassword ? "text" : "password";
        btn.textContent = isPassword ? "Ẩn" : "Hiện";
        btn.setAttribute("aria-pressed", String(isPassword));
    });
});

function recoveryMessage(message, isError) {
    if (!recoveryFeedback) return;
    recoveryFeedback.textContent = message;
    recoveryFeedback.classList.toggle("fz-field-error", isError);
}

if (recoveryForm && resetting && !resetToken) {
    recoverySubmit.disabled = true;
    recoveryMessage("Liên kết đặt lại mật khẩu không hợp lệ.", true);
}

recoveryForm?.addEventListener("submit", async (event) => {
    event.preventDefault();
    if (recoverySubmit.disabled) return;
    const payload = Object.fromEntries(new FormData(recoveryForm));
    if (resetting) {
        payload.token = resetToken;
        if (payload.new_password !== payload.confirm_password) {
            const field = recoveryForm.elements.confirm_password;
            recoveryMessage("", false);
            if (typeof FormErrors !== "undefined") {
                FormErrors.show(field, "Hai mật khẩu chưa khớp.");
            } else {
                recoveryMessage("Hai mật khẩu chưa khớp.", true);
            }
            field.focus();
            return;
        }
    }
    recoverySubmit.disabled = true;
    recoveryMessage(resetting ? "Đang lưu mật khẩu mới..." : "Đang gửi email đặt lại mật khẩu...", false);
    if (recoveryAction) recoveryAction.hidden = true;
    try {
        const endpoint = resetting ? "reset-password.php" : "forgot-password.php";
        const response = await fetch("../../../backend/api/auth/" + endpoint, {
            method: "POST",
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify(payload)
        });
        const result = await response.json();
        const isErr = !response.ok || !result.success;
        recoveryMessage(result.message, isErr);
        if (!isErr) {
            recoveryForm.reset();
            if (resetting) {
                history.replaceState(null, "", window.location.pathname);
                return;
            }
        } else if (resetting && ["TOKEN_USED", "TOKEN_EXPIRED", "TOKEN_INVALID"].includes(result.errorCode)) {
            if (recoveryAction) recoveryAction.hidden = false;
            return;
        }
    } catch {
        recoveryMessage("Không thể kết nối. Vui lòng thử lại.", true);
    }
    recoverySubmit.disabled = false;
});
