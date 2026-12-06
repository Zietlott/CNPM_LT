const { readFile, writeFile } = require('node:fs/promises');
const { dirname, join } = require('node:path');
const { setTimeout: delay } = require('node:timers/promises');
const { spawn } = require('node:child_process');

const [chromeFile, fixtureFile, resultFile] = process.argv.slice(2);
const results = {};
let chrome;
let sequence = 0;
const pending = new Map();

async function until(action, label, timeout = 8000) {
    const limit = Date.now() + timeout;
    while (Date.now() < limit) {
        const value = await action();
        if (value) return value;
        await delay(120);
    }
    throw new Error(`Chờ quá hạn: ${label}`);
}

function send(method, params = {}, sessionId) {
    return new Promise((resolve, reject) => {
        const id = ++sequence;
        const timer = setTimeout(() => {
            pending.delete(id);
            reject(new Error(`Chrome XHR timeout: ${method}`));
        }, 6000);
        pending.set(id, answer => {
            clearTimeout(timer);
            if (answer.error) reject(new Error(`${method}: ${answer.error.message}`));
            else resolve(answer.result);
        });
        chrome.stdio[3].write(JSON.stringify({ id, method, params, sessionId }) + '\0');
    });
}

async function page(base) {
    const { browserContextId } = await send('Target.createBrowserContext');
    const { targetId } = await send('Target.createTarget', { url: 'about:blank', browserContextId });
    const { sessionId } = await send('Target.attachToTarget', { targetId, flatten: true });
    const cdp = (method, params) => send(method, params, sessionId);
    await cdp('Emulation.setDeviceMetricsOverride', { width: 1440, height: 940, deviceScaleFactor: 1, mobile: false });
    const evaluate = async (fn, ...args) => {
        const response = await cdp('Runtime.evaluate', {
            expression: `(${fn})(${args.map(value => JSON.stringify(value)).join(',')})`,
            returnByValue: true
        });
        return response.exceptionDetails ? undefined : response.result.value;
    };
    const shown = selector => evaluate(target => {
        const element = document.querySelector(target);
        return Boolean(element && !element.disabled && element.getClientRects().length);
    }, selector);
    return {
        evaluate,
        async navigate(path) {
            await cdp('Page.navigate', { url: base + path });
            await until(() => evaluate(target => location.pathname === target && document.readyState !== 'loading', path.split('?')[0]), path);
        },
        waitPath: suffix => until(() => evaluate(value => location.pathname.endsWith(value), suffix), suffix),
        wait: selector => until(() => shown(selector), selector),
        async click(selector) {
            await until(() => shown(selector), selector);
            await evaluate(target => document.querySelector(target).click(), selector);
        },
        async clickText(text) {
            await until(() => evaluate(label => [...document.querySelectorAll('button')].some(button =>
                !button.disabled && button.getClientRects().length && button.textContent.trim() === label), text), text);
            await evaluate(label => [...document.querySelectorAll('button')].find(button =>
                !button.disabled && button.getClientRects().length && button.textContent.trim() === label).click(), text);
        },
        async fill(selector, value) {
            await until(() => shown(selector), selector);
            return evaluate((target, next) => {
                const element = document.querySelector(target);
                if (element.type === 'checkbox') element.checked = next;
                else element.value = next;
                element.dispatchEvent(new Event('input', { bubbles: true }));
                element.dispatchEvent(new Event('change', { bubbles: true }));
            }, selector, value);
        },
        async capture(filename) {
            const { data } = await cdp('Page.captureScreenshot', { format: 'png' });
            await writeFile(join(dirname(resultFile), filename), Buffer.from(data, 'base64'));
        }
    };
}

