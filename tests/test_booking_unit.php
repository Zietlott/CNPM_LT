<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../backend/services/BookingService.php';

final class BookingUnitStatement extends PDOStatement
{
    public function __construct(private Closure $onExecute, private array $rows)
    {
    }

    public function execute(?array $params = null): bool
    {
        ($this->onExecute)($params ?? []);
        return true;
    }

    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        return $this->rows[0] ?? false;
    }

    public function fetchColumn(int $column = 0): mixed
    {
        return $this->rows[0][$column] ?? false;
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return $this->rows;
    }
}

final class BookingUnitPdo extends PDO
{
    public array $transactions = [];
    public array $writes = [];
    public array $maintenanceQueries = [];
    private array $expectedStatements = [];
    private bool $transactionActive = false;

    public function __construct()
    {
        // No PDO connection. Every supported operation is handled by this double.
    }

    public function expect(string $sqlFragment, array $rows = [], ?array $params = null): void
    {
        $this->expectedStatements[] = [$sqlFragment, $rows, $params];
    }

    public function remainingStatements(): array
    {
        return array_column($this->expectedStatements, 0);
    }

    public function prepare(string $query, array $options = []): PDOStatement
    {
        $sql = preg_replace('/\s+/', ' ', trim($query));
        $expected = array_shift($this->expectedStatements);
        if ($expected === null || !str_contains($sql, $expected[0])) {
            throw new LogicException('Expected ' . ($expected[0] ?? 'no statement') . ', received ' . $sql);
        }
        [, $rows, $expectedParams] = $expected;
        return new BookingUnitStatement(function (array $params) use ($sql, $expectedParams): void {
            if ($expectedParams !== null && $params !== $expectedParams) {
                throw new LogicException('Unexpected parameters for ' . $sql . ': ' . json_encode($params));
            }
            if (preg_match('/^(?:INSERT|UPDATE|DELETE)\b/i', $sql)) {
                $this->writes[] = ['sql' => $sql, 'params' => $params];
            }
        }, $rows);
    }

    public function exec(string $statement): int
    {
        $this->maintenanceQueries[] = preg_replace('/\s+/', ' ', trim($statement));
        return 0;
    }

    public function lastInsertId(?string $name = null): string
    {
        return '41';
    }

    public function beginTransaction(): bool
    {
        $this->transactionActive = true;
        $this->transactions[] = 'begin';
        return true;
    }

    public function inTransaction(): bool
    {
        return $this->transactionActive;
    }

    public function commit(): bool
    {
        $this->transactionActive = false;
        $this->transactions[] = 'commit';
        return true;
    }

    public function rollBack(): bool
    {
        $this->transactionActive = false;
        $this->transactions[] = 'rollback';
        return true;
    }
}

final class BookingUnitTests
{
    private const DAY = '2032-06-15';
    private const START = '2032-06-15T09:00';
    private int $assertions = 0;
    private int $passed = 0;
    private int $failed = 0;

    public function run(): int
    {
        $this->testBookingDuration();
        $this->testBookingLeadTime();
        $this->testBookingFees();
        $this->testBookingHold();
        $this->testBookingCancellation();
        printf("Booking unit summary: methods=5 cases=%d assertions=%d pass=%d fail=%d\n",
            $this->passed + $this->failed, $this->assertions, $this->passed, $this->failed);
        return $this->failed === 0 ? 0 : 1;
    }

    private function testBookingDuration(): void
    {
        foreach ([
            '29 minutes' => ['09:00', '09:29', false],
            '30 minutes' => ['09:00', '09:30', true],
            '180 minutes' => ['09:00', '12:00', true],
            '181 minutes' => ['09:00', '12:01', false],
            '40 minutes, invalid step' => ['09:00', '09:40', false],
            '30 minutes, unaligned start' => ['09:05', '09:35', false],
        ] as $label => [$start, $end, $allowed]) {
            $this->runCase('UT-01', $label, function () use ($start, $end, $allowed): void {
                // Arrange
                [$service, $db] = $this->arrangeBooking($allowed);

                // Act
                [$bookingId, $error] = $this->attempt(
                    fn () => $service->createBooking(7, 9, '', self::DAY . 'T' . $start, self::DAY . 'T' . $end)
                );

                // Assert
                $this->same($allowed ? null : ['INVALID_BOOKING_DURATION', 422], $error);
                $this->same($allowed ? 41 : null, $bookingId);
                $this->same($allowed ? ['begin', 'commit'] : ['begin', 'rollback'], $db->transactions);
                $this->same($allowed ? 3 : 0, count($db->writes));
                $this->same([], $db->remainingStatements());
            });
        }
    }

