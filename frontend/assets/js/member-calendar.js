(() => {
    const calendar = document.getElementById("ptCalendar");
    const session = document.getElementById("ptSession");
    const view = calendar || session;
    const trainerId = view.dataset.trainer;
    const api = new FitzoneAPI("../../../backend/api/", view.dataset.csrf);
    const params = new URLSearchParams(window.location.search);
    const vietnamToday = new Intl.DateTimeFormat("en-CA", {
        timeZone: "Asia/Ho_Chi_Minh", year: "numeric", month: "2-digit", day: "2-digit"
    }).format(new Date());
    const civil = value => new Date(value + "T00:00:00Z");
    const dateKey = value => value.toISOString().slice(0, 10);
    const dateLabel = new Intl.DateTimeFormat("vi-VN", { dateStyle: "full", timeZone: "UTC" });
    const monthLabel = new Intl.DateTimeFormat("vi-VN", { month: "long", year: "numeric", timeZone: "UTC" });
    const minutes = time => Number(time.slice(0, 2)) * 60 + Number(time.slice(3, 5));
    const clock = value => String(Math.floor(value / 60)).padStart(2, "0") + ":" + String(value % 60).padStart(2, "0");
    const validDate = value => /^\d{4}-\d{2}-\d{2}$/.test(value || "")
        && Number.isFinite(civil(value).getTime()) && dateKey(civil(value)) === value;
    const validDuration = value => Number.isInteger(value) && value >= 30 && value <= 180 && value % 15 === 0;
    const price = new Intl.NumberFormat("vi-VN", { style: "currency", currency: "VND", maximumFractionDigits: 2 });
    const initialDay = validDate(params.get("work_date")) && params.get("work_date") >= vietnamToday
        ? params.get("work_date") : null;

    function feeForDuration(hourlyRate, duration) {
        const [whole, fraction = ""] = String(hourlyRate).split(".");
        const hourlyRateMinor = BigInt(whole) * 100n + BigInt(fraction.padEnd(2, "0"));
        const feeMinor = (hourlyRateMinor * BigInt(duration) + 30n) / 60n;
        return Number(feeMinor) / 100;
    }

    function slotsFor(ranges, duration, day) {
        const result = new Map();
        const earliest = Date.now() + 86400000;
        for (const range of ranges || []) {
            for (let start = minutes(range.start_time); start + duration <= minutes(range.end_time); start += 15) {
                const from = clock(start);
                if (Date.parse(day + "T" + from + ":00+07:00") < earliest || result.has(from)) continue;
                result.set(from, {
                    start: from, end: clock(start + duration), scheduleId: range.schedule_id,
                    rate: range.hourly_rate ?? "0"
                });
            }
        }
        return [...result.values()].sort((first, second) => first.start.localeCompare(second.start));
    }

    const loadMonth = month => api.getQuery("booking/calendar.php", { trainer_id: trainerId, month });

    function showCalendar() {
        const title = document.getElementById("calendarMonth");
        const summary = document.getElementById("calendarSummary");
        const days = document.getElementById("calendarDays");
        const dateHeading = document.getElementById("selectedDate");
        const slotList = document.getElementById("calendarSlots");
        const duration = document.getElementById("calendarDuration");
        const previous = document.getElementById("previousMonth");
        const next = document.getElementById("nextMonth");
        const feedback = document.getElementById("calendarFeedback");
        const todayMonth = vietnamToday.slice(0, 7);
        let selected = initialDay;
        let month = (initialDay || vietnamToday).slice(0, 7);
        let data = {};
        let loading = true;
        let request = 0;
        const requestedDuration = Number(params.get("duration"));
        if (validDuration(requestedDuration)) duration.value = requestedDuration;

        function render() {
            const availability = new Map();
            for (const [day, ranges] of Object.entries(data)) {
                const slots = slotsFor(ranges, Number(duration.value), day);
                if (slots.length) availability.set(day, slots);
            }
            const first = civil(month + "-01");
            title.textContent = monthLabel.format(first);
            summary.textContent = loading ? "Đang tải lịch…" : feedback.textContent ? ""
                : availability.size ? availability.size + " ngày còn giờ trống" : "Tháng này chưa có giờ phù hợp";
            previous.disabled = month <= todayMonth;
            next.disabled = month === "9999-12";
            const offset = (first.getUTCDay() + 6) % 7;
            const last = new Date(first);
            last.setUTCMonth(last.getUTCMonth() + 1, 0);
            days.replaceChildren();
            // Six rows keep the calendar height consistent across months.
            for (let week = 0; week < 6; week++) {
                const row = days.insertRow();
                for (let column = 0; column < 7; column++) {
                    const cell = row.insertCell();
                    const dayNumber = week * 7 + column - offset + 1;
                    if (dayNumber < 1 || dayNumber > last.getUTCDate()) continue;
                    const day = month + "-" + String(dayNumber).padStart(2, "0");
                    const count = availability.get(day)?.length || 0;
                    const button = document.createElement("button");
                    button.type = "button";
                    button.className = "pt-day";
                    const number = document.createElement("span");
                    number.textContent = dayNumber;
                    button.append(number);
                    button.dataset.date = day;
                    button.disabled = day < vietnamToday;
                    button.classList.toggle("has-slots", count > 0);
                    button.classList.toggle("is-today", day === vietnamToday);
                    if (day === vietnamToday) button.setAttribute("aria-current", "date");
                    button.setAttribute("aria-pressed", String(day === selected));
                    button.setAttribute("aria-label", dateLabel.format(civil(day)) + (count ? ", " + count + " khung giờ" : ""));
                    if (count) {
                        const badge = document.createElement("small");
                        badge.className = "pt-day-count";
                        badge.textContent = count + " khung";
                        badge.setAttribute("aria-hidden", "true");
                        button.append(badge);
                    }
                    cell.append(button);
                }
            }
            dateHeading.textContent = selected ? dateLabel.format(civil(selected)) : "";
            const slots = availability.get(selected) || [];
            if (!slots.length) {
                const message = document.createElement("p");
                message.className = "pt-slot-empty";
                message.textContent = loading ? "Đang tải lịch…" : selected
                    ? "Ngày này chưa có khung giờ phù hợp."
                    : "Chọn một ngày trên lịch để xem giờ tập.";
                slotList.replaceChildren(message);
                return;
            }
            const links = document.createElement("div");
            links.className = "pt-slot-grid";
            for (const slot of slots) {
                const link = document.createElement("a");
                link.className = "fz-btn fz-btn--secondary pt-slot-link";
                link.href = "session.php?" + new URLSearchParams({
                    trainer_id: trainerId, work_date: selected, start: slot.start, duration: duration.value
                });
                link.textContent = slot.start + " – " + slot.end;
                links.append(link);
            }
            slotList.replaceChildren(links);
        }

        async function refresh() {
            const pending = ++request;
            loading = true;
            data = {};
            feedback.textContent = "";
            render();
            try {
                const result = await loadMonth(month);
                if (pending !== request) return;
                document.getElementById("calendarTrainer").textContent = "Lịch tập với " + result.trainer.full_name;
                document.getElementById("calendarSpecialty").textContent = result.trainer.specialty || "";
                data = result.days;
            } catch (error) {
                if (pending === request) feedback.textContent = error.message;
            } finally {
                if (pending === request) {
                    loading = false;
                    render();
                }
            }
        }

        function openMonth(step) {
            const date = civil(month + "-01");
            date.setUTCMonth(date.getUTCMonth() + step);
            month = dateKey(date).slice(0, 7);
            selected = null;
            refresh();
        }

        previous.addEventListener("click", () => openMonth(-1));
        next.addEventListener("click", () => openMonth(1));
        document.getElementById("currentMonth").addEventListener("click", () => {
            month = todayMonth;
            selected = vietnamToday;
            refresh();
        });
        days.addEventListener("click", event => {
            const button = event.target.closest("[data-date]");
            if (!button || button.disabled) return;
            selected = button.dataset.date;
            render();
            days.querySelector('[aria-pressed="true"]')?.focus();
        });
        duration.addEventListener("change", render);
        refresh();
    }

    async function showSession() {
        const details = document.getElementById("sessionDetails");
        const quote = document.getElementById("sessionQuote");
        const feedback = document.getElementById("sessionFeedback");
        const form = document.getElementById("sessionForm");
        const day = initialDay;
        const start = params.get("start");
        const duration = Number(params.get("duration"));
        if (!day || !validDuration(duration) || !/^(?:[01]\d|2[0-3]):[0-5]\d$/.test(start || "")) {
            feedback.textContent = "Vui lòng chọn một khung giờ trên lịch của PT.";
            return;
        }
        const { trainer, days } = await loadMonth(day.slice(0, 7));
        const slot = slotsFor(days[day], duration, day).find(item => item.start === start);
        if (!slot) {
            feedback.textContent = "Khung giờ này không còn trống. Hãy quay lại lịch PT để chọn giờ khác.";
            return;
        }
        function renderFields(target, fields) {
            for (const [label, value] of fields) {
                const row = document.createElement("div");
                const term = document.createElement("dt");
                const description = document.createElement("dd");
                term.textContent = label;
                description.textContent = value;
                row.append(term, description);
                target.append(row);
            }
        }

        renderFields(details, [
            ["Huấn luyện viên", trainer.full_name],
            ["Ngày tập", dateLabel.format(civil(day))],
            ["Khung giờ", slot.start + " – " + slot.end],
            ["Thời lượng", duration + " phút"]
        ]);
        renderFields(quote, [
            ["Đơn giá PT", price.format(slot.rate) + " / giờ"],
            ["Tổng phí", price.format(feeForDuration(slot.rate, duration))]
        ]);
        quote.hidden = false;
        form.hidden = false;
        const submit = form.querySelector('button[type="submit"]');
        form.addEventListener("submit", async event => {
            event.preventDefault();
            if (submit.disabled) return;
            submit.disabled = true;
            feedback.textContent = "";
            try {
                await api.post("booking/create.php", {
                    schedule_id: Number(slot.scheduleId),
                    startAt: day + "T" + slot.start,
                    endAt: day + "T" + slot.end,
                    note: form.elements.note.value
                });
                window.location.assign("../member/my-bookings.php");
            } catch (error) {
                feedback.textContent = error.message;
                submit.disabled = false;
            }
        });
    }

    if (calendar) showCalendar();
    else showSession().catch(error => {
        document.getElementById("sessionFeedback").textContent = error.message;
    });
})();
