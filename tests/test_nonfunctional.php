<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/test_pcl_system_integration.php';

final class NfHttp
{
    private CurlHandle $handle;
    public string $csrf = '';

    public function __construct(private array $ports, private string $marker)
    {
        $this->handle = curl_init();
        curl_setopt_array($this->handle, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true,
            CURLOPT_COOKIEFILE => '', CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT_MS => 12000,
            CURLOPT_CONNECTTIMEOUT_MS => 2000, CURLOPT_PROXY => '']);
    }

    public function prepare(string $method, string $path, ?array $body = null, bool $form = false,
        ?int $port = null, ?string $csrf = null): CurlHandle
    {
        $port ??= $this->ports[0];
        if (!in_array($port, $this->ports, true) || !preg_match('~^/(?:backend/api|frontend/pages)/~', $path)) {
            throw new LogicException('Request target is not an isolated FitZone endpoint.');
        }
        $headers = $body === null ? [] : [$form ? 'Content-Type: application/x-www-form-urlencoded' : 'Content-Type: application/json'];
        $token = $csrf ?? $this->csrf;
        if ($token !== '') $headers[] = 'X-CSRF-Token: ' . $token;
        curl_setopt_array($this->handle, [CURLOPT_URL => "http://127.0.0.1:$port" . $path,
            CURLOPT_POSTFIELDS => $body === null ? null : ($form ? http_build_query($body) : json_encode($body, JSON_THROW_ON_ERROR)),
            CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $headers]);
        return $this->handle;
    }

    public function result(string|false $raw, int $error = 0): array
    {
        $metrics = curl_getinfo($this->handle);
        $elapsed = curl_getinfo($this->handle, CURLINFO_TOTAL_TIME_T) / 1000;
        if ($error || $raw === false) return ['http' => 0, 'json' => null, 'body' => '', 'location' => '',
            'ms' => $elapsed, 'start' => 0, 'worker' => 0, 'transport' => $error];
        $headers = substr($raw, 0, $metrics['header_size']);
        $header = static function (string $field) use ($headers): string {
            preg_match('/^' . preg_quote($field, '/') . ':\h*([^\r\n]+)/im', $headers, $match);
            return trim($match[1] ?? '');
        };
        if (!hash_equals($this->marker, $header('X-FitZone-Test'))) throw new RuntimeException('HTTP server marker verification failed.');
        $body = substr($raw, $metrics['header_size']);
        return ['http' => $metrics['http_code'], 'json' => json_decode($body, true), 'body' => $body, 'location' => $header('Location'),
            'ms' => $elapsed, 'start' => (float)$header('X-FitZone-Request-Start'), 'worker' => (int)$header('X-FitZone-Worker'), 'transport' => 0];
    }

    public function request(string $method, string $path, ?array $body = null, bool $form = false, ?int $port = null, ?string $csrf = null): array
    {
        $handle = $this->prepare($method, $path, $body, $form, $port, $csrf);
        $raw = curl_exec($handle);
        return $this->result($raw, curl_errno($handle));
    }

    public function formToken(string $path): string
    {
        $reply = $this->request('GET', $path);
        if (!preg_match('/name="csrf_token"\s+value="([0-9a-f]{64})"/i', $reply['body'], $match)) {
            throw new RuntimeException('Cannot read a CSRF token from the isolated login form. HTTP ' . $reply['http']);
        }
        return $match[1];
    }
}

final class NfRun
{
    private const LOGIN = '/frontend/pages/auth/login.php';
    private const BOOK = '/backend/api/booking/create.php';
    private const PLAN = '/backend/api/membership/manage-plans.php';
    private const PASSWORD = 'NfFixture!548';
    private array $ports;
    private DateTimeImmutable $today;
    private string $passwordHash;
    private int $sequence = 0;
    private int $scheduleSequence = 2;
    private int $plan;
    private int $pt;
    private int $pt2;
    private int $admin;
    private string $out;

    public function __construct(private PDO $db, private string $dir, private array $cfg)
    {
        $this->ports = $cfg['HttpPorts'];
        if (count(array_unique($this->ports)) !== 10 || in_array((int)$cfg['Port'], $this->ports, true)) {
            throw new RuntimeException('Expected ten independent HTTP listeners on the isolated environment.');
        }
        $this->today = new DateTimeImmutable('today', new DateTimeZone('Asia/Ho_Chi_Minh'));
        $this->passwordHash = password_hash(self::PASSWORD, PASSWORD_DEFAULT);
        $this->out = __DIR__ . '/../test-evidence/nonfunctional' . ($this->docker() ? '/docker' : '');
        if (!is_dir($this->out)) mkdir($this->out, 0777, true);
    }

    private function docker(): bool
    {
        return getenv('FITZONE_TEST_DOCKER') === '1';
    }

