<?php
/**
 * Thu nhập Huấn luyện viên – Admin View (Clean Light Theme)
 * FitZone - Fitness Center Membership & Personal Trainer Booking App
 *
 * Role: admin | staff
 * ActiveNav: earnings
 */

require_once __DIR__ . '/../../../backend/helpers/auth.php';
require_once __DIR__ . '/../../../backend/config/database.php';
require_once __DIR__ . '/../../../backend/helpers/permissions.php';
require_once __DIR__ . '/../../layouts/role-guard.php';

requireAnyRole(['admin', 'staff']);
if (!hasStaffPermission('REPORT_VIEW')) {
    http_response_code(403);
    exit('Bạn không có quyền xem báo cáo.');
}

$pageTitle   = 'Báo cáo thu nhập PT';
$topbarTitle = $pageTitle;
$sidebarRole = $_SESSION['role'];
$activeNav   = 'earnings';
$csrfToken   = getCsrfToken();
$extraCss    = [
    '../../assets/css/components.css',
    '../../assets/css/earnings.css',
];

include __DIR__ . '/../../layouts/head.php';
?>
<body class="dashboard-page">
<div class="dashboard-layout">

<?php include __DIR__ . '/../../layouts/sidebar.php'; ?>

<div class="main-area">

<?php include __DIR__ . '/../../layouts/topbar.php'; ?>

<main class="dashboard-content earnings-report" id="mainContent">
    <input type="hidden" id="pageCsrfToken" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">

    <!-- Page Header -->
    <header class="fz-card fz-page-header fz-page-header--panel">
        <div>

            <h2 class="fz-page-header__title"><?= e($pageTitle) ?></h2>
            <p class="fz-page-header__subtitle">Xem thu nhập theo huấn luyện viên và kỳ báo cáo.</p>
        </div>
        <button class="fz-btn fz-btn--primary" id="btnExport">
            Xuất báo cáo CSV
        </button>
    </header>

    <!-- Filter Bar -->
    <form novalidate class="fz-card fz-filter-bar finance-filters" id="financeFilters">
        <div class="fz-form-group">
            <label class="fz-form-label" for="filterPt">Chọn Huấn luyện viên</label>
            <select id="filterPt" class="fz-form-control">
                <option value="">Tất cả PT</option>
            </select>
        </div>
        <div class="fz-form-group">
            <label class="fz-form-label" for="filterMonth">Tháng báo cáo</label>
            <input type="month" id="filterMonth" class="fz-form-control">
        </div>
        <div class="finance-filter-actions">
            <button type="button" class="fz-btn fz-btn--secondary" id="btnClearFilter">Xem tất cả</button>
            <button type="submit" class="fz-btn fz-btn--primary"><span class="fz-search-icon" aria-hidden="true"></span> Lọc</button>
        </div>
    </form>

    <p class="earnings-period" id="financePeriod" aria-live="polite"></p>
    <div class="fz-summary-cards finance-summary" aria-label="Tổng hợp thu nhập">
        <?php foreach ([
            'total_earnings' => 'Tổng thu nhập PT',
            'paid_earnings' => 'Đã chi trả',
            'pending_earnings' => 'Chờ chi trả',
            'total_sessions' => 'Buổi tập hoàn thành',
        ] as $key => $label): ?>
        <div class="fz-summary-card">
            <div class="fz-summary-card__label"><?= e($label) ?></div>
            <div class="fz-summary-card__value" data-financial="<?= e($key) ?>">—</div>
        </div>
        <?php endforeach; ?>
    </div>

    <section class="card-box earnings-panel" aria-labelledby="ptIncomeChartTitle">
        <div class="card-box-header"><h2 class="card-box-title" id="ptIncomeChartTitle">Thu nhập theo tháng</h2></div>
        <div id="ptIncomeChart" class="income-chart" aria-live="polite"></div>
    </section>
    <!-- Summary by PT -->
    <section class="card-box earnings-panel" aria-labelledby="summaryHeading">
        <div class="card-box-header">
            <h2 class="card-box-title" id="summaryHeading">Thu nhập theo huấn luyện viên</h2>
        </div>
        <div id="summaryArea">
            <div class="fz-loading-row"><span class="fz-spinner"></span><span>Đang tải tổng hợp…</span></div>
        </div>
        <nav id="earningsSummaryPager" class="fz-table-pager" aria-label="Phân trang huấn luyện viên"></nav>
    </section>

    <!-- Detail Table -->
    <section class="card-box earnings-panel" aria-labelledby="tableHeading">
        <div class="card-box-header">
            <h2 class="card-box-title" id="tableHeading">Chi tiết các buổi tập hoàn thành</h2>
            <p class="earnings-session-count" id="financeSessionCount" aria-live="polite"></p>
        </div>
        <div id="tableArea">
            <div class="fz-loading-row"><span class="fz-spinner"></span><span>Đang tải danh sách…</span></div>
        </div>
        <nav id="earningsPager" class="fz-table-pager" aria-label="Phân trang buổi tập"></nav>
    </section>

