<?php
require_once __DIR__ . '/../../../backend/helpers/permissions.php';
if (!isLoggedIn()) { header('Location: ../auth/login.php'); exit; }
if (!hasStaffPermission('REPORT_VIEW')) { http_response_code(403); exit('Bạn không có quyền xem báo cáo.'); }
$pageTitle = $topbarTitle = 'Doanh thu gói hội viên';
$activeNav = 'membership-revenue';
$sidebarRole = isAdmin() ? 'admin' : 'staff';
$extraCss = ['../../assets/css/earnings.css'];
include __DIR__ . '/../../layouts/head.php';
?>
<body class="dashboard-page">
<div class="dashboard-layout">
    <?php include __DIR__ . '/../../layouts/sidebar.php'; ?>
    <div class="main-area">
        <?php include __DIR__ . '/../../layouts/topbar.php'; ?>
        <main class="dashboard-content earnings-report">
            <?php include __DIR__ . '/../../layouts/admin-page-intro.php'; ?>
            <div class="fz-card fz-filter-bar finance-filters">
                <div class="fz-form-group">
                    <label class="fz-form-label" for="revenueMonth">Tháng thanh toán</label>
                    <input type="month" id="revenueMonth" class="fz-form-control">
                </div>
                <button type="button" id="clearRevenueMonth" class="fz-btn fz-btn--secondary">Xem tất cả</button>
            </div>
            <div class="fz-summary-cards finance-summary membership-revenue-summary">
                <div class="fz-summary-card"><div class="fz-summary-card__label">Tổng tiền đã thu</div><strong class="fz-summary-card__value" id="revenueTotal">—</strong></div>
                <div class="fz-summary-card"><div class="fz-summary-card__label">Giao dịch thành công</div><strong class="fz-summary-card__value" id="revenueCount">—</strong></div>
            </div>
            <section class="card-box earnings-panel" aria-labelledby="revenueChartTitle">
                <div class="card-box-header"><h2 class="card-box-title" id="revenueChartTitle">Doanh thu theo tháng</h2></div>
                <div id="revenueChart" class="income-chart" aria-live="polite"></div>
            </section>
            <section class="card-box earnings-panel" aria-labelledby="revenuePlansTitle">
                <div class="card-box-header"><h2 class="card-box-title" id="revenuePlansTitle">Doanh thu theo gói</h2></div>
                <div class="fz-table-wrapper"><table id="revenuePlans" class="fz-table">
                    <thead><tr><th>Gói hội viên</th><th>Số giao dịch</th><th class="text-end">Tổng tiền</th></tr></thead>
                    <tbody></tbody>
                </table></div>
                <nav class="fz-table-pager" id="revenuePager" aria-label="Phân trang doanh thu theo gói"></nav>
            </section>
        </main>
        <?php include __DIR__ . '/../../layouts/footer.php'; ?>
    </div>
</div>
<div class="sidebar-overlay" id="sidebarOverlay"></div>
<script src="../../assets/js/dashboard.js"></script>
<script src="<?= fitzoneAssetUrl('../../assets/js/api-client.js') ?>"></script>
<script src="<?= fitzoneAssetUrl('../../assets/js/components.js') ?>"></script>
<script src="<?= fitzoneAssetUrl('../../assets/js/income-chart.js') ?>"></script>
<script>
(async () => {
    const month = document.getElementById("revenueMonth");
    const chart = document.getElementById("revenueChart");
    const table = document.getElementById("revenuePlans");
    const api = new FitzoneAPI("../../../backend/api/");
    try {
        const payments = await api.get("admin/operations.php?section=membership-revenue");
        function render() {
            const rows = payments.filter(row => !month.value || row.paid_at.startsWith(month.value));
            const plans = new Map();
            for (const row of rows) {
                const name = row.plan_name || "Gói hội viên";
                const total = plans.get(name) || { count: 0, amount: 0 };
                total.count += Number(row.transaction_count);
                total.amount += Number(row.amount);
                plans.set(name, total);
            }
            document.getElementById("revenueTotal").textContent = FitzoneUI.formatCurrency(rows.reduce((sum, row) => sum + Number(row.amount), 0));
            document.getElementById("revenueCount").textContent = rows
                .reduce((sum, row) => sum + Number(row.transaction_count), 0).toLocaleString("vi-VN");
            document.getElementById("revenueChartTitle").textContent = month.value ? "Doanh thu theo ngày" : "Doanh thu theo tháng";
            renderIncomeChart(chart, rows, "paid_at", Boolean(month.value));
            table.tBodies[0].innerHTML = Array.from(plans).sort((a, b) => b[1].amount - a[1].amount)
                .map(([name, total]) => `<tr><td>${FitzoneUI.escape(name)}</td><td>${total.count}</td><td class="finance-amount text-end">${FitzoneUI.formatCurrency(total.amount)}</td></tr>`).join("")
                || '<tr><td colspan="3">Chưa có giao dịch thành công.</td></tr>';
            FitzoneTable.paginate(table, document.getElementById("revenuePager"));
        }
        month.addEventListener("change", render);
        document.getElementById("clearRevenueMonth").addEventListener("click", () => { month.value = ""; render(); });
        render();
    } catch (error) {
        chart.textContent = error.message;
    }
})();
</script>
</body>
</html>
