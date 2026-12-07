<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../backend/services/BookingService.php';

function verifiedDatabase(string $descriptor): array
{
    $file = realpath($descriptor);
    $temp = realpath(sys_get_temp_dir());
    $dir = $file ? dirname($file) : '';
    if (!$file || !$temp || strcasecmp(dirname($dir), $temp) !== 0
        || !preg_match('/^fitzone-system-[0-9a-f]{32}$/D', basename($dir)) || basename($file) !== 'connection.json') {
        throw new RuntimeException('BLOCKED: a disposable database descriptor is required.');
    }
    $config = json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
    $port = filter_var($config['Port'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1025, 'max_range' => 65535]]);
    $http = filter_var($config['HttpPort'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1025, 'max_range' => 65535]]);
    if (!$port || !$http || $port === 3306 || $port === $http || !preg_match('/^[0-9a-f]{32}$/D', $config['Password'] ?? '')
        || !preg_match('/^[0-9a-f]{32}$/D', $config['Marker'] ?? '') || getenv('DB_HOST') !== '127.0.0.1'
        || getenv('DB_PORT') !== (string) $port || getenv('DB_NAME') !== 'fitness_center'
        || getenv('DB_USER') !== 'root' || getenv('DB_PASS') !== $config['Password']) {
        throw new RuntimeException('BLOCKED: database and isolated process environment do not match.');
    }
    $db = new PDO("mysql:host=127.0.0.1;port=$port;charset=utf8mb4", 'root', $config['Password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $reported = rtrim((string)$db->query('SELECT @@datadir')->fetchColumn(), '/\\');
    $expected = realpath($dir . '/data');
    if (getenv('FITZONE_TEST_DOCKER') === '1') {
        $expected = '/var/lib/mysql/' . basename($dir) . '-source';
    } else {
        $reported = realpath($reported);
    }
    if (!$reported || !$expected || strcasecmp($reported, $expected) !== 0) {
        throw new RuntimeException('BLOCKED: database data directory could not be verified.');
    }
    $db->exec("SET time_zone = '+00:00'");
    return [$db, $dir, $config];
}

function regressionEvidenceDirectory(): ?string
{
    $directory = getenv('FITZONE_REGRESSION_EVIDENCE');
    if (getenv('FITZONE_TEST_PHASE') !== 'regression' || $directory === false || $directory === '') {
        return null;
    }
    $resolved = realpath($directory);
    if ($resolved === false || !is_dir($resolved) || !is_writable($resolved)) {
        throw new RuntimeException('The regression evidence directory is unavailable.');
    }
    return $resolved;
}

final class FitZoneHttp
{
    private CurlHandle $curl;
    private string $csrf = '';

    public function __construct(private string $base, private string $marker)
    {
        $this->curl = curl_init();
        curl_setopt_array($this->curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true,
            CURLOPT_COOKIEFILE => '', CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 10]);
    }

    public function request(string $method, string $path, ?array $payload = null, bool $form = false): array
    {
        $headers = $payload === null ? [] : [$form
            ? 'Content-Type: application/x-www-form-urlencoded' : 'Content-Type: application/json'];
        if ($this->csrf !== '') $headers[] = 'X-CSRF-Token: ' . $this->csrf;
        curl_setopt_array($this->curl, [CURLOPT_URL => $this->base . $path,
            CURLOPT_POSTFIELDS => $payload === null ? null : ($form ? http_build_query($payload) : json_encode($payload)),
            CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $headers]);
        $raw = curl_exec($this->curl);
        if ($raw === false) throw new RuntimeException('Local HTTP transport failed: ' . curl_error($this->curl));
        $meta = curl_getinfo($this->curl);
        $head = substr($raw, 0, $meta['header_size']);
        if (!preg_match('/^X-FitZone-Test:\s*' . preg_quote($this->marker, '/') . '\s*$/im', $head)) {
            throw new RuntimeException('Unexpected HTTP server. Disposable process marker missing.');
        }
        $body = substr($raw, $meta['header_size']);
        preg_match('/^Location:\s*([^\r\n]+)/im', $head, $location);
        return ['http' => $meta['http_code'], 'body' => $body, 'json' => json_decode($body, true), 'location' => $location[1] ?? ''];
    }

    public function login(string $email, string $password): array
    {
        $page = '/frontend/pages/auth/login.php';
        $token = $this->formToken($page);
        $result = $this->request('POST', $page, ['email' => $email, 'password' => $password, 'csrf_token' => $token], true);
        if ($result['http'] === 302 && preg_match('~^\.\./(?:member|trainer|admin)/[a-z-]+\.php$~D', $result['location'])) {
            $this->csrf = $this->formToken('/frontend/pages/auth/' . $result['location']);
        }
        return $result;
    }

    public function formToken(string $path): string
    {
        $response = $this->request('GET', $path);
        if (!preg_match('/name="csrf_token"\s+value="([0-9a-f]{64})"/i', $response['body'], $match)) {
            throw new RuntimeException('HTTP form token unavailable for ' . $path . ', status ' . $response['http']);
        }
        return $match[1];
    }
}

final class FitZoneChecks
{
    private const PASSWORD = 'FitZone!Fixture29';
    private DateTimeZone $vietnam;
    private DateTimeImmutable $today;
    private int $userSequence = 0;
    private int $windowSequence = 2;
    private int $plan;
    private array $trainer;
    private array $admin;
    private array $staff;
    private array $results = [];
    private ?array $expiredHistory = null;
    private int $assertions = 0;

    public function __construct(private PDO $db, private string $dir, private array $config, private string $descriptor)
    {
        $this->vietnam = new DateTimeZone('Asia/Ho_Chi_Minh');
        $this->today = new DateTimeImmutable('today', $this->vietnam);
    }

