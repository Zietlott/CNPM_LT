(() => {
    const page = document.getElementById("membershipPage");
    const api = new FitzoneAPI("../../../backend/api/", page.dataset.csrf);
    const feedback = document.getElementById("membershipFeedback");
    const escape = FitzoneUI.escape;
    const currency = FitzoneUI.formatCurrency;
    const checkoutUrl = "membership-checkout.php";
    const statusNames = {
        Active: "Đang hoạt động", PendingPayment: "Chờ thanh toán", Pending: "Đang chờ",
        Expired: "Đã hết hạn", Cancelled: "Đã hủy", Success: "Thành công", Failed: "Thất bại"
    };
    let busy = false;

    function notice(text, kind = "error") {
        feedback.dataset.kind = kind;
        feedback.textContent = text;
    }

    function status(value) {
        const tone = ["Active", "Success"].includes(value) ? "success"
            : ["PendingPayment", "Pending"].includes(value) ? "pending"
            : value === "Failed" ? "error" : "neutral";
        return `<span class="membership-status" data-tone="${tone}">${escape(statusNames[value] || value || "—")}</span>`;
    }

    function date(value) {
        if (!value) return "—";
        const [year, month, day] = value.slice(0, 10).split("-");
        return escape(`${day}/${month}/${year}`);
    }

    function setBusy(value) {
        busy = value;
        page.querySelectorAll("[data-action]").forEach(button => button.disabled = value);
    }

    const getHistory = () => api.get("membership/history.php");

    async function plans() {
        const grid = document.getElementById("membershipGrid");
        const [available, current] = await Promise.all([
            api.get("membership/plans.php"), api.get("membership/current.php")
        ]);
        const history = await getHistory();
        const pending = history.find(item => item.status === "PendingPayment");
        const renewal = history.find(item => item.status === "Expired");
        const context = document.getElementById("planContext");
        const canRegister = !current.membership_id && !pending;

        if (current.membership_id) {
            context.innerHTML = 'Bạn đang có gói hoạt động. <a href="my-membership.php">Xem gói của tôi</a>';
        } else if (pending) {
            context.innerHTML = 'Bạn có yêu cầu chờ thanh toán. <a href="membership-checkout.php">Tiếp tục thanh toán</a>';
        } else if (renewal) {
            context.textContent = "Gói trước đã hết hạn. Chọn gói để gia hạn.";
        }

        grid.innerHTML = available.map(plan => `
            <article class="fz-card membership-card">
                <h2>${escape(plan.name)}</h2>
                <div class="membership-plan-price">
                    <strong class="membership-price">${currency(plan.price)}</strong>
                    <span>/ ${escape(plan.duration_days)} ngày</span>
                </div>
                <p class="membership-description">${escape(plan.description || "Chưa có mô tả quyền lợi.")}</p>
                <details class="membership-plan-details">
                    <summary>Xem chi tiết quyền lợi và thời hạn</summary>
                    <p><strong>Giá:</strong> ${currency(plan.price)}</p>
                    <p><strong>Thời hạn:</strong> ${Number(plan.duration_days)} ngày liên tục, tính cả ngày bắt đầu.</p>
                    <p><strong>Hiệu lực:</strong> Bắt đầu từ ngày thanh toán thành công; ngày hết hạn là ngày cuối cùng được sử dụng (tính cả ngày này).</p>
                    <p><strong>Gia hạn:</strong> Chỉ tạo yêu cầu gia hạn sau khi gói hiện tại hết hạn; gói mới bắt đầu vào ngày thanh toán thành công, không tự cộng chồng thời gian.</p>
                    <p><strong>Quyền lợi:</strong> ${escape(plan.description || "Theo quyền lợi được FitZone công bố cho gói này.")}</p>
                </details>
                ${canRegister ? `<button type="button" class="fz-btn fz-btn--primary" data-action="${Number(plan.id)}">
                    ${renewal ? "Gia hạn với gói này" : "Đăng ký gói"}
                </button>` : ""}
            </article>`).join("") || '<p class="membership-empty">Hiện chưa có gói tập mở bán.</p>';

        grid.addEventListener("click", async event => {
            const button = event.target.closest("[data-action]");
            if (!button || busy || button.disabled) return;
            setBusy(true);
            notice("");
            try {
                const plan_id = Number(button.dataset.action);
                const result = renewal
                    ? await api.post("membership/renew.php", { plan_id, membership_id: Number(renewal.membership_id) })
                    : await api.post("membership/register.php", { plan_id });
                const membershipId = Number(result.membership_id);
                if (!Number.isSafeInteger(membershipId) || membershipId <= 0) {
                    throw new Error("Không nhận được mã đăng ký gói tập.");
                }
                window.location.assign(checkoutUrl + "?membership=" + membershipId);
            } catch (error) {
                notice(error.message);
                setBusy(false);
            }
        });
    }

    async function mine() {
        const term = (label, value, className = "") => `<div class="${className}"><dt>${label}</dt><dd>${value}</dd></div>`;
        const membershipFields = item => [
            term("Gói tập", `<strong>${escape(item.plan_name)}</strong>`, "membership-mine-name"),
            term("Ngày bắt đầu", date(item.start_date)),
            term("Ngày hết hạn (được sử dụng đến hết ngày)", date(item.end_date)),
            term("Thời hạn", `${Number(item.validity_days || item.duration_days)} ngày`),
            term("Còn lại", item.status === "Active" ? `${Number(item.days_remaining || 0)} ngày` : "—"),
            term("Trạng thái", status(item.status))
        ].join("");
        const current = await api.get("membership/current.php");
        document.getElementById("currentMembership").innerHTML = current.membership_id ? `
            <dl class="membership-mine-row membership-mine-current">${membershipFields(current)}</dl>` : `
            <div class="membership-empty-state">
                <p>Chưa có gói đang hoạt động.</p>
                <a class="fz-btn fz-btn--primary" href="membership.php">Chọn gói tập</a>
            </div>`;

        const list = document.getElementById("membershipHistory");
        async function refreshHistory() {
            const history = await getHistory();
            list.innerHTML = history.map(item => `
                <article class="membership-mine-entry">
                    <dl class="membership-mine-row">
                        ${membershipFields(item)}
                        ${item.status === "PendingPayment" ? term("Thao tác", `
                            <a class="fz-btn fz-btn--secondary fz-btn--sm" href="${checkoutUrl}?membership=${Number(item.membership_id)}">Thanh toán</a>
                            <button class="fz-btn fz-btn--danger fz-btn--sm" type="button" data-action="${Number(item.membership_id)}">Hủy yêu cầu</button>
                        `, "membership-mine-actions") : ""}
                    </dl>
                </article>`).join("") || '<p class="membership-empty">Chưa có lịch sử gói tập.</p>';
        }
        await refreshHistory();

        list.addEventListener("click", async event => {
            const button = event.target.closest("[data-action]");
            if (!button || busy) return;
            const confirmation = await confirmBookingAction({
                heading: "Hủy yêu cầu đăng ký gói?",
                detail: "Bạn có thể chọn lại gói tập sau khi hủy.",
                action: "Hủy yêu cầu",
                danger: true
            });
            if (confirmation === null) return;
            setBusy(true);
            notice("");
            try {
                await api.post("membership/cancel.php", { membership_id: Number(button.dataset.action) });
                await refreshHistory();
                notice("Đã hủy yêu cầu đăng ký gói tập.", "success");
            } catch (error) {
                notice(error.message);
            } finally {
                setBusy(false);
            }
        });
    }

    async function checkout() {
        const list = document.getElementById("membershipCheckout");
        const selected = Number(new URLSearchParams(window.location.search).get("membership"));

        async function refreshPending() {
            const pending = (await getHistory()).filter(item => item.status === "PendingPayment");
            pending.sort((first, second) =>
                Number(Number(second.membership_id) === selected) - Number(Number(first.membership_id) === selected)
            );
            list.innerHTML = pending.map(item => `
                <article class="fz-card membership-surface membership-checkout-card">
                    <div class="membership-checkout-details">
                        <div class="membership-checkout-heading">
                            <h2>${escape(item.plan_name)}</h2>
                            ${status(item.status)}
                        </div>
                        <dl class="membership-checkout-meta">
                            <div><dt>Yêu cầu</dt><dd>#${Number(item.membership_id)}</dd></div>
                            <div><dt>Thời hạn</dt><dd>${escape(item.duration_days)} ngày</dd></div>
                        </dl>
                    </div>
                    <div class="membership-checkout-panel">
                        <p>Tổng thanh toán</p>
                        <strong class="membership-price">${currency(item.price)}</strong>
                        <div class="membership-actions" data-membership="${Number(item.membership_id)}">
                            <button class="fz-btn fz-btn--primary" type="button" data-action="success">Mô phỏng thành công</button>
                            <button class="fz-btn fz-btn--secondary" type="button" data-action="fail">Mô phỏng thất bại</button>
                        </div>
                    </div>
                </article>`).join("") || '<section class="fz-card membership-surface membership-empty-state membership-checkout-empty"><h2>Không có khoản chờ thanh toán</h2><a class="fz-btn fz-btn--secondary" href="my-membership.php">Xem gói của tôi</a></section>';
        }
        await refreshPending();

        list.addEventListener("click", async event => {
            const button = event.target.closest("[data-action]");
            if (!button || busy) return;
            const membership_id = Number(button.closest("[data-membership]").dataset.membership);
            const succeed = button.dataset.action === "success";
            setBusy(true);
            notice("");
            try {
                const payment = await api.post("payment/create.php", { membership_id });
                await api.post("payment/pay-demo.php", { payment_id: Number(payment.id), succeed });
                notice(succeed ? "Thanh toán thành công. Gói tập đã được kích hoạt."
                    : "Thanh toán thất bại. Bạn có thể thử lại.", succeed ? "success" : "error");
                await refreshPending();
            } catch (error) {
                notice(error.message);
            } finally {
                setBusy(false);
            }
        });
    }

    async function transactions() {
        const list = document.getElementById("paymentHistory");
        const [payments, memberships] = await Promise.all([api.get("payment/history.php"), getHistory()]);
        const names = new Map(memberships.map(item => [Number(item.membership_id), item.plan_name]));
        list.innerHTML = payments.filter(item => item.membership_id).map(item => `
            <li>
                <dl class="membership-transaction-row">
                    <div><dt>Giao dịch</dt><dd><strong>${escape(item.transaction_code || "#" + item.id)}</strong>
                        <span class="membership-transaction-time">${date(item.paid_at || item.created_at)} ${escape((item.paid_at || item.created_at || "").slice(11, 16))}</span></dd></div>
                    <div><dt>Gói tập</dt><dd>${escape(names.get(Number(item.membership_id)) || "#" + item.membership_id)}</dd></div>
                    <div><dt>Số tiền</dt><dd><strong>${currency(item.amount)}</strong></dd></div>
                    <div><dt>Trạng thái</dt><dd>${status(item.status)}</dd></div>
                </dl>
            </li>`).join("") || '<li class="membership-empty">Chưa có giao dịch gói tập.</li>';
    }

    const loaders = { plans, mine, checkout, transactions };
    loaders[page.dataset.page]().catch(error => {
        page.querySelectorAll("#membershipGrid, #currentMembership, #membershipHistory, #membershipCheckout")
            .forEach(element => element.querySelector("p:only-child")?.remove());
        const transactionsList = document.getElementById("paymentHistory");
        if (transactionsList) transactionsList.innerHTML = '<li class="membership-empty">Không thể tải giao dịch.</li>';
        notice(error.message);
    });
})();