    private function testBookingLeadTime(): void
    {
        foreach ([86399, 86400, 86401] as $seconds) {
            $this->runCase('UT-02', "$seconds seconds before start", function () use ($seconds): void {
                // Arrange
                $allowed = $seconds >= 86400;
                [$service, $db] = $this->arrangeBooking($allowed, $seconds);

                // Act
                [$bookingId, $error] = $this->attempt(
                    fn () => $service->createBooking(7, 9, '', self::START, self::DAY . 'T09:30')
                );

                // Assert
                $this->same($allowed ? null : ['BOOKING_SLOT_UNAVAILABLE', 409], $error);
                $this->same($allowed ? 41 : null, $bookingId);
                $this->same($allowed ? ['begin', 'commit'] : ['begin', 'rollback'], $db->transactions);
                $this->same($allowed ? 3 : 0, count($db->writes));
                $this->same([], $db->remainingStatements());
            });
        }
    }

    private function testBookingFees(): void
    {
        $feeCases = json_decode(file_get_contents(__DIR__ . '/fixtures/booking_fees.json'), true, flags: JSON_THROW_ON_ERROR);
        foreach ($feeCases as ['minutes' => $minutes, 'hourly_rate' => $rate, 'expected_fee' => $fee]) {
            $label = sprintf('%d minutes at %s -> %s', $minutes, $rate ?? 'NULL', $fee);
            $this->runCase('UT-03', $label, function () use ($minutes, $rate, $fee): void {
                // Arrange
                $end = gmdate('H:i:s', 9 * 3600 + $minutes * 60);
                $db = new BookingUnitPdo();
                $db->expect('SELECT s.schedule_id, s.work_date, s.start_time, s.end_time, p.hourly_rate',
                    [['schedule_id' => 9, 'work_date' => self::DAY, 'start_time' => '09:00:00',
                        'end_time' => $end, 'hourly_rate' => $rate]], [3, self::DAY]);
                $db->expect('SELECT TIME(start_at + INTERVAL 7 HOUR)', [], [3, 7, self::DAY]);
                $db->expect('SELECT start_time, end_time FROM trainer_leaves', [], [3, self::DAY]);
                $service = $this->service($db);

                // Act
                $slots = $service->getAvailableSlots(3, self::DAY, 7);

                // Assert
                $this->same([(float) $fee], array_column($slots, 'quoted_fee'));
                $this->same([], $db->remainingStatements());
            });
        }
        $this->runCase('UT-03', 'server SQL and Payment snapshot binding', function (): void {
            // Arrange
            [$service, $db] = $this->arrangeBooking(true);

            // Act
            $bookingId = $service->createBooking(7, 9, 'Fee fixture', self::START, self::DAY . 'T09:45');

            // Assert
            $this->same(41, $bookingId);
            $this->contains('duration_minutes, fee_snapshot, hold_expires_at', $db->writes[0]['sql']);
            $this->contains('ROUND(COALESCE(p.hourly_rate, 0) * TIMESTAMPDIFF(MINUTE, slot.start_at, slot.end_at) / 60, 2)', $db->writes[0]['sql']);
            $this->same(['member_id' => 7, 'schedule_id' => 9, 'membership_id' => 5,
                'start_at' => self::DAY . ' 02:00:00', 'end_at' => self::DAY . ' 02:45:00',
                'note' => 'Fee fixture'], $db->writes[0]['params']);
            $this->contains('SELECT id, member_id, fee_snapshot FROM bookings', $db->writes[1]['sql']);
            $this->same([41], $db->writes[1]['params']);
        });
    }

    private function testBookingHold(): void
    {
        $this->runCase('UT-04', '15-minute creation and inclusive expiry SQL', function (): void {
            // Arrange
            [$service, $db] = $this->arrangeBooking(true);

            // Act
            $service->createBooking(7, 9, '', self::START, self::DAY . 'T09:30');

            // Assert
            $this->contains('UTC_TIMESTAMP() + INTERVAL 15 MINUTE', $db->writes[0]['sql']);
            $this->contains("'AwaitingPayment'", $db->writes[0]['sql']);
            $this->same(1, count($db->maintenanceQueries));
            $this->contains("SET b.status = 'Expired', p.status = 'Failed'", $db->maintenanceQueries[0]);
            $this->contains("b.status = 'AwaitingPayment' AND b.hold_expires_at <= UTC_TIMESTAMP()", $db->maintenanceQueries[0]);
        });
        $this->runCase('UT-04', 'inactive hold rejects demo payment', function (): void {
            // Arrange
            $db = new BookingUnitPdo();
            $db->expect('hold_expires_at > UTC_TIMESTAMP() AS hold_active',
                [['status' => 'AwaitingPayment', 'member_id' => 7, 'hold_active' => 0]], [41, 7]);
            $service = $this->service($db);

            // Act
            [, $error] = $this->attempt(fn () => $service->settleDemoPayment(7, 41, true));

            // Assert
            $this->same(['BOOKING_PAYMENT_UNAVAILABLE', 409], $error);
            $this->same([], $db->writes);
            $this->same(['begin', 'rollback'], $db->transactions);
            $this->same([], $db->remainingStatements());
        });
    }