    private function sql(string $sql, array $args = []): PDOStatement
    {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($args);
        return $stmt;
    }

    private function id(string $sql, array $args): int
    {
        $this->sql($sql, $args);
        return (int)$this->db->lastInsertId();
    }

    private function actor(string $role = 'Member', ?string $membership = 'Active'): array
    {
        $n = ++$this->sequence;
        $email = "nf-fixture-$n@example.test";
        $id = $this->id('INSERT INTO users(email,password_hash,full_name,role) VALUES (?,?,?,?)', [$email, $this->passwordHash, "NF Fixture $n", $role]);
        if ($role === 'Member' && $membership !== null) {
            $expired = $membership === 'Expired';
            $this->sql('INSERT INTO memberships(member_id,plan_id,plan_name_snapshot,price_snapshot,duration_days_snapshot,start_date,end_date,status)
                VALUES (?,?,?,500000,130,?,?,?)', [$id, $this->plan, 'NF Plan A',
                $this->today->modify($expired ? '-130 days' : 'today')->format('Y-m-d'),
                $this->today->modify($expired ? '-1 day' : '+129 days')->format('Y-m-d'), $membership]);
        }
        return ['id' => $id, 'email' => $email];
    }

    private function slot(int $pt, ?DateTimeImmutable $start = null): array
    {
        $start ??= $this->today->modify('+' . (++$this->scheduleSequence) . ' days')->setTime(9, 0);
        $end = $start->modify('+45 minutes');
        return ['id' => $this->id('INSERT INTO schedules(pt_id,start_at,end_at) VALUES (?,?,?)',
            [$pt, gmdate('Y-m-d H:i:s', $start->getTimestamp()), gmdate('Y-m-d H:i:s', $end->getTimestamp())]), 'start' => $start, 'end' => $end];
    }

    private function payload(array $slot): array
    {
        return ['schedule_id' => $slot['id'], 'startAt' => $slot['start']->format('Y-m-d\TH:i'), 'endAt' => $slot['end']->format('Y-m-d\TH:i'), 'note' => 'NF fixture'];
    }

    private function http(): NfHttp
    {
        return new NfHttp($this->ports, $this->cfg['Marker']);
    }

    private function login(array $actor, bool $getNewCsrf = true): array
    {
        $client = $this->http();
        $token = $client->formToken(self::LOGIN);
        $reply = $client->request('POST', self::LOGIN, ['email' => $actor['email'], 'password' => self::PASSWORD, 'csrf_token' => $token], true);
        if ($reply['http'] === 302 && preg_match('~^\.\./(member|trainer|admin)/[a-z-]+\.php$~D', $reply['location']) && $getNewCsrf) {
            $client->csrf = $client->formToken('/frontend/pages/auth/' . $reply['location']);
        }
        return [$client, $reply];
    }

    private function session(array $actor): NfHttp
    {
        [$client, $reply] = $this->login($actor);
        if ($reply['http'] !== 302 || $client->csrf === '') throw new RuntimeException('Failed to authenticate a fixture session.');
        return $client;
    }

    private function csv(string $filename, array $header, array $rows): void
    {
        $file = fopen($this->out . '/' . $filename, 'w');
        fputcsv($file, $header, ',', '"', '');
        foreach ($rows as $row) fputcsv($file, $row, ',', '"', '');
        fclose($file);
    }

    private function jsonFile(string $filename, array $data): void
    {
        file_put_contents($this->out . '/' . $filename, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . PHP_EOL);
    }

    private function initialize(): array
    {
        if ($this->db->query("SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME='fitness_center'")->fetchColumn() !== false) {
            throw new RuntimeException('Refusing to initialize a database whose schema already exists.');
        }
        $this->db->exec(file_get_contents(__DIR__ . '/../database/schema.sql'));
        foreach (['A', 'B', 'C'] as $letter) $this->sql('INSERT INTO membership_plans(name,price,duration_days) VALUES (?,500000,130)', ["NF Plan $letter"]);
        $this->plan = (int)$this->db->query("SELECT id FROM membership_plans WHERE name='NF Plan A'")->fetchColumn();
        $this->pt = $this->actor('PT')['id'];
        $this->pt2 = $this->actor('PT')['id'];
        $this->admin = $this->actor('Admin')['id'];
        foreach ([$this->pt, $this->pt2] as $pt) {
            $this->sql("INSERT INTO pt_profiles(user_id,specialty,hourly_rate,approval_status) VALUES (?,'NF fitness',123456.78,'Approved')", [$pt]);
        }
        foreach ($this->ports as $port) {
            $reply = $this->http()->request('GET', '/backend/api/membership/plans.php', port: $port);
            if ($reply['http'] !== 200 || !str_contains($reply['body'], 'NF Plan A')) throw new RuntimeException('An HTTP listener did not return the isolated fixture.');
        }
        return ['date' => (new DateTimeImmutable('now', new DateTimeZone('Asia/Bangkok')))->format(DATE_ATOM),
            'php' => $this->cfg['HttpPhp'] ?? PHP_VERSION, 'client_php' => PHP_VERSION,
            'runtime' => $this->docker() ? 'Docker' : 'XAMPP', 'mariadb' => $this->db->query('SELECT VERSION()')->fetchColumn(), 'db_name' => 'fitness_center',
            'host' => '127.0.0.1', 'db_port' => $this->cfg['Port'], 'http_ports' => $this->ports,
            'processes' => count($this->ports), 'restore_port' => $this->cfg['RestorePort']];
    }

    private function performance(): array
    {
        $loginActor = $this->actor();
        $booking = [];
        for ($i = 0; $i < 29; $i++) $booking[] = [$this->actor(), $this->slot($this->pt)];
        $before = [];
        foreach (['users','membership_plans','memberships','pt_profiles','schedules','bookings','payments'] as $table) {
            $before[$table] = (int)$this->db->query("SELECT COUNT(*) FROM `$table`")->fetchColumn();
        }
        $rows = [];
        $summaries = [];
        foreach (['login','plans','trainers','create_booking'] as $operation) {
            $valid = [];
            for ($i = 0; $i < 29 && count($valid) < 20; $i++) {
                $warm = $i < 3;
                if ($operation === 'login') {
                    [, $reply] = $this->login($loginActor, false);
                    $ok = $reply['http'] === 302 && $reply['location'] === '../member/dashboard.php';
                    $result = $ok ? 'member_dashboard_redirect' : 'login_not_confirmed';
                } elseif ($operation === 'create_booking') {
                    [$member, $slot] = $booking[$i];
                    $reply = $this->session($member)->request('POST', self::BOOK, $this->payload($slot));
                    $bookingId = (int)($reply['json']['data']['booking_id'] ?? 0);
                    $ok = $reply['http'] === 201 && $bookingId > 0 && ($reply['json']['data']['status'] ?? '') === 'awaitingpayment';
                    $result = $ok ? 'awaitingpayment' : ($reply['json']['errorCode'] ?? 'booking_not_confirmed');
                } else {
                    $reply = $this->http()->request('GET', $operation === 'plans' ? '/backend/api/membership/plans.php' : '/backend/api/trainer/trainers.php');
                    $n = count($reply['json']['data'] ?? []);
                    $ok = $reply['http'] === 200 && ($reply['json']['success'] ?? false) === true && $n === ($operation === 'plans' ? 3 : 2);
                    $result = $ok ? "returned_$n" : 'list_not_confirmed';
                }
                $rows[] = [$operation, $warm ? 'warmup' : 'measurement', $i+1, number_format($reply['ms'], 3, '.', ''), $reply['http'], $result, $ok ? 'true' : 'false'];
                if (!$warm && $ok) $valid[] = $reply['ms'];
            }
            if ($valid) {
                sort($valid, SORT_NUMERIC);
                $n = count($valid);
                $summaries[$operation] = ['n' => $n, 'mean' => array_sum($valid)/$n, 'p95' => $valid[(int)ceil(.95*$n)-1], 'min' => $valid[0], 'max' => $valid[$n-1]];
            } else $summaries[$operation] = ['n' => 0];
        }
        $this->csv('NF-01-raw.csv', ['operation','phase','attempt','elapsed_ms','http_status','business_result','valid'], $rows);
        return ['fixture_before' => $before, 'stats' => $summaries];
    }

    private function burst(array $jobs): array
    {
        $multi = curl_multi_init();
        $handles = [];
        foreach ($jobs as $i => [$client, $slot]) {
            $handle = $client->prepare('POST', self::BOOK, $this->payload($slot), port: $this->ports[$i]);
            $handles[] = $handle;
            curl_multi_add_handle($multi, $handle);
        }
        $results = [];
        do {
            $code = curl_multi_exec($multi, $running);
            if ($code !== CURLM_OK) throw new RuntimeException('curl_multi_exec failed.');
            while ($message = curl_multi_info_read($multi)) {
                $index = array_search($message['handle'], $handles, true);
                $results[$index] = $jobs[$index][0]->result(curl_multi_getcontent($message['handle']), $message['result']);
            }
            if ($running && curl_multi_select($multi, 0.25) < 0) usleep(1000);
        } while ($running);
        foreach ($handles as $handle) curl_multi_remove_handle($multi, $handle);
        curl_multi_close($multi);
        ksort($results);
        return array_values($results);
    }

    private function conflicts(string $scenario, int $round, array $actors, array $slots): array
    {
        $jobs = [];
        foreach ($actors as $i => $actor) $jobs[] = [$this->session($actor), $slots[$i]];
        $reply = $this->burst($jobs);
        $raw = [];
        $start = [];
        $workers = [];
        $counts = ['http_201' => 0, 'business_409' => 0, 'http_5xx' => 0, 'curl_timeout' => 0, 'other' => 0];
        foreach ($reply as $i => $r) {
            $error = $r['json']['errorCode'] ?? '';
            $id = $r['json']['data']['booking_id'] ?? '';
            $status = $r['json']['data']['status'] ?? '';
            if ($r['http'] === 201 && (int)$id > 0 && $status === 'awaitingpayment') ++$counts['http_201'];
            elseif ($r['http'] === 409 && $error === 'BOOKING_SLOT_UNAVAILABLE') ++$counts['business_409'];
            elseif ($r['http'] >= 500) ++$counts['http_5xx'];
            elseif ($r['transport'] === CURLE_OPERATION_TIMEDOUT) ++$counts['curl_timeout'];
            else ++$counts['other'];
            $start[] = $r['start'];
            $workers[] = $r['worker'];
            $raw[] = [$scenario, $round, $i + 1, $actors[$i]['id'], $slots[$i]['id'], $r['worker'], $r['start'],
                number_format($r['ms'], 3, '.', ''), $r['http'], $error, $status, $id, $r['transport']];
        }
        $memberIds = array_values(array_unique(array_column($actors, 'id')));
        $scheduleIds = array_values(array_unique(array_column($slots, 'id')));
        $m = implode(',', array_fill(0, count($memberIds), '?'));
        $s = implode(',', array_fill(0, count($scheduleIds), '?'));
        $bookings = $this->sql("SELECT id,member_id,pt_id,schedule_id,status,fee_snapshot,start_at,end_at FROM bookings WHERE member_id IN ($m) OR schedule_id IN ($s) ORDER BY id", [...$memberIds, ...$scheduleIds])->fetchAll();
        $payments = $this->sql("SELECT id,member_id,booking_id,status,amount FROM payments WHERE member_id IN ($m) ORDER BY id", $memberIds)->fetchAll();
        $graph = $this->db->query('SHOW ENGINE INNODB STATUS')->fetch()['Status'] ?? '';
        $lockProblems = $this->serverLockErrors();
        $countOk = count($bookings) === 1 && count($payments) === 1 && $bookings[0]['status'] === 'AwaitingPayment'
            && $payments[0]['status'] === 'Pending' && (int)$payments[0]['booking_id'] === (int)$bookings[0]['id']
            && $payments[0]['amount'] === $bookings[0]['fee_snapshot'];
        $workersSeen = count(array_unique(array_filter($workers)));
        return ['round' => $round, 'request_count' => count($jobs), 'arrival_spread_ms' => count($start) && min($start) > 0 ? (max($start)-min($start))*1000 : null,
            'workers' => $workersSeen, 'counts' => $counts, 'lock_errors_cumulative' => $lockProblems,
            'innodb_deadlock_report_present' => str_contains($graph, 'LATEST DETECTED DEADLOCK'),
            'member_ids' => $memberIds, 'schedule_ids' => $scheduleIds, 'bookings' => $bookings, 'payments' => $payments, 'responses' => $raw,
            'status' => $countOk && $counts['http_201'] === 1 && $counts['business_409'] === count($jobs)-1
                && $workersSeen === count($jobs) && $lockProblems === ['deadlocks' => 0, 'lock_timeouts' => 0]
                && !str_contains($graph, 'LATEST DETECTED DEADLOCK') ? 'Pass' : 'Fail'];
    }

    private function serverLockErrors(): array
    {
        $log = '';
        foreach (glob($this->dir . '/http*.log') as $path) $log .= file_get_contents($path);
        return ['deadlocks' => preg_match_all('/Booking API error: [^\r\n]*\b1213\b/i', $log),
            'lock_timeouts' => preg_match_all('/Booking API error: [^\r\n]*\b1205\b/i', $log)];
    }

    private function concurrency(): array
    {
        $rounds = [];
        for ($i = 1; $i <= 3; $i++) {
            $actors = [];
            for ($j=0; $j<10; $j++) $actors[] = $this->actor();
            $slot = $this->slot($this->pt);
            $rounds[] = $this->conflicts('NF-02', $i, $actors, array_fill(0, 10, $slot));
        }
        $header = ['case','round','request','fixture_member_id','schedule_id','php_worker_pid','server_start_epoch','elapsed_ms',
            'http_status','error_code','business_status','booking_id','curl_error'];
        $this->csv('NF-02-concurrency.csv', $header, array_merge(...array_column($rounds, 'responses')));
        $member = $this->actor();
        $first = $this->slot($this->pt);
        $second = $this->slot($this->pt2, $first['start']);
        $cross = $this->conflicts('NF-03', 1, [$member,$member], [$first,$second]);
        return [$rounds, $cross];
    }

    private function businessState(): array
    {
        $out = [];
        foreach (['bookings','payments','memberships','membership_plans','staff_permissions','audit_logs'] as $table) {
            $rows = $this->db->query("SELECT * FROM `$table` ORDER BY id")->fetchAll();
            $out[$table] = ['count' => count($rows), 'sha256' => hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR))];
        }
        return $out;
    }

    private function security(): array
    {
        $a = $this->actor();
        $b = $this->actor();
        $none = $this->actor('Member', null);
        $expired = $this->actor();
        $staff = $this->actor('Staff');
        $view = $this->actor('Staff');
        $manage = $this->actor('Staff');
        foreach ([[$view, 'PLAN_VIEW'], [$manage, 'PLAN_MANAGE']] as [$user, $permission]) {
            $this->sql('INSERT INTO staff_permissions(staff_id,permission,granted_by) VALUES (?,?,?)', [$user['id'], $permission, $this->admin]);
        }
        $member = $this->session($a);
        $noPlan = $this->session($none);
        $oldClient = $this->session($expired);
        $plainStaff = $this->session($staff);
        $viewStaff = $this->session($view);
        $manageStaff = $this->session($manage);
        $bookingBody = $this->payload($this->slot($this->pt));
        $foreign = $this->session($b)->request('POST', self::BOOK, $this->payload($this->slot($this->pt)));
        $history = $oldClient->request('POST', self::BOOK, $this->payload($this->slot($this->pt)));
        $foreignId = (int)($foreign['json']['data']['booking_id'] ?? 0);
        $historyId = (int)($history['json']['data']['booking_id'] ?? 0);
        if ($foreign['http'] !== 201 || $history['http'] !== 201 || !$foreignId || !$historyId) throw new RuntimeException('Security fixtures could not be created.');
        $this->sql("UPDATE bookings SET status='Completed',start_at=UTC_TIMESTAMP()-INTERVAL 2 DAY,end_at=UTC_TIMESTAMP()-INTERVAL 1 DAY WHERE id=?", [$historyId]);
        $this->sql("UPDATE payments SET status='Success',paid_at=UTC_TIMESTAMP()-INTERVAL 2 DAY WHERE booking_id=?", [$historyId]);
        $this->sql("UPDATE memberships SET status='Expired',start_date=?,end_date=? WHERE member_id=?", [
            $this->today->modify('-130 days')->format('Y-m-d'),$this->today->modify('-1 day')->format('Y-m-d'),$expired['id']]);
        $form = ['name'=>'NF authorized plan','price'=>'456000.00','duration_days'=>24,'description'=>'fixture'];
        $schedule = '/backend/api/booking/availability.php?trainer_id=' . $this->pt . '&work_date=' . $this->today->modify('+7 days')->format('Y-m-d');
        $cases = [
            ['NF04-01','Unauthenticated create','POST ' . self::BOOK,401,null, fn() => $this->http()->request('POST',self::BOOK,$bookingBody)],
            ['NF04-02','Member requests administrative list','GET ' . self::PLAN,403,null,fn() => $member->request('GET',self::PLAN)],
            ['NF04-03','Staff without permissions','GET ' . self::PLAN,403,null,fn() => $plainStaff->request('GET',self::PLAN)],
            ['NF04-04','Staff PLAN_VIEW attempts Plan creation','POST ' . self::PLAN,403,null,fn() => $viewStaff->request('POST',self::PLAN,$form)],
            ['NF04-05','Staff PLAN_MANAGE creates fixture Plan','POST ' . self::PLAN,201,null,fn() => $manageStaff->request('POST',self::PLAN,$form)],
            ['NF04-06','Member requests cancellation of a different fixture owner’s Booking','POST /backend/api/booking/cancel.php',404,'BOOKING_NOT_FOUND',
                fn() => $member->request('POST','/backend/api/booking/cancel.php',['booking_id'=>$foreignId,'reason'=>'Fixture isolation test'])],
            ['NF04-07a','Missing CSRF in authenticated session','POST ' . self::BOOK,403,null,fn() => $member->request('POST',self::BOOK,$bookingBody,csrf:'')],
            ['NF04-07b','Wrong CSRF in authenticated session','POST ' . self::BOOK,403,null,fn() => $member->request('POST',self::BOOK,$bookingBody,csrf:str_repeat('0',64))],
            ['NF04-08','No active Membership requests available slots','GET /backend/api/booking/availability.php',403,'MEMBERSHIP_NOT_ACTIVE',fn() => $noPlan->request('GET',$schedule)],
            ['NF04-09','Expired Member reads own history','GET /backend/api/booking/mine.php',200,null,fn() => $oldClient->request('GET','/backend/api/booking/mine.php')],
        ];
        $rows = [];
        foreach ($cases as [$id,$scenario,$entry,$expected,$expectedCode,$request]) {
            $before = $this->businessState();
            $reply = $request();
            $after = $this->businessState();
            $business = $reply['json']['success'] ?? null;
            $code = $reply['json']['errorCode'] ?? null;
            $observed = 'No change to fixture business tables';
            $dbOk = $before === $after;
            if ($id === 'NF04-05') {
                $plan = $this->sql("SELECT price,duration_days,status FROM membership_plans WHERE name='NF authorized plan'")->fetchAll();
                $dbOk = $after['membership_plans']['count'] === $before['membership_plans']['count'] + 1
                    && $plan === [['price'=>'456000.00','duration_days'=>24,'status'=>'Active']]
                    && array_diff_key($before,['membership_plans'=>null]) === array_diff_key($after,['membership_plans'=>null]);
                $observed = 'New fixture plan count=' . count($plan) . '; exact price, duration, active status verified=' . ($dbOk?'yes':'no');
            } elseif ($id === 'NF04-09') {
                $ids = array_map('intval', array_column($reply['json']['data'] ?? [],'booking_id'));
                $dbOk = $dbOk && $ids === [$historyId] && !in_array($foreignId,$ids,true);
                $observed .= '; strictly own Booking IDs=' . json_encode($ids);
            } elseif (!$dbOk) $observed = 'Unexpected business table modification';
            $message = (string)($reply['json']['message'] ?? '');
            $csrfMessage = !str_starts_with($id, 'NF04-07') || str_contains($message, 'CSRF');
            $ok = $reply['http'] === $expected && $code === $expectedCode && $dbOk && $csrfMessage && $business === ($expected < 400);
            $rows[] = [$id,$scenario,$entry,$expected,$reply['http'],$expectedCode??'absent',$code??'absent',is_bool($business)?json_encode($business):'absent',
                $dbOk?'Pass':'Fail',$observed,$ok?'Pass':'Fail'];
        }
        $this->csv('NF-04-security-results.csv',['id','scenario','entry','expected_http','observed_http','expected_code','observed_code','response_success','db_check','db_observation','status'],$rows);
        return $rows;
    }

    private function runClient(array $args, string $password, ?string $input = null, ?string $output = null): array
    {
        $before = getenv('MYSQL_PWD');
        putenv('MYSQL_PWD=' . $password);
        try {
            $stdout = $output ?? $this->dir.'/nf-cmd-out.txt';
            $process = proc_open($args, [0 => $input ? ['file',$input,'rb'] : ['file','NUL','r'],
                1 => ['file',$stdout,'wb'], 2 => ['file',$this->dir.'/nf-cmd-err.txt','w']], $pipes);
            if (!is_resource($process)) throw new RuntimeException('MariaDB client binary could not be started.');
            $exit = proc_close($process);
            return ['exit'=>$exit, 'stderr'=>trim(file_get_contents($this->dir.'/nf-cmd-err.txt')),
                'stdout'=>$output === null ? trim(file_get_contents($stdout)) : ''];
        } finally {
            putenv($before === false ? 'MYSQL_PWD' : 'MYSQL_PWD=' . $before);
        }
    }

    private function fingerprint(PDO $db): array
    {
        $metadata = [];
        $queries = [
            'objects' => "SELECT TABLE_NAME,TABLE_TYPE,ENGINE,TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME",
            'columns' => "SELECT TABLE_NAME,COLUMN_NAME,ORDINAL_POSITION,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA,GENERATION_EXPRESSION FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME,ORDINAL_POSITION",
            'indexes' => "SELECT TABLE_NAME,INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME,SUB_PART,INDEX_TYPE FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME,INDEX_NAME,SEQ_IN_INDEX",
            'constraints' => "SELECT TABLE_NAME,CONSTRAINT_NAME,CONSTRAINT_TYPE FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() ORDER BY TABLE_NAME,CONSTRAINT_NAME",
            'checks' => "SELECT TABLE_NAME,CONSTRAINT_NAME,CHECK_CLAUSE FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() ORDER BY TABLE_NAME,CONSTRAINT_NAME",
            'foreign_keys' => "SELECT TABLE_NAME,COLUMN_NAME,CONSTRAINT_NAME,REFERENCED_TABLE_NAME,REFERENCED_COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL ORDER BY TABLE_NAME,CONSTRAINT_NAME,ORDINAL_POSITION",
            'foreign_key_rules' => "SELECT TABLE_NAME,CONSTRAINT_NAME,UPDATE_RULE,DELETE_RULE FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() ORDER BY TABLE_NAME,CONSTRAINT_NAME",
            'views' => "SELECT TABLE_NAME,VIEW_DEFINITION,CHECK_OPTION,IS_UPDATABLE,SECURITY_TYPE FROM information_schema.VIEWS WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME",
        ];
        foreach ($queries as $key => $sql) $metadata[$key] = $db->query($sql)->fetchAll();
        $data = [];
        foreach ($metadata['objects'] as $object) {
            $name = $object['TABLE_NAME'];
            $rows = $db->query("SELECT * FROM `$name`")->fetchAll();
            $encoded = array_map(static fn(array $row) => json_encode($row,JSON_THROW_ON_ERROR),$rows);
            sort($encoded,SORT_STRING);
            $data[$name] = ['type'=>$object['TABLE_TYPE'],'count'=>count($rows),'sha256'=>hash('sha256',implode("\n",$encoded))];
        }
        $orphans = [];
        foreach ($metadata['foreign_keys'] as $key) {
            ['TABLE_NAME'=>$table,'COLUMN_NAME'=>$column,'REFERENCED_TABLE_NAME'=>$parent,'REFERENCED_COLUMN_NAME'=>$ref] = $key;
            $orphans[$key['CONSTRAINT_NAME']] = (int)$db->query("SELECT COUNT(*) FROM `$table` c LEFT JOIN `$parent` p ON c.`$column`=p.`$ref`
                WHERE c.`$column` IS NOT NULL AND p.`$ref` IS NULL")->fetchColumn();
        }
        return [$metadata,$data,$orphans];
    }

    private function backup(): array
    {
        $log = [];
        try {
            $restorePort = (int)$this->cfg['RestorePort'];
            $restorePassword = $this->cfg['RestorePassword'];
            $tag = basename($this->dir);
            $datadir = $this->docker() ? "/var/lib/mysql/$tag-restore" : realpath($this->dir.'/restore-data');
            if (!$datadir || $restorePort < 1025 || in_array($restorePort,[3306,(int)$this->cfg['Port'],...$this->ports],true)
                || !preg_match('/^[a-f0-9]{32}$/D',$restorePassword)) throw new RuntimeException('Restore instance parameters could not be verified.');
            $dest = null;
            for($i=0;$i<12;$i++) {
                try { $dest=new PDO("mysql:host=127.0.0.1;port=$restorePort;charset=utf8mb4",'root',$restorePassword,[
                    PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_TIMEOUT=>1]); break; }
                catch (PDOException) { usleep(200000); }
            }
            $reported = $dest ? rtrim((string)$dest->query('SELECT @@datadir')->fetchColumn(), '/\\') : '';
            if (!$this->docker()) $reported = realpath($reported);
            if (!$dest || !$reported || strcasecmp($reported,$datadir)!==0
                || $dest->query("SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME='fitness_center'")->fetchColumn()!==false) {
                throw new RuntimeException('Restore datadir or empty target verification failed.');
            }
            $dump = $this->dir.'/nf-backup.sql';
            $sourceFlags = ['--no-defaults','--protocol=TCP','--host=127.0.0.1','--port='.$this->cfg['Port'],'--user=root'];
            $destFlags = ['--no-defaults','--protocol=TCP','--host=127.0.0.1','--port='.$restorePort,'--user=root'];
            $log[] = 'SOURCE fitness_center@127.0.0.1:' . $this->cfg['Port'] . ' | fresh temporary datadir verified';
            $log[] = 'DESTINATION fitness_center@127.0.0.1:' . $restorePort . ' | distinct temporary datadir verified, schema absent';
            if ($this->docker()) {
                $log[] = 'DUMP backend/jobs/backup-database.sh --once';
                $job = $this->runClient(['docker','exec',"$tag-source",'sh','-c',
                    'mkdir -p /backups && DB_HOST=127.0.0.1 DB_USER=root DB_NAME=fitness_center DB_PASS="$MARIADB_ROOT_PASSWORD" /bin/sh /opt/fitzone/backup-database.sh --once'],'');
                $log[] = 'BACKUP JOB exit=' . $job['exit'] . ' ' . $job['stdout'];
                if ($job['exit'] !== 0) throw new RuntimeException('Docker backup job failed: ' . $job['stderr']);
                $export = $this->runClient(['docker','exec',"$tag-source",'sh','-c','cat /backups/fitzone-*.sql'],'',output:$dump);
                $importArgs = ['docker','exec','-i',"$tag-restore",'sh','-c',
                    'MYSQL_PWD="$MARIADB_ROOT_PASSWORD" mariadb --protocol=TCP --host=127.0.0.1 --user=root --default-character-set=utf8mb4 fitness_center'];
            } else {
                $bin = $this->cfg['MysqlBin'];
                $log[] = 'DUMP mysqldump --single-transaction --quick --skip-lock-tables --no-tablespaces';
                $export = $this->runClient(["$bin/mysqldump.exe",...$sourceFlags,'--single-transaction','--quick','--skip-lock-tables','--no-tablespaces',
                    '--result-file='.$dump,'fitness_center'],$this->cfg['Password']);
                $importArgs = ["$bin/mysql.exe",...$destFlags,'--default-character-set=utf8mb4','fitness_center'];
            }
            $log[] = 'DUMP exit=' . $export['exit'] . ($export['stderr'] ? ' stderr=' . $export['stderr'] : '');
            if ($export['exit']!==0 || !is_file($dump) || filesize($dump)<1) throw new RuntimeException('No valid SQL dump was produced.');
            $log[] = 'DUMP bytes=' . filesize($dump) . ' SHA-256=' . hash_file('sha256',$dump);
            $dest->exec('CREATE DATABASE fitness_center CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
            $import = $this->runClient($importArgs,$restorePassword,$dump);
            $log[] = 'RESTORE exit=' . $import['exit'] . ($import['stderr'] ? ' stderr=' . $import['stderr'] : '');
            if ($import['exit']!==0) throw new RuntimeException('SQL restore rejected by MariaDB.');
            $dest->exec("USE fitness_center; SET time_zone='+00:00'");
            [$sourceMeta,$sourceData,$sourceOrphans] = $this->fingerprint($this->db);
            [$destMeta,$destData,$destOrphans] = $this->fingerprint($dest);
            $metadata = [];
            foreach ($sourceMeta as $field=>$rows) {
                $metadata[$field] = $rows === $destMeta[$field];
                $log[] = sprintf('STRUCTURE %s source=%d restored=%d match=%s',$field,count($rows),count($destMeta[$field]),$metadata[$field]?'yes':'no');
            }
            foreach ($sourceData as $name=>$info) {
                $to=$destData[$name]??[];
                $log[]=sprintf('DATA %s %s source=%d restored=%s sha256_match=%s',$name,$info['type'],$info['count'],(string)($to['count']??'missing'),
                    ($to['sha256']??null)===$info['sha256']?'yes':'no');
            }
            $log[] = 'FOREIGN KEY orphan check source=' . json_encode($sourceOrphans) . ' restored=' . json_encode($destOrphans);
            $pass=!in_array(false,$metadata,true) && $sourceData===$destData && $sourceOrphans===$destOrphans && array_sum($sourceOrphans)===0;
            return ['status'=>$pass?'Pass':'Fail','bytes'=>filesize($dump),'sha256'=>hash_file('sha256',$dump),
                'metadata'=>$metadata,'source_data'=>$sourceData,'restored_data'=>$destData,'foreign_keys'=>count($sourceOrphans),
                'source_orphans'=>array_sum($sourceOrphans),'restored_orphans'=>array_sum($destOrphans)];
        } catch (Throwable $error) {
            $log[] = 'Blocked: ' . $error->getMessage();
            return ['status'=>'Blocked','reason'=>$error->getMessage()];
        } finally {
            file_put_contents($this->out.'/NF-05-backup-restore.log',implode(PHP_EOL,$log).PHP_EOL);
        }
    }

    public function run(): void
    {
        $environment=$this->initialize();
        $performance=$this->performance();
        [$concurrency,$cross]=$this->concurrency();
        $security=$this->security();
        $backup=$this->backup();
        $evidence=['environment'=>$environment,'performance'=>$performance,'concurrency'=>$concurrency,'cross'=>$cross,'security'=>$security,'backup'=>$backup];
        $this->jsonFile('run-observations.json',$evidence);
        printf("PHP %s + MariaDB %s | isolated %s@%s:%d | %d HTTP processes | restore port %d\n",
            $environment['php'],$environment['mariadb'],$environment['db_name'],$environment['host'],$environment['db_port'],$environment['processes'],$environment['restore_port']);
        foreach ($performance['stats'] as $function=>$stats) echo 'NF-01 ' . $function . ': ' . json_encode($stats) . PHP_EOL;
        foreach ($concurrency as $round) echo 'NF-02 round ' . $round['round'] . ': ' . json_encode($round['counts']) . ' ' . $round['status'] . PHP_EOL;
        echo 'NF-03 ' . $cross['status'] . ' ' . json_encode($cross['counts']) . PHP_EOL;
        foreach ($security as $case) echo $case[0] . ' HTTP ' . $case[4] . ' DB ' . $case[8] . ' ' . $case[10] . PHP_EOL;
        echo 'NF-05 ' . $backup['status'] . PHP_EOL;
    }
}

try {
    [$db,$dir,$config] = verifiedDatabase($argv[1] ?? '');
    (new NfRun($db,$dir,$config))->run();
} catch (Throwable $error) {
    fwrite(STDERR,'BLOCKED run: ' . $error->getMessage() . PHP_EOL);
    exit(2);
}
