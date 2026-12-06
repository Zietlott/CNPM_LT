<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../backend/services/BookingService.php';

// Supply the descriptor of a fresh, disposable loopback MariaDB instance.
// This test neither reads .env nor calls the application's database factory.
$descriptor = isset($argv[1]) ? realpath($argv[1]) : false;
$dir = $descriptor === false ? '' : dirname($descriptor);
$temp = realpath(sys_get_temp_dir());
$expectedDataDir = realpath($dir . DIRECTORY_SEPARATOR . 'data');
if ($temp === false || $descriptor === false || $expectedDataDir === false
    || strcasecmp(dirname($dir), $temp) !== 0
    || !preg_match('/^fitzone-unit-[a-f0-9]{32}$/D', basename($dir))
    || basename($descriptor) !== 'connection.json'
    || !in_array('mysql', PDO::getAvailableDrivers(), true)) {
    fwrite(STDERR, "Blocked: a disposable fitzone-unit MariaDB descriptor and pdo_mysql are required.\n");
    exit(2);
}

$config = json_decode(file_get_contents($descriptor), true, flags: JSON_THROW_ON_ERROR);
$port = filter_var($config['Port'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 49152, 'max_range' => 65535]]);
$password = $config['Password'] ?? '';
if ($port === false || !is_string($password) || !preg_match('/^[a-f0-9]{32}$/D', $password)) {
    fwrite(STDERR, "Blocked: invalid disposable MariaDB port or credential.\n");
    exit(2);
}

$assertions = 0;
$failures = 0;
$check = static function (string $label, mixed $expected, mixed $actual) use (&$assertions, &$failures): void {
    $assertions++;
    $equal = $expected === $actual;
    $failures += (int) !$equal;
    printf("%s %s | expected=%s | actual=%s\n", $equal ? 'PASS' : 'FAIL', $label, json_encode($expected), json_encode($actual));
};

