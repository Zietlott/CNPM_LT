const assert = require("node:assert/strict");
const { readFileSync } = require("node:fs");
const { join } = require("node:path");
const { test } = require("node:test");
const { runInNewContext } = require("node:vm");

const calendarScript = readFileSync(join(__dirname, "../frontend/assets/js/member-calendar.js"), "utf8");
const cases = require("./fixtures/booking_fees.json");
const day = "2032-06-15";
const currency = new Intl.NumberFormat("vi-VN", { style: "currency", currency: "VND", maximumFractionDigits: 2 });

class FixedDate extends Date {
    constructor(value = FixedDate.now()) {
        super(value);
    }

    static now() {
        return Date.parse("2032-06-13T02:00:00Z");
    }
}

for (const { minutes, hourly_rate, expected_fee } of cases) {
    test(`${minutes} minutes at ${hourly_rate ?? "NULL"} renders ${expected_fee}`, async () => {
        const element = () => ({
            children: [],
            append(...nodes) { this.children.push(...nodes); }
        });
        const quote = element();
        const feedback = { textContent: "" };
        const elements = {
            ptSession: { dataset: { trainer: "3", csrf: "test" } },
            sessionDetails: element(),
            sessionQuote: quote,
            sessionFeedback: feedback,
            sessionForm: { querySelector: () => ({}), addEventListener() {} }
        };
        const endTime = new Date(Date.parse(`${day}T09:00:00Z`) + minutes * 60000).toISOString().slice(11, 19);

        runInNewContext(calendarScript, {
            Date: FixedDate,
            URLSearchParams,
            window: { location: { search: `?work_date=${day}&start=09:00&duration=${minutes}` } },
            document: { getElementById: id => elements[id] ?? null, createElement: element },
            FitzoneAPI: class {
                async getQuery() {
                    return {
                        trainer: { full_name: "Test PT" },
                        days: { [day]: [{ schedule_id: 9, start_time: "09:00:00", end_time: endTime, hourly_rate }] }
                    };
                }
            }
        }, { filename: "member-calendar.js" });
        await new Promise(resolve => setImmediate(resolve));

        assert.equal(feedback.textContent, "");
        const total = quote.children.find(row => row.children[0].textContent === "Tổng phí");
        assert.equal(total?.children[1].textContent, currency.format(Number(expected_fee)));
    });
}
