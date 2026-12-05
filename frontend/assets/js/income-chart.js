function renderIncomeChart(container, rows, dateKey, byDay = false) {
    const totals = new Map();
    for (const row of rows) {
        const value = String(row[dateKey] || "").slice(0, byDay ? 10 : 7);
        if (value) totals.set(value, (totals.get(value) || 0) + Number(row.amount));
    }
    const periods = Array.from(totals).sort(([a], [b]) => a.localeCompare(b));
    const scale = Math.max(1, ...totals.values());
    const compact = new Intl.NumberFormat("vi-VN", { notation: "compact", maximumFractionDigits: 1 });
    container.innerHTML = periods.length ? `
        <div class="income-chart-viewport" tabindex="0" role="region" aria-label="Biểu đồ cột theo kỳ">
            <ul class="income-chart-columns">
                ${periods.map(([period, amount]) => {
                    const label = byDay ? period.slice(8, 10) + "/" + period.slice(5, 7) : period.slice(5) + "/" + period.slice(0, 4);
                    const detail = `${label} · ${FitzoneUI.formatCurrency(amount)}`;
                    return `<li class="income-chart-column" title="${FitzoneUI.escape(detail)}" aria-label="${FitzoneUI.escape(detail)}">
                        <strong aria-hidden="true">${compact.format(amount)} ₫</strong>
                        <span class="income-chart-track" aria-hidden="true"><span style="height:${amount / scale * 100}%"></span></span>
                        <span class="income-chart-label" aria-hidden="true">${FitzoneUI.escape(label)}</span>
                    </li>`;
                }).join("")}
            </ul>
        </div>` : '<p class="text-muted">Chưa có dữ liệu cho kỳ này.</p>';
}