</main>
        <?php include __DIR__ . '/../../layouts/footer.php'; ?>
</div>
</div>

<div class="sidebar-overlay" id="sidebarOverlay"></div>

<script src="../../assets/js/api-client.js?v=<?= substr(hash_file('sha256', __DIR__ . '/../../assets/js/api-client.js'), 0, 12) ?>"></script>
<script src="../../assets/js/dashboard.js"></script>
<script src="<?= fitzoneAssetUrl('../../assets/js/components.js') ?>"></script>
<script src="<?= fitzoneAssetUrl('../../assets/js/income-chart.js') ?>"></script>
<script>
(function () {
    'use strict';

    const API = new FitzoneAPI('../../../backend/api/');
    let allRows = [];
    let loadVersion = 0;

    function fmt(n)       { return FitzoneUI.formatCurrency(n); }
    function fmtDate(dt)  { return FitzoneUI.formatDateTime(dt) || "—"; }
    function fmtDur(min)  {
        if (!min) return '—';
        const h = Math.floor(min / 60), m = min % 60;
        return [h ? `${h} giờ` : '', m ? `${m} phút` : ''].filter(Boolean).join(' ');
    }

    async function load(ptId, month) {
        const version = ++loadVersion;
        document.getElementById('ptIncomeChart').textContent = 'Đang tải…';
        document.getElementById('summaryArea').innerHTML =
            '<div class="fz-loading-row"><span class="fz-spinner"></span><span>Đang tải…</span></div>';
        document.getElementById('tableArea').innerHTML =
            '<div class="fz-loading-row"><span class="fz-spinner"></span><span>Đang tải…</span></div>';
        document.getElementById('earningsPager').innerHTML = '';
        document.getElementById('earningsSummaryPager').replaceChildren();
        document.getElementById('financeSessionCount').textContent = '';
        document.querySelectorAll('[data-financial]').forEach(item => { item.textContent = '—'; });
        allRows = [];

        const params = {};
        if (ptId)   params.pt_id = ptId;
        if (month)  params.month = month;

        let data;
        try {
            data = await API.getQuery('earnings/admin-earnings.php', params);
        } catch (error) {
            if (version !== loadVersion) return;
            const errHtml = `
                <div class="fz-empty-state" role="status">
                    <div class="fz-empty-state__title">Lỗi tải dữ liệu</div>
                    <div class="fz-empty-state__text">${FitzoneUI.escape(error.message)}</div>
                </div>`;
            document.getElementById('summaryArea').innerHTML = errHtml;
            document.getElementById('tableArea').innerHTML   = errHtml;
            document.getElementById('ptIncomeChart').textContent = error.message;
            return;
        }

        if (version !== loadVersion) return;
        const { summary_by_pt, rows, trainers } = data;
        allRows = rows;
        document.querySelectorAll('[data-financial]').forEach(item => {
            const key = item.dataset.financial;
            const total = summary_by_pt.reduce((sum, trainer) => sum + trainer[key], 0);
            item.textContent = key === 'total_sessions' ? total.toLocaleString('vi-VN') : fmt(total);
        });

        // Populate trainer dropdown
        const sel = document.getElementById('filterPt');
        sel.innerHTML = '<option value="">Tất cả PT</option>';
        trainers.forEach(t => {
            const opt = document.createElement('option');
            opt.value = t.trainer_id;
            opt.textContent = t.full_name;
            if (String(t.trainer_id) === String(ptId)) opt.selected = true;
            sel.appendChild(opt);
        });
        const period = month ? `Tháng ${month.slice(5)}/${month.slice(0, 4)}` : '';
        const trainer = trainers.find(item => String(item.trainer_id) === String(ptId));
        document.getElementById('financePeriod').textContent = [period, trainer?.full_name].filter(Boolean).join(' · ');
        const sessions = summary_by_pt.reduce((sum, trainer) => sum + trainer.total_sessions, 0);
        document.getElementById('financeSessionCount').textContent = sessions ? `${sessions} buổi tập` : '';

        // Heading
        const heading = month
            ? `Chi tiết thu nhập – Tháng ${month.slice(5)}/${month.slice(0,4)}`
            : 'Chi tiết thu nhập';
        document.getElementById('tableHeading').textContent = heading;

        renderSummary(summary_by_pt, month);
        renderTable(rows);
        document.getElementById('ptIncomeChartTitle').textContent = month ? 'Thu nhập theo ngày' : 'Thu nhập theo tháng';
        renderIncomeChart(document.getElementById('ptIncomeChart'), rows, 'recorded_at', Boolean(month));
    }

    function renderSummary(summaryByPt, month) {
        const area = document.getElementById('summaryArea');
        const pager = document.getElementById('earningsSummaryPager');
        if (!summaryByPt.length) {
            area.innerHTML = `
                <div class="fz-empty-state" style="border:1px dashed #e2e8f0; padding:2rem 1rem;">
                    <div class="fz-empty-state__icon">📭</div>
                    <div class="fz-empty-state__title">Không có dữ liệu thu nhập</div>
                    <div class="fz-empty-state__text">Chưa có thu nhập nào được ghi nhận cho khoảng thời gian này.</div>
                </div>`;
            return;
        }

        const maxIncome = Math.max(1, ...summaryByPt.map(trainer => trainer.total_earnings));
        area.innerHTML = `
        <div class="fz-table-wrapper" role="region" tabindex="0" aria-label="Dữ liệu thu nhập">
          <table class="fz-table">
            <thead>
              <tr>
                <th>Huấn luyện viên</th>
                <th class="text-center">Số buổi</th>
                <th class="text-end">Tổng thu nhập</th>
                <th class="text-end">TB / buổi</th>
              </tr>
            </thead>
            <tbody>
              ${summaryByPt.map(r => `
              <tr>
                <td class="fit-cell-nowrap">
                    <a class="finance-trainer-link" href="?pt_id=${r.pt_id}${month ? '&amp;month=' + encodeURIComponent(month) : ''}">
                        <span class="finance-trainer-avatar" aria-hidden="true">${FitzoneUI.escape(r.trainer_name.trim().split(/\s+/).slice(-2).map(name => name[0]).join('').toUpperCase())}</span>
                        <span>${FitzoneUI.escape(r.trainer_name)}</span>
                    </a>
                </td>
                <td class="text-center">${r.total_sessions}</td>
                <td class="text-end finance-amount">
                    ${fmt(r.total_earnings)}
                    <div class="finance-income-track" aria-hidden="true"><span style="width:${100 * r.total_earnings / maxIncome}%"></span></div>
                </td>
                <td class="text-end text-muted">${fmt(r.avg_per_session)}</td>
              </tr>`).join('')}
            </tbody>
          </table>
        </div>`;
        FitzoneTable.paginate(area.querySelector('table'), pager);
    }

    function renderTable(rows) {
        const area  = document.getElementById('tableArea');
        const pager = document.getElementById('earningsPager');
        pager.innerHTML = '';

        if (!rows.length) {
            area.innerHTML = `
                <div class="fz-empty-state" style="border:1px dashed #e2e8f0; padding:2rem 1rem;">
                    <div class="fz-empty-state__icon">📭</div>
                    <div class="fz-empty-state__title">Không có chi tiết buổi tập</div>
                </div>`;
            return;
        }

        area.innerHTML = `
            <div class="fz-table-wrapper" role="region" tabindex="0" aria-label="Dữ liệu thu nhập">
              <table class="fz-table" id="detailTable">
                <thead>
                  <tr>
                    <th data-sortable>Ngày ghi nhận</th>
                    <th data-sortable>Huấn luyện viên</th>
                    <th data-sortable>Hội viên</th>
                    <th data-sortable>Thời gian tập</th>
                    <th data-sortable class="text-center">Thời lượng</th>
                    <th data-sortable class="text-end">Thu nhập</th>
                    <th data-sortable>Trạng thái</th>
                  </tr>
                </thead>
                <tbody>
                  ${rows.map(r => `
                  <tr>
                    <td class="fit-cell-nowrap text-muted" data-value="${FitzoneUI.escape(r.recorded_at)}">${fmtDate(r.recorded_at)}</td>
                    <td class="fit-cell-nowrap"><strong>${FitzoneUI.escape(r.trainer_name)}</strong></td>
                    <td class="fit-cell-nowrap">${FitzoneUI.escape(r.member_name)}</td>
                    <td class="fit-cell-nowrap text-muted" data-value="${FitzoneUI.escape(r.start_at)}">${fmtDate(r.start_at)}</td>
                    <td class="text-center fit-cell-nowrap text-muted" data-value="${r.duration_minutes}">${fmtDur(r.duration_minutes)}</td>
                    <td class="text-end finance-amount" data-value="${r.amount}">${fmt(r.amount)}</td>
                    <td><span class="badge-payment ${r.payment_status === 'Paid' ? 'badge-payment--paid' : 'badge-payment--pending'}">
                        ${r.payment_status === 'Paid' ? 'Đã chi trả' : 'Chờ chi trả'}
                    </span></td>
                  </tr>`).join('')}
                </tbody>
              </table>
            </div>`;
        const table = document.getElementById('detailTable');
        FitzoneTable.makeSortable(table);
        FitzoneTable.paginate(table, pager);
    }

    // ---- Events ----
    function getFilters() {
        return {
            ptId:  document.getElementById('filterPt').value,
            month: document.getElementById('filterMonth').value.trim(),
        };
    }

    document.getElementById('financeFilters').addEventListener('submit', (event) => {
        event.preventDefault();
        const { ptId, month } = getFilters();
        load(ptId, month);
    });
    document.getElementById('btnClearFilter').addEventListener('click', () => {
        document.getElementById('filterPt').value    = '';
        document.getElementById('filterMonth').value = '';
        load('', '');
    });

    // Export CSV
    document.getElementById('btnExport').addEventListener('click', () => {
        if (!allRows.length) {
            FitzoneToast.show('Không có dữ liệu để xuất.', 'warning');
            return;
        }
        const cols = ['Ngày ghi nhận', 'PT', 'Hội viên', 'Bắt đầu', 'Thời lượng (phút)', 'Thu nhập (VNĐ)'];
        const lines = [cols.join(',')];
        allRows.forEach(r => {
            lines.push([
                `"${r.recorded_at}"`,
                `"${r.trainer_name}"`,
                `"${r.member_name}"`,
                `"${r.start_at}"`,
                r.duration_minutes,
                r.amount,
            ].join(','));
        });
        const blob = new Blob(['\uFEFF' + lines.join('\n')], { type: 'text/csv;charset=utf-8' });
        const url  = URL.createObjectURL(blob);
        const a    = document.createElement('a');
        a.href     = url;
        a.download = `thu-nhap-pt-${new Date().toISOString().slice(0,10)}.csv`;
        a.click();
        URL.revokeObjectURL(url);
    });

    // Initial load
    const initial = new URLSearchParams(window.location.search);
    document.getElementById('filterMonth').value = initial.get('month') || '';
    load(initial.get('pt_id') || '', document.getElementById('filterMonth').value);
})();
</script>
</body>
</html>
