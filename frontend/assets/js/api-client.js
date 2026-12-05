/**
 * FITZONE - API CLIENT (api-client.js)
 * Dùng chung cho tất cả các trang dashboard
 *
 * Cung cấp:
 *  - FitzoneAPI  : class client gọi các backend API endpoint
 *  - FitzoneUI   : helper xuất HTML, format ngày, escape, feedback
 *
 * Cách dùng:
 *   const api = new FitzoneAPI("../../../backend/api/", csrfToken);
 *   const data = await api.get("booking/mine.php");
 *   const result = await api.post("booking/create.php", { ... });
 */

"use strict";

/* ============================================================
   FitzoneAPI - HTTP client wrapper
   ============================================================ */
class FitzoneAPI {
    /**
     * @param {string} baseUrl   - đường dẫn tới thư mục backend/api/
     * @param {string} csrfToken - CSRF token lấy từ hidden input
     */
    constructor(baseUrl, csrfToken) {
        this._base  = baseUrl.endsWith("/") ? baseUrl : baseUrl + "/";
        this._csrf  = csrfToken || "";
    }

    // ---- private: thực hiện fetch ----

    async _request(method, path, body = null) {
        const url     = this._base + path;
        const headers = {
            "X-Requested-With": "XMLHttpRequest",
            "X-CSRF-Token":     this._csrf,
        };

        const options = { method, headers };

        if (body !== null) {
            if (body instanceof FormData) {
                // FormData: để browser tự đặt Content-Type với boundary
                options.body = body;
            } else {
                headers["Content-Type"] = "application/json";
                options.body = JSON.stringify(body);
            }
        }

        let response;
        try {
            response = await fetch(url, options);
        } catch (_) {
            throw new FitzoneError("Không thể kết nối máy chủ. Hãy kiểm tra kết nối mạng.", 0);
        }

        let payload;
        try {
            payload = await response.json();
        } catch (_) {
            throw new FitzoneError("Không thể xử lý yêu cầu. Vui lòng thử lại.", response.status);
        }

        if (!response.ok || payload.success === false) {
            throw new FitzoneError(
                FitzoneUI.requestErrorMessage(payload.message),
                response.status
            );
        }

        return payload.data ?? payload;
    }

    // ---- public: HTTP verbs ----

    get(path)              { return this._request("GET",    path); }
    post(path, body)       { return this._request("POST",   path, body); }
    put(path, body)        { return this._request("PUT",    path, body); }
    patch(path, body)      { return this._request("PATCH",  path, body); }
    delete(path, body)     { return this._request("DELETE", path, body); }

    // ---- public: convenience wrappers ----

    /** GET với query string từ object */
    getQuery(path, params = {}) {
        const qs = new URLSearchParams(params).toString();
        return this.get(path + (qs ? "?" + qs : ""));
    }

    /** Đặt lại CSRF token (khi server quay vòng token) */
    setCsrf(token) { this._csrf = token; }
}

/* ============================================================
   FitzoneError - error có HTTP status
   ============================================================ */
class FitzoneError extends Error {
    constructor(message, status) {
        super(message);
        this.name   = "FitzoneError";
        this.status = status;
    }
}

/* ============================================================
   FitzoneUI - helper xuất HTML & UI feedback
   ============================================================ */
