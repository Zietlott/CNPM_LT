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

    function notice(text, kind = "error", target = feedback) {
        if (text && kind === "success") {
            target.textContent = "";
            FitzoneToast.show(text, "success");
            return;
        }
        target.dataset.kind = kind;
        target.textContent = text;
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
        const dialog = document.getElementById("membershipPlanDialog");
        const dialogFeedback = document.getElementById("membershipPlanFeedback");
        const dialogRegister = document.getElementById("membershipPlanRegister");
        const [available, current] = await Promise.all([
            api.get("membership/plans.php"), api.get("membership/current.php")
        ]);
        const history = await getHistory();
        const pending = history.find(item => item.status === "PendingPayment");
        const renewal = history.find(item => item.status === "Expired");
        const context = document.getElementById("planContext");
        const canRegister = !current.membership_id && !pending;
        const registerLabel = renewal ? "Gia hạn với gói này" : "Đăng ký gói";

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
                <p class="membership-description membership-plan-summary">${escape(plan.description || "Chưa có mô tả quyền lợi.")}</p>
                <div class="membership-plan-actions">
                    ${canRegister ? `<button type="button" class="fz-btn fz-btn--primary" data-action="${Number(plan.id)}">${registerLabel}</button>` : ""}
                    <button type="button" class="fz-btn fz-btn--secondary" data-plan-details="${Number(plan.id)}"
                            aria-label="Xem quyền lợi ${escape(plan.name)}" aria-haspopup="dialog">
                        Xem quyền lợi <span aria-hidden="true">→</span>
                    </button>
                </div>
            </article>`).join("") || '<p class="membership-empty">Hiện chưa có gói tập mở bán.</p>';

        dialogRegister.hidden = !canRegister;
        dialogRegister.textContent = registerLabel;
        dialog.addEventListener("click", event => {
            if (event.target === dialog || event.target.closest(".membership-plan-dialog__close, [data-close-plan]")) dialog.close();
        });

        page.addEventListener("click", async event => {
            const details = event.target.closest("[data-plan-details]");
            if (details) {
                const plan = available.find(item => Number(item.id) === Number(details.dataset.planDetails));
                if (!plan) return;
                document.getElementById("membershipPlanTitle").textContent = plan.name;
                document.getElementById("membershipPlanPrice").textContent = currency(plan.price);
                document.getElementById("membershipPlanDuration").textContent = `${plan.duration_days} ngày`;
                document.getElementById("membershipPlanBenefits").textContent = plan.description || "Chưa có mô tả quyền lợi.";
                if (canRegister) dialogRegister.dataset.action = String(plan.id);
                notice("", "error", dialogFeedback);
                dialog.showModal();
                return;
            }
            const button = event.target.closest("[data-action]");
            if (!canRegister || !button || busy || button.disabled) return;
            setBusy(true);
            notice("");
            notice("", "error", dialogFeedback);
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
                notice(error.message, "error", dialog.open ? dialogFeedback : feedback);
                setBusy(false);
            }
        });
    }

    async function mine() {
        const term = (label, value, className = "") => `<div class="${className}"><dt>${label}</dt><dd>${value}</dd></div>`;
        const membershipFields = item => [
            term("Gói tập", `<strong>${escape(item.plan_name)}</strong>`, "membership-mine-name"),
            term("Ngày bắt đầu", date(item.start_date)),
            term("Ngày hết hạn", date(item.end_date)),
            term("Thời hạn", `${Number(item.validity_days || item.duration_days)} ngày`),
            term("Còn lại", item.status === "Active" ? `${Number(item.days_remaining || 0)} ngày` : "—"),
            term("Trạng thái", status(item.status))
        ].join("");
        const current = await api.get("membership/current.php");
        document.getElementById("currentMembership").innerHTML = current.membership_id ? `
            <dl class="membership-mine-row membership-mine-current" data-membership-id="${Number(current.membership_id)}">${membershipFields(current)}</dl>` : `
            <div class="membership-empty-state">
                <p>Chưa có gói đang hoạt động.</p>
                <a class="fz-btn fz-btn--primary" href="membership.php">Chọn gói tập</a>
            </div>`;

        const list = document.getElementById("membershipHistory");
        async function refreshHistory() {
            const history = await getHistory();
            list.innerHTML = history.map(item => `
                <article class="membership-mine-entry" data-membership-id="${Number(item.membership_id)}">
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
        const membershipId = Number(new URLSearchParams(location.search).get("membership_id"));
        if (membershipId > 0) FitzoneUI.focusLinkedItem(page.querySelector(`[data-membership-id="${membershipId}"]`));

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
        const demoCards = [
            { number: list.dataset.testSuccess, label: "Thanh toán thành công" },
            { number: list.dataset.testFailure, label: "Thanh toán thất bại" }
        ];
        let pending = (await getHistory()).filter(item => item.status === "PendingPayment");
        pending.sort((first, second) =>
            Number(Number(second.membership_id) === selected) - Number(Number(first.membership_id) === selected)
        );

        function render(completed) {
            const receipt = completed ? `
                <section class="fz-card membership-checkout-state membership-checkout-state--success">
                    <span class="membership-checkout-mark" aria-hidden="true">✓</span>
                    <div>
                        <h2 tabindex="-1">Thanh toán thành công</h2>
                        <p><strong>${escape(completed.plan_name)}</strong> đã được kích hoạt.</p>
                    </div>
                    <div class="membership-checkout-links">
                        <a class="fz-btn fz-btn--primary" href="my-membership.php">Xem gói của tôi</a>
                        <a class="fz-btn fz-btn--secondary" href="membership-transactions.php">Lịch sử giao dịch</a>
                    </div>
                </section>` : "";
            list.innerHTML = receipt + pending.map(item => `
                <article class="membership-checkout-card">
                    <section class="fz-card membership-surface membership-checkout-form-panel">
                        <header>
                            <h2>Phương thức thanh toán</h2>
                            <p>Chọn thẻ hoặc QR để thử thanh toán gói. Giao dịch demo không thu tiền thật.</p>
                        </header>
                        <div class="membership-payment-methods" role="group" aria-label="Chọn phương thức thanh toán">
                            <button type="button" data-action="choose-method" data-method="card" aria-pressed="true" aria-controls="membershipCard${Number(item.membership_id)}">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect width="20" height="14" x="2" y="5" rx="2"/><path d="M2 10h20m-16 5h4"/></svg>
                                Thẻ thử nghiệm
                            </button>
                            <button type="button" data-action="choose-method" data-method="qr" aria-pressed="false" aria-controls="membershipQr${Number(item.membership_id)}">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="6" height="6" rx="1"/><rect x="15" y="3" width="6" height="6" rx="1"/><rect x="3" y="15" width="6" height="6" rx="1"/><path d="M15 15h3v3h3m0-3v-1m-6 7h-1m5 0h2m-9-9h1M3 12h4"/></svg>
                                Quét QR demo
                            </button>
                        </div>
                        <form id="membershipCard${Number(item.membership_id)}" method="post" novalidate class="membership-demo-form" data-membership="${Number(item.membership_id)}" data-payment-method="card">
                            <div class="membership-card-options" role="group" aria-label="Chọn thẻ mẫu">
                                ${demoCards.map(card => `
                                    <button type="button" data-action="choose-card" data-card="${escape(card.number)}" aria-pressed="false">
                                        <span>${card.label}</span>
                                        <code>${escape(card.number.match(/.{1,4}/g).join(" "))}</code>
                                    </button>`).join("")}
                            </div>
                            <div class="membership-card-field">
                                <label for="testCard${Number(item.membership_id)}">Số thẻ thử nghiệm <span class="text-danger" aria-hidden="true">*</span></label>
                                <input class="form-control" id="testCard${Number(item.membership_id)}" name="test_card"
                                    inputmode="numeric" maxlength="19" autocomplete="off"
                                    placeholder="0000 0000 0000 0000" required>
                            </div>
                            <button class="fz-btn fz-btn--primary" type="submit" data-action="pay">Thanh toán demo</button>
                            <p class="membership-payment-result" role="status"></p>
                        </form>
                        <form id="membershipQr${Number(item.membership_id)}" method="post" class="membership-demo-form" data-membership="${Number(item.membership_id)}" data-payment-method="qr" hidden>
                            <div class="membership-qr-preview">
                                <img src="${escape(list.dataset.demoQr)}" width="145" height="145" alt="Mã QR thử nghiệm FitZone">
                                <div>
                                    <h3>Quét mã trên điện thoại</h3>
                                    <p>Mở camera để đọc mã mẫu, sau đó chọn kết quả giao dịch bên dưới.</p>
                                </div>
                            </div>
                            <div class="membership-qr-actions">
                                <button class="fz-btn fz-btn--primary" type="submit" data-action="pay" data-outcome="success">Mô phỏng thành công</button>
                                <button class="fz-btn fz-btn--secondary" type="submit" data-action="pay" data-outcome="failure">Mô phỏng thất bại</button>
                            </div>
                            <p class="membership-payment-result" role="status"></p>
                        </form>
                    </section>
                    <section class="fz-card membership-surface membership-checkout-summary" aria-label="Chi tiết gói hội viên">
                        <h2>Chi tiết gói</h2>
                        <div class="membership-checkout-order">
                            <p>${escape(item.plan_name)}</p>
                            ${status(item.status)}
                        </div>
                        <dl class="membership-checkout-meta">
                            <div><dt>Mã đăng ký</dt><dd>#${Number(item.membership_id)}</dd></div>
                            <div><dt>Thời hạn</dt><dd>${escape(item.duration_days)} ngày</dd></div>
                        </dl>
                        <div class="membership-checkout-total">
                            <span>Tổng thanh toán</span>
                            <strong class="membership-price">${currency(item.price)}</strong>
                        </div>
                    </section>
                </article>`).join("") || `
                <section class="fz-card membership-checkout-state">
                    <div>
                        <h2>Không có gói chờ thanh toán</h2>
                        <p>Bạn có thể chọn gói tập hoặc xem gói đang sử dụng.</p>
                    </div>
                    <div class="membership-checkout-links">
                        <a class="fz-btn fz-btn--primary" href="membership.php">Chọn gói tập</a>
                        <a class="fz-btn fz-btn--secondary" href="my-membership.php">Xem gói của tôi</a>
                    </div>
                </section>`;
            if (completed) list.querySelector(".membership-checkout-state h2").focus();
        }
        render();

        list.addEventListener("click", event => {
            if (busy) return;
            const method = event.target.closest("[data-method]");
            if (method) {
                const panel = method.closest(".membership-checkout-form-panel");
                panel.querySelectorAll("[data-method]").forEach(button => {
                    const active = button === method;
                    button.setAttribute("aria-pressed", String(active));
                    document.getElementById(button.getAttribute("aria-controls")).hidden = !active;
                });
                return;
            }
            const preset = event.target.closest("[data-card]");
            if (!preset) return;
            const field = preset.form.elements.test_card;
            field.value = preset.dataset.card;
            field.dispatchEvent(new Event("input", { bubbles: true }));
        });

        list.addEventListener("input", event => {
            const field = event.target;
            if (field.name !== "test_card") return;
            const number = field.value.replaceAll(" ", "");
            field.form.querySelectorAll("[data-card]").forEach(preset => {
                preset.setAttribute("aria-pressed", String(preset.dataset.card === number));
            });
            field.form.querySelector(".membership-payment-result").textContent = "";
        });

        list.addEventListener("submit", async event => {
            event.preventDefault();
            if (busy) return;
            const form = event.target;
            const field = form.elements.test_card;
            const test_card = field?.value.replaceAll(" ", "");
            if (field && !demoCards.some(card => card.number === test_card)) {
                FormErrors.show(field, "Vui lòng chọn một trong hai thẻ thử nghiệm hoặc nhập đúng số thẻ mẫu.");
                field.focus();
                return;
            }
            const membership_id = Number(form.dataset.membership);
            const method = form.dataset.paymentMethod;
            const button = event.submitter || form.querySelector("[data-action=pay]");
            const buttonLabel = button.textContent;
            const message = form.querySelector(".membership-payment-result");
            const demoInput = method === "qr" ? { outcome: button.dataset.outcome } : { test_card };
            setBusy(true);
            if (field) field.readOnly = true;
            button.textContent = "Đang thanh toán…";
            message.textContent = "";
            try {
                const payment = await api.post("payment/create.php", { membership_id });
                const result = await api.post("payment/pay-demo.php", { payment_id: Number(payment.id), method, ...demoInput });
                if (result.payment_status === "Success") {
                    const completed = pending.find(item => Number(item.membership_id) === membership_id);
                    pending = pending.filter(item => Number(item.membership_id) !== membership_id);
                    render(completed);
                } else {
                    message.textContent = "Thanh toán thất bại. Bạn có thể thử lại hoặc đổi phương thức thanh toán.";
                }
            } catch (error) {
                message.textContent = error.message;
            } finally {
                if (field) field.readOnly = false;
                button.textContent = buttonLabel;
                setBusy(false);
            }
        });
    }

    async function transactions() {
        const list = document.getElementById("paymentHistory");
        const [payments, memberships] = await Promise.all([api.get("payment/history.php"), getHistory()]);
        const plans = new Map(memberships.map(item => [Number(item.membership_id), item]));
        list.innerHTML = payments.filter(item => item.membership_id).map(item => `
            <li data-payment-id="${Number(item.id)}" tabindex="0" title="Xem chi tiết giao dịch">
                <dl class="membership-transaction-row">
                    <div><dt>Giao dịch</dt><dd><strong>${escape(item.transaction_code || "#" + item.id)}</strong>
                        <span class="membership-transaction-time">${date(item.paid_at || item.created_at)} ${escape((item.paid_at || item.created_at || "").slice(11, 16))}</span></dd></div>
                    <div><dt>Gói tập</dt><dd>${escape(plans.get(Number(item.membership_id))?.plan_name || "#" + item.membership_id)}</dd></div>
                    <div><dt>Số tiền</dt><dd><strong>${currency(item.amount)}</strong></dd></div>
                    <div><dt>Trạng thái</dt><dd>${status(item.status)}</dd></div>
                </dl>
            </li>`).join("") || '<li class="membership-empty">Chưa có giao dịch gói tập.</li>';
        const paymentId = Number(new URLSearchParams(location.search).get("highlight"));
        const linkedIndex = Array.from(list.children).findIndex(item => Number(item.dataset.paymentId) === paymentId);
        FitzoneTable.paginate(list, document.getElementById("membershipPaymentPager"), linkedIndex);
        if (paymentId > 0) FitzoneUI.focusLinkedItem(list.querySelector(`[data-payment-id="${paymentId}"]`));
        function openPayment(row) {
            const item = payments.find(payment => Number(payment.id) === Number(row.dataset.paymentId));
            if (!item) return;
            const plan = plans.get(Number(item.membership_id));
            FitzoneModal.alert("Chi tiết mua gói", `<dl class="payment-detail">
                <dt>Giao dịch</dt><dd>${escape(item.transaction_code || "#" + item.id)}</dd>
                <dt>Gói hội viên</dt><dd>${escape(plan?.plan_name || "#" + item.membership_id)}</dd>
                <dt>Số tiền</dt><dd>${currency(item.amount)}</dd>
                <dt>Trạng thái</dt><dd>${status(item.status)}</dd>
                <dt>Thời hạn gói</dt><dd>${plan?.start_date ? escape(date(plan.start_date) + " – " + date(plan.end_date)) : "Chưa kích hoạt"}</dd>
                </dl>`);
        }
        list.addEventListener("click", event => {
            const row = event.target.closest("[data-payment-id]");
            if (row) openPayment(row);
        });
        list.addEventListener("keydown", event => {
            if (event.key === "Enter" && event.target.matches("[data-payment-id]")) openPayment(event.target);
        });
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
