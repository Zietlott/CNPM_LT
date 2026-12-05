(() => {
    const panel = document.getElementById("operations");
    const section = panel.dataset.section;
    const api = new FitzoneAPI("../../../backend/api/", panel.dataset.csrf);
    const feedback = document.getElementById("operationsFeedback");
    const accessEndpoint = "booking/admin-access.php";
    function notifySuccess(message) {
        feedback.textContent = "";
        FitzoneToast.show(message, "success");
    }
    const endpoint = { plans: "membership/manage-plans.php", memberships: "membership/manage.php" }[section]
        || "admin/operations.php?section=" + section;
    const table = panel.querySelector("table");
    const pager = document.getElementById("operationsPager");
    const planModal = document.getElementById("planFormModal");
    const filtersForm = panel.querySelector("[data-filters]");
    const form = {
        accounts: document.getElementById("accountSettingsForm"),
        plans: document.getElementById("planForm"),
        notifications: document.getElementById("notificationComposer"),
    }[section];
    const notificationTypes = new Map(Array.from(
        section === "notifications" ? filtersForm.elements.type.options : [],
        option => [option.value, option.textContent.trim()]
    ));
    const submitButton = form?.querySelector('button[type="submit"]') || form?.querySelector('button');
    const accountEditModal = document.getElementById("accountEditModal");
    const notificationModal = document.getElementById("notificationModal");
    const columns = {
        plans: { plan_id: "Mã", name: "Gói tập", price: "Giá", duration_days: "Số ngày", status: "Trạng thái" },
        memberships: { membership_id: "Mã", member_name: "Hội viên", plan_name: "Gói", start_date: "Bắt đầu", end_date: "Hết hạn", status: "Trạng thái" },
        overview: { category: "Nghiệp vụ", status: "Trạng thái", total: "Số lượng", amount: "Tiền đã thu" },
        payments: { id: "Mã", full_name: "Hội viên", plan_name: "Gói hội viên", booking_id: "Buổi tập PT", amount: "Số tiền", status: "Trạng thái", refund_status: "Hoàn tiền", created_at: "Ngày tạo" },
        notifications: { email: "Người nhận", type: "Loại", title: "Tiêu đề", content: "Nội dung", created_at: "Ngày gửi" },
        accounts: { full_name: "Họ tên", email: "Email", role: "Vai trò", status: "Trạng thái" }
    }[section];
    const actions = (section === "plans" && form !== null) || (section === "memberships" && panel.dataset.manageMemberships === "1") || ["notifications", "accounts"].includes(section);
    const escape = (value) => FitzoneUI.escape(String(value ?? "—"));
    const monetaryKeys = ["price", "amount"];
    const dateKeys = ["start_date", "end_date"];
    let rows = [];

    function renderCell(key, row) {
        const value = row[key];
        if (section === "overview" && key === "status") {
            const labels = {
                PendingPayment: "Chờ thanh toán", AwaitingPayment: "Chờ thanh toán", Active: "Đang hiệu lực",
                Expired: row.category === "Lịch tập PT" ? "Hết hạn giữ chỗ" : "Đã hết hạn",
                Cancelled: "Đã hủy", Pending: row.category === "Giao dịch" ? "Đang xử lý" : "Chờ xác nhận",
                Confirmed: "Đã xác nhận", Completed: "Đã hoàn thành", Rejected: "Đã từ chối",
                Success: "Thành công", Failed: "Thất bại"
            };
            return '<td class="fit-cell-nowrap">' + escape(labels[value] || value) + '</td>';
        }
        if (section === "notifications" && key === "type") {
            return '<td class="fit-cell-nowrap">' + escape(notificationTypes.get(value) || value) + '</td>';
        }
        if (section === "accounts" && key === "status") {
            const labels = { Active: "Đang hoạt động", Locked: "Đã khóa", Disabled: "Đã vô hiệu hóa" };
            const tone = value === "Active" ? "completed" : "cancelled";
            return `<td><span class="saas-badge saas-badge--${tone}">${escape(labels[value] || value)}</span></td>`;
        }
        if (section === "accounts" && key === "role") {
            return "<td>" + escape(value === "Admin" ? "Quản trị viên" : "Nhân viên") + "</td>";
        }
        if (section === "payments" && key === "plan_name") {
            return '<td class="fit-cell-nowrap">' + escape(value || "Không có gói") + '</td>';
        }
        if (section === "payments" && key === "booking_id") {
            if (!value) return '<td class="fit-cell-nowrap">Mua gói</td>';
            const time = FitzoneUI.formatDateTime(row.booking_start_at);
            return '<td class="operations-date"><a class="payment-booking-link" href="bookings.php?booking_id='
                + Number(value) + '">Lịch #' + escape(value) + '</a>'
                + (time ? '<span class="operations-time">' + escape(time) + '</span>' : '') + '</td>';
        }
        if (section === "payments" && (key === "status" || key === "refund_status") && value) {
            const labels = { Success: "Thành công", Pending: "Đang chờ", Failed: "Thất bại" };
            const tones = { Success: "completed", Pending: "pending", Failed: "cancelled" };
            return `<td><span class="saas-badge saas-badge--${tones[value] || "pending"}">${escape(labels[value] || value)}</span></td>`;
        }
        if (monetaryKeys.includes(key)) return '<td class="operations-money">' + escape(value == null ? "—" : FitzoneUI.formatCurrency(value)) + "</td>";
        if (dateKeys.includes(key)) return '<td class="operations-date">' + escape(FitzoneUI.formatDate(value) || "—") + "</td>";
        if (key === "created_at") {
            const date = FitzoneUI.formatDate(value);
            const time = FitzoneUI.formatTime(String(value || "").slice(11));
            return '<td class="operations-date">' + escape(date || "—") +
                (time ? '<span class="operations-time">' + escape(time) + "</span>" : "") + "</td>";
        }
        const nowrap = ["full_name", "name", "status", "refund_status"].includes(key);
        return (nowrap ? '<td class="fit-cell-nowrap">' : '<td>') + escape(value) + "</td>";
    }
    function toggleStaffPermissions() {
        const group = form.querySelector("[data-staff-permissions]");
        const isStaff = form.elements.role.value === "Staff";
        group.hidden = !isStaff;
        group.querySelectorAll("fieldset").forEach(fieldset => { fieldset.disabled = !isStaff; });
    }

    function fillAccount(account) {
        form.reset();
        form.elements.user_id.value = account.id;
        document.getElementById("editAccountName").textContent = account.full_name;
        document.getElementById("editAccountEmail").textContent = account.email;
        form.elements.role.value = account.role;
        form.elements.status.value = account.status;
        form.elements.temporary_password.value = "";
        const permissions = (account.permissions || "").split(",");
        form.querySelectorAll('[name="permissions"]').forEach(input => {
            input.checked = permissions.includes(input.value) || (permissions.includes("BOOKING_MANAGE") && input.value.startsWith("BOOKING_"));
        });
        toggleStaffPermissions();
    }
    let appliedFilters = "";
    let loadVersion = 0;
    async function load(filters = appliedFilters, openLinkedItem = false) {
        const version = ++loadVersion;
        const nextRows = await api.get(endpoint + (filters ? "&" + filters : ""));
        if (version !== loadVersion) return;
        rows = nextRows;
        appliedFilters = filters;
        if (section === "plans") rows = rows.map(row => ({ ...row, plan_id: row.plan_id ?? row.id }));
        const headings = Object.entries(columns).map(([key, label]) =>
            '<th scope="col"' + (monetaryKeys.includes(key) ? ' class="operations-money"' : '') + ">" + escape(label) + "</th>"
        ).join("");
        const content = rows.map((row, index) => {
            const cells = Object.keys(columns).map(key => renderCell(key, row)).join("");
            const button = (action, label, attributes = {}) => FitzoneUI.tableAction(action.startsWith("edit") ? "edit" : action,
                label, { action, row: index, ...attributes }, { tone: ["stop", "cancel", "trash"].includes(action) ? "danger" : "neutral", showLabel: true });
            let controls = "";
            if (planModal) {
                controls = button("edit", "Sửa", { "bs-toggle": "modal", "bs-target": "#planFormModal" }) +
                    (row.status === "Active" ? button("stop", "Ngừng bán") : "");
            }
            if (section === "memberships" && ["Active", "PendingPayment"].includes(row.status)) controls = button("cancel", "Hủy");
            if (section === "notifications" && Number(row.editable) === 1) controls = button("edit-notification", "Sửa");
            if (section === "accounts") {
                controls = button("edit-account", "Chỉnh sửa");
                if (row.role === "Staff") controls += button("trash", "Xóa");
            }
            return `<tr data-row-index="${index}"${section === "payments" && row.membership_id ? ' data-purchase tabindex="0" title="Xem chi tiết mua gói"' : ''}>` + cells +
                (actions ? '<td class="table-action-cell"><div class="operations-actions">' + controls + "</div></td>" : "") + "</tr>";
        }).join("");
        table.innerHTML = "<thead><tr>" + headings + (actions ? '<th scope="col" class="table-action-cell">Thao tác</th>' : "") +
            "</tr></thead><tbody>" + (content || '<tr><td colspan="' +
            (Object.keys(columns).length + Number(actions)) + '">Chưa có dữ liệu.</td></tr>') + "</tbody>";
        let rowIndex = -1;
        if (openLinkedItem && ["memberships", "payments"].includes(section)) {
            const params = new URLSearchParams(location.search);
            const bookingId = section === "payments" ? Number(params.get("booking_id")) : 0;
            const referenceId = bookingId || Number(params.get("highlight"));
            const key = section === "memberships" ? "membership_id" : bookingId ? "booking_id" : "id";
            if (referenceId > 0 && Number.isSafeInteger(referenceId)) {
                rowIndex = rows.findIndex(row => Number(row[key]) === referenceId);
            }
        }
        FitzoneTable.paginate(table, pager, rowIndex);
        if (rowIndex >= 0) FitzoneUI.focusLinkedItem(table.querySelector(`[data-row-index="${rowIndex}"]`));
    }
    if (section === "accounts") {
        form.elements.role.addEventListener("change", toggleStaffPermissions);
        const staffForm = document.getElementById("staffAccountForm");
        const createModal = document.getElementById("staffCreateModal");
        const createButton = staffForm.querySelector('[type="submit"]');
        createModal.addEventListener("hidden.bs.modal", () => staffForm.reset());
        createModal.addEventListener("shown.bs.modal", () => staffForm.elements.full_name.focus());
        accountEditModal.addEventListener("shown.bs.modal", () => form.elements.role.focus());
        staffForm.addEventListener("submit", async event => {
            event.preventDefault();
            if (createButton.disabled) return;
            createButton.disabled = true;
            feedback.textContent = "";
            try {
                await api.post(accessEndpoint, {
                    ...Object.fromEntries(new FormData(staffForm)),
                    action: "create_staff"
                });
                bootstrap.Modal.getOrCreateInstance(createModal).hide();
                notifySuccess("Đã tạo tài khoản Staff.");
                await load().catch(error => { feedback.textContent = error.message; });
            } catch (error) {
                FormErrors.summary(staffForm, error.message);
            } finally {
                createButton.disabled = false;
            }
        });
    }
    planModal?.addEventListener("show.bs.modal", event => {
        form.reset();
        const plan = rows[Number(event.relatedTarget?.dataset.row)];
        form.elements.plan_id.value = plan?.plan_id ?? "";
        if (plan) {
            for (const key of ["name", "price", "duration_days", "description"]) form.elements[key].value = plan[key] ?? "";
        }
        document.getElementById("planFormModalLabel").textContent = plan ? "Chỉnh sửa gói tập" : "Thêm gói tập";
        submitButton.textContent = plan ? "Lưu thay đổi" : "Tạo gói tập";
    });
    planModal?.addEventListener("shown.bs.modal", () => form.elements.name.focus());
    if (notificationModal) {
        notificationModal.addEventListener("hidden.bs.modal", () => {
            form.reset();
            form.elements.notification_id.value = "0";
            form.elements.email.readOnly = false;
            submitButton.textContent = "Gửi thông báo";
            document.getElementById("notificationModalTitle").textContent = "Soạn thông báo";
        });
        notificationModal.addEventListener("shown.bs.modal", () => {
            const field = form.elements.notification_id.value === "0" ? form.elements.email : form.elements.title;
            field.focus();
        });
    }
    const applyFilters = async (filters) => {
        const button = filtersForm.querySelector('button[type="submit"]') || filtersForm.querySelector('button');
        if (button.disabled) return;
        const clear = filtersForm.querySelector("[data-clear-filters]");
        button.disabled = true;
        if (clear) clear.disabled = true;
        try {
            await load(filters);
            feedback.textContent = "";
        } catch (error) {
            FormErrors.summary(filtersForm, error.message);
        } finally {
            button.disabled = false;
            if (clear) clear.disabled = false;
        }
    };
    filtersForm?.addEventListener("submit", event => {
        event.preventDefault();
        applyFilters(new URLSearchParams(new FormData(filtersForm)).toString());
    });
    filtersForm?.querySelector("[data-clear-filters]")?.addEventListener("click", () => {
        filtersForm.reset();
        applyFilters("");
    });
    form?.addEventListener("submit", async event => {
        event.preventDefault();
        if (submitButton.disabled) return;
        submitButton.disabled = true;
        const data = new FormData(form);
        const fields = Object.fromEntries(data);
        const previousStatus = section === "accounts"
            ? rows.find(row => String(row.id) === fields.user_id)?.status
            : null;
        if (section === "accounts") fields.permissions = data.getAll("permissions");
        try {
            if (section === "plans" && fields.plan_id) await api.put(endpoint, fields);
            else await api.post(endpoint, fields);
            if (planModal) {
                bootstrap.Modal.getInstance(planModal).hide();
                notifySuccess(fields.plan_id ? "Đã cập nhật gói tập." : "Đã tạo gói tập.");
                await load().catch(error => { feedback.textContent = error.message; });
                return;
            }
            if (section === "accounts") bootstrap.Modal.getInstance(accountEditModal).hide();
            if (notificationModal) bootstrap.Modal.getInstance(notificationModal).hide();
            if (section === "accounts" && previousStatus !== fields.status) {
                const messages = {
                    Active: "Đã mở khóa tài khoản.",
                    Locked: "Đã khóa tài khoản.",
                    Disabled: "Đã vô hiệu hóa tài khoản."
                };
                notifySuccess(messages[fields.status] || "Đã cập nhật tài khoản.");
            } else if (section === "notifications") {
                notifySuccess(Number(fields.notification_id) > 0 ? "Đã cập nhật thông báo." : "Đã gửi thông báo.");
            } else {
                notifySuccess("Đã lưu thay đổi.");
            }
            await load().catch(error => { feedback.textContent = error.message; });
        } catch (error) {
            feedback.textContent = "";
            FormErrors.summary(form, error.message);
        } finally {
            submitButton.disabled = false;
        }
    });
    table.addEventListener("keydown", event => {
        if (event.key === "Enter" && event.target.matches("[data-purchase]")) event.target.click();
    });
    table.addEventListener("click", async event => {
        const button = event.target.closest("[data-action]");
        if (section === "payments" && !event.target.closest("a")) {
            const payment = rows[Number(event.target.closest("tr")?.dataset.rowIndex)];
            if (payment?.membership_id) {
                const status = { Success: "Thành công", Pending: "Đang chờ", Failed: "Thất bại" };
                FitzoneModal.alert("Chi tiết mua gói", `<dl class="payment-detail">
                    <dt>Giao dịch</dt><dd>${escape(payment.transaction_code || "#" + payment.id)}</dd>
                    <dt>Hội viên</dt><dd>${escape(payment.full_name)}</dd>
                    <dt>Gói hội viên</dt><dd>${escape(payment.plan_name)}</dd>
                    <dt>Số tiền</dt><dd>${escape(FitzoneUI.formatCurrency(payment.amount))}</dd>
                    <dt>Trạng thái</dt><dd>${escape(status[payment.status] || payment.status)}</dd>
                    <dt>Ngày thanh toán</dt><dd>${escape(FitzoneUI.formatDateTime(payment.paid_at) || "Chưa thanh toán")}</dd></dl>`);
            }
        }
        if (!button || button.disabled) return;
        const row = rows[Number(button.dataset.row)];
        if (button.dataset.action === "edit-account") {
            fillAccount(row);
            bootstrap.Modal.getOrCreateInstance(accountEditModal).show(button);
            return;
        }
        if (section === "accounts" && button.dataset.action === "trash") {
            const confirmed = await confirmBookingAction({
                heading: "Xóa tài khoản nhân viên?",
                detail: `Tài khoản ${row.full_name} (${row.email}) sẽ bị xóa vĩnh viễn.`,
                action: "Xóa tài khoản",
                danger: true
            });
            if (confirmed === null) return;
            button.disabled = true;
            feedback.textContent = "";
            try {
                await api.delete(endpoint, { user_id: row.id });
                notifySuccess("Đã xóa tài khoản nhân viên.");
                await load();
            } catch (error) {
                feedback.textContent = error.message;
            } finally {
                button.disabled = false;
            }
            return;
        }
        if (button.dataset.action === "edit-notification") {
            form.elements.notification_id.value = row.id;
            for (const key of ["email", "type", "title", "content"]) form.elements[key].value = row[key];
            form.elements.email.readOnly = true;
            submitButton.textContent = "Lưu chỉnh sửa";
            document.getElementById("notificationModalTitle").textContent = "Chỉnh sửa thông báo";
            bootstrap.Modal.getOrCreateInstance(notificationModal).show(button);
            return;
        }
        if (button.dataset.action === "edit") return;
        const stopping = button.dataset.action === "stop";
        const reason = await confirmBookingAction({
            heading: stopping ? "Ngừng bán gói tập?" : "Hủy Membership?",
            detail: stopping ? "Gói sẽ không nhận đăng ký mới." : "Hội viên sẽ không thể dùng gói này nữa.",
            action: stopping ? "Ngừng bán" : "Hủy gói",
            requireReason: !stopping,
            danger: true
        });
        if (reason === null) return;
        try {
            await api.post(endpoint, stopping ? { action: "discontinue", plan_id: row.plan_id } : { membership_id: row.membership_id, reason });
            await load();
            notifySuccess(stopping ? "Đã ngừng bán gói tập." : "Đã hủy gói hội viên.");
        } catch (error) { feedback.textContent = error.message; }
    });
    load("", true).catch(error => { feedback.textContent = error.message; });
})();
