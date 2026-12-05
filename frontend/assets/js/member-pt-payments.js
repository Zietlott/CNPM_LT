(() => {
    const api = new FitzoneAPI("../../../backend/api/");
    const history = document.getElementById("bookingPaymentHistory");
    const pager = document.getElementById("bookingPaymentPager");
    const form = document.getElementById("paymentFilters");
    const endDate = form.elements.namedItem("to");
    const { escape, formatCurrency } = FitzoneUI;
    const timezone = "Asia/Ho_Chi_Minh";
    const day = new Intl.DateTimeFormat("sv-SE", { timeZone: timezone });
    const dateTime = new Intl.DateTimeFormat("en-GB", {
        timeZone: timezone, dateStyle: "short", timeStyle: "medium", hourCycle: "h23"
    });
    let payments;

    function paymentBadge(status) {
        const labels = {
            Success: ["Thành công", "success"],
            Pending: ["Đang xử lý", "warning"],
            Failed: ["Thất bại", "danger"]
        };
        const [label, tone] = labels[status] ?? [status, "neutral"];
        return `<span class="fz-badge fz-badge--${tone}">${escape(label)}</span>`;
    }

    function render(items, linkedBooking = null) {
        pager.replaceChildren();
        if (!items.length) {
            history.textContent = payments.length ? "Không có giao dịch phù hợp." : "Chưa có giao dịch đặt lịch PT.";
            return;
        }
        history.innerHTML = `<ul class="booking-payments__list">${items.map(item => `
            <li class="booking-payments__item" data-booking-id="${Number(item.booking_id)}">
                <dl>
                    <div>
                        <dt>Lịch tập</dt>
                        <dd><strong>${escape(item.trainer_name || "Huấn luyện viên")} · #${Number(item.booking_id)}</strong></dd>
                        ${item.transaction_code ? `<dd class="booking-payments__meta">${escape(item.transaction_code)}</dd>` : ""}
                    </div>
                    <div><dt>Ngày giao dịch</dt><dd>${escape(item.displayDate)}</dd></div>
                    <div><dt>Thanh toán</dt><dd><strong>${formatCurrency(item.amount)}</strong>${paymentBadge(item.status)}</dd></div>
                    <div><dt>Hoàn tiền</dt><dd>${item.refund_status
                        ? `<strong>${formatCurrency(item.refund_amount)}</strong>${paymentBadge(item.refund_status)}`
                        : '<span class="booking-payments__meta">Chưa có hoàn tiền</span>'}</dd></div>
                </dl>
            </li>`).join("")}</ul>`;
        const list = history.querySelector("ul");
        const linkedIndex = items.findIndex(item => String(item.booking_id) === linkedBooking);
        const linkedItem = list.children[linkedIndex];
        FitzoneTable.paginate(list, pager, linkedIndex);
        FitzoneUI.focusLinkedItem(linkedItem);
    }

    form.addEventListener("submit", event => {
        event.preventDefault();
        if (!payments) return;
        const { payment, refund, from, to } = Object.fromEntries(new FormData(form));
        FormErrors.clear(endDate);
        if (from && to && from > to) {
            FormErrors.show(endDate, "Ngày kết thúc phải từ ngày bắt đầu trở đi.");
            endDate.focus();
            return;
        }
        render(payments.filter(item =>
            (!payment || item.status === payment) &&
            (!refund || (item.refund_status || "none") === refund) &&
            (!from || item.day >= from) &&
            (!to || (item.day && item.day <= to))
        ));
    });
    form.addEventListener("reset", () => {
        FormErrors.clear(endDate);
        if (payments) render(payments);
    });

    api.get("payment/history.php?type=pt").then(items => {
        payments = items.map(item => {
            const stamp = new Date(String(item.paid_at || item.created_at).replace(" ", "T") + "Z");
            const valid = !Number.isNaN(stamp.getTime());
            return {
                ...item,
                day: valid ? day.format(stamp) : "",
                displayDate: valid ? dateTime.format(stamp).replaceAll("/", "-") : "—"
            };
        });
        render(payments, new URLSearchParams(location.search).get("booking_id"));
    }).catch(error => {
        history.textContent = error.message;
    });
})();