const FitzoneUI = {
    requestErrorMessage(message) {
        if (typeof message === "string" && /^CSRF\b/i.test(message)) {
            return "Phiên làm việc không hợp lệ. Vui lòng tải lại trang.";
        }
        if (typeof message !== "string" || !message.trim() || /^(?:Content-Type|JSON|Dữ liệu JSON)\b/i.test(message)) {
            return "Không thể xử lý yêu cầu. Vui lòng thử lại.";
        }
        return message;
    },

    /* ---- Escape HTML ---- */
    escape(value) {
        return String(value ?? "").replace(/[&<>"']/g, (ch) => ({
            "&": "&amp;",
            "<": "&lt;",
            ">": "&gt;",
            '"': "&quot;",
            "'": "&#039;",
        }[ch]));
    },

    focusLinkedItem(element) {
        if (!element) return;
        element.classList.add("fz-linked-item");
        element.tabIndex = -1;
        element.focus({ preventScroll: true });
        element.scrollIntoView({ block: "center" });
    },

    tableAction(icon, label, attributes, { tone = "neutral", showLabel = false } = {}) {
        const paths = {
            detail: '<path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6-10-6-10-6Z"/><circle cx="12" cy="12" r="2.5"/>',
            edit: '<path d="m15 5 4 4M4 20l5-1L20 8a2.8 2.8 0 0 0-4-4L5 15l-1 5Z"/>',
            confirm: '<path d="m5 12 4 4L19 6"/>',
            cancel: '<path d="m6 6 12 12M18 6 6 18"/>',
            lock: '<rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3m-4 5v2"/>',
            unlock: '<rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 7.5-2m-3.5 10v2"/>',
            archive: '<rect x="3" y="4" width="18" height="5" rx="1"/><path d="M5 9v11h14V9M10 13h4"/>',
            restore: '<path d="M4 11a8 8 0 1 1 1.8 6M4 5v6h6"/>',
            stop: '<circle cx="12" cy="12" r="8"/><path d="M7 17 17 7"/>',
            trash: '<path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="M6 6l1 14h10l1-14"/><path d="M10 11v6"/><path d="M14 11v6"/>',
        };
        const text = this.escape(label);
        const data = Object.entries(attributes).map(([key, value]) => `data-${key}="${this.escape(value)}"`).join(" ");
        return `<button type="button" class="fit-table-action fit-table-action--${this.escape(tone)}"
            aria-label="${text}" title="${text}" ${data}>
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"
                 stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${paths[icon] || ""}</svg>
            ${showLabel ? `<span>${text}</span>` : ""}
        </button>`;
    },

    /* ---- Format ngày tiếng Việt ---- */
    formatDate(value) {
        const match = /^(\d{4})-(\d{2})-(\d{2})(?:$|[ T])/.exec(value || "");
        return match ? `${match[3]}-${match[2]}-${match[1]}` : "";
    },

    formatTime(value) {
        const match = /^(\d{2}:\d{2})(?::(\d{2}))?(?:$|[.Z+-])/.exec(value || "");
        return match ? `${match[1]}:${match[2] || "00"}` : "";
    },

    /* ---- Format ngày + giờ ---- */
    formatDateTime(value) {
        const date = this.formatDate(value);
        const time = this.formatTime(String(value || "").slice(11));
        return [date, time].filter(Boolean).join(" ");
    },

    /* ---- Format tiền VNĐ ---- */
    formatCurrency(amount) {
        return new Intl.NumberFormat("vi-VN", {
            style: "currency", currency: "VND", maximumFractionDigits: 2,
        }).format(amount ?? 0);
    },

    /* ---- Nhãn trạng thái booking ---- */
    bookingStatusLabel(status) {
        const labels = {
            awaitingpayment: "Chờ thanh toán",
            pending:   "Chờ xác nhận",
            confirmed: "Đã xác nhận",
            rejected:  "Đã từ chối",
            cancelled: "Đã hủy",
            completed: "Đã hoàn thành",
            expired:   "Hết hạn giữ chỗ",
        };
        return labels[status] ?? "Không xác định";
    },

    /* ---- Nhãn gói hội viên ---- */
    membershipStatusLabel(status) {
        const labels = {
            active:   "Đang hoạt động",
            expired:  "Đã hết hạn",
            pending:  "Chờ kích hoạt",
            inactive: "Không hoạt động",
        };
        return labels[status] ?? status ?? "";
    },

    /* ---- Hiển thị feedback ---- */
    /**
     * @param {HTMLElement} el  - element feedback
     * @param {string} msg      - nội dung
     * @param {"success"|"error"|"info"|""} type
     */
    showFeedback(el, msg, type = "") {
        if (!el) return;
        el.textContent = msg;
        el.className   = "form-feedback" + (type ? " " + type : "");
        el.classList.add("is-visible");
    },

    clearFeedback(el) {
        if (!el) return;
        el.textContent = "";
        el.className   = "form-feedback";
        el.classList.remove("is-visible");
    },

    /* ---- Spinner HTML ---- */
    spinner(text = "Đang tải...") {
        return `<p class="booking-list-empty" aria-live="polite" aria-busy="true">${this.escape(text)}</p>`;
    },

    /* ---- Empty state ---- */
    empty(text = "Không có dữ liệu.") {
        return `<p class="booking-list-empty">${this.escape(text)}</p>`;
    },

    /* ---- Badge trạng thái ---- */
    statusBadge(status, label) {
        const e = this.escape.bind(this);
        return `<span class="booking-status booking-status-${e(status)}">${e(label ?? status)}</span>`;
    },
};

/* ---- Export (ES module hoặc global) ---- */
if (typeof module !== "undefined" && module.exports) {
    module.exports = { FitzoneAPI, FitzoneError, FitzoneUI };
} else {
    window.FitzoneAPI   = FitzoneAPI;
    window.FitzoneError = FitzoneError;
    window.FitzoneUI    = FitzoneUI;
}