    private function query(string $sql, array $params = []): PDOStatement
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($params);
        return $statement;
    }

    private function add(string $sql, array $params): int
    {
        $this->query($sql, $params);
        return (int)$this->db->lastInsertId();
    }

    private function client(): FitZoneHttp
    {
        return new FitZoneHttp('http://127.0.0.1:' . $this->config['HttpPort'], $this->config['Marker']);
    }

    private function user(string $role = 'Member', bool $membership = true): array
    {
        $number = ++$this->userSequence;
        $email = sprintf('fitzone-%s-%03d@example.test', strtolower($role), $number);
        $id = $this->add('INSERT INTO users (email, password_hash, full_name, phone, role) VALUES (?, ?, ?, ?, ?)',
            [$email, password_hash(self::PASSWORD, PASSWORD_DEFAULT), "$role Fixture $number", sprintf('090600%04d', $number), $role]);
        $plan = $role === 'Member' && $membership ? $this->membership($id) : null;
        return ['id' => $id, 'email' => $email, 'membership' => $plan];
    }

    private function membership(int $member, string $status = 'Active', ?string $start = null, ?string $end = null): int
    {
        return $this->add('INSERT INTO memberships (member_id,plan_id,plan_name_snapshot,price_snapshot,duration_days_snapshot,start_date,end_date,status)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [$member, $this->plan, 'PCL Demo Plan', '500000.00', 30,
                $start ?? $this->today->format('Y-m-d'), $end ?? $this->today->modify('+160 days')->format('Y-m-d'), $status]);
    }

    private function window(int $minutes = 180, ?int $offset = null, int $hour = 9): array
    {
        $start = $this->today->modify('+' . ($offset ?? ++$this->windowSequence) . ' days')->setTime($hour, 0);
        $end = $start->modify("+$minutes minutes");
        $id = $this->add('INSERT INTO schedules (pt_id,start_at,end_at) VALUES (?,?,?)',
            [$this->trainer['id'], gmdate('Y-m-d H:i:s', $start->getTimestamp()), gmdate('Y-m-d H:i:s', $end->getTimestamp())]);
        return ['id' => $id, 'start' => $start, 'end' => $end];
    }

    private function signIn(array $user): FitZoneHttp
    {
        $client = $this->client();
        $reply = $client->login($user['email'], self::PASSWORD);
        if ($reply['http'] !== 302) throw new RuntimeException('Fixture login failed, HTTP ' . $reply['http']);
        return $client;
    }

    private function create(FitZoneHttp $client, array $window, int $minutes = 45, string $note = ''): array
    {
        return $client->request('POST', '/backend/api/booking/create.php', ['schedule_id' => $window['id'],
            'startAt' => $window['start']->format('Y-m-d\TH:i'),
            'endAt' => $window['start']->modify("+$minutes minutes")->format('Y-m-d\TH:i'), 'note' => $note]);
    }

    private function idFrom(array $response, string $key): int
    {
        $id = (int)($response['json']['data'][$key] ?? $response['json'][$key] ?? 0);
        if ($id < 1) throw new RuntimeException("Missing $key, observed " . json_encode($this->response($response)));
        return $id;
    }

    private function serviceCreate(array $user, array $window, int $minutes = 45, ?int $lead = null): int
    {
        $clock = $lead === null ? null : static fn() => $window['start']->getTimestamp() - $lead;
        return (new BookingService($this->db, $clock))->createBooking($user['id'], $window['id'], '',
            $window['start']->format('Y-m-d\TH:i'), $window['start']->modify("+$minutes minutes")->format('Y-m-d\TH:i'));
    }

    private function pay(FitZoneHttp $client, int $id, bool $succeed = true): array
    {
        return $client->request('POST', '/backend/api/booking/pay-demo.php', ['booking_id' => $id, 'succeed' => $succeed]);
    }

    private function trainerAction(FitZoneHttp $client, int $id, string $action): array
    {
        return $client->request('POST', '/backend/api/booking/trainer-action.php', ['booking_id' => $id, 'action' => $action]);
    }

    private function change(FitZoneHttp $client, int $id, array $window): array
    {
        return $client->request('POST', '/backend/api/booking/change-requests.php', ['booking_id' => $id,
            'schedule_id' => $window['id'], 'newStartAt' => $window['start']->format('Y-m-d\TH:i'),
            'newEndAt' => $window['start']->modify('+45 minutes')->format('Y-m-d\TH:i'), 'reason' => 'Fixture schedule change']);
    }

    private function approve(FitZoneHttp $client, int $id, int $request): array
    {
        return $client->request('POST', '/backend/api/booking/change-request-action.php', ['booking_id' => $id,
            'request_id' => $request, 'action' => 'approve']);
    }

    private function booking(int $id): array
    {
        return $this->query('SELECT b.id,b.status,b.schedule_id,b.membership_id,b.duration_minutes,b.fee_snapshot,b.start_at,b.end_at,b.hold_expires_at,
            p.status AS payment_status,p.amount FROM bookings b LEFT JOIN payments p ON p.booking_id=b.id
            WHERE b.id=? ORDER BY p.id DESC LIMIT 1', [$id])->fetch();
    }

    private function slotCount(array $window): int
    {
        return (int)$this->query('SELECT COUNT(*) FROM bookings WHERE schedule_id=?', [$window['id']])->fetchColumn();
    }

    private function response(array $result, ?string $value = null): array
    {
        return [$result['http'], $value === null ? ($result['json']['errorCode'] ?? $result['json']['success'] ?? null)
            : ($result['json']['data'][$value] ?? null)];
    }

    private function bookingFailure(Closure $action): ?string
    {
        try { $action(); return null; } catch (BookingException $error) { return $error->errorCode; }
    }

    private function expect(mixed $expected, mixed $actual): void
    {
        $this->assertions++;
        printf("  expected=%s actual=%s\n", json_encode($expected, JSON_UNESCAPED_UNICODE), json_encode($actual, JSON_UNESCAPED_UNICODE));
        if ($expected !== $actual) throw new RuntimeException('Observed result differs from expected result.');
    }

    private function runCase(string $group, string $id, string $level, string $entry, string $description, string $expect, Closure $test): void
    {
        printf("\n[%s %s] %s | %s\n", $id, $level, $entry, $description);
        $status = 'Pass';
        $before = $this->assertions;
        try {
            $actual = $test();
        } catch (Throwable $error) {
            $actual = $error->getMessage();
            $status = str_starts_with($actual, 'BLOCKED:') ? 'Blocked' : 'Fail';
        }
        $checks = $this->assertions - $before;
        printf("%s %s assertions=%d | %s\n", strtoupper($status), $id, $checks, $actual);
        $this->results[$group][] = [$id, $level, $entry, $description, $expect, $status, $checks, $actual];
    }

    private function pcl(string $id, string $level, string $entry, string $description, string $expected, Closure $test): void
    {
        $this->runCase('pcl', $id, $level, $entry, $description, $expected, $test);
    }

    private function setup(): void
    {
        $present = $this->db->query("SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME='fitness_center'")->fetchColumn();
        if ($present !== false) throw new RuntimeException('BLOCKED: expected fresh database, refused to import schema.');
        $this->db->exec(file_get_contents(__DIR__ . '/../database/schema.sql'));
        $this->plan = $this->add('INSERT INTO membership_plans (name, price, duration_days) VALUES (?,?,?)', ['PCL Demo Plan', 500000, 30]);
        $this->trainer = $this->user('PT');
        $this->query("INSERT INTO pt_profiles (user_id, specialty, hourly_rate, approval_status) VALUES (?, 'Fixture strength', 123456.78, 'Approved')",
            [$this->trainer['id']]);
        $this->admin = $this->user('Admin');
        $this->staff = $this->user('Staff');
        $found = null;
        $transportError = '';
        for ($i = 0; $i < 10; $i++) {
            try { $found = $this->client()->request('GET', '/backend/api/membership/plans.php'); break; }
            catch (RuntimeException $error) { $transportError = $error->getMessage(); usleep(200000); }
        }
        if (($found['http'] ?? 0) !== 200 || !str_contains($found['body'], 'PCL Demo Plan')) {
            throw new RuntimeException('BLOCKED: web server did not return the isolated fixture plan. '
                . ($found !== null ? 'HTTP ' . $found['http'] . '; success=' . json_encode($found['json']['success'] ?? null) : $transportError));
        }
        printf("Environment PHP %s | MariaDB %s | DB fitness_center@127.0.0.1:%d | HTTP 127.0.0.1:%d\n",
            PHP_VERSION, $this->db->query('SELECT VERSION()')->fetchColumn(), $this->config['Port'], $this->config['HttpPort']);
        echo "Verified fresh temporary datadir, fixture plan via HTTP, separate web sessions and loopback-only listeners.\n";
    }

    private function runBookingCases(): void
    {
        $route = 'POST /backend/api/booking/create.php';
        foreach (['BK-N01' => 45, 'BK-B03' => 30, 'BK-B04' => 180] as $id => $minutes) {
            $this->pcl($id, 'HTTP', $route, "Đặt lịch $minutes phút với gói đang hiệu lực", '201; AwaitingPayment; Payment Pending; thời lượng đúng', function () use ($minutes) {
                $window = $this->window();
                $reply = $this->create($this->signIn($this->user()), $window, $minutes);
                $this->expect([201, 'awaitingpayment'], $this->response($reply, 'status'));
                $row = $this->booking($this->idFrom($reply, 'booking_id'));
                $this->expect(['AwaitingPayment', 'Pending', $minutes, $window['id']],
                    [$row['status'], $row['payment_status'], (int)$row['duration_minutes'], (int)$row['schedule_id']]);
                $this->expect($row['fee_snapshot'], $row['amount']);
                return '201; AwaitingPayment/Pending; đúng thời lượng, lịch và số tiền.';
            });
        }
        foreach (['BK-B01' => 86400, 'BK-B02' => 86399] as $id => $seconds) {
            $this->pcl($id, 'Service + MariaDB', 'BookingService::createBooking', "Đặt trước $seconds giây, đồng hồ PHP cố định", $seconds === 86400
                ? 'Giữ chỗ và tạo Payment Pending' : 'BOOKING_SLOT_UNAVAILABLE; 0 Booking', function () use ($seconds) {
                $window = $this->window();
                $user = $this->user();
                if ($seconds === 86400) {
                    $row = $this->booking($this->serviceCreate($user, $window, 45, $seconds));
                    $this->expect(['AwaitingPayment', 'Pending'], [$row['status'], $row['payment_status']]);
                    return 'Đúng 86400 giây: Booking AwaitingPayment, Payment Pending.';
                }
                $this->expect('BOOKING_SLOT_UNAVAILABLE', $this->bookingFailure(fn() => $this->serviceCreate($user, $window, 45, $seconds)));
                $this->expect(0, $this->slotCount($window));
                return '86399 giây: Service từ chối; không tạo Booking.';
            });
        }
        $this->pcl('BK-B05', 'HTTP', $route, 'Có 1 Pending và 2 AwaitingPayment còn hạn; tạo Booking thứ tư', '409 BOOKING_LIMIT_REACHED; không tạo lịch thứ tư', function () {
            $user = $this->user();
            $client = $this->signIn($user);
            $first = $this->create($client, $this->window());
            $this->expect([200, true], $this->response($this->pay($client, $this->idFrom($first, 'booking_id')), 'paid'));
            foreach ([1, 2] as $i) $this->expect([201, 'awaitingpayment'], $this->response($this->create($client, $this->window()), 'status'));
            $fourth = $this->window();
            $this->expect([409, 'BOOKING_LIMIT_REACHED'], $this->response($this->create($client, $fourth)));
            $this->expect(0, $this->slotCount($fourth));
            $this->expect(3, (int)$this->query('SELECT COUNT(*) FROM bookings WHERE member_id=? AND (status="Pending" OR (status="AwaitingPayment" AND hold_expires_at>UTC_TIMESTAMP()))', [$user['id']])->fetchColumn());
            return 'Đếm đúng 3 Booking; HTTP 409 BOOKING_LIMIT_REACHED cho lần thứ tư.';
        });
        foreach (['BK-A01' => [409, 'MEMBERSHIP_NOT_ACTIVE'], 'BK-A02' => [409, 'BOOKING_SLOT_UNAVAILABLE'],
            'BK-A03' => [422, 'INVALID_BOOKING_DURATION']] as $id => $expected) {
            $description = ['BK-A01' => 'Gói đang hiệu lực hôm nay nhưng hết trước ngày tập', 'BK-A02' => 'PT đã có lượt giữ chỗ cùng giờ',
                'BK-A03' => 'Đặt thời lượng 15 phút'][ $id ];
            $this->pcl($id, 'HTTP', $route, $description, implode(' ', $expected) . '; không tạo Booking mới', function () use ($id, $expected) {
                $user = $this->user();
                $window = $this->window();
                if ($id === 'BK-A01') $this->query('UPDATE memberships SET end_date=? WHERE id=?', [$this->today->format('Y-m-d'), $user['membership']]);
                if ($id === 'BK-A02') $this->serviceCreate($this->user(), $window);
                $reply = $this->create($this->signIn($user), $window, $id === 'BK-A03' ? 15 : 45);
                $this->expect($expected, $this->response($reply));
                $this->expect($id === 'BK-A02' ? 1 : 0, $this->slotCount($window));
                return implode(' ', $expected) . '; trạng thái slot không phát sinh lượt đặt trái điều kiện.';
            });
        }
    }

    private function runPaymentCases(): void
    {
        foreach (['PM-N01', 'PM-A01', 'PM-A02', 'PM-A03'] as $id) {
            [$input, $expected] = match ($id) {
                'PM-N01' => ['Thanh toán đúng chủ, hold còn hạn', '200 paid:true; Pending/Success'],
                'PM-A01' => ['Mô phỏng thất bại trong hold', '200 paid:false; AwaitingPayment/Failed'],
                'PM-A02' => ['Gửi lại sau Payment Success', '409 BOOKING_PAYMENT_UNAVAILABLE; chỉ 1 Payment Success'],
                'PM-A03' => ['Member khác mở thao tác thanh toán không thuộc mình', '404 BOOKING_NOT_FOUND; trạng thái giữ nguyên'],
            };
            $this->pcl($id, 'HTTP', 'POST /backend/api/booking/pay-demo.php', $input, $expected, function () use ($id, $expected) {
                $user = $this->user();
                $booking = $this->serviceCreate($user, $this->window());
                $client = $this->signIn($id === 'PM-A03' ? $this->user() : $user);
                $reply = $this->pay($client, $booking, $id !== 'PM-A01');
                if ($id === 'PM-A03') {
                    $this->expect([404, 'BOOKING_NOT_FOUND'], $this->response($reply));
                } else {
                    $this->expect([200, $id !== 'PM-A01'], $this->response($reply, 'paid'));
                }
                if ($id === 'PM-A02') $this->expect([409, 'BOOKING_PAYMENT_UNAVAILABLE'], $this->response($this->pay($client, $booking)));
                $row = $this->booking($booking);
                $this->expect(match ($id) {
                    'PM-A01' => ['AwaitingPayment', 'Failed'], 'PM-A03' => ['AwaitingPayment', 'Pending'], default => ['Pending', 'Success']
                }, [$row['status'], $row['payment_status']]);
                $this->expect(1, (int)$this->query('SELECT COUNT(*) FROM payments WHERE booking_id=?', [$booking])->fetchColumn());
                return $expected . '; hậu kiểm có đúng một giao dịch.';
            });
        }
        foreach (['PM-B01' => [-1], 'PM-B02' => [0, 1]] as $id => $offsets) {
            $this->pcl($id, 'Service + MariaDB', 'BookingService::settleDemoPayment', 'Đồng hồ SQL ở hold_expires_at ' . implode('/', $offsets) . ' giây',
                $id === 'PM-B01' ? 'Trước hạn 1 giây: Pending/Success' : 'Đúng và sau hạn: Expired/Failed, BOOKING_PAYMENT_UNAVAILABLE', function () use ($offsets) {
                    foreach ($offsets as $seconds) {
                        $user = $this->user();
                        $id = $this->serviceCreate($user, $this->window());
                        $expiry = strtotime($this->booking($id)['hold_expires_at'] . ' UTC');
                        $this->db->exec('SET timestamp=' . ($expiry + $seconds));
                        try {
                            $service = new BookingService($this->db);
                            if ($seconds < 0) $this->expect(true, $service->settleDemoPayment($user['id'], $id, true));
                            else $this->expect('BOOKING_PAYMENT_UNAVAILABLE', $this->bookingFailure(fn() => $service->settleDemoPayment($user['id'], $id, true)));
                            $row = $this->booking($id);
                            $this->expect($seconds < 0 ? ['Pending', 'Success'] : ['Expired', 'Failed'], [$row['status'], $row['payment_status']]);
                        } finally {
                            $this->db->exec('SET timestamp=0');
                        }
                    }
                    return 'Các mốc ' . implode(', ', $offsets) . ' giây cho kết quả đúng; xác minh bằng trạng thái DB.';
                });
        }
    }

    private function runSystemApiCases(): array
    {
        $flow = [];
        $this->runCase('system', 'SYS-01', 'HTTP form', 'POST frontend/pages/auth/register.php + login.php',
            'Đăng ký hội viên fixture rồi đăng nhập bằng form HTTP', '200 đăng ký; 302 dashboard; tài khoản Active', function () use (&$flow) {
                $email = 'system-http-member@example.test';
                $client = $this->client();
                $path = '/frontend/pages/auth/register.php';
                $response = $client->request('POST', $path, ['csrf_token' => $client->formToken($path), 'full_name' => 'HTTP System Member',
                    'email' => $email, 'phone' => '0915603000', 'password' => self::PASSWORD,
                    'confirm_password' => self::PASSWORD, 'agree' => 'on'], true);
                $this->expect([200, true], $this->response($response));
                $user = $this->query('SELECT id,role,status FROM users WHERE email=?', [$email])->fetch();
                $this->expect(['Member', 'Active'], [$user['role'], $user['status']]);
                $login = $client->login($email, self::PASSWORD);
                $this->expect([302, '../member/dashboard.php'], [$login['http'], $login['location']]);
                $flow['member'] = ['id' => (int)$user['id'], 'email' => $email];
                $flow['client'] = $client;
                return '200 khi đăng ký; 302 vào dashboard; DB ghi Member Active.';
            });
        $this->runCase('system', 'SYS-02', 'API Integration', 'POST membership/register.php, payment/pay-demo.php',
            'Đăng ký gói rồi thanh toán demo thất bại và thử lại thành công', 'PendingPayment/Pending → PendingPayment/Failed → Active/Success', function () use (&$flow) {
                $client = $flow['client'];
                $reply = $client->request('POST', '/backend/api/membership/register.php', ['plan_id' => $this->plan]);
                $this->expect([201, true], $this->response($reply));
                $membership = $this->idFrom($reply, 'membership_id');
                $read = fn() => $this->query('SELECT m.status AS membership_status,m.price_snapshot,m.start_date,m.end_date,p.id AS payment_id,p.status AS payment_status,p.amount
                    FROM memberships m JOIN payments p ON p.membership_id=m.id WHERE m.id=? ORDER BY p.id DESC LIMIT 1', [$membership])->fetch();
                $pending = $read();
                $this->expect(['PendingPayment', 'Pending'], [$pending['membership_status'], $pending['payment_status']]);
                $pay = fn(int $id, string $outcome) => $client->request('POST', '/backend/api/payment/pay-demo.php',
                    ['payment_id' => $id, 'method' => 'qr', 'outcome' => $outcome]);
                $this->expect([200, true], $this->response($pay((int)$pending['payment_id'], 'failure')));
                $failed = $read();
                $this->expect(['PendingPayment', 'Failed'], [$failed['membership_status'], $failed['payment_status']]);
                $retry = $client->request('POST', '/backend/api/payment/create.php', ['membership_id' => $membership]);
                $this->expect([200, true], $this->response($retry));
                $this->expect([200, true], $this->response($pay($this->idFrom($retry, 'id'), 'success')));
                $active = $read();
                $this->expect(['Active', 'Success', $active['price_snapshot'], $this->today->format('Y-m-d'), $this->today->modify('+29 days')->format('Y-m-d')],
                    [$active['membership_status'], $active['payment_status'], $active['amount'], $active['start_date'], $active['end_date']]);
                $flow['membership'] = $membership;
                return 'Payment Failed giữ gói PendingPayment; lần thử lại Success kích hoạt đúng kỳ 30 ngày.';
            });
        $this->runCase('system', 'SYS-03', 'API Integration', 'GET booking/availability.php, GET booking/calendar.php, POST booking/create.php',
            'Tìm PT, đọc lịch và giữ chỗ 45 phút', '200 danh sách/lịch, 201 Booking; Schedule Open', function () use (&$flow) {
                if (!isset($flow['membership'])) return $this->blocked('Cần Membership Active từ SYS-02.');
                $client = $flow['client'];
                $window = $this->window(180, 6, 13);
                $public = $client->request('GET', '/backend/api/booking/availability.php');
                $this->expect([200, true], $this->response($public));
                $this->expect(true, in_array($this->trainer['id'], array_map('intval', array_column($public['json']['data']['trainers'], 'trainer_id')), true));
                $calendar = $client->request('GET', '/backend/api/booking/calendar.php?trainer_id=' . $this->trainer['id'] . '&month=' . $window['start']->format('Y-m'));
                $this->expect([200, true], $this->response($calendar));
                $ranges = $calendar['json']['data']['days'][$window['start']->format('Y-m-d')];
                $this->expect(true, in_array($window['id'], array_map('intval', array_column($ranges, 'schedule_id')), true));
                $response = $this->create($client, $window);
                $this->expect([201, 'awaitingpayment'], $this->response($response, 'status'));
                $flow['booking'] = $this->idFrom($response, 'booking_id');
                $flow['window'] = $window;
                $this->expect('Open', $this->query('SELECT status FROM schedules WHERE id=?', [$window['id']])->fetchColumn());
                return 'Tìm được PT và khung lịch qua API; giữ chỗ 201; khung làm việc vẫn Open.';
            });
        $this->runCase('system', 'SYS-04', 'API Integration', 'POST booking/pay-demo.php, booking/trainer-action.php',
            'Member thanh toán và PT xác nhận', '200 paid:true, PT 200 Confirmed, Payment Success', function () use (&$flow) {
                if (!isset($flow['booking'])) return $this->blocked('Cần Booking từ SYS-03.');
                $this->expect([200, true], $this->response($this->pay($flow['client'], $flow['booking']), 'paid'));
                $this->expect('Pending', $this->booking($flow['booking'])['status']);
                $trainer = $this->signIn($this->trainer);
                $this->expect([200, true], $this->response($this->trainerAction($trainer, $flow['booking'], 'confirm')));
                $row = $this->booking($flow['booking']);
                $this->expect(['Confirmed', 'Success'], [$row['status'], $row['payment_status']]);
                $flow['trainerClient'] = $trainer;
                return 'Payment Success chuyển Booking Pending; PT xác nhận chuyển Confirmed.';
            });
        $this->runCase('system', 'SYS-05', 'API Integration', 'POST booking/change-requests.php, booking/change-request-action.php',
            'Member gửi yêu cầu đổi lịch, PT duyệt trong cùng kỳ gói', '201 Pending giữ lịch cũ; 200 Approved cập nhật giờ/ngày và giữ Payment', function () use (&$flow) {
                if (!isset($flow['trainerClient'])) return $this->blocked('Cần Booking Confirmed từ SYS-04.');
                $booking = $flow['booking'];
                $old = $this->booking($booking);
                $target = $this->window(180, 7, 13);
                $received = $this->change($flow['client'], $booking, $target);
                $this->expect([201, true], $this->response($received));
                $request = $this->idFrom($received, 'request_id');
                $this->expect(['Pending', $old['schedule_id'], $old['start_at']], [$this->query('SELECT status FROM booking_change_requests WHERE id=?', [$request])->fetchColumn(),
                    $this->booking($booking)['schedule_id'], $this->booking($booking)['start_at']]);
                $this->expect([200, true], $this->response($this->approve($flow['trainerClient'], $booking, $request), 'approved'));
                $new = $this->booking($booking);
                $this->expect(['Approved', $target['id'], gmdate('Y-m-d H:i:s', $target['start']->getTimestamp()), 'Confirmed', $old['amount']], [
                    $this->query('SELECT status FROM booking_change_requests WHERE id=?', [$request])->fetchColumn(),
                    (int)$new['schedule_id'], $new['start_at'], $new['status'], $new['amount']]);
                return 'Yêu cầu Pending giữ lịch cũ, Approved cập nhật lịch mới và giữ Payment.';
            });
        $this->runCase('system', 'SYS-06', 'API Integration', 'POST booking/trainer-action.php action=complete',
            'PT hoàn thành buổi đã xác nhận và kết thúc', '200 Completed và đúng một khoản thu nhập bằng phí đã lưu', function () use (&$flow) {
                if (!isset($flow['trainerClient'])) return $this->blocked('Cần Booking Confirmed từ SYS-04.');
                $booking = $flow['booking'];
                $this->query('UPDATE bookings SET start_at=UTC_TIMESTAMP()-INTERVAL 2 HOUR,end_at=UTC_TIMESTAMP()-INTERVAL 1 HOUR WHERE id=?', [$booking]);
                $this->expect([200, true], $this->response($this->trainerAction($flow['trainerClient'], $booking, 'complete')));
                $row = $this->booking($booking);
                $earnings = $this->query('SELECT amount FROM pt_earnings WHERE booking_id=?', [$booking])->fetchAll(PDO::FETCH_COLUMN);
                $this->expect(['Completed', [$row['fee_snapshot']]], [$row['status'], $earnings]);
                return 'Đặt đồng hồ tình huống bằng giờ kết thúc của fixture; API ghi Completed và một Earnings.';
            });
        $this->runCase('system', 'SYS-07', 'API Integration', 'POST admin/operations.php?section=accounts, GET booking/admin-bookings.php',
            'Admin cấp BOOKING_VIEW cho Staff, Staff dùng quyền, Admin thu hồi', 'Staff HTTP 403 → 200 → 403, quyền không còn trong DB', function () {
                $admin = $this->signIn($this->admin);
                $staff = $this->signIn($this->staff);
                $route = '/backend/api/booking/admin-bookings.php';
                $this->expect(403, $staff->request('GET', $route)['http']);
                $payload = ['user_id' => $this->staff['id'], 'role' => 'Staff', 'status' => 'Active', 'permissions' => ['BOOKING_VIEW']];
                $setting = '/backend/api/admin/operations.php?section=accounts';
                $this->expect([200, true], $this->response($admin->request('POST', $setting, $payload)));
                $this->expect([200, true], $this->response($staff->request('GET', $route)));
                $payload['permissions'] = [];
                $this->expect([200, true], $this->response($admin->request('POST', $setting, $payload)));
                $this->expect(403, $staff->request('GET', $route)['http']);
                $this->expect(0, (int)$this->query('SELECT COUNT(*) FROM staff_permissions WHERE staff_id=?', [$this->staff['id']])->fetchColumn());
                return 'Staff trong cùng phiên nhận 403 → 200 → 403; quyền được thu hồi trong DB.';
            });
        $this->runCase('system', 'SYS-08', 'API Integration', 'POST admin/operations.php?section=notifications',
            'Admin soạn thông báo hệ thống gửi tài khoản fixture', '200 thông báo và Audit Log NOTIFICATION_CREATED đúng actor/entity', function () {
                $recipient = $this->user();
                $title = 'System fixture notification';
                $reply = $this->signIn($this->admin)->request('POST', '/backend/api/admin/operations.php?section=notifications',
                    ['email' => $recipient['email'], 'title' => $title, 'content' => 'Integration audit fixture', 'type' => 'System']);
                $this->expect([200, true], $this->response($reply));
                $row = $this->query("SELECT n.user_id, a.actor_id, a.action, a.entity_type FROM notifications n JOIN audit_logs a ON a.entity_id=n.id
                    AND a.entity_type='Notification' WHERE n.title=? AND n.user_id=?", [$title, $recipient['id']])->fetch();
                $this->expect([$recipient['id'], $this->admin['id'], 'NOTIFICATION_CREATED', 'Notification'],
                    [(int)$row['user_id'], (int)$row['actor_id'], $row['action'], $row['entity_type']]);
                return 'Thông báo đến đúng hội viên; Audit Log khớp Admin, hành động và thực thể.';
            });
        return $flow;
    }

    private function integration(string $id, string $level, string $entry, string $description, string $expected, Closure $test): void
    {
        $this->runCase('integration', $id, $level, $entry, $description, $expected, $test);
    }

    private function runWorker(): void
    {
        $process = proc_open([PHP_BINARY, __DIR__ . '/../backend/jobs/expire-booking-holds.php'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($process)) throw new RuntimeException('Worker process unavailable.');
        $output = stream_get_contents($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($process);
        if ($exit !== 0) {
            echo '  Worker error category: ' . ($errors !== '' ? 'stderr' : 'stdout') . PHP_EOL;
        }
        $this->expect(0, $exit);
    }

    private function runIntegrationCases(array $flow): void
    {
        $this->integration('INT-01', 'API + MariaDB', 'membership/current.php + memberships/payments/history',
            'Đối chiếu gói kích hoạt qua luồng SYS-02 và lịch sử trạng thái', 'Gói Active; một Failed, một Success; lịch sử kích hoạt', function () use ($flow) {
                $membership = $flow['membership'] ?? null;
                if (!$membership) return $this->blocked('Cần Membership được kích hoạt bởi SYS-02.');
                $current = $flow['client']->request('GET', '/backend/api/membership/current.php');
                $this->expect([200, true], $this->response($current));
                $this->expect($membership, $this->idFrom($current, 'membership_id'));
                $this->expect(['Failed', 'Success'], $this->query('SELECT status FROM payments WHERE membership_id=? ORDER BY id', [$membership])->fetchAll(PDO::FETCH_COLUMN));
                $this->expect(['PendingPayment', 'Active'], $this->query('SELECT new_status FROM membership_status_history WHERE membership_id=? ORDER BY id', [$membership])->fetchAll(PDO::FETCH_COLUMN));
                return 'API gói hiện tại đồng nhất với Membership, hai Payment và lịch sử trạng thái.';
            });
        $this->integration('INT-02', 'API + MariaDB', 'booking/create.php + booking/pay-demo.php + schedules',
            'Giữ chỗ trên cùng ca PT, một lượt trùng bị chặn và một lượt liền kề được phép', '201 / 409 / 201; ca vẫn Open, Payment thành công khớp Booking', function () {
                $window = $this->window();
                $first = $this->signIn($this->user());
                $second = $this->signIn($this->user());
                $created = $this->create($first, $window);
                $this->expect([201, 'awaitingpayment'], $this->response($created, 'status'));
                $id = $this->idFrom($created, 'booking_id');
                $this->expect([409, 'BOOKING_SLOT_UNAVAILABLE'], $this->response($this->create($second, $window)));
                $later = $window;
                $later['start'] = $later['start']->modify('+45 minutes');
                $this->expect([201, 'awaitingpayment'], $this->response($this->create($second, $later), 'status'));
                $this->expect([200, true], $this->response($this->pay($first, $id), 'paid'));
                $row = $this->booking($id);
                $this->expect(['Pending', 'Success', $row['fee_snapshot'], 'Open', 2], [$row['status'], $row['payment_status'], $row['amount'],
                    $this->query('SELECT status FROM schedules WHERE id=?', [$window['id']])->fetchColumn(), $this->slotCount($window)]);
                return 'Booking trùng bị chặn, hai buổi không chồng lấn cùng Schedule; Payment khớp snapshot.';
            });
        $this->integration('INT-03', 'Worker CLI + MariaDB', 'backend/jobs/expire-booking-holds.php',
            'Worker xử lý hold hết hạn và cho dùng lại khung giờ', 'AwaitingPayment/Pending → Expired/Failed; chạy lại giữ đúng trạng thái', function () {
                $window = $this->window();
                $id = $this->serviceCreate($this->user(), $window);
                $this->query('UPDATE bookings SET hold_expires_at=UTC_TIMESTAMP()-INTERVAL 1 SECOND WHERE id=?', [$id]);
                $row = $this->booking($id);
                $this->expect(['AwaitingPayment', 'Pending'], [$row['status'], $row['payment_status']]);
                $this->runWorker();
                $after = $this->booking($id);
                $this->expect(['Expired', 'Failed'], [$after['status'], $after['payment_status']]);
                $this->runWorker();
                $this->expect($after, $this->booking($id));
                $new = $this->serviceCreate($this->user(), $window);
                $this->expect('AwaitingPayment', $this->booking($new)['status']);
                return 'Worker CLI thật chuyển Expired/Failed, lần chạy lại ổn định; tạo giữ chỗ mới được.';
            });
        $this->integration('INT-04', 'API + MariaDB', 'booking/change-requests.php + booking/change-request-action.php',
            'Đổi lịch cùng kỳ, kiểm tra cặp giờ và liên kết gói sau khi duyệt', 'Pending giữ lịch cũ; Approved đổi sang khung mới trong cùng kỳ, giữ nguyên phí', function () {
                $member = $this->user();
                $first = $this->window();
                $second = $this->window();
                $id = $this->serviceCreate($member, $first);
                $service = new BookingService($this->db);
                $service->settleDemoPayment($member['id'], $id, true);
                $before = $this->booking($id);
                $memberClient = $this->signIn($member);
                $trainerClient = $this->signIn($this->trainer);
                $submitted = $this->change($memberClient, $id, $second);
                $this->expect([201, true], $this->response($submitted));
                $request = $this->idFrom($submitted, 'request_id');
                $this->expect($before, $this->booking($id));
                $this->expect([200, true], $this->response($this->approve($trainerClient, $id, $request), 'approved'));
                $after = $this->booking($id);
                $this->expect([(int)$before['membership_id'], $second['id'], gmdate('Y-m-d H:i:s', $second['start']->getTimestamp()),
                    gmdate('Y-m-d H:i:s', $second['start']->modify('+45 minutes')->getTimestamp()), $before['fee_snapshot'], $before['amount'], 'Success'],
                    [(int)$after['membership_id'], (int)$after['schedule_id'], $after['start_at'], $after['end_at'],
                        $after['fee_snapshot'], $after['amount'], $after['payment_status']]);
                $other = $this->signIn($this->user());
                $this->expect([409, 'BOOKING_SLOT_UNAVAILABLE'], $this->response($this->create($other, $second)));
                $this->expect([201, 'awaitingpayment'], $this->response($this->create($other, $first), 'status'));
                return 'Duyệt đổi lịch cùng kỳ giữ nguyên membership_id, phí và Payment. Giờ cũ được giải phóng, giờ mới được giữ.';
            });
        $this->integration('INT-05', 'API + MariaDB', 'booking/trainer-action.php + pt_earnings',
            'Gửi lại thao tác hoàn thành buổi đã ghi Earnings', '409 BOOKING_STATE_INVALID; vẫn đúng một Earnings khớp fee_snapshot', function () use ($flow) {
                $id = $flow['booking'] ?? null;
                if (!$id || $this->booking($id)['status'] !== 'Completed') return $this->blocked('Cần buổi Completed từ SYS-06.');
                $reply = $this->trainerAction($flow['trainerClient'], $id, 'complete');
                $this->expect([409, 'BOOKING_STATE_INVALID'], $this->response($reply));
                $row = $this->booking($id);
                $values = $this->query('SELECT amount FROM pt_earnings WHERE booking_id=?', [$id])->fetchAll(PDO::FETCH_COLUMN);
                $this->expect(['Completed', 'Success', [$row['fee_snapshot']]], [$row['status'], $row['payment_status'], $values]);
                return 'Hoàn thành lặp bị từ chối; còn một Earnings bằng phí snapshot.';
            });
        $this->integration('INT-06', 'API + MariaDB', 'booking/create.php + trigger lỗi kiểm soát',
            'Gây lỗi khi tạo Payment sau INSERT Booking, hậu kiểm tồn dư', 'HTTP 500; Booking/Payment/Audit đều 0; thử lại thành công sau gỡ lỗi thử', function () {
                $user = $this->user();
                $window = $this->window();
                $client = $this->signIn($user);
                $this->db->exec("CREATE TRIGGER fitzone_fixture_fail_payment BEFORE INSERT ON payments FOR EACH ROW
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='controlled fixture fault'");
                try {
                    $this->expect(500, $this->create($client, $window)['http']);
                    $this->expect([0, 0, 0], [$this->slotCount($window),
                        (int)$this->query('SELECT COUNT(*) FROM payments WHERE member_id=?', [$user['id']])->fetchColumn(),
                        (int)$this->query("SELECT COUNT(*) FROM audit_logs WHERE actor_id=? AND entity_type='Booking'", [$user['id']])->fetchColumn()]);
                } finally {
                    $this->db->exec('DROP TRIGGER fitzone_fixture_fail_payment');
                }
                $this->expect([201, 'awaitingpayment'], $this->response($this->create($client, $window), 'status'));
                return 'HTTP 500 khi Payment bị chặn; SQL không còn Booking, Payment hay Audit dở dang; thử lại 201.';
            });
        $this->runStaticFollowups();
        if (getenv('FITZONE_TEST_PHASE') === 'regression') $this->runDefectRegressions();
    }

    private function blocked(string $reason): never
    {
        throw new LogicException('BLOCKED: ' . $reason);
    }

    private function runStaticFollowups(): void
    {
        $this->integration('ST-06.3', 'Service đồng thời + MariaDB', 'createBooking, updateBookingAsAdmin(confirm), createChangeRequest',
            'Ba đợt với cùng PT, xác nhận và gửi đổi lịch dùng cùng Member, tạo dùng Member khác', 'Không deadlock, ba thao tác hoàn tất mỗi đợt và trạng thái nhất quán', function () {
                return $this->concurrentChecks();
            });
        $this->integration('ST-06.4', 'HTTP + MariaDB', 'availability.php, calendar.php, mine.php và các trang Membership gate',
            'Member chưa có gói, PendingPayment, hết hạn và Active. Đọc danh sách PT, lịch trống và lịch sử cá nhân.',
            'Danh sách PT và lịch sử của chính mình mở; lịch trống yêu cầu gói đang hiệu lực; tạo Booking tự kiểm tra gói', function () {
                $actual = [];
                foreach (['None', 'PendingPayment', 'Expired', 'Active'] as $status) {
                    $active = $status === 'Active';
                    $person = $this->user('Member', $status === 'Expired' || $active);
                    if ($status === 'PendingPayment') $this->membership($person['id'], 'PendingPayment');
                    $window = $this->window();
                    $historic = null;
                    if ($status === 'Expired') {
                        $historic = $this->serviceCreate($person, $this->window());
                        $this->query("UPDATE bookings SET status='Completed', start_at=UTC_TIMESTAMP()-INTERVAL 2 DAY,end_at=UTC_TIMESTAMP()-INTERVAL 1 DAY WHERE id=?", [$historic]);
                        $this->query("UPDATE memberships SET status='Expired',end_date=start_date WHERE id=?", [$person['membership']]);
                        $this->expiredHistory = ['email' => $person['email'], 'booking' => $historic];
                    }
                    $client = $this->signIn($person);
                    $trainerId = $this->trainer['id'];
                    $open = $client->request('GET', '/backend/api/booking/availability.php');
                    $list = $client->request('GET', "/backend/api/booking/availability.php?trainer_id=$trainerId&work_date=" . $window['start']->format('Y-m-d'));
                    $month = $client->request('GET', "/backend/api/booking/calendar.php?trainer_id=$trainerId&month=" . $window['start']->format('Y-m'));
                    $mine = $client->request('GET', '/backend/api/booking/mine.php');
                    $this->expect([200, true], $this->response($open));
                    $this->expect([$active ? 200 : 403, $active ? true : 'MEMBERSHIP_NOT_ACTIVE'], $this->response($list));
                    $this->expect([$active ? 200 : 403, $active ? true : 'MEMBERSHIP_NOT_ACTIVE'], $this->response($month));
                    $this->expect(!$active, str_contains($client->request('GET', "/frontend/pages/trainer/calendar.php?trainer_id=$trainerId")['body'], 'id="membershipGateTitle"'));
                    $this->expect(true, str_contains($client->request('GET', '/frontend/pages/member/my-bookings.php')['body'], 'id="myBookings"'));
                    $this->expect([200, true], $this->response($mine));
                    $this->expect($historic ? [$historic] : [], array_map('intval', array_column($mine['json']['data'], 'booking_id')));
                    $created = $this->create($client, $window);
                    $this->expect($active ? [201, 'awaitingpayment'] : [409, 'MEMBERSHIP_NOT_ACTIVE'],
                        $active ? $this->response($created, 'status') : $this->response($created));
                    $actual[$status] = [$list['http'], count($list['json']['data']['slots'] ?? []), $month['http'], $mine['http'], count($mine['json']['data'] ?? [])];
                }
                $summary = 'Lịch theo ngày HTTP/số slot, lịch tháng HTTP, lịch của tôi HTTP/số dòng: ' . json_encode($actual);
                echo '  ' . $summary . PHP_EOL;
                return $summary;
            });
        $this->integration('ST-06.5', 'API + Worker CLI + MariaDB', 'booking/change-request-action.php + backend/jobs/expire-booking-holds.php',
            'Duyệt sang kỳ mới đang Active, kiểm tra liên kết và hậu kiểm khi kỳ cũ bị hủy',
            'Nếu duyệt hợp lệ thì liên kết kỳ bao phủ ngày mới, worker giữ lịch đã được kỳ mới bao phủ', function () {
                $member = $this->user();
                $old = $this->window(180, 9, 14);
                $target = $this->window(180, 15, 14);
                $this->query('UPDATE memberships SET end_date=? WHERE id=?', [$old['start']->format('Y-m-d'), $member['membership']]);
                $id = $this->serviceCreate($member, $old);
                $service = new BookingService($this->db);
                $service->settleDemoPayment($member['id'], $id, true);
                $service->updateTrainerBooking($this->trainer['id'], $id, 'confirm');
                $original = $this->booking($id);
                $this->query("UPDATE memberships SET status='Expired' WHERE id=?", [$member['membership']]);
                $new = $this->membership($member['id'], 'Active', $old['start']->modify('+1 day')->format('Y-m-d'));
                $receive = $this->change($this->signIn($member), $id, $target);
                $this->expect([201, true], $this->response($receive));
                $this->expect([200, true], $this->response($this->approve($this->signIn($this->trainer), $id, $this->idFrom($receive, 'request_id')), 'approved'));
                $after = $this->booking($id);
                $before = $this->booking($id);
                $this->expect([$target['id'], $new, gmdate('Y-m-d H:i:s', $target['start']->getTimestamp()),
                    gmdate('Y-m-d H:i:s', $target['start']->modify('+45 minutes')->getTimestamp()), $original['fee_snapshot'], $original['amount'], 'Success'],
                    [(int)$after['schedule_id'], (int)$after['membership_id'], $after['start_at'], $after['end_at'],
                        $after['fee_snapshot'], $after['amount'], $after['payment_status']]);
                $this->runWorker();
                $this->expect($before, $this->booking($id));
                $this->query("UPDATE memberships SET status='Cancelled' WHERE id=?", [$member['membership']]);
                $this->runWorker();
                $status = $this->booking($id)['status'];
                $observed = sprintf('PT duyệt; kỳ cũ=%d, kỳ mới=%d, Booking.membership_id=%d; worker sau hủy kỳ cũ trả %s.',
                    $member['membership'], $new, $after['membership_id'], $status);
                echo '  ' . $observed . PHP_EOL;
                $this->expect($before, $this->booking($id));
                return $observed;
            });
    }

    private function runDefectRegressions(): void
    {
        $this->integration('RF-064-05', 'HTTP + MariaDB', 'booking/mine.php + booking/availability.php + booking/calendar.php',
            'Active chỉ đọc được lịch trong kỳ; Member hết hạn không đọc Booking hoặc lịch sử đổi của Member khác',
            'Ngày cuối kỳ bao gồm cả ngày; ngày ngoài kỳ không có slot. Mine chỉ trả Booking của phiên hiện tại.', function () {
                $first = $this->user();
                $other = $this->user();
                $inside = $this->window(180, 6, 18);
                $outside = $this->window(180, 7, 18);
                $this->query('UPDATE memberships SET end_date=? WHERE id=?', [$inside['start']->format('Y-m-d'), $first['membership']]);
                $client = $this->signIn($first);
                $route = '/backend/api/booking/availability.php?trainer_id=' . $this->trainer['id'] . '&work_date=';
                $last = $client->request('GET', $route . $inside['start']->format('Y-m-d'));
                $beyond = $client->request('GET', $route . $outside['start']->format('Y-m-d'));
                $lastSchedules = array_map('intval', array_column($last['json']['data']['slots'], 'schedule_id'));
                $this->expect([200, true, 200, 0], [$last['http'], in_array($inside['id'], $lastSchedules, true),
                    $beyond['http'], count($beyond['json']['data']['slots'])]);
                $month = '/backend/api/booking/calendar.php?trainer_id=' . $this->trainer['id'] . '&month=';
                $withinCalendar = $client->request('GET', $month . $inside['start']->format('Y-m'));
                $outsideCalendar = $client->request('GET', $month . $outside['start']->format('Y-m'));
                $this->expect([200, true, 200, false], [$withinCalendar['http'], isset($withinCalendar['json']['data']['days'][$inside['start']->format('Y-m-d')]),
                    $outsideCalendar['http'], isset($outsideCalendar['json']['data']['days'][$outside['start']->format('Y-m-d')])]);
                $mine = $this->serviceCreate($first, $inside);
                $foreign = $this->serviceCreate($other, $outside);
                $this->query("UPDATE memberships SET status='Expired' WHERE id=?", [$first['membership']]);
                $result = $client->request('GET', '/backend/api/booking/mine.php?booking_id=' . $foreign);
                $this->expect([200, [$mine]], [$result['http'], array_map('intval', array_column($result['json']['data'], 'booking_id'))]);
                return 'Giữ mốc ngày cuối kỳ. Phiên hết hạn nhận đúng Booking của mình dù URL(booking_id) chỉ định Booking khác.';
            });

        $this->integration('RF-065-03', 'HTTP + MariaDB', 'booking/change-requests.php + booking/change-request-action.php',
            'Ngày mới ngoài kỳ khi gửi hoặc kỳ mới mất hiệu lực trước lúc duyệt', 'Từ chối cả hai giai đoạn; lịch, liên kết gói, phí và Payment cũ giữ nguyên', function () {
                $member = $this->user();
                $old = $this->window();
                $next = $this->window();
                $id = $this->readyForChange($member, $old);
                $client = $this->signIn($member);
                $before = $this->booking($id);
                $this->query('UPDATE memberships SET end_date=? WHERE id=?', [$old['start']->format('Y-m-d'), $member['membership']]);
                $this->expect([409, 'MEMBERSHIP_NOT_ACTIVE'], $this->response($this->change($client, $id, $next)));
                $this->expect(0, (int)$this->query('SELECT COUNT(*) FROM booking_change_requests WHERE booking_id=?', [$id])->fetchColumn());
                $this->expect($before, $this->booking($id));
                $this->query("UPDATE memberships SET status='Expired' WHERE id=?", [$member['membership']]);
                $new = $this->membership($member['id'], 'Active', $next['start']->format('Y-m-d'));
                $request = $this->idFrom($this->change($client, $id, $next), 'request_id');
                $this->query("UPDATE memberships SET status='Cancelled' WHERE id=?", [$new]);
                $result = $this->approve($this->signIn($this->trainer), $id, $request);
                $this->expect([200, false], $this->response($result, 'approved'));
                $this->expect('Rejected', $this->query('SELECT status FROM booking_change_requests WHERE id=?', [$request])->fetchColumn());
                $this->expect($before, $this->booking($id));
                return 'Ngày ngoài gói không tạo yêu cầu; kỳ đích bị hủy trước duyệt khiến request Rejected, Booking cũ không đổi.';
            });

        $this->integration('RF-065-05', 'HTTP + MariaDB', 'booking/change-request-action.php + lỗi UPDATE kiểm soát',
            'Chặn UPDATE Booking và sau đó chặn UPDATE request sau thay đổi Booking',
            'Cả hai lần HTTP 500 và rollback toàn bộ. Bỏ trigger rồi duyệt thành công.', function () {
                $member = $this->user();
                $id = $this->readyForChange($member, $this->window());
                $next = $this->window();
                $request = $this->idFrom($this->change($this->signIn($member), $id, $next), 'request_id');
                $trainer = $this->signIn($this->trainer);
                $before = $this->booking($id);
                foreach (['bookings', 'booking_change_requests'] as $table) {
                    $this->db->exec("CREATE TRIGGER fixture_reject_change BEFORE UPDATE ON $table FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='fixture update fault'");
                    try {
                        $this->expect(500, $this->approve($trainer, $id, $request)['http']);
                        $this->expect($before, $this->booking($id));
                        $this->expect('Pending', $this->query('SELECT status FROM booking_change_requests WHERE id=?', [$request])->fetchColumn());
                        $this->expect(0, (int)$this->query("SELECT COUNT(*) FROM audit_logs WHERE entity_id=? AND entity_type='Booking' AND action='change_approved'", [$id])->fetchColumn());
                    } finally {
                        $this->db->exec('DROP TRIGGER fixture_reject_change');
                    }
                }
                $this->db->exec('CREATE TRIGGER fixture_no_change BEFORE UPDATE ON bookings FOR EACH ROW
                    SET NEW.schedule_id=OLD.schedule_id, NEW.start_at=OLD.start_at, NEW.end_at=OLD.end_at,
                        NEW.membership_id=OLD.membership_id, NEW.cancel_reason=OLD.cancel_reason, NEW.updated_at=OLD.updated_at');
                try {
                    $this->expect([409, 'BOOKING_CHANGE_UPDATE_FAILED'], $this->response($this->approve($trainer, $id, $request)));
                    $this->expect($before, $this->booking($id));
                    $this->expect('Pending', $this->query('SELECT status FROM booking_change_requests WHERE id=?', [$request])->fetchColumn());
                } finally {
                    $this->db->exec('DROP TRIGGER fixture_no_change');
                }
                $this->expect([200, true], $this->response($this->approve($trainer, $id, $request), 'approved'));
                $this->expect($next['id'], (int)$this->booking($id)['schedule_id']);
                return 'Rollback khi UPDATE Booking lỗi, không tác động dòng nào hoặc UPDATE request lỗi. Gỡ lỗi fixture thì duyệt thành công.';
            });
    }

    private function readyForChange(array $member, array $window): int
    {
        $id = $this->serviceCreate($member, $window);
        $service = new BookingService($this->db);
        $service->settleDemoPayment($member['id'], $id, true);
        $service->updateTrainerBooking($this->trainer['id'], $id, 'confirm');
        return $id;
    }

    private function concurrentChecks(): string
    {
        $regression = getenv('FITZONE_TEST_PHASE') === 'regression';
        $rounds = $regression ? 12 : 3;
        $totals = ['success' => 0, 'denied' => 0, 'deadlock' => 0, 'timeout' => 0, 'other' => 0, 'invalid_rounds' => 0];
        for ($round = 1; $round <= $rounds; $round++) {
            $person = $this->user();
            $owner = $this->user();
            $confirm = $this->serviceCreate($person, $this->window());
            $change = $this->serviceCreate($person, $this->window());
            $service = new BookingService($this->db);
            $service->settleDemoPayment($person['id'], $confirm, true);
            $service->settleDemoPayment($person['id'], $change, true);
            $w1 = $this->window();
            $w2 = $this->window();
            $event = "$this->dir/race-$round";
            $jobs = [
                ['create', $owner['id'], $w1['id'], $w1['start']->format('Y-m-d\TH:i'), $w1['start']->modify('+45 minutes')->format('Y-m-d\TH:i')],
                ['confirm', $this->admin['id'], $confirm],
                ['change', $person['id'], $change, $w2['id'], $w2['start']->format('Y-m-d\TH:i'), $w2['start']->modify('+45 minutes')->format('Y-m-d\TH:i')],
            ];
            if ($regression) {
                // A second member competes for the exact same PT slot in each round.
                $competitor = $this->user();
                $jobs[] = ['create', $competitor['id'], $w1['id'], $w1['start']->format('Y-m-d\TH:i'), $w1['start']->modify('+45 minutes')->format('Y-m-d\TH:i')];
            }
            $children = [];
            foreach ($jobs as $index => $job) {
                $file = "$event-$index.json";
                file_put_contents($file, json_encode($job));
                $child = proc_open([PHP_BINARY, __FILE__, $this->descriptor, 'child', $file, $event],
                    [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
                if (!is_resource($child)) throw new RuntimeException('Failed to launch a concurrent fixture child.');
                $children[] = [$child, $pipes, $file];
            }
            $deadline = microtime(true) + 6;
            while (microtime(true) < $deadline) {
                if (count(array_filter($children, static fn($child) => is_file($child[2] . '.ready'))) === count($children)) break;
                usleep(15000);
            }
            file_put_contents($event . '.start', 'start');
            $roundResult = [];
            foreach ($children as [$child, $pipes, $file]) {
                stream_set_timeout($pipes[1], 10);
                $result = trim(stream_get_contents($pipes[1]) ?: '');
                fclose($pipes[1]);
                fclose($pipes[2]);
                $exit = proc_close($child);
                $roundResult[] = $result ?: "child-exit-$exit";
            }
            $consistent = $this->slotCount($w1) === 1 && $this->booking($confirm)['status'] === 'Confirmed'
                && $this->query('SELECT status FROM booking_change_requests WHERE booking_id=?', [$change])->fetchColumn() === 'Pending';
            $totals['invalid_rounds'] += (int) !$consistent;
            foreach ($roundResult as $result) {
                ++$totals[match (true) {
                    str_ends_with($result, ':ok') => 'success',
                    $result === 'create:BOOKING_SLOT_UNAVAILABLE' => 'denied',
                    str_ends_with($result, ':1213') => 'deadlock',
                    str_ends_with($result, ':1205') => 'timeout',
                    default => 'other',
                }];
            }
            echo '  round ' . $round . ': ' . implode(', ', $roundResult) . ' | consistent=' . json_encode($consistent) . PHP_EOL;
            if (preg_grep('/:1213$/D', $roundResult)) {
                $engine = $this->db->query('SHOW ENGINE INNODB STATUS')->fetch();
                if (preg_match('/LATEST DETECTED DEADLOCK\R(.*?)\R-+\RTRANSACTIONS/s', $engine['Status'] ?? '', $match)) {
                    echo "LATEST DETECTED DEADLOCK\n" . rtrim($match[1]) . PHP_EOL;
                }
            }
        }
        $observed = sprintf('%d đợt, %d thành công, %d từ chối hợp lệ, %d deadlock 1213, %d timeout 1205, %d lỗi khác, %d đợt dữ liệu lệch.',
            $rounds, $totals['success'], $totals['denied'], $totals['deadlock'], $totals['timeout'], $totals['other'], $totals['invalid_rounds']);
        try {
            $this->expect(['success' => 3 * $rounds, 'denied' => $regression ? $rounds : 0,
                'deadlock' => 0, 'timeout' => 0, 'other' => 0, 'invalid_rounds' => 0], $totals);
        } catch (RuntimeException) {
            throw new RuntimeException($observed);
        }
        return $observed;
    }

    private function uiCases(string $browser): void
    {
        $titles = ['Đăng ký và đăng nhập', 'Mua gói và thanh toán', 'Chọn PT và đặt lịch', 'Thanh toán Booking và PT xác nhận',
            'Hội viên yêu cầu đổi lịch, PT duyệt', 'PT hoàn thành buổi và kiểm tra Earnings', 'Admin cấp và thu hồi quyền Staff',
            'Admin soạn thông báo và hậu kiểm Audit Log'];
        $labels = ['auth/register.php + auth/login.php', 'member/membership.php + membership-checkout.php',
            'trainer/trainer.php + calendar.php + session.php', 'member/my-bookings.php + trainer/pt-bookings.php',
            'member/my-bookings.php + trainer/pt-bookings.php', 'trainer/pt-bookings.php + earnings.php',
            'admin/accounts.php + admin/bookings.php', 'admin/notifications.php'];
        $ui = [];
        if (is_file($browser) && is_file(__DIR__ . '/test_pcl_browser.js')) {
            $window = $this->window(180, 4, 17);
            $alternative = $this->window(180, 5, 17);
            $completedWindow = $this->window(180, 6, 17);
            $completedUser = $this->user();
            $completedId = $this->serviceCreate($completedUser, $completedWindow);
            $service = new BookingService($this->db);
            $service->settleDemoPayment($completedUser['id'], $completedId, true);
            $service->updateTrainerBooking($this->trainer['id'], $completedId, 'confirm');
            $this->query('UPDATE bookings SET start_at=UTC_TIMESTAMP()-INTERVAL 2 HOUR,end_at=UTC_TIMESTAMP()-INTERVAL 1 HOUR WHERE id=?', [$completedId]);
            $transport = $this->dir . '/browser-fixture.json';
            $output = $this->dir . '/browser-results.json';
            file_put_contents($transport, json_encode([
                'base' => 'http://127.0.0.1:' . $this->config['HttpPort'], 'password' => self::PASSWORD,
                'trainer' => $this->trainer, 'admin' => $this->admin, 'staff' => $this->staff,
                'day' => $window['start']->format('Y-m-d'), 'alternative' => $alternative['start']->format('Y-m-d'),
                'start' => '17:00', 'membershipPlan' => $this->plan, 'completed' => $completedId,
                'email' => 'browser-system-member@example.test', 'phone' => '0915603001', 'notification' => 'Chrome audit fixture',
                'expiredHistory' => getenv('FITZONE_TEST_PHASE') === 'regression' ? $this->expiredHistory : null,
            ], JSON_THROW_ON_ERROR));
            $process = proc_open(['node', __DIR__ . '/test_pcl_browser.js', $browser, $transport, $output],
                [1 => ['file', $this->dir . '/browser.log', 'w'], 2 => ['file', $this->dir . '/browser.log', 'a']], $pipes);
            if (is_resource($process)) {
                proc_close($process);
                echo file_get_contents($this->dir . '/browser.log');
                if (is_file($output)) $ui = json_decode(file_get_contents($output), true, flags: JSON_THROW_ON_ERROR);
            }
            if (($ui['SYS-08-UI']['status'] ?? '') === 'Pass') {
                $audit = (int)$this->query("SELECT COUNT(*) FROM audit_logs a JOIN notifications n ON n.id=a.entity_id
                    WHERE a.entity_type='Notification' AND a.action='NOTIFICATION_CREATED' AND a.actor_id=? AND n.title=?",
                    [$this->admin['id'], 'Chrome audit fixture'])->fetchColumn();
                $ui['SYS-08-UI']['checks']++;
                if ($audit === 1) $ui['SYS-08-UI']['actual'] .= ' Audit Log khớp actor và entity.';
                else $ui['SYS-08-UI'] = ['status' => 'Fail', 'checks' => $ui['SYS-08-UI']['checks'], 'actual' => 'Không có đúng một Audit Log cho thông báo tạo qua UI.'];
            }
            if (($ui['SYS-06-UI']['status'] ?? '') === 'Pass') {
                $row = $this->booking($completedId);
                $earnings = $this->query('SELECT amount FROM pt_earnings WHERE booking_id=?', [$completedId])->fetchAll(PDO::FETCH_COLUMN);
                $ui['SYS-06-UI']['checks']++;
                if ($row['status'] === 'Completed' && $earnings === [$row['fee_snapshot']]) $ui['SYS-06-UI']['actual'] .= ' Một Earnings trong SQL khớp phí.';
                else $ui['SYS-06-UI'] = ['status' => 'Fail', 'checks' => $ui['SYS-06-UI']['checks'], 'actual' => 'Booking hoặc khoản thu nhập sau thao tác UI chưa khớp.'];
            }
            foreach (['SYS-03-UI' => 'fig-6-3-booking-quote.png', 'SYS-04-UI' => 'fig-6-4-booking-confirmed.png',
                'SYS-05-UI' => 'fig-6-5-reschedule-approved.png'] as $case => $image) {
                if (getenv('FITZONE_TEST_PHASE') === 'regression' || getenv('FITZONE_MANUAL_REVIEW') === '1'
                    || ($ui[$case]['status'] ?? '') !== 'Pass' || !is_file($this->dir . '/' . $image)) continue;
                $systemDir = __DIR__ . '/../test-evidence/system';
                if (!is_dir($systemDir)) mkdir($systemDir, 0777, true);
                copy($this->dir . '/' . $image, $systemDir . '/' . $image);
            }
        }
        foreach ($titles as $index => $title) {
            $id = sprintf('SYS-%02d-UI', $index + 1);
            $item = $ui[$id] ?? ['status' => 'Not Run', 'checks' => 0, 'actual' => 'Chưa thực hiện trên trình duyệt. Xem manual-ui-checklist.md.'];
            $this->results['system'][] = [$id, 'UI System (Chrome)', $labels[$index], $title, 'Kịch bản hoàn tất trên giao diện và trạng thái tương ứng đúng',
                $item['status'], $item['checks'], $item['actual']];
            printf("%s %s assertions=%d | %s\n", strtoupper($item['status']), $id, $item['checks'], $item['actual']);
        }
        if (getenv('FITZONE_TEST_PHASE') === 'regression') {
            $item = $ui['RF-064-UI'] ?? ['status' => 'Not Run', 'checks' => 0, 'actual' => 'Trình duyệt hoặc fixture lịch sử chưa sẵn sàng.'];
            $this->results['system'][] = ['RF-064-UI', 'UI System (Chrome)', 'member/my-bookings.php + trainer/calendar.php',
                'Member hết gói xem lịch sử của mình', 'Lịch sử hiện, không có nút thao tác cần gói, trang lịch PT vẫn yêu cầu mua gói',
                $item['status'], $item['checks'], $item['actual']];
            printf("%s RF-064-UI assertions=%d | %s\n", strtoupper($item['status']), $item['checks'], $item['actual']);
        }
        $this->integration('FEE-INT-01', 'UI + MariaDB', 'trainer/session.php + Booking + Payment',
            'Giá UI và DB cùng half-up cho 123456.78 × 45/60; đổi đơn giá sau tạo Booking',
            'UI/fee_snapshot/Payment amount = 92592.59, snapshot giữ nguyên sau khi cập nhật rate', function () use ($ui) {
                if (($ui['SYS-03-UI']['status'] ?? '') !== 'Pass' || empty($ui['SYS-03-UI']['booking'])) {
                    return $this->blocked('Cần Booking được tạo và báo giá được xác nhận trên UI trong SYS-03-UI.');
                }
                $id = (int)$ui['SYS-03-UI']['booking'];
                $before = $this->booking($id);
                $this->expect(['92592.59', '92592.59', '92592.59'], [$ui['SYS-03-UI']['quote'], $before['fee_snapshot'], $before['amount']]);
                $this->query('UPDATE pt_profiles SET hourly_rate=150000 WHERE user_id=?', [$this->trainer['id']]);
                $after = $this->booking($id);
                $this->expect([$before['fee_snapshot'], $before['amount']], [$after['fee_snapshot'], $after['amount']]);
                return 'UI, fee_snapshot và Payment đều 92592.59; đổi đơn giá PT sang 150000 giữ nguyên Booking cũ.';
            });
    }

    private function export(): int
    {
        $root = getenv('FITZONE_MANUAL_REVIEW') === '1' ? $this->dir : __DIR__ . '/../test-evidence';
        $headers = ['id','level','entry','scenario','expected','status','assertions','actual'];
        $paths = ['pcl' => 'test-results.csv', 'system' => 'system-test-results.csv', 'integration' => 'integration-results.csv'];
        $regression = getenv('FITZONE_TEST_PHASE') === 'regression';
        $regressionFile = null;
        if ($regression) {
            $evidence = regressionEvidenceDirectory();
            $directory = $evidence ?? "$root/integration";
            if (!is_dir($directory)) mkdir($directory, 0777, true);
            $regressionFile = fopen("$directory/regression-results.csv", $evidence === null ? 'w' : 'x');
            if ($regressionFile === false) throw new RuntimeException('Cannot write regression results.');
            fputcsv($regressionFile, ['group', ...$headers], ',', '"', '');
        }
        $fail = false;
        foreach ($paths as $group => $filename) {
            if (!$regression && !is_dir("$root/$group")) mkdir("$root/$group", 0777, true);
            $rows = $this->results[$group] ?? [];
            usort($rows, static fn(array $a, array $b) => strcmp($a[0], $b[0]));
            $handle = $regressionFile ?? fopen("$root/$group/$filename", 'w');
            if (!$regression) fputcsv($handle, $headers, ',', '"', '');
            $counts = ['Pass' => 0, 'Fail' => 0, 'Blocked' => 0, 'Not Run' => 0];
            foreach ($rows as $row) {
                fputcsv($handle, $regression ? [$group, ...$row] : $row, ',', '"', '');
                ++$counts[$row[5]];
            }
            if (!$regression) fclose($handle);
            echo 'SUMMARY ' . $group . ' ' . json_encode($counts) . PHP_EOL;
            $fail = $fail || $counts['Fail'] > 0;
            if (!$regression && $group === 'pcl') {
                $catalogue = fopen("$root/pcl/test-cases.csv", 'w');
                fputcsv($catalogue, ['id','class','level','entry','scenario','expected'], ',', '"', '');
                foreach ($rows as [$id, $level, $entry, $title, $expected]) {
                    $class = ['N' => 'Normal', 'B' => 'Boundary', 'A' => 'Abnormal'][$id[3]];
                    fputcsv($catalogue, [$id, $class, $level, $entry, $title, $expected], ',', '"', '');
                }
                fclose($catalogue);
            }
        }
        if ($regressionFile !== null) fclose($regressionFile);
        return $fail ? 1 : 0;
    }

    public function run(string $browser): int
    {
        $this->setup();
        if (getenv('FITZONE_TEST_PHASE') === 'baseline-locks') {
            $this->runCase('integration', 'ST-06.3', 'Service đồng thời + MariaDB', 'BookingService', 'Thu đồ thị khóa trước sửa', 'Chín thao tác thành công',
                fn() => $this->concurrentChecks());
            return ($this->results['integration'][0][5] === 'Pass') ? 0 : 1;
        }
        $this->runBookingCases();
        $this->runPaymentCases();
        $flow = $this->runSystemApiCases();
        $this->runIntegrationCases($flow);
        $this->uiCases($browser);
        $exit = $this->export();
        if (getenv('FITZONE_MANUAL_REVIEW') === '1') {
            $member = $this->user('Member', false);
            $one = $this->window(180, 2, 11);
            $two = $this->window(180, 3, 11);
            printf("Manual fixtures: member=%s PT=%s admin=%s staff=%s; PT windows %s and %s. Password is the fixture constant in test_pcl_system_integration.php.\n",
                $member['email'], $this->trainer['email'], $this->admin['email'], $this->staff['email'],
                $one['start']->format('Y-m-d H:i'), $two['start']->format('Y-m-d H:i'));
        }
        return $exit;
    }
}

$descriptor = $argv[1] ?? '';
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') !== __FILE__) return;
$mode = $argv[2] ?? 'run';
if ($mode === 'child') {
    try {
        [$db, $dir] = verifiedDatabase($descriptor);
        $file = realpath($argv[3] ?? '');
        $event = $argv[4] ?? '';
        if (!$file || strcasecmp(dirname($file), $dir) !== 0 || !preg_match('/^race-(?:[1-9]|1[0-2])-[0-3]\.json$/D', basename($file))
            || dirname($event) !== $dir || !preg_match('/^race-(?:[1-9]|1[0-2])$/D', basename($event))) throw new RuntimeException('Invalid fixture child file.');
        $db->exec('USE fitness_center');
        [$op, $actor, $id, $a, $b, $c] = array_pad(json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR), 6, null);
        $db->exec('SET innodb_lock_wait_timeout=5');
        file_put_contents($file . '.ready', 'ready');
        $until = microtime(true) + 7;
        while (!is_file($event . '.start') && microtime(true) < $until) usleep(15000);
        if (!is_file($event . '.start')) throw new RuntimeException('Concurrent start barrier timed out.');
        $service = new BookingService($db);
        match ($op) {
            'create' => $service->createBooking($actor, $id, '', $a, $b),
            'confirm' => $service->updateBookingAsAdmin($actor, $id, 'confirm', 'Concurrent fixture'),
            'change' => $service->createChangeRequest($actor, $id, $a, 'Concurrent fixture', $b, $c),
        };
        echo "$op:ok\n";
    } catch (Throwable $error) {
        $code = $error instanceof BookingException ? $error->errorCode
            : ($error instanceof PDOException ? ($error->errorInfo[1] ?? $error->getCode()) : get_class($error));
        echo ($op ?? 'child') . ':' . $code . PHP_EOL;
        exit(1);
    }
    exit(0);
}

$verified = false;
$evidence = null;
ob_start();
try {
    $evidence = regressionEvidenceDirectory();
    [$db, $dir, $config] = verifiedDatabase($descriptor);
    $verified = true;
    echo 'FitZone | ' . (new DateTimeImmutable('now', new DateTimeZone('Asia/Bangkok')))->format(DATE_ATOM) . PHP_EOL;
    $exit = (new FitZoneChecks($db, $dir, $config, $descriptor))->run($argv[3] ?? '');
} catch (Throwable $error) {
    echo 'BLOCKED suite: ' . $error->getMessage() . PHP_EOL;
    printf("%s at %s:%d\n", get_class($error), basename($error->getFile()), $error->getLine());
    foreach (array_slice($error->getTrace(), 0, 6) as $frame) {
        printf("  %s:%s %s%s%s\n", basename($frame['file'] ?? ''), $frame['line'] ?? '-',
            $frame['class'] ?? '', $frame['type'] ?? '', $frame['function'] ?? '');
    }
    $exit = 2;
}
$log = ob_get_clean();
if ($evidence !== null) {
    $handle = fopen($evidence . '/regression-log.txt', 'x');
    if ($handle === false) {
        $exit = 2;
        fwrite(STDERR, "BLOCKED: cannot save the regression log.\n");
    } else {
        fwrite($handle, $log);
        fclose($handle);
    }
} elseif ($verified && $exit !== 2 && getenv('FITZONE_MANUAL_REVIEW') !== '1') {
    $filename = match (getenv('FITZONE_TEST_PHASE')) {
        'baseline-locks' => 'deadlock-before.txt',
        'regression' => 'regression-log.txt',
        default => 'execution-log.txt',
    };
    file_put_contents(__DIR__ . '/../test-evidence/integration/' . $filename, $log);
}
echo $log;
exit($exit);