    private function testBookingCancellation(): void
    {
        foreach ([
            ['pending', 86399, 'BOOKING_CANCELLATION_DEADLINE_PASSED'],
            ['pending', 86400, null],
            ['confirmed', 86399, 'BOOKING_CANCELLATION_DEADLINE_PASSED'],
            ['confirmed', 86400, null],
            ['confirmed', 86401, null],
            ['awaitingpayment', 60, null],
            ['completed', 86401, 'BOOKING_STATE_INVALID'],
            ['cancelled', 86401, 'BOOKING_STATE_INVALID'],
            ['expired', 86401, 'BOOKING_STATE_INVALID'],
        ] as [$status, $seconds, $expectedError]) {
            $this->runCase('UT-05', "$status, $seconds seconds before start", function () use ($status, $seconds, $expectedError): void {
                // Arrange
                $db = new BookingUnitPdo();
                $db->expect('AS seconds_until_start', [[
                    'status' => $status, 'seconds_until_start' => $seconds, 'trainer_id' => 3,
                    'trainer_name' => 'Test PT', 'start_time' => '09:00:00', 'work_date' => self::DAY,
                ]], ['booking_id' => 41, 'member_id' => 7]);
                if ($expectedError === null) {
                    $db->expect("UPDATE bookings SET status = 'cancelled'", [], ['cancel_reason' => 'Test cancel', 'booking_id' => 41]);
                    $db->expect("UPDATE payments SET status = 'Failed'", [], [41]);
                    $db->expect('INSERT INTO refunds', [], ['Test cancel', 41]);
                    $db->expect("UPDATE booking_change_requests SET status = 'Withdrawn'");
                    $db->expect('INSERT INTO audit_logs');
                    $db->expect('INSERT INTO notifications');
                    $db->expect('SELECT member_id FROM personal_trainer');
                }
                $service = $this->service($db);

                // Act
                [, $error] = $this->attempt(fn () => $service->cancelBooking(7, 41, 'Test cancel'));

                // Assert
                $this->same($expectedError === null ? null : [$expectedError, 409], $error);
                $this->same($expectedError === null ? ['begin', 'commit'] : ['begin', 'rollback'], $db->transactions);
                $this->same($expectedError === null ? 6 : 0, count($db->writes));
                $this->same([], $db->remainingStatements());
            });
        }
    }

    private function arrangeBooking(bool $passesValidation, int $secondsBeforeStart = 172800): array
    {
        $db = new BookingUnitPdo();
        $db->expect('SELECT member_id FROM member', [['member_id' => 7]], ['member_id' => 7]);
        $db->expect('SELECT trainer_id FROM trainer_schedule', [[3]], ['schedule_id' => 9]);
        $db->expect('SELECT id FROM users WHERE id = ? FOR UPDATE', [[3]], [3]);
        $db->expect('SELECT trainer_id FROM personal_trainer', [['trainer_id' => 3]], ['trainer_id' => 3]);
        $db->expect('SELECT schedule_id, trainer_id, work_date, start_time, end_time', [[
            'schedule_id' => 9, 'trainer_id' => 3, 'work_date' => self::DAY,
            'start_time' => '08:00:00', 'end_time' => '13:00:00',
        ]], ['schedule_id' => 9, 'trainer_id' => 3]);
        if ($passesValidation) {
            $db->expect('SELECT id FROM trainer_leaves');
            $db->expect('SELECT membership_id FROM membership', [[5]]);
            $db->expect('AND start_at < :end_at AND end_at > :start_at');
            $db->expect('SELECT id FROM bookings WHERE member_id = ? AND start_at > UTC_TIMESTAMP()');
            $db->expect('INSERT INTO bookings');
            $db->expect('INSERT INTO payments', [], [41]);
            $db->expect('INSERT INTO audit_logs');
        }
        return [$this->service($db, $secondsBeforeStart), $db];
    }

    private function service(BookingUnitPdo $db, int $secondsBeforeStart = 172800): BookingService
    {
        $start = new DateTimeImmutable(self::START, new DateTimeZone('Asia/Ho_Chi_Minh'));
        $now = $start->getTimestamp() - $secondsBeforeStart;
        return new BookingService($db, static fn (): int => $now);
    }

    private function attempt(Closure $action): array
    {
        try {
            return [$action(), null];
        } catch (BookingException $error) {
            return [null, [$error->errorCode, $error->httpStatus]];
        }
    }

    private function runCase(string $group, string $label, Closure $test): void
    {
        $before = $this->assertions;
        try {
            $test();
            $this->passed++;
            printf("PASS %s | %s | assertions=%d\n", $group, $label, $this->assertions - $before);
        } catch (Throwable $error) {
            $this->failed++;
            printf("FAIL %s | %s | assertions=%d | %s\n", $group, $label, $this->assertions - $before, $error->getMessage());
        }
    }

    private function same(mixed $expected, mixed $actual): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            throw new RuntimeException('Expected ' . var_export($expected, true) . ', received ' . var_export($actual, true));
        }
    }

    private function contains(string $expected, string $actual): void
    {
        $this->assertions++;
        if (!str_contains($actual, $expected)) {
            throw new RuntimeException('Expected SQL to contain ' . $expected . ', received ' . $actual);
        }
    }
}

exit((new BookingUnitTests())->run());