async function run() {
    const fixture = JSON.parse(await readFile(fixtureFile, 'utf8'));
    chrome = spawn(chromeFile, ['--headless', '--remote-debugging-pipe', '--disable-gpu', '--in-process-gpu', '--disable-background-networking',
        '--no-first-run', '--no-default-browser-check', `--user-data-dir=${join(dirname(resultFile), 'chrome')}`, 'about:blank'],
    { windowsHide: true, stdio: ['ignore', 'ignore', 'ignore', 'pipe', 'pipe'] });
    chrome.on('error', error => console.log(`Chrome launch error: ${error.code}`));
    chrome.stdio[3].on('error', error => console.log(`Chrome pipe write error: ${error.code}`));
    let buffer = '';
    chrome.stdio[4].setEncoding('utf8').on('data', chunk => {
        buffer += chunk;
        let end;
        while ((end = buffer.indexOf('\0')) !== -1) {
            const answer = JSON.parse(buffer.slice(0, end));
            buffer = buffer.slice(end + 1);
            if (pending.has(answer.id)) {
                pending.get(answer.id)(answer);
                pending.delete(answer.id);
            }
        }
    });
    const version = await send('Browser.getVersion');
    console.log(`Chrome UI runtime: ${version.product}; real DOM actions on disposable loopback site.`);
    const member = await page(fixture.base);
    const trainer = await page(fixture.base);
    const admin = await page(fixture.base);
    const staff = await page(fixture.base);
    let booking;
    let trainerLoggedIn = false;
    let adminLoggedIn = false;
    const go = (tab, route) => tab.navigate(`/frontend/pages/${route}`);
    async function authenticate(tab, email, destination) {
        await go(tab, 'auth/login.php');
        await tab.fill('#loginForm [name=email]', email);
        await tab.fill('#loginForm [name=password]', fixture.password);
        await tab.click('#loginForm [type=submit]');
        await tab.waitPath(destination);
    }
    async function test(id, action, dependency) {
        if (dependency && results[dependency]?.status !== 'Pass') {
            results[id] = { status: 'Not Run', checks: 0, actual: `Ca tiền đề ${dependency} chưa Pass trên UI.` };
            return;
        }
        let checks = 0;
        const check = async (action, label) => { await action(); checks++; return label; };
        try {
            const info = await action(check);
            results[id] = { status: 'Pass', checks, ...info };
        } catch (error) {
            const details = error.message;
            results[id] = { status: details.startsWith('BLOCKED:') ? 'Blocked' : 'Fail', checks, actual: details };
        }
    }

    await test('SYS-01-UI', async check => {
        await go(member, 'auth/register.php');
        const fields = { full_name: 'Browser System Member', email: fixture.email, phone: fixture.phone,
            password: fixture.password, confirm_password: fixture.password, agree: true };
        for (const [name, value] of Object.entries(fields)) await member.fill(`#registerForm [name=${name}]`, value);
        await member.click('#registerForm [type=submit]');
        await check(() => member.waitPath('/auth/login.php'), 'đăng ký');
        await check(() => authenticate(member, fixture.email, '/member/dashboard.php'), 'dashboard');
        return { actual: 'Form đăng ký chuyển sang đăng nhập; đăng nhập qua form mở Dashboard hội viên.' };
    });
    await test('SYS-02-UI', async check => {
        await go(member, 'member/membership.php');
        await member.click(`#membershipGrid [data-action="${fixture.membershipPlan}"]`);
        await check(() => member.waitPath('/member/membership-checkout.php'), 'thanh toán');
        await member.click('[data-action="choose-method"][data-method="qr"]');
        await member.click('[data-payment-method="qr"] [data-outcome="success"]');
        await check(() => until(() => member.evaluate(() => /thanh toán (thành công|hoàn tất)|gói đã được kích hoạt/i.test(document.body.innerText)), 'thanh toán thành công'), 'đã thanh toán');
        await go(member, 'member/my-membership.php');
        await check(() => member.wait('.membership-mine-current'), 'đang dùng gói');
        return { actual: 'Đăng ký gói qua nút, thanh toán QR demo và thấy gói đang dùng.' };
    }, 'SYS-01-UI');
    await test('SYS-03-UI', async check => {
        await go(member, 'trainer/trainer.php');
        await member.click(`#trainerGrid a[href="calendar.php?trainer_id=${fixture.trainer.id}"]`);
        await check(() => member.wait('#ptCalendar'), 'lịch PT');
        const day = `[data-date="${fixture.day}"]`;
        await member.wait('#calendarMonth:not(:empty)');
        if (!(await member.evaluate(selector => Boolean(document.querySelector(selector)), day))) await member.click('#nextMonth');
        await member.fill('#calendarDuration', '45');
        await member.click(day);
        await member.click(`#calendarSlots a[href*="start=${encodeURIComponent(fixture.start)}"]`);
        await member.wait('#sessionQuote');
        const quote = await member.evaluate(() => [...document.querySelectorAll('#sessionQuote > div')]
            .find(row => row.querySelector('dt')?.textContent === 'Tổng phí')?.querySelector('dd')?.textContent);
        await check(() => {
            if (!quote?.includes('92.592,59')) throw new Error(`Phí hiển thị khác 92.592,59: ${quote ?? 'không có giá'}`);
        }, 'half-up');
        await member.capture('fig-6-3-booking-quote.png');
        await member.click('#sessionForm [type=submit]');
        await check(() => member.waitPath('/member/my-bookings.php'), 'mở lịch của tôi');
        booking = await until(() => member.evaluate(() => Number(document.querySelector('[data-pay-id]')?.dataset.payId)), 'Booking chờ thanh toán');
        checksForBooking(booking);
        return { actual: 'Chọn PT/khung giờ, thấy 92.592,59 ₫ và giữ chỗ qua giao diện.', booking, quote: '92592.59' };
    }, 'SYS-02-UI');
    function checksForBooking(id) { if (!Number.isSafeInteger(id) || id < 1) throw new Error('Mã Booking trên UI không hợp lệ.'); }

    await test('SYS-04-UI', async check => {
        await member.click(`[data-pay-id="${booking}"]`);
        await check(() => until(() => member.evaluate(id => !document.querySelector(`[data-pay-id="${id}"]`), booking), 'hết chờ thanh toán'), 'đã thanh toán');
        await authenticate(trainer, fixture.trainer.email, '/trainer/pt-bookings.php');
        trainerLoggedIn = true;
        await trainer.click(`#bookingFilterTabs [data-filter=pending]`);
        await trainer.click(`[data-action=confirm][data-booking-id="${booking}"]`);
        await trainer.clickText('Xác nhận lịch');
        await go(member, 'member/my-bookings.php');
        await check(() => member.wait(`[data-change-id="${booking}"]`), 'Booking đã xác nhận');
        await member.capture('fig-6-4-booking-confirmed.png');
        return { actual: 'Member bấm thanh toán, PT xác nhận cùng Booking; Member thấy thao tác đổi lịch.' };
    }, 'SYS-03-UI');
    await test('SYS-05-UI', async check => {
        await member.click(`[data-change-id="${booking}"]`);
        await member.fill('#changeDate', fixture.alternative);
        const option = await until(() => member.evaluate(() => [...document.querySelectorAll('#changeSlot option')]
            .find(item => item.value && item.textContent.includes('17:00'))?.value), 'khung giờ mới 17:00');
        await member.fill('#changeSlot', option);
        await member.fill('#changeReason', 'Browser fixture đổi giờ tập');
        await member.click('#changeBookingForm [type=submit]');
        await check(() => member.wait(`[data-cancel-change-id="${booking}"]`), 'yêu cầu đang chờ');
        await go(trainer, 'trainer/pt-bookings.php');
        await trainer.click('#bookingFilterTabs [data-filter=change]');
        await trainer.click(`[data-change-action=approve][data-booking-id="${booking}"]`);
        await trainer.clickText('Đồng ý chuyển lịch');
        await go(member, 'member/my-bookings.php');
        const dayLabel = fixture.alternative.split('-').reverse().join('/');
        await check(() => until(() => member.evaluate((id, date) => document.querySelector(`[data-booking-id="${id}"]`)
            ?.innerText.includes(date), booking, dayLabel), 'ngày mới trên lịch cá nhân'), 'đã đổi ngày');
        await member.evaluate(id => document.querySelector(`[data-booking-id="${id}"] details > summary`)?.click(), booking);
        await member.capture('fig-6-5-reschedule-approved.png');
        return { actual: 'Duyệt yêu cầu trên trang PT; lịch hội viên hiển thị ngày mới.' };
    }, 'SYS-04-UI');
    await test('SYS-06-UI', async check => {
        if (!trainerLoggedIn) await authenticate(trainer, fixture.trainer.email, '/trainer/pt-bookings.php');
        else await go(trainer, 'trainer/pt-bookings.php');
        await trainer.click('#bookingFilterTabs [data-filter="ready-to-complete"]');
        await trainer.click(`[data-action=complete][data-booking-id="${fixture.completed}"]`);
        await trainer.clickText('Hoàn tất buổi tập');
        await check(() => until(() => trainer.evaluate(id => !document.querySelector(`[data-action=complete][data-booking-id="${id}"]`), fixture.completed),
            'buổi hoàn tất rời danh sách chờ'), 'đã hoàn thành');
        await go(trainer, 'trainer/earnings.php');
        await check(() => until(() => trainer.evaluate(() => /Thu nhập của tôi/.test(document.body.innerText)), 'Thu nhập của tôi'), 'màn thu nhập');
        return { actual: 'PT dùng nút hoàn thành trên Booking đã kết thúc, rồi mở trang thu nhập.' };
    });
    await test('SYS-07-UI', async check => {
        await authenticate(admin, fixture.admin.email, '/admin/bookings.php');
        adminLoggedIn = true;
        await authenticate(staff, fixture.staff.email, '/admin/bookings.php');
        const permissionDenied = () => until(() => staff.evaluate(() => /không có quyền xem Booking/i.test(document.body.innerText)), 'Staff chưa có quyền');
        await check(permissionDenied, 'Staff bị chặn');
        async function grant(value) {
            await go(admin, 'admin/accounts.php');
            await admin.wait('[data-action=edit-account]');
            if (!(await admin.evaluate(() => Boolean(globalThis.bootstrap?.Modal)))) throw new Error('BLOCKED: trình duyệt thiếu Bootstrap Modal của trang tài khoản.');
            const clicked = await admin.evaluate(email => {
                const row = [...document.querySelectorAll('tr')].find(item => item.innerText.includes(email));
                const edit = row?.querySelector('[data-action=edit-account]');
                if (!edit) return false;
                edit.click();
                return true;
            }, fixture.staff.email);
            if (!clicked) throw new Error('Không tìm thấy hàng Staff để cập nhật quyền.');
            await admin.fill('#accountSettingsForm [value=BOOKING_VIEW]', value);
            await admin.click('#accountSettingsForm [type=submit]');
            await until(() => admin.evaluate(() => !document.getElementById('accountEditModal')?.classList.contains('show')), 'lưu quyền Staff');
        }
        await grant(true);
        await go(staff, 'admin/bookings.php');
        await check(() => staff.wait('tbody [data-action], tbody button'), 'Staff thấy thao tác xem');
        await grant(false);
        await go(staff, 'admin/bookings.php');
        await check(permissionDenied, 'Staff bị chặn lại');
        return { actual: 'Cùng phiên Staff: chưa có quyền → xem được Booking sau cấp → bị chặn sau thu hồi.' };
    });
    await test('SYS-08-UI', async check => {
        if (!adminLoggedIn) await authenticate(admin, fixture.admin.email, '/admin/bookings.php');
        await go(admin, 'admin/notifications.php');
        if (!(await admin.evaluate(() => Boolean(globalThis.bootstrap?.Modal)))) throw new Error('BLOCKED: trình duyệt thiếu Bootstrap Modal của trang thông báo.');
        await admin.click('[data-bs-target="#notificationModal"]');
        await admin.fill('#notificationRecipient', fixture.email);
        await admin.fill('#notificationTitle', fixture.notification);
        await admin.fill('#notificationContent', 'Thông báo kiểm thử giao diện');
        await admin.click('#notificationComposer [type=submit]');
        await check(() => until(() => admin.evaluate(title => document.querySelector('table')?.innerText.includes(title), fixture.notification),
            'bảng hiển thị thông báo vừa gửi'), 'hiện thông báo');
        return { actual: 'Admin soạn thông báo bằng modal và thấy dòng thông báo mới trong bảng.' };
    }, 'SYS-01-UI');
    if (fixture.expiredHistory) {
        await test('RF-064-UI', async check => {
            const expired = await page(fixture.base);
            await authenticate(expired, fixture.expiredHistory.email, '/member/dashboard.php');
            await go(expired, 'member/my-bookings.php');
            const item = `[data-booking-id="${fixture.expiredHistory.booking}"]`;
            await check(() => expired.wait(item), 'lịch sử của hội viên hết gói');
            await check(async () => {
                if (await expired.evaluate(selector => Boolean(document.querySelector(`${selector} .booking-actions`)), item)) {
                    throw new Error('Trang lịch sử hiển thị thao tác cần gói cho hội viên hết hạn.');
                }
            }, 'lịch sử chỉ đọc');
            await go(expired, `trainer/calendar.php?trainer_id=${fixture.trainer.id}`);
            await check(() => expired.wait('#membershipGateTitle'), 'lịch PT vẫn yêu cầu gói');
            return { actual: 'Chrome hiện Booking cũ ở Lịch tập của tôi, không có nút thao tác cần gói, lịch PT vẫn có thẻ mua gói.' };
        });
    }
}

run().catch(error => console.log(`UI runtime unavailable: ${error.message}`)).finally(async () => {
    await writeFile(resultFile, JSON.stringify(results));
    if (chrome?.exitCode === null) {
        try { await send('Browser.close'); } catch { chrome.kill(); }
        if (chrome.exitCode === null) {
            await Promise.race([new Promise(resolve => chrome.once('exit', resolve)), delay(2500)]);
            if (chrome.exitCode === null) chrome.kill();
        }
    }
});
