(() => {
    const panel = document.getElementById("operations");
    const section = panel.dataset.section;
    const api = new FitzoneAPI("../../../backend/api/", panel.dataset.csrf);
    const feedback = document.getElementById("operationsFeedback");
    const accessEndpoint = "booking/admin-access.php";
    if (section === "trainer-accounts") {
        const trainerForm = document.getElementById("trainerAccountForm");
        const select = trainerForm.elements.trainer_id;
        const button = trainerForm.querySelector("button");

        async function loadTrainerProfiles() {
            const { trainers } = await api.get(accessEndpoint);
            const unlinked = trainers.filter(trainer => trainer.member_id === null && Number(trainer.is_active) === 1);
            select.replaceChildren(new Option(unlinked.length ? "Chọn hồ sơ PT" : "Chưa có hồ sơ PT cần cấp tài khoản", ""));
            for (const trainer of unlinked) select.add(new Option(trainer.full_name, trainer.trainer_id));
            button.disabled = unlinked.length === 0;
        }

        trainerForm.addEventListener("submit", async event => {
            event.preventDefault();
            if (button.disabled) return;
            button.disabled = true;
            feedback.textContent = "";
            try {
                await api.post(accessEndpoint, { ...Object.fromEntries(new FormData(trainerForm)), action: "create_trainer" });
            } catch (error) {
                FormErrors.summary(trainerForm, error.message);
                button.disabled = false;
                return;
            }
            trainerForm.reset();
            feedback.textContent = "Đã tạo tài khoản PT.";
            await loadTrainerProfiles().catch(error => FormErrors.summary(trainerForm, error.message));
        });
        loadTrainerProfiles().catch(error => FormErrors.summary(trainerForm, error.message));
        return;
    }
    const endpoint = { plans: "membership/manage-plans.php", memberships: "membership/manage.php" }[section]
        || "admin/operations.php?section=" + section;
    const table = panel.querySelector("table");
    const planModal = document.getElementById("planFormModal");
    const form = {
        accounts: document.getElementById("accountSettingsForm"),
        plans: document.getElementById("planForm"),
    }[section] ?? panel.querySelector("form");
    const planSubmit = planModal?.querySelector('button[type="submit"]');
    const columns = {
        plans: { plan_id: "Mã", name: "Gói tập", price: "Giá", duration_days: "Số ngày", status: "Trạng thái" },
        memberships: { membership_id: "Mã", member_name: "Hội viên", plan_name: "Gói", start_date: "Bắt đầu", end_date: "Hết hạn", status: "Trạng thái" },
        payments: { id: "Mã", full_name: "Hội viên", membership_id: "Membership", booking_id: "Booking", amount: "Số tiền", status: "Trạng thái", refund_status: "Hoàn tiền", created_at: "Ngày tạo" },
        reports: { metric: "Chỉ số", description: "Cách tính", total: "Giá trị" },
        notifications: { email: "Người nhận", title: "Tiêu đề", content: "Nội dung", created_at: "Ngày gửi" },
        accounts: { full_name: "Họ tên", email: "Email", role: "Vai trò", status: "Trạng thái" }
    }[section];
    const actions = (section === "plans" && form !== null) || ["memberships", "notifications", "accounts"].includes(section);
    const escape = (value) => FitzoneUI.escape(String(value ?? "—"));
    const monetaryKeys = ["price", "amount"];
    const dateKeys = ["start_date", "end_date"];
    let rows = [];
    const reportDescriptions = {
        "Hội viên": "Tổng số tài khoản có vai trò Hội viên.",
        "PT": "Tổng số tài khoản có vai trò Huấn luyện viên.",
        "Gói đang hoạt động": "Số gói đang ở trạng thái hoạt động và được tạo trong khoảng ngày đã chọn.",
        "Booking": "Số lịch tập được tạo trong khoảng ngày đã chọn, tính mọi trạng thái.",
        "Thanh toán thành công": "Số giao dịch thành công được tạo trong khoảng ngày đã chọn.",
        "Giá trị thanh toán thành công (₫)": "Tổng số tiền của các giao dịch trên, trước khi trừ hoàn tiền."
    };

    function renderCell(key, row) {
        const value = row[key];
        if (section === "accounts" && key === "status") {
            const labels = { Active: "Đang hoạt động", Locked: "Đã khóa", Disabled: "Đã vô hiệu hóa" };
            const tone = value === "Active" ? "completed" : "cancelled";
            return `<td><span class="saas-badge saas-badge--${tone}">${escape(labels[value] || value)}</span></td>`;
        }
        if (section === "reports" && key === "description") return "<td>" + escape(reportDescriptions[row.metric] || "—") + "</td>";
        const money = monetaryKeys.includes(key) || (key === "total" && String(row.metric).endsWith("(₫)"));
        if (money) return '<td class="operations-money">' + escape(value == null ? "—" : FitzoneUI.formatCurrency(value)) + "</td>";
        if (section === "reports" && key === "total") return '<td class="operations-money">' + escape(Number(value).toLocaleString("vi-VN")) + "</td>";
        if (dateKeys.includes(key)) return '<td class="operations-date">' + escape(FitzoneUI.formatDate(value) || "—") + "</td>";
        if (key === "created_at") {
            const date = FitzoneUI.formatDate(value);
            const time = FitzoneUI.formatTime(String(value || "").slice(11));
            return '<td class="operations-date">' + escape(date || "—") +
                (time ? '<span class="operations-time">' + escape(time) + "</span>" : "") + "</td>";
        }
        return "<td>" + escape(value) + "</td>";
    }
    function toggleStaffPermissions() {
        const group = form.querySelector("[data-staff-permissions]");
        const isStaff = form.elements.role.value === "Staff";
        group.hidden = !isStaff;
        group.querySelectorAll("fieldset").forEach(fieldset => { fieldset.disabled = !isStaff; });
    }

    function fillAccount() {
        const account = rows.find(row => String(row.id) === form.elements.user_id.value);
        if (!account) return;
        form.elements.role.value = account.role;
        form.elements.status.value = account.status;
        form.elements.temporary_password.value = "";
        const permissions = (account.permissions || "").split(",");
        form.querySelectorAll('[name="permissions"]').forEach(input => {
            input.checked = permissions.includes(input.value) || (permissions.includes("BOOKING_MANAGE") && input.value.startsWith("BOOKING_"));
        });
        toggleStaffPermissions();
    }
    async function load() {
        const filters = form?.hasAttribute("data-filters") ? "&" + new URLSearchParams(new FormData(form)) : "";
        rows = await api.get(endpoint + filters);
        if (section === "plans") rows = rows.map(row => ({ ...row, plan_id: row.plan_id ?? row.id }));
        const headings = Object.entries(columns).map(([key, label]) =>
            '<th scope="col"' + (monetaryKeys.includes(key) || (section === "reports" && key === "total") ? ' class="operations-money"' : '') + ">" + escape(label) + "</th>"
        ).join("");
        const content = rows.map((row, index) => {
            const cells = Object.keys(columns).map(key => renderCell(key, row)).join("");
            const button = (action, label, attributes = {}) => FitzoneUI.tableAction(action.startsWith("edit") ? "edit" : action,
                label, { action, row: index, ...attributes }, { tone: ["stop", "cancel"].includes(action) ? "danger" : "neutral", showLabel: true });
            let controls = "";
            if (planModal) {
                controls = button("edit", "Sửa", { "bs-toggle": "modal", "bs-target": "#planFormModal" }) +
                    (row.status === "Active" ? button("stop", "Ngừng bán") : "");
            }
            if (section === "memberships" && ["Active", "PendingPayment"].includes(row.status)) controls = button("cancel", "Hủy");
            if (section === "notifications" && Number(row.editable) === 1) controls = button("edit-notification", "Sửa");
            if (section === "accounts") controls = button("edit-account", "Chỉnh sửa");
            return "<tr>" + cells + (actions ? '<td class="table-action-cell"><div class="operations-actions">' + controls + "</div></td>" : "") + "</tr>";
        }).join("");
        table.innerHTML = "<thead><tr>" + headings + (actions ? '<th scope="col" class="table-action-cell">Thao tác</th>' : "") +
            "</tr></thead><tbody>" + (content || '<tr><td colspan="' +
            (Object.keys(columns).length + Number(actions)) + '">Chưa có dữ liệu.</td></tr>') + "</tbody>";
        if (section === "accounts") {
            const select = form.elements.user_id;
            const selectedId = select.value;
            select.replaceChildren(...rows.map(row => new Option(row.email, row.id)));
            if (rows.some(row => String(row.id) === selectedId)) select.value = selectedId;
            fillAccount();
        }
    }
    if (section === "accounts") {
        form.elements.user_id.addEventListener("change", fillAccount);
        form.elements.role.addEventListener("change", toggleStaffPermissions);
        const staffForm = document.getElementById("staffAccountForm");
        const createButton = staffForm.querySelector("button");
        staffForm.addEventListener("submit", async event => {
            event.preventDefault();
            if (createButton.disabled) return;
            createButton.disabled = true;
            feedback.textContent = "";
            try {
                const { member_id } = await api.post(accessEndpoint, {
                    ...Object.fromEntries(new FormData(staffForm)),
                    action: "create_staff",
                    can_confirm: staffForm.elements.can_confirm.checked,
                    can_cancel: staffForm.elements.can_cancel.checked
                });
                staffForm.reset();
                staffForm.closest("details").open = false;
                await load();
                form.elements.user_id.value = String(member_id);
                fillAccount();
                feedback.textContent = "Đã tạo tài khoản Staff.";
            } catch (error) {
                staffForm.closest("details").open = true;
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
        planSubmit.textContent = plan ? "Lưu thay đổi" : "Tạo gói tập";
    });
    planModal?.addEventListener("shown.bs.modal", () => form.elements.name.focus());
    if (section === "notifications") form.addEventListener("reset", () => {
        form.elements.notification_id.value = "0";
        form.elements.email.readOnly = false;
        form.querySelector("button").textContent = "Gửi thông báo";
    });
    form?.addEventListener("submit", async event => {
        event.preventDefault();
        if (planSubmit?.disabled) return;
        if (planSubmit) planSubmit.disabled = true;
        const data = new FormData(form);
        const fields = Object.fromEntries(data);
        if (section === "accounts") fields.permissions = data.getAll("permissions");
        try {
            if (form.hasAttribute("data-filters")) {
                await load();
                feedback.textContent = "";
                return;
            }
            if (section === "plans" && fields.plan_id) await api.put(endpoint, fields);
            else await api.post(endpoint, fields);
            if (planModal) {
                bootstrap.Modal.getInstance(planModal).hide();
                feedback.textContent = fields.plan_id ? "Đã cập nhật gói tập." : "Đã tạo gói tập.";
                await load().catch(error => { feedback.textContent += " " + error.message; });
                return;
            }
            if (section !== "accounts") form.reset();
            await load();
            feedback.textContent = "Đã lưu thay đổi.";
        } catch (error) {
            feedback.textContent = "";
            FormErrors.summary(form, error.message);
        } finally {
            if (planSubmit) planSubmit.disabled = false;
        }
    });
    table.addEventListener("click", async event => {
        const button = event.target.closest("[data-action]");
        if (!button) return;
        const row = rows[Number(button.dataset.row)];
        if (button.dataset.action === "edit-account") {
            form.elements.user_id.value = String(row.id);
            fillAccount();
            form.elements.user_id.focus();
            return;
        }
        if (button.dataset.action === "edit-notification") {
            form.elements.notification_id.value = row.id;
            for (const key of ["email", "title", "content"]) form.elements[key].value = row[key];
            form.elements.email.readOnly = true;
            form.querySelector("button").textContent = "Lưu chỉnh sửa";
            form.elements.title.focus();
            return;
        }
        if (button.dataset.action === "edit") return;
        const stopping = button.dataset.action === "stop";
        const reason = await confirmBookingAction({
            heading: stopping ? "Ngừng bán gói tập?" : "Hủy Membership?",
            detail: stopping ? "Gói sẽ không nhận đăng ký mới." : "Lịch tập liên quan sẽ được xử lý theo trạng thái.",
            action: stopping ? "Ngừng bán" : "Hủy gói",
            requireReason: !stopping,
            danger: true
        });
        if (reason === null) return;
        try {
            await api.post(endpoint, stopping ? { action: "discontinue", plan_id: row.plan_id } : { membership_id: row.membership_id, reason });
            await load();
            feedback.textContent = "Đã lưu thay đổi.";
        } catch (error) { feedback.textContent = error.message; }
    });
    load().catch(error => { feedback.textContent = error.message; });
})();