try {
    $db = new PDO("mysql:host=127.0.0.1;port=$port;charset=utf8mb4", 'root', $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $dataDir = realpath((string) $db->query('SELECT @@datadir')->fetchColumn());
    if ($dataDir === false || strcasecmp($dataDir, $expectedDataDir) !== 0
        || $db->query("SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = 'fitness_center'")->fetchColumn() !== false) {
        fwrite(STDERR, "Blocked: MariaDB data directory does not match the disposable instance, or the schema already exists.\n");
        exit(2);
    }

    printf("Isolated SQL runtime: PHP %s | %s | fresh temporary data directory verified\n",
        PHP_VERSION, $db->query('SELECT VERSION()')->fetchColumn());
    $db->exec(file_get_contents(__DIR__ . '/../database/schema.sql'));
    $db->exec("INSERT INTO users (id, email, password_hash, full_name, role) VALUES
        (7, 'unit-member@example.test', 'unused-fixture', 'Unit Member', 'Member'),
        (3, NULL, 'unused-fixture', 'Unit PT', 'PT')");
    $db->exec("INSERT INTO pt_profiles (user_id, specialty, hourly_rate, approval_status) VALUES (3, 'Test', 123456.78, 'Approved')");
    $db->exec("INSERT INTO membership_plans (id, name, price, duration_days) VALUES (1, 'Unit Plan', 500000, 30)");
    $db->exec("INSERT INTO memberships (id, member_id, plan_id, plan_name_snapshot, price_snapshot, duration_days_snapshot, start_date, end_date, status)
        VALUES (5, 7, 1, 'Unit Plan', 500000, 30, '2032-06-01', '2032-06-30', 'Active')");
    $db->exec("INSERT INTO schedules (id, pt_id, start_at, end_at) VALUES (9, 3, '2032-06-15 02:00:00', '2032-06-15 02:45:00')");

    // Freeze the SQL session clock and separately freeze the injected PHP clock.
    $now = (new DateTimeImmutable('2032-06-13 02:00:00', new DateTimeZone('UTC')))->getTimestamp();
    $db->exec('SET timestamp = ' . $now);
    $service = new BookingService($db, static fn (): int => $now);
    $id = $service->createBooking(7, 9, '', '2032-06-15T09:00', '2032-06-15T09:45');
    $read = $db->prepare('SELECT b.duration_minutes, b.fee_snapshot, b.hold_expires_at, b.status AS booking_status,
        p.amount, p.status AS payment_status FROM bookings b JOIN payments p ON p.booking_id = b.id WHERE b.id = ?');
    $readBooking = static function (int $id) use ($read): array {
        $read->execute([$id]);
        $row = $read->fetch();
        $read->closeCursor();
        return $row;
    };

    $record = $readBooking($id);
    $check('SQL-01 duration in persisted Booking', 45, (int) $record['duration_minutes']);
    $check('SQL-01 Booking snapshot and Pending Payment amount', ['92592.59', '92592.59', 'Pending'],
        [$record['fee_snapshot'], $record['amount'], $record['payment_status']]);
    $db->exec('UPDATE pt_profiles SET hourly_rate = 150000 WHERE user_id = 3');
    $check('SQL-01 snapshot survives PT rate change', '92592.59', $readBooking($id)['fee_snapshot']);

    $check('SQL-02 hold expires at creation plus 15 minutes', '2032-06-13 02:15:00', $record['hold_expires_at']);
    $db->exec('SET timestamp = ' . ($now + 899));
    $service->expireHolds();
    $record = $readBooking($id);
    $check('SQL-02 after 899 seconds', ['AwaitingPayment', 'Pending'], [$record['booking_status'], $record['payment_status']]);
    $db->exec('SET timestamp = ' . ($now + 900));
    $service->expireHolds();
    $record = $readBooking($id);
    $check('SQL-02 after 900 seconds', ['Expired', 'Failed'], [$record['booking_status'], $record['payment_status']]);

    $paymentError = null;
    try {
        $service->settleDemoPayment(7, $id, true);
    } catch (BookingException $error) {
        $paymentError = $error->errorCode;
    }
    $check('SQL-02 expired hold rejects demo payment', 'BOOKING_PAYMENT_UNAVAILABLE', $paymentError);

    $feeCases = json_decode(file_get_contents(__DIR__ . '/fixtures/booking_fees.json'), true, flags: JSON_THROW_ON_ERROR);
    $updateRate = $db->prepare('UPDATE pt_profiles SET hourly_rate = ? WHERE user_id = 3');
    $updateWindow = $db->prepare('UPDATE schedules SET end_at = ? WHERE id = 9');
    foreach ($feeCases as $index => ['minutes' => $minutes, 'hourly_rate' => $rate, 'expected_fee' => $fee]) {
        // Expire the preceding hold so each case can use the same PT and window.
        $db->exec('SET timestamp = ' . ($now + ($index + 2) * 900));
        $updateRate->execute([$rate]);
        $updateWindow->execute(['2032-06-15 ' . gmdate('H:i:s', 2 * 3600 + $minutes * 60)]);
        $slots = $service->getAvailableSlots(3, '2032-06-15', 7);
        $start = '2032-06-15T09:00';
        $end = '2032-06-15T' . gmdate('H:i', 9 * 3600 + $minutes * 60);
        $record = $readBooking($service->createBooking(7, 9, '', $start, $end));

        $label = sprintf('SQL-03 %d minutes at %s (duration, quote, snapshot, Payment amount and status)', $minutes, $rate ?? 'NULL');
        $check($label, [$minutes, $fee, $fee, $fee, 'Pending'], [
            (int) $record['duration_minutes'], number_format($slots[0]['quoted_fee'], 2, '.', ''),
            $record['fee_snapshot'], $record['amount'], $record['payment_status'],
        ]);
    }
} catch (Throwable $error) {
    fwrite(STDERR, 'SQL runtime failure: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}

printf("Booking SQL summary: assertions=%d pass=%d fail=%d\n", $assertions, $assertions - $failures, $failures);
exit($failures === 0 ? 0 : 1);
