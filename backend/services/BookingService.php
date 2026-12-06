<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/NotificationService.php';

class BookingException extends RuntimeException
{
    public int $httpStatus;
    public string $errorCode;

    public function __construct(
        string $message,
        string $errorCode,
        int $httpStatus
    ) {
        parent::__construct($message);
        $this->errorCode = $errorCode;
        $this->httpStatus = $httpStatus;
    }
}

class BookingService
{
    private const MIN_BOOKING_DURATION_MINUTES = 30;
    private const MAX_BOOKING_DURATION_MINUTES = 180;
    private const MEMBER_CANCELLATION_LIMIT_HOURS = 24;

    private PDO $db;
    private Closure $clock;

    public function __construct(?PDO $db = null, ?Closure $clock = null)
    {
        $this->db = $db ?? getDBConnection();
        $this->clock = $clock ?? time(...);
    }

    public function getAvailableTrainers(): array
    {
        return $this->db->query(
            "SELECT DISTINCT t.trainer_id, t.full_name, t.specialty
             FROM personal_trainer t
             JOIN schedules s ON s.pt_id = t.trainer_id
             WHERE t.is_active = 1 AND s.status = 'Open'
               AND s.end_at >= UTC_TIMESTAMP() + INTERVAL 1470 MINUTE
             ORDER BY t.full_name"
        )->fetchAll();
    }

    public function getAvailableSlots(int $trainerId, string $workDate, ?int $memberId = null): array
    {
        $this->expireHolds();
        if ($trainerId <= 0 || !$this->isValidDate($workDate)) {
            throw $this->invalidBookingData('Huấn luyện viên hoặc ngày tập không hợp lệ.');
        }
        return $this->availableSlotsForDay($trainerId, $workDate, $memberId);
    }

    public function getMonthlyAvailability(int $trainerId, string $month, int $memberId): array
    {
        $firstDay = $month . '-01';
        if ($trainerId <= 0 || !$this->isValidDate($firstDay)) {
            throw $this->invalidBookingData('Huấn luyện viên hoặc tháng không hợp lệ.');
        }

        $profile = $this->db->prepare(
            'SELECT trainer_id, full_name, specialty FROM personal_trainer WHERE trainer_id = ? AND is_active = 1'
        );
        $profile->execute([$trainerId]);
        $trainer = $profile->fetch();
        if (!$trainer) {
            throw new BookingException('Huấn luyện viên không còn nhận lịch.', 'TRAINER_NOT_AVAILABLE', 404);
        }

        $this->expireHolds();
        $lastDay = (new DateTimeImmutable($firstDay))->format('Y-m-t');
        $days = $this->db->prepare(
            "SELECT DISTINCT work_date FROM trainer_schedule
             WHERE trainer_id = ? AND status = 'available'
               AND work_date BETWEEN GREATEST(?, DATE(UTC_TIMESTAMP() + INTERVAL 7 HOUR)) AND ?
             ORDER BY work_date"
        );
        $days->execute([$trainerId, $firstDay, $lastDay]);
        $availability = [];
        foreach ($days->fetchAll(PDO::FETCH_COLUMN) as $day) {
            $slots = $this->availableSlotsForDay($trainerId, $day, $memberId);
            if ($slots) $availability[$day] = $slots;
        }
        return ['trainer' => $trainer, 'days' => (object) $availability];
    }

    private function availableSlotsForDay(int $trainerId, string $workDate, ?int $memberId): array
    {
        $windows = $this->db->prepare(
            "SELECT s.schedule_id, s.work_date, s.start_time, s.end_time, p.hourly_rate
             FROM trainer_schedule s
             JOIN personal_trainer t ON t.trainer_id = s.trainer_id
             JOIN pt_profiles p ON p.user_id = s.trainer_id
             WHERE s.trainer_id = ? AND s.work_date = ?
               AND s.status = 'available' AND t.is_active = 1
             ORDER BY s.start_time"
        );
        $windows->execute([$trainerId, $workDate]);
        $busy = $this->db->prepare(
            "SELECT TIME(start_at + INTERVAL 7 HOUR) AS start_time,
                    TIME(end_at + INTERVAL 7 HOUR) AS end_time
             FROM bookings
             WHERE (pt_id = ? OR member_id = ?) AND status IN ('AwaitingPayment', 'Pending', 'Confirmed')
               AND DATE(start_at + INTERVAL 7 HOUR) = ?
             ORDER BY start_at"
        );
        $busy->execute([$trainerId, $memberId, $workDate]);
        $occupied = $busy->fetchAll();
        $leaves = $this->db->prepare('SELECT start_time, end_time FROM trainer_leaves WHERE pt_id = ? AND leave_date = ?');
        $leaves->execute([$trainerId, $workDate]);
        foreach ($leaves->fetchAll() as $leave) {
            if ($leave['start_time'] === null || $leave['end_time'] === null) return [];
            $occupied[] = $leave;
        }
        usort($occupied, static fn(array $a, array $b): int => strcmp($a['start_time'], $b['start_time']));
        $day = new DateTimeImmutable($workDate, new DateTimeZone('Asia/Ho_Chi_Minh'));
        $lead = ($this->clock)() + self::MEMBER_CANCELLATION_LIMIT_HOURS * 3600 - $day->getTimestamp();
        $firstStart = max(0, (int) ceil($lead / 900) * 900);

        $slots = [];
        foreach ($windows->fetchAll() as $window) {
            $start = max($firstStart, (int) ceil($this->timeOfDaySeconds($window['start_time']) / 900) * 900);
            $end = intdiv($this->timeOfDaySeconds($window['end_time']), 900) * 900;
            foreach ($occupied as $booking) {
                $busyStart = $this->timeOfDaySeconds($booking['start_time']);
                $busyEnd = $this->timeOfDaySeconds($booking['end_time']);
                if ($busyEnd <= $start) {
                    continue;
                }
                if ($busyStart >= $end) {
                    break;
                }
                $this->appendAvailableRange($slots, $window, $start, intdiv($busyStart, 900) * 900);
                $start = (int) ceil($busyEnd / 900) * 900;
            }
            $this->appendAvailableRange($slots, $window, $start, $end);
        }
        return $slots;
    }

    private function timeOfDaySeconds(string $time): int
    {
        [$hour, $minute, $second] = array_map('intval', explode(':', $time));
        return $hour * 3600 + $minute * 60 + $second;
    }

    private function appendAvailableRange(array &$slots, array $schedule, int $start, int $end): void
    {
        $duration = intdiv($end - $start, 60);
        if ($duration < self::MIN_BOOKING_DURATION_MINUTES) {
            return;
        }
        $schedule['start_time'] = gmdate('H:i:s', $start);
        $schedule['end_time'] = gmdate('H:i:s', $end);
        [$whole, $fraction] = array_pad(explode('.', (string) ($schedule['hourly_rate'] ?? '0'), 2), 2, '');
        $hourlyRateMinor = (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
        // The rate is nonnegative. Add half the divisor to round half-up in hundredths of VND.
        $feeMinor = intdiv($hourlyRateMinor * $duration + 30, 60);
        $schedule['quoted_fee'] = $feeMinor / 100.0;
        $slots[] = $schedule;
    }

    public function getMemberBookings(int $memberId): array
    {
        $this->expireHolds();
        $sql = "SELECT
                    b.booking_id,
                    b.status,
                    b.note,
                    b.cancel_reason,
                    b.created_at,
                    stored.fee_snapshot,
                    stored.duration_minutes,
                    stored.hold_expires_at,
                    t.trainer_id,
                    t.full_name AS trainer_name,
                    t.specialty,
                    DATE(stored.start_at + INTERVAL 7 HOUR) AS work_date,
                    TIME(stored.start_at + INTERVAL 7 HOUR) AS start_time,
                    TIME(stored.end_at + INTERVAL 7 HOUR) AS end_time,
                    cr.request_id AS pending_change_request_id,
                    cr.reason AS pending_change_request_reason,
                    CASE
                        WHEN b.status IN ('pending', 'confirmed')
                         AND TIMESTAMPDIFF(
                             SECOND,
                             (UTC_TIMESTAMP() + INTERVAL 7 HOUR),
                             TIMESTAMP(DATE(stored.start_at + INTERVAL 7 HOUR), TIME(stored.start_at + INTERVAL 7 HOUR))
                         ) >= :change_seconds
                        THEN 1
                        ELSE 0
                    END AS can_request_change,
                    CASE
                        WHEN b.status = 'awaitingpayment' THEN 1
                        WHEN b.status IN ('pending', 'confirmed')
                         AND TIMESTAMPDIFF(
                             SECOND,
                             (UTC_TIMESTAMP() + INTERVAL 7 HOUR),
                             TIMESTAMP(DATE(stored.start_at + INTERVAL 7 HOUR), TIME(stored.start_at + INTERVAL 7 HOUR))
                         ) >= :cancellation_seconds
                        THEN 1
                        ELSE 0
                    END AS can_cancel
                FROM booking b
                INNER JOIN bookings stored ON stored.id = b.booking_id
                INNER JOIN trainer_schedule s
                    ON s.schedule_id = b.schedule_id
                INNER JOIN personal_trainer t
                    ON t.trainer_id = s.trainer_id
                LEFT JOIN booking_change_request cr
                    ON cr.booking_id = b.booking_id
                   AND cr.status = 'pending'
                WHERE b.member_id = :member_id
                ORDER BY
                    (DATE(stored.start_at + INTERVAL 7 HOUR) >= CURRENT_DATE) DESC,
                    DATE(stored.start_at + INTERVAL 7 HOUR) ASC,
                    TIME(stored.start_at + INTERVAL 7 HOUR) ASC,
                    b.booking_id DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            'change_seconds' => self::MEMBER_CANCELLATION_LIMIT_HOURS * 3600,
            'cancellation_seconds' => self::MEMBER_CANCELLATION_LIMIT_HOURS * 3600,
            'member_id' => $memberId
        ]);

        return $this->attachChangeHistory($stmt->fetchAll(), 'member_id', $memberId);
    }

    public function getTrainerBookings(int $memberId): array
    {
        $trainerId = $this->getTrainerIdForAccount($memberId);
        $stmt = $this->db->prepare(
            "SELECT
                b.booking_id,
                b.member_id,
                m.full_name AS member_name,
                m.email AS member_email,
                m.phone AS member_phone,
                stored.duration_minutes,
                stored.fee_snapshot,
                b.status,
                b.note,
                b.cancel_reason,
                b.created_at,
                s.schedule_id,
                DATE(stored.start_at + INTERVAL 7 HOUR) AS work_date,
                TIME(stored.start_at + INTERVAL 7 HOUR) AS start_time,
                TIME(stored.end_at + INTERVAL 7 HOUR) AS end_time,
                (b.status = 'confirmed' AND stored.end_at <= UTC_TIMESTAMP()) AS can_complete,
                (b.status = 'confirmed' AND stored.start_at > UTC_TIMESTAMP()) AS can_cancel,
                cr.request_id AS pending_change_request_id,
                cr.reason AS change_request_reason,
                cr.requested_schedule_id,
                DATE(proposed.new_start_at + INTERVAL 7 HOUR) AS requested_work_date,
                TIME(proposed.new_start_at + INTERVAL 7 HOUR) AS requested_start_time,
                TIME(proposed.new_end_at + INTERVAL 7 HOUR) AS requested_end_time
             FROM booking b
             INNER JOIN bookings stored ON stored.id = b.booking_id
             INNER JOIN member m ON m.member_id = b.member_id
             INNER JOIN trainer_schedule s ON s.schedule_id = b.schedule_id
             LEFT JOIN booking_change_request cr
                ON cr.booking_id = b.booking_id
               AND cr.status = 'pending'
             LEFT JOIN booking_change_requests proposed ON proposed.id = cr.request_id
             WHERE s.trainer_id = :trainer_id
               AND b.status NOT IN ('awaitingpayment', 'expired')
             ORDER BY
                (DATE(stored.start_at + INTERVAL 7 HOUR) >= CURRENT_DATE) DESC,
                DATE(stored.start_at + INTERVAL 7 HOUR) ASC,
                TIME(stored.start_at + INTERVAL 7 HOUR) ASC,
                b.booking_id DESC"
        );
        $stmt->execute(['trainer_id' => $trainerId]);

        return $this->attachChangeHistory($stmt->fetchAll(), 'pt_id', $trainerId);
    }

    private function attachChangeHistory(array $bookings, string $ownerColumn, int $ownerId): array
    {
        if ($bookings === []) {
            return [];
        }
        $ownerColumn = $ownerColumn === 'pt_id' ? 'pt_id' : 'member_id';
        $query = $this->db->prepare(
            "SELECT r.booking_id, r.id AS request_id, LOWER(r.status) AS status, r.reason,
                    r.reject_reason AS decision_reason,
                    DATE(r.new_start_at + INTERVAL 7 HOUR) AS work_date,
                    TIME(r.new_start_at + INTERVAL 7 HOUR) AS start_time,
                    TIME(r.new_end_at + INTERVAL 7 HOUR) AS end_time
             FROM booking_change_requests r
             JOIN bookings b ON b.id = r.booking_id
             WHERE b.$ownerColumn = ? AND r.status <> 'Pending'
             ORDER BY r.id DESC"
        );
        $query->execute([$ownerId]);
        $history = [];
        foreach ($query->fetchAll() as $request) {
            $history[$request['booking_id']][] = $request;
        }
        foreach ($bookings as &$booking) {
            $booking['change_history'] = $history[$booking['booking_id']] ?? [];
        }
        unset($booking);
        return $bookings;
    }

    public function getAdminBookings(?string $status = null): array
    {
        if (
            $status !== null
            && !in_array($status, ['awaitingpayment', 'pending', 'confirmed', 'rejected', 'cancelled', 'completed', 'expired'], true)
        ) {
            throw new BookingException(
                'Trạng thái booking không hợp lệ.',
                'INVALID_BOOKING_DATA',
                422
            );
        }

        $sql = "SELECT
                    b.booking_id,
                    b.member_id,
                    m.full_name AS member_name,
                    m.email AS member_email,
                m.phone AS member_phone,
                stored.duration_minutes,
                stored.fee_snapshot,
                    b.status,
                    b.note,
                    b.cancel_reason,
                    b.created_at,
                    t.trainer_id,
                    t.full_name AS trainer_name,
                    payment.id AS payment_id,
                    payment.status AS payment_status,
                    payment.amount AS payment_amount,
                    (stored.hold_expires_at > UTC_TIMESTAMP()) AS hold_active,
                    s.schedule_id,
                    DATE(stored.start_at + INTERVAL 7 HOUR) AS work_date,
                    TIME(stored.start_at + INTERVAL 7 HOUR) AS start_time,
                    TIME(stored.end_at + INTERVAL 7 HOUR) AS end_time,
                    cr.request_id AS pending_change_request_id,
                    cr.reason AS change_request_reason,
                    DATE(proposed.new_start_at + INTERVAL 7 HOUR) AS requested_work_date,
                    TIME(proposed.new_start_at + INTERVAL 7 HOUR) AS requested_start_time,
                    TIME(proposed.new_end_at + INTERVAL 7 HOUR) AS requested_end_time
                FROM booking b
                INNER JOIN bookings stored ON stored.id = b.booking_id
                INNER JOIN member m ON m.member_id = b.member_id
                INNER JOIN trainer_schedule s ON s.schedule_id = b.schedule_id
                INNER JOIN personal_trainer t ON t.trainer_id = s.trainer_id
                LEFT JOIN payments payment ON payment.id = (
                    SELECT MAX(p.id) FROM payments p WHERE p.booking_id = b.booking_id
                )
                LEFT JOIN booking_change_request cr
                    ON cr.booking_id = b.booking_id
                   AND cr.status = 'pending'
                LEFT JOIN booking_change_requests proposed ON proposed.id = cr.request_id";

        if ($status !== null) {
            $sql .= ' WHERE b.status = :status';
        }

        $sql .= ' ORDER BY
                    (DATE(stored.start_at + INTERVAL 7 HOUR) >= CURRENT_DATE) DESC,
                    DATE(stored.start_at + INTERVAL 7 HOUR) ASC,
                    TIME(stored.start_at + INTERVAL 7 HOUR) ASC,
                    b.booking_id DESC';

        $stmt = $this->db->prepare($sql);
        $stmt->execute($status === null ? [] : ['status' => $status]);

        return $stmt->fetchAll();
    }

    public function getStaffBookings(int $memberId): array
    {
        $stmt = $this->db->prepare(
            "SELECT
                b.booking_id,
                b.member_id,
                m.full_name AS member_name,
                b.status,
                b.note,
                b.cancel_reason,
                b.created_at,
                t.trainer_id,
                t.full_name AS trainer_name,
                s.schedule_id,
                DATE(stored.start_at + INTERVAL 7 HOUR) AS work_date,
                TIME(stored.start_at + INTERVAL 7 HOUR) AS start_time,
                TIME(stored.end_at + INTERVAL 7 HOUR) AS end_time,
                p.can_confirm,
                p.can_cancel
             FROM (
                 SELECT staff_id AS member_id,
                        MAX(permission IN ('BOOKING_MANAGE', 'BOOKING_VIEW')) AS can_view,
                        MAX(permission IN ('BOOKING_MANAGE', 'BOOKING_CONFIRM')) AS can_confirm,
                        MAX(permission IN ('BOOKING_MANAGE', 'BOOKING_CANCEL')) AS can_cancel
                 FROM staff_permissions GROUP BY staff_id
             ) p
             INNER JOIN member staff
                ON staff.member_id = p.member_id
               AND staff.role = 'staff'
               AND staff.status = 'active'
             CROSS JOIN booking b
             INNER JOIN bookings stored ON stored.id = b.booking_id
             INNER JOIN member m ON m.member_id = b.member_id
             INNER JOIN trainer_schedule s ON s.schedule_id = b.schedule_id
             INNER JOIN personal_trainer t ON t.trainer_id = s.trainer_id
             WHERE p.member_id = :member_id
               AND (
                    p.can_view = 1
                    OR (p.can_confirm = 1 AND b.status = 'pending')
                    OR (p.can_cancel = 1 AND b.status IN ('pending', 'confirmed'))
               )
             ORDER BY
                (DATE(stored.start_at + INTERVAL 7 HOUR) >= CURRENT_DATE) DESC,
                DATE(stored.start_at + INTERVAL 7 HOUR) ASC,
                TIME(stored.start_at + INTERVAL 7 HOUR) ASC,
                b.booking_id DESC"
        );
        $stmt->execute(['member_id' => $memberId]);

        return $stmt->fetchAll();
    }

    public function getTrainerSchedules(int $memberId): array
    {
        $trainerId = $this->getTrainerIdForAccount($memberId);
        $stmt = $this->db->prepare(
            "SELECT
                s.schedule_id,
                s.work_date,
                s.start_time,
                s.end_time,
                s.status,
                EXISTS (
                    SELECT 1
                    FROM booking b
                    WHERE b.schedule_id = s.schedule_id
                ) AS has_booking,
                EXISTS (
                    SELECT 1 FROM booking_change_requests r
                    WHERE r.new_schedule_id = s.schedule_id AND r.status = 'Pending'
                ) AS has_pending_change
             FROM trainer_schedule s
             WHERE s.trainer_id = :trainer_id
             ORDER BY s.work_date DESC, s.start_time DESC"
        );
        $stmt->execute(['trainer_id' => $trainerId]);

        return $stmt->fetchAll();
    }

    public function getAdminBookingAccessData(): array
    {
        return [
            'trainers' => $this->db->query(
                "SELECT t.trainer_id, t.full_name, t.member_id, t.is_active,
                        m.email AS account_email
                 FROM personal_trainer t
                 LEFT JOIN member m ON m.member_id = t.member_id
                 ORDER BY t.full_name"
            )->fetchAll(),
            'staff' => $this->db->query(
                "SELECT m.member_id, m.full_name, m.email, m.status,
                        COALESCE(p.can_confirm, 0) AS can_confirm,
                        COALESCE(p.can_cancel, 0) AS can_cancel
                 FROM member m
                 LEFT JOIN booking_staff_permission p ON p.member_id = m.member_id
                 WHERE m.role = 'staff'
                 ORDER BY m.full_name"
            )->fetchAll()
        ];
    }

    public function createBooking(
        int $memberId,
        int $scheduleId,
        string $note = '',
        ?string $startAt = null,
        ?string $endAt = null
    ): int {
        $this->expireHolds();
        if ($memberId <= 0 || $scheduleId <= 0 || $this->textLength($note) > 500) {
            throw new BookingException(
                'Thông tin đặt lịch không hợp lệ.',
                'INVALID_BOOKING_DATA',
                422
            );
        }

        $this->db->beginTransaction();

        try {
            $memberStmt = $this->db->prepare(
                "SELECT member_id
                 FROM member
                 WHERE member_id = :member_id
                   AND role = 'member'
                   AND status = 'active'
                 FOR UPDATE"
            );
            $memberStmt->execute(['member_id' => $memberId]);

            if (!$memberStmt->fetch()) {
                throw new BookingException(
                    'Tài khoản hội viên không hoạt động.',
                    'MEMBER_NOT_ACTIVE',
                    403
                );
            }

            $trainerIdStmt = $this->db->prepare(
                'SELECT trainer_id
                 FROM trainer_schedule
                 WHERE schedule_id = :schedule_id'
            );
            $trainerIdStmt->execute(['schedule_id' => $scheduleId]);
            $trainerId = $trainerIdStmt->fetchColumn();

            if ($trainerId === false) {
                throw new BookingException(
                    'Khung giờ không tồn tại hoặc không còn khả dụng.',
                    'BOOKING_SLOT_UNAVAILABLE',
                    409
                );
            }

            $this->lockTrainer((int) $trainerId);

            $scheduleStmt = $this->db->prepare(
                "SELECT schedule_id, trainer_id, work_date, start_time, end_time
                 FROM trainer_schedule
                 WHERE schedule_id = :schedule_id
                   AND trainer_id = :trainer_id
                   AND status = 'available'
                 FOR UPDATE"
            );
            $scheduleStmt->execute([
                'schedule_id' => $scheduleId,
                'trainer_id' => $trainerId
            ]);
            $schedule = $scheduleStmt->fetch();

            if (!$schedule) {
                throw new BookingException(
                    'Khung giờ vừa được đặt hoặc không còn khả dụng.',
                    'BOOKING_SLOT_UNAVAILABLE',
                    409
                );
            }

            $schedule = $this->selectBookingTime($schedule, $startAt, $endAt);

            $membershipStmt = $this->db->prepare(
                "SELECT membership_id
                 FROM membership
                 WHERE member_id = :member_id
                   AND status = 'active'
                   AND start_date <= :start_date
                   AND end_date >= :end_date
                 ORDER BY end_date DESC, membership_id DESC
                 LIMIT 1
                 FOR UPDATE"
            );
            $membershipStmt->execute([
                'member_id' => $memberId,
                'start_date' => $schedule['work_date'],
                'end_date' => $schedule['work_date']
            ]);
            $membershipId = $membershipStmt->fetchColumn();

            if ($membershipId === false) {
                throw new BookingException(
                    'Bạn cần có gói hội viên còn hiệu lực vào ngày tập để đặt lịch.',
                    'MEMBERSHIP_NOT_ACTIVE',
                    409
                );
            }

            $this->assertNoActiveBookingConflict($memberId, (int) $trainerId, $schedule);
            $this->assertBookingLimit($memberId);
            $insertStmt = $this->db->prepare(
                "INSERT INTO bookings
                    (member_id, schedule_id, membership_id, note, status, pt_id,
                     start_at, end_at, duration_minutes, fee_snapshot, hold_expires_at)
                 SELECT :member_id, s.id, :membership_id, :note, 'AwaitingPayment', s.pt_id,
                        slot.start_at, slot.end_at, TIMESTAMPDIFF(MINUTE, slot.start_at, slot.end_at),
                        ROUND(COALESCE(p.hourly_rate, 0) * TIMESTAMPDIFF(MINUTE, slot.start_at, slot.end_at) / 60, 2),
                        UTC_TIMESTAMP() + INTERVAL 15 MINUTE
                 FROM schedules s JOIN pt_profiles p ON p.user_id = s.pt_id
                 CROSS JOIN (SELECT :start_at AS start_at, :end_at AS end_at) slot
                 WHERE s.id = :schedule_id"
            );
            $insertStmt->execute([
                'member_id' => $memberId,
                'schedule_id' => $scheduleId,
                'membership_id' => $membershipId,
                'start_at' => $schedule['start_at'],
                'end_at' => $schedule['end_at'],
                'note' => $note !== '' ? $note : null
            ]);
            $bookingId = (int) $this->db->lastInsertId();
            $this->createPendingPayment($bookingId);
            $this->recordBookingAudit(
                $bookingId,
                $memberId,
                'created',
                null,
                null,
                [
                    'schedule_id' => $scheduleId,
                    'membership_id' => (int) $membershipId,
                    'status' => 'awaitingpayment'
                ]
            );
            $this->db->commit();
        } catch (PDOException $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            if (($e->errorInfo[1] ?? null) === 1062) {
                throw new BookingException(
                    'Khung giờ vừa được đặt. Vui lòng chọn giờ khác.',
                    'BOOKING_SLOT_UNAVAILABLE',
                    409
                );
            }

            throw $e;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            throw $e;
        }

        return $bookingId;
    }

    public function expireHolds(): int
    {
        return $this->db->exec(
            "UPDATE bookings b LEFT JOIN payments p ON p.booking_id = b.id AND p.status = 'Pending'
             SET b.status = 'Expired', p.status = 'Failed'
             WHERE b.status = 'AwaitingPayment' AND b.hold_expires_at <= UTC_TIMESTAMP()"
        );
    }

    public function cancelInvalidFutureBookings(): int
    {
        $this->db->beginTransaction();
        try {
            $bookings = $this->db->query(
                "SELECT b.id, b.member_id, b.pt_id, b.status,
                        CASE WHEN m.status = 'Disabled' THEN 'Tài khoản hội viên đã ngừng hoạt động.'
                             WHEN t.status = 'Disabled' THEN 'Tài khoản PT đã ngừng hoạt động.'
                             WHEN p.approval_status = 'Archived' THEN 'Hồ sơ PT đã lưu trữ.'
                             ELSE 'Gói hội viên của buổi tập đã bị hủy.'
                        END AS reason
                 FROM bookings b
                 JOIN users m ON m.id = b.member_id
                 JOIN users t ON t.id = b.pt_id
                 JOIN pt_profiles p ON p.user_id = t.id
                 JOIN memberships ms ON ms.id = b.membership_id
                 WHERE b.start_at > UTC_TIMESTAMP()
                   AND b.status IN ('AwaitingPayment', 'Pending', 'Confirmed')
                   AND (m.status = 'Disabled' OR t.status = 'Disabled'
                        OR p.approval_status = 'Archived' OR ms.status = 'Cancelled')
                 ORDER BY b.id FOR UPDATE"
            )->fetchAll();
            $cancel = $this->db->prepare(
                "UPDATE bookings SET status = 'Cancelled', cancel_reason = ? WHERE id = ?"
            );
            $closePayment = $this->db->prepare(
                "UPDATE payments SET status = 'Failed' WHERE booking_id = ? AND status = 'Pending'"
            );
            foreach ($bookings as $booking) {
                $bookingId = (int) $booking['id'];
                $reason = $booking['reason'];
                $cancel->execute([$reason, $bookingId]);
                $closePayment->execute([$bookingId]);
                $this->requestBookingRefund($bookingId, $reason);
                $this->cancelPendingChangeRequests($bookingId);
                $this->recordBookingAudit(
                    $bookingId, null, 'system_cancelled', $reason,
                    ['status' => $booking['status']], ['status' => 'cancelled']
                );
            }
            $this->db->commit();
        } catch (Throwable $error) {
            $this->rollBackIfActive();
            throw $error;
        }

        foreach ($bookings as $booking) {
            $this->createNotification(
                (int) $booking['member_id'], (int) $booking['id'], 'Lịch tập đã bị hủy', $booking['reason']
            );
            $this->createNotification(
                (int) $booking['pt_id'], (int) $booking['id'], 'Lịch tập đã bị hủy', $booking['reason']
            );
            NotificationService::notifyAdmins(
                $this->db,
                'Booking',
                'Hệ thống tự động hủy Booking #' . (int) $booking['id'],
                $booking['reason'],
                (int) $booking['id']
            );
        }
        return count($bookings);
    }

    public function settleDemoPayment(int $memberId, int $bookingId, bool $succeed): bool
    {
        return $this->settleBookingDemoPayment($bookingId, $succeed, $memberId);
    }

    public function settleAdminDemoPayment(int $adminId, int $bookingId, int $paymentId, bool $succeed): bool
    {
        return $this->settleBookingDemoPayment($bookingId, $succeed, null, $adminId, $paymentId);
    }

    private function settleBookingDemoPayment(
        int $bookingId,
        bool $succeed,
        ?int $memberId,
        ?int $adminId = null,
        ?int $expectedPaymentId = null
    ): bool
    {
        $this->expireHolds();
        $this->db->beginTransaction();
        try {
            $memberCondition = $memberId === null ? '' : ' AND member_id = ?';
            $query = $this->db->prepare(
                'SELECT status, member_id, pt_id, hold_expires_at > UTC_TIMESTAMP() AS hold_active
                 FROM bookings WHERE id = ?' . $memberCondition . ' FOR UPDATE'
            );
            $query->execute($memberId === null ? [$bookingId] : [$bookingId, $memberId]);
            $booking = $query->fetch();
            if (!$booking) {
                throw new BookingException(
                    $memberId === null ? 'Không tìm thấy lịch tập.' : 'Không tìm thấy lịch tập của bạn.',
                    'BOOKING_NOT_FOUND',
                    404
                );
            }
            $memberId = (int) $booking['member_id'];
            if ($booking['status'] !== 'AwaitingPayment' || !(int) $booking['hold_active']) {
                throw new BookingException('Lịch không còn chờ thanh toán.', 'BOOKING_PAYMENT_UNAVAILABLE', 409);
            }

            $pending = $this->db->prepare(
                "SELECT id FROM payments WHERE booking_id = ? AND status = 'Pending' FOR UPDATE"
            );
            $pending->execute([$bookingId]);
            $paymentId = $pending->fetchColumn();
            if ($expectedPaymentId !== null && ($paymentId === false || (int) $paymentId !== $expectedPaymentId)) {
                throw new BookingException('Giao dịch không còn chờ xử lý.', 'BOOKING_PAYMENT_UNAVAILABLE', 409);
            }
            if ($paymentId === false) {
                $paymentId = $this->createPendingPayment($bookingId);
            }
            if ($succeed) {
                $this->db->prepare(
                    "UPDATE payments SET status = 'Success', transaction_code = ?, paid_at = UTC_TIMESTAMP() WHERE id = ?"
                )->execute(['BOOKING-DEMO-' . $paymentId, $paymentId]);
                $change = $this->db->prepare(
                    "UPDATE bookings SET status = 'Pending' WHERE id = ? AND hold_expires_at > UTC_TIMESTAMP()"
                );
                $change->execute([$bookingId]);
                if ($change->rowCount() !== 1) {
                    throw new BookingException('Đã hết thời gian giữ chỗ.', 'BOOKING_PAYMENT_UNAVAILABLE', 409);
                }
            } else {
                $this->db->prepare("UPDATE payments SET status = 'Failed' WHERE id = ?")->execute([$paymentId]);
            }
            if ($adminId !== null) {
                $this->recordBookingAudit(
                    $bookingId,
                    $adminId,
                    'BOOKING_PAYMENT_SETTLED',
                    null,
                    ['payment_id' => (int) $paymentId, 'payment_status' => 'Pending', 'status' => 'AwaitingPayment'],
                    ['payment_id' => (int) $paymentId, 'payment_status' => $succeed ? 'Success' : 'Failed',
                     'status' => $succeed ? 'Pending' : 'AwaitingPayment']
                );
            }
            $this->db->commit();
        } catch (Throwable $error) {
            $this->rollBackIfActive();
            throw $error;
        }

        if ($succeed) {
            $this->createNotification(
                $memberId, $bookingId, 'Đã thanh toán demo',
                'Lịch tập #' . $bookingId . ' đã chuyển sang chờ PT xác nhận.',
                'Payment'
            );
            $this->createNotification(
                (int) $booking['pt_id'], $bookingId,
                'Booking mới cần xác nhận', 'Hội viên đã thanh toán demo cho Booking #' . $bookingId . ' và đang chờ bạn xác nhận.'
            );
            NotificationService::notifyAdmins(
                $this->db,
                'Payment',
                'Đã thanh toán lịch tập #' . $bookingId,
                'Hội viên đã thanh toán thành công cho lịch tập #' . $bookingId . '.',
                $bookingId
            );
        } else {
            $this->createNotification(
                $memberId, $bookingId, 'Thanh toán lịch tập thất bại',
                'Giao dịch thanh toán cho Booking #' . $bookingId . ' chưa thành công. Vui lòng thử lại trước khi hết hạn giữ chỗ.',
                'Payment'
            );
            NotificationService::notifyAdmins(
                $this->db,
                'Payment',
                'Thanh toán đặt lịch PT thất bại',
                'Giao dịch thanh toán cho Booking #' . $bookingId . ' của hội viên #' . $memberId . ' thất bại.',
                $bookingId
            );
        }
        return $succeed;
    }

    private function createPendingPayment(int $bookingId): int
    {
        $statement = $this->db->prepare(
            'INSERT INTO payments (booking_id, member_id, amount)
             SELECT id, member_id, fee_snapshot FROM bookings WHERE id = ?'
        );
        $statement->execute([$bookingId]);
        return (int) $this->db->lastInsertId();
    }

    private function assertBookingLimit(int $memberId): void
    {
        $statement = $this->db->prepare(
            "SELECT id FROM bookings WHERE member_id = ? AND start_at > UTC_TIMESTAMP()
             AND (status = 'Pending' OR (status = 'AwaitingPayment' AND hold_expires_at > UTC_TIMESTAMP())) FOR UPDATE"
        );
        $statement->execute([$memberId]);
        if (count($statement->fetchAll(PDO::FETCH_COLUMN)) >= 3) {
            throw new BookingException('Bạn đã có 3 lịch đang chờ xử lý.', 'BOOKING_LIMIT_REACHED', 409);
        }
    }

    private function assertSameDuration(array $booking, array $schedule): void
    {
        if (strtotime($booking['end_time']) - strtotime($booking['start_time'])
            !== strtotime($schedule['end_time']) - strtotime($schedule['start_time'])) {
            throw new BookingException('Lịch mới phải giữ nguyên thời lượng buổi tập.', 'BOOKING_DURATION_MISMATCH', 409);
        }
    }

    private function selectBookingTime(array $schedule, ?string $startAt, ?string $endAt): array
    {
        $date = $schedule['work_date'];
        if ($startAt === null && $endAt === null) {
            $startAt = $date . 'T' . substr($schedule['start_time'], 0, 5);
            $endAt = $date . 'T' . substr($schedule['end_time'], 0, 5);
        }
        $pattern = '/^' . preg_quote($date, '/') . 'T((?:[01]\d|2[0-3]):[0-5]\d)$/D';
        if (!preg_match($pattern, $startAt ?? '', $start) || !preg_match($pattern, $endAt ?? '', $end)) {
            throw $this->invalidBookingData('Giờ bắt đầu và kết thúc phải thuộc ngày của khung giờ đã chọn.');
        }
        $startTime = $start[1] . ':00';
        $endTime = $end[1] . ':00';
        if ($startTime < $schedule['start_time'] || $endTime > $schedule['end_time']) {
            throw $this->invalidBookingData('Buổi tập phải nằm trọn trong khung giờ của PT.');
        }
        $this->validateDuration($startTime, $endTime);
        $timezone = new DateTimeZone('Asia/Ho_Chi_Minh');
        $utc = new DateTimeZone('UTC');
        $startDate = new DateTimeImmutable($startAt, $timezone);
        $endDate = new DateTimeImmutable($endAt, $timezone);
        if ($startDate->getTimestamp() - ($this->clock)() < self::MEMBER_CANCELLATION_LIMIT_HOURS * 3600) {
            throw new BookingException('Bạn cần đặt lịch trước ít nhất 24 giờ.', 'BOOKING_SLOT_UNAVAILABLE', 409);
        }
        $leave = $this->db->prepare(
            'SELECT id FROM trainer_leaves WHERE pt_id = ? AND leave_date = ?
             AND (start_time IS NULL OR end_time IS NULL OR (start_time < ? AND end_time > ?)) LIMIT 1 FOR UPDATE'
        );
        $leave->execute([$schedule['trainer_id'], $date, $endTime, $startTime]);
        if ($leave->fetchColumn() !== false) {
            throw new BookingException('PT đã đăng ký nghỉ trong khung giờ này.', 'TRAINER_LEAVE_CONFLICT', 409);
        }
        $schedule['start_time'] = $startTime;
        $schedule['end_time'] = $endTime;
        $schedule['start_at'] = $startDate->setTimezone($utc)->format('Y-m-d H:i:s');
        $schedule['end_at'] = $endDate->setTimezone($utc)->format('Y-m-d H:i:s');
        return $schedule;
    }

    public function createTrainerSchedule(
        int $memberId,
        string $workDate,
        string $startTime,
        string $endTime
    ): int {
        $this->validateScheduleInput($workDate, $startTime, $endTime);
        $this->db->beginTransaction();

        try {
            $trainerId = $this->lockTrainerForAccount($memberId);
            $this->assertNoScheduleOverlap($trainerId, $workDate, $startTime, $endTime);
            $stmt = $this->db->prepare(
                "INSERT INTO schedules (pt_id, start_at, end_at)
                 SELECT :trainer_id, TIMESTAMP(d.work_date, :start_time) - INTERVAL 7 HOUR,
                        TIMESTAMP(d.work_date, :end_time) - INTERVAL 7 HOUR
                 FROM (SELECT :work_date AS work_date) d"
            );
            $stmt->execute([
                'trainer_id' => $trainerId,
                'work_date' => $workDate,
                'start_time' => $startTime,
                'end_time' => $endTime
            ]);
            $scheduleId = (int) $this->db->lastInsertId();
            $this->db->commit();

            return $scheduleId;
        } catch (Throwable $e) {
            $this->rollBackIfActive();
            throw $e;
        }
    }

    public function createTrainerScheduleBatch(
        int $memberId,
        array $slots
    ): array {
        $created = [];
        $errors = [];
        foreach ($slots as $slot) {
            $workDate = trim((string)($slot['work_date'] ?? ''));
            $startTime = trim((string)($slot['start_time'] ?? ''));
            $endTime = trim((string)($slot['end_time'] ?? ''));
            if ($workDate === '' || $startTime === '' || $endTime === '') {
                continue;
            }
            try {
                $id = $this->createTrainerSchedule($memberId, $workDate, $startTime, $endTime);
                $created[] = [
                    'schedule_id' => $id,
                    'work_date' => $workDate,
                    'start_time' => $startTime,
                    'end_time' => $endTime
                ];
            } catch (Throwable $e) {
                $errors[] = [
                    'work_date' => $workDate,
                    'start_time' => $startTime,
                    'end_time' => $endTime,
                    'message' => $e->getMessage()
                ];
            }
        }
        return [
            'created' => $created,
            'errors' => $errors,
            'total_created' => count($created)
        ];
    }

    public function updateTrainerSchedule(
        int $memberId,
        int $scheduleId,
        string $workDate,
        string $startTime,
        string $endTime
    ): void {
        if ($scheduleId <= 0) {
            throw $this->invalidBookingData('Khung giờ không hợp lệ.');
        }

        $this->validateScheduleInput($workDate, $startTime, $endTime);
        $this->db->beginTransaction();

        try {
            $trainerId = $this->lockTrainerForAccount($memberId);
            $stmt = $this->db->prepare(
                'SELECT status, (start_at > UTC_TIMESTAMP()) AS is_future
                 FROM schedules
                 WHERE id = :schedule_id
                   AND pt_id = :trainer_id
                 FOR UPDATE'
            );
            $stmt->execute([
                'schedule_id' => $scheduleId,
                'trainer_id' => $trainerId
            ]);
            $schedule = $stmt->fetch();

            if (!$schedule) {
                throw new BookingException(
                    'Không tìm thấy khung giờ của bạn.',
                    'TRAINER_SCHEDULE_NOT_FOUND',
                    404
                );
            }

            if ($schedule['status'] !== 'Open') {
                throw new BookingException(
                    'Khung giờ đã bị khóa nên không thể chỉnh sửa.',
                    'TRAINER_SCHEDULE_CLOSED',
                    409
                );
            }
            if (!(int) $schedule['is_future']) {
                throw new BookingException(
                    'Ca làm việc đã bắt đầu hoặc đã qua nên không thể chỉnh sửa.',
                    'BOOKING_IN_PAST',
                    409
                );
            }
            if ($this->scheduleHasBookings($scheduleId)) {
                throw new BookingException(
                    'Khung giờ này đã có người đặt. Bạn không thể sửa ca đã phát sinh Booking; hãy tạo ca mới thay thế.',
                    'TRAINER_SCHEDULE_IN_USE',
                    409
                );
            }
            $pendingChange = $this->db->prepare(
                "SELECT id FROM booking_change_requests
                 WHERE new_schedule_id = :schedule_id AND status = 'Pending'
                 LIMIT 1 FOR UPDATE"
            );
            $pendingChange->execute(['schedule_id' => $scheduleId]);
            if ($pendingChange->fetchColumn() !== false) {
                throw new BookingException(
                    'Ca này đang được đề xuất trong yêu cầu đổi lịch. Hãy xử lý yêu cầu đó trước khi sửa ca.',
                    'TRAINER_SCHEDULE_IN_USE',
                    409
                );
            }

            $this->assertNoScheduleOverlap(
                $trainerId,
                $workDate,
                $startTime,
                $endTime,
                $scheduleId
            );
            $stmt = $this->db->prepare(
                'UPDATE schedules s CROSS JOIN (SELECT :work_date AS work_date) d
                 SET s.start_at = TIMESTAMP(d.work_date, :start_time) - INTERVAL 7 HOUR,
                     s.end_at = TIMESTAMP(d.work_date, :end_time) - INTERVAL 7 HOUR
                 WHERE s.id = :schedule_id'
            );
            $stmt->execute([
                'work_date' => $workDate,
                'start_time' => $startTime,
                'end_time' => $endTime,
                'schedule_id' => $scheduleId
            ]);
            $this->db->commit();
        } catch (Throwable $e) {
            $this->rollBackIfActive();
            throw $e;
        }
    }

    public function deactivateTrainerSchedule(int $memberId, int $scheduleId): void
    {
        if ($scheduleId <= 0) {
            throw $this->invalidBookingData('Khung giờ không hợp lệ.');
        }

        $this->db->beginTransaction();

        try {
            $trainerId = $this->lockTrainerForAccount($memberId);
            $stmt = $this->db->prepare(
                'SELECT schedule_id, status
                 FROM trainer_schedule
                 WHERE schedule_id = :schedule_id
                   AND trainer_id = :trainer_id
                 FOR UPDATE'
            );
            $stmt->execute([
                'schedule_id' => $scheduleId,
                'trainer_id' => $trainerId
            ]);
            $schedule = $stmt->fetch();

            if (!$schedule) {
                throw new BookingException(
                    'Không tìm thấy khung giờ của bạn.',
                    'TRAINER_SCHEDULE_NOT_FOUND',
                    404
                );
            }

            if ($this->scheduleHasBookings($scheduleId)) {
                throw new BookingException(
                    'Không thể khóa khung giờ đã phát sinh booking.',
                    'TRAINER_SCHEDULE_IN_USE',
                    409
                );
            }

            if ($schedule['status'] === 'available') {
                $stmt = $this->db->prepare(
                    "UPDATE schedules SET status = 'Closed' WHERE id = :schedule_id"
                );
                $stmt->execute(['schedule_id' => $scheduleId]);
            }

            $this->db->commit();
        } catch (Throwable $e) {
            $this->rollBackIfActive();
            throw $e;
        }
    }

    public function deleteTrainerSchedule(int $memberId, int $scheduleId): void
    {
        if ($scheduleId <= 0) {
            throw $this->invalidBookingData('Khung giờ không hợp lệ.');
        }

        $this->db->beginTransaction();

        try {
            $trainerId = $this->lockTrainerForAccount($memberId);
            $stmt = $this->db->prepare(
                'SELECT schedule_id, status
                 FROM trainer_schedule
                 WHERE schedule_id = :schedule_id
                   AND trainer_id = :trainer_id
                 FOR UPDATE'
            );
            $stmt->execute([
                'schedule_id' => $scheduleId,
                'trainer_id' => $trainerId
            ]);
            $schedule = $stmt->fetch();

            if (!$schedule) {
                throw new BookingException(
                    'Không tìm thấy khung giờ của bạn.',
                    'TRAINER_SCHEDULE_NOT_FOUND',
                    404
                );
            }

            if ($this->scheduleHasBookings($scheduleId)) {
                throw new BookingException(
                    'Không thể xóa khung giờ đã có booking.',
                    'TRAINER_SCHEDULE_IN_USE',
                    409
                );
            }

            $stmt = $this->db->prepare(
                "DELETE FROM schedules WHERE id = :schedule_id AND pt_id = :trainer_id"
            );
            $stmt->execute(['schedule_id' => $scheduleId, 'trainer_id' => $trainerId]);

            $this->db->commit();
        } catch (Throwable $e) {
            $this->rollBackIfActive();
            throw $e;
        }
    }

    public function updateTrainerBooking(
        int $memberId,
        int $bookingId,
        string $action,
        string $reason = ''
    ): void {
        if (
            $bookingId <= 0
            || !in_array($action, ['confirm', 'reject', 'cancel', 'complete'], true)
            || $this->textLength($reason) > 255
        ) {
            throw $this->invalidBookingData('Thao tác booking không hợp lệ.');
        }

        if (in_array($action, ['reject', 'cancel'], true) && trim($reason) === '') {
            throw $this->invalidBookingData('Vui lòng nhập lý do hủy hoặc từ chối.');
        }

        $this->db->beginTransaction();

        try {
            $parties = $this->getBookingParties($bookingId);
            if ((int) $parties['pt_id'] !== $memberId) {
                throw new BookingException('Bạn không có quyền xử lý booking này.', 'BOOKING_FORBIDDEN', 403);
            }
            $this->lockUserRecord((int) $parties['member_id']);
            $this->lockMember($memberId);
            $trainerId = $this->lockTrainerForAccount($memberId);
            $booking = $this->lockBooking($bookingId);

            if ((int) $booking['trainer_id'] !== $trainerId) {
                throw new BookingException(
                    'Bạn không có quyền xử lý booking này.',
                    'BOOKING_FORBIDDEN',
                    403
                );
            }

            $this->assertNoPendingChangeRequest($bookingId);
            $this->applyBookingTransition(
                $booking,
                $memberId,
                $action,
                $reason,
                'trainer'
            );
            $this->db->commit();
        } catch (Throwable $e) {
            $this->rollBackIfActive();
            throw $e;
        }

        $this->notifyBookingTransition($booking, $action, $reason);
    }

    public function createChangeRequest(
        int $memberId,
        int $bookingId,
        int $requestedScheduleId,
        string $reason,
        ?string $startAt = null,
        ?string $endAt = null
    ): int {
        $this->expireHolds();
        if (
            $bookingId <= 0
            || $requestedScheduleId <= 0
            || trim($reason) === ''
            || $this->textLength($reason) > 255
        ) {
            throw $this->invalidBookingData(
                'Vui lòng chọn khung giờ mới và nhập lý do đổi lịch.'
            );
        }

        $this->db->beginTransaction();

        try {
            $booking = $this->lockOwnedBooking($memberId, $bookingId);

            if (!in_array($booking['status'], ['pending', 'confirmed'], true)) {
                throw new BookingException(
                    'Chỉ có thể yêu cầu đổi lịch cho booking đang chờ hoặc đã xác nhận.',
                    'BOOKING_STATE_INVALID',
                    409
                );
            }

            if ((int) $booking['seconds_until_start'] < self::MEMBER_CANCELLATION_LIMIT_HOURS * 3600) {
                throw new BookingException(
                    'Không thể đổi lịch khi còn dưới 24 giờ trước buổi tập.',
                    'BOOKING_CHANGE_DEADLINE_PASSED',
                    409
                );
            }

            $this->lockTrainer($booking['trainer_id']);
            $this->assertNoPendingChangeRequest($bookingId);
            $newSchedule = $this->selectBookingTime($this->lockAvailableSchedule($requestedScheduleId), $startAt, $endAt);

            if ((int) $newSchedule['trainer_id'] !== (int) $booking['trainer_id']) {
                throw new BookingException(
                    'Yêu cầu đổi lịch cần được PT hiện tại duyệt; vui lòng chọn lịch của PT này.',
                    'TRAINER_NOT_AVAILABLE',
                    409
                );
            }

            if ($newSchedule['work_date'] === $booking['work_date'] && $newSchedule['start_time'] === $booking['start_time']) {
                throw $this->invalidBookingData('Khung giờ mới phải khác khung giờ hiện tại.');
            }

            $this->assertSameDuration($booking, $newSchedule);

            $this->validateMembershipForDate(
                (int) $booking['member_id'],
                $newSchedule['work_date']
            );
            $this->assertNoActiveBookingConflict(
                (int) $booking['member_id'],
                (int) $booking['trainer_id'],
                $newSchedule,
                $bookingId
            );

            $stmt = $this->db->prepare(
                "INSERT INTO booking_change_requests
                    (booking_id, requested_by, old_schedule_id, new_schedule_id, new_start_at, new_end_at, reason)
                 SELECT b.id, :member_id, b.schedule_id, s.id, :start_at, :end_at, :reason
                 FROM bookings b CROSS JOIN schedules s
                 WHERE b.id = :booking_id AND s.id = :schedule_id"
            );
            $stmt->execute([
                'booking_id' => $bookingId,
                'member_id' => $memberId,
                'schedule_id' => $requestedScheduleId,
                'start_at' => $newSchedule['start_at'],
                'end_at' => $newSchedule['end_at'],
                'reason' => trim($reason)
            ]);
            $requestId = (int) $this->db->lastInsertId();

            $this->recordBookingAudit(
                $bookingId,
                $memberId,
                'change_requested',
                trim($reason),
                $this->bookingSnapshot($booking),
                [
                    'request_id' => $requestId,
                    'requested_schedule_id' => $requestedScheduleId
                ]
            );
            $this->db->commit();
        } catch (Throwable $e) {
            $this->rollBackIfActive();
            throw $e;
        }

        $trainerAccountId = $this->getTrainerAccountId((int) $booking['trainer_id']);
        if ($trainerAccountId !== null) {
            $this->createNotification(
                $trainerAccountId,
                $bookingId,
                'Yêu cầu đổi lịch mới',
                'Hội viên gửi yêu cầu đổi lịch cho Booking #' . $bookingId . '. Vui lòng kiểm tra và xử lý.',
                'Reschedule'
            );
        }
        NotificationService::notifyAdmins(
            $this->db,
            'Reschedule',
            'Yêu cầu đổi lịch mới · Booking #' . $bookingId,
            'Hội viên đã gửi yêu cầu đổi lịch tập cho Booking #' . $bookingId . '.',
            $bookingId
        );

        return $requestId;
    }

    public function cancelChangeRequest(
        int $memberId,
        int $bookingId,
        int $requestId
    ): void {
        $this->db->beginTransaction();

        try {
            $booking = $this->lockOwnedBooking($memberId, $bookingId);

            $stmt = $this->db->prepare(
                "UPDATE booking_change_requests
                 SET status = 'Withdrawn'
                 WHERE id = :request_id
                   AND booking_id = :booking_id
                   AND requested_by = :member_id
                   AND status = 'pending'"
            );
            $stmt->execute([
                'request_id' => $requestId,
                'booking_id' => $bookingId,
                'member_id' => $memberId
            ]);

            if ($stmt->rowCount() !== 1) {
                throw new BookingException(
                    'Không tìm thấy yêu cầu đổi lịch đang chờ.',
                    'BOOKING_CHANGE_REQUEST_NOT_FOUND',
                    404
                );
            }

            $this->recordBookingAudit(
                $bookingId,
                $memberId,
                'change_request_cancelled',
                null,
                ['request_id' => $requestId, 'status' => 'pending'],
                ['request_id' => $requestId, 'status' => 'cancelled']
            );
            $this->db->commit();
        } catch (Throwable $e) {
            $this->rollBackIfActive();
            throw $e;
        }

        $trainerAccountId = $this->getTrainerAccountId((int) $booking['trainer_id']);
        if ($trainerAccountId !== null) {
            $this->createNotification(
                $trainerAccountId,
                $bookingId,
                'Hội viên đã rút yêu cầu đổi lịch',
                'Yêu cầu đổi lịch cho Booking #' . $bookingId . ' đã được hội viên rút lại.',
                'Reschedule'
            );
        }
    }

    public function reviewChangeRequest(
        int $memberId,
        int $bookingId,
        int $requestId,
        bool $approve,
        string $decisionReason = ''
    ): bool {
        $this->expireHolds();
        if (
            $bookingId <= 0
            || $requestId <= 0
            || $this->textLength($decisionReason) > 255
            || (!$approve && trim($decisionReason) === '')
        ) {
            throw $this->invalidBookingData(
                'Thông tin xử lý yêu cầu đổi lịch không hợp lệ.'
            );
        }

        $owner = $this->db->prepare('SELECT member_id FROM bookings WHERE id = ? AND pt_id = ?');
        $owner->execute([$bookingId, $memberId]);
        $ownerId = $owner->fetchColumn();
        if ($ownerId === false) {
            throw new BookingException('Bạn không có quyền xử lý yêu cầu này.', 'BOOKING_FORBIDDEN', 403);
        }

        $this->db->beginTransaction();

        try {
            $this->lockUserRecord((int) $ownerId);
            $trainerId = $this->lockTrainerForAccount($memberId);
            $booking = $this->lockBooking($bookingId);

            if ((int) $booking['trainer_id'] !== $trainerId) {
                throw new BookingException(
                    'Bạn không có quyền xử lý yêu cầu này.',
                    'BOOKING_FORBIDDEN',
                    403
                );
            }

            if (!in_array($booking['status'], ['pending', 'confirmed'], true)) {
                throw new BookingException(
                    'Booking hiện không thể đổi lịch.',
                    'BOOKING_STATE_INVALID',
                    409
                );
            }

            $stmt = $this->db->prepare(
                "SELECT cr.*, DATE_FORMAT(proposed.new_start_at + INTERVAL 7 HOUR, '%Y-%m-%dT%H:%i') AS proposed_start,
                        DATE_FORMAT(proposed.new_end_at + INTERVAL 7 HOUR, '%Y-%m-%dT%H:%i') AS proposed_end
                 FROM booking_change_request cr
                 JOIN booking_change_requests proposed ON proposed.id = cr.request_id
                 WHERE cr.request_id = :request_id
                   AND cr.booking_id = :booking_id
                   AND cr.status = 'pending'
                 FOR UPDATE"
            );
            $stmt->execute([
                'request_id' => $requestId,
                'booking_id' => $bookingId
            ]);
            $changeRequest = $stmt->fetch();

            if (!$changeRequest) {
                throw new BookingException(
                    'Không tìm thấy yêu cầu đổi lịch đang chờ.',
                    'BOOKING_CHANGE_REQUEST_NOT_FOUND',
                    404
                );
            }

            $requestedSchedule = null;
            if ($approve) {
                try {
                    if ((int) $booking['seconds_until_start'] < self::MEMBER_CANCELLATION_LIMIT_HOURS * 3600) {
                        throw new BookingException(
                            'Yêu cầu đổi lịch đã hết hạn vì còn dưới 24 giờ trước buổi tập.',
                            'BOOKING_CHANGE_DEADLINE_PASSED',
                            409
                        );
                    }

                    $requestedSchedule = $this->selectBookingTime(
                        $this->lockAvailableSchedule((int) $changeRequest['requested_schedule_id']),
                        $changeRequest['proposed_start'],
                        $changeRequest['proposed_end']
                    );
                    if ((int) $requestedSchedule['trainer_id'] !== $trainerId) {
                        throw new BookingException(
                            'Khung giờ yêu cầu không còn thuộc lịch của bạn.',
                            'TRAINER_NOT_AVAILABLE',
                            409
                        );
                    }

                    $this->assertSameDuration($booking, $requestedSchedule);

                    // selectBookingTime requires both ends of the session to be on this local date.
                    $membershipId = $this->validateMembershipForDate(
                        (int) $booking['member_id'],
                        $requestedSchedule['work_date']
                    );
                    $this->assertNoActiveBookingConflict(
                        (int) $booking['member_id'],
                        $trainerId,
                        $requestedSchedule,
                        $bookingId
                    );
                } catch (BookingException $error) {
                    $approve = false;
                    $decisionReason = $error->getMessage();
                }
            }

            if ($approve) {
                $before = $this->bookingSnapshot($booking);
                $stmt = $this->db->prepare(
                    "UPDATE bookings b JOIN schedules s ON s.id = :schedule_id
                     SET b.schedule_id = s.id, b.start_at = :start_at, b.end_at = :end_at,
                         b.membership_id = :membership_id,
                         b.cancel_reason = NULL
                     WHERE b.id = :booking_id"
                );
                $stmt->execute([
                    'schedule_id' => $requestedSchedule['schedule_id'],
                    'start_at' => $requestedSchedule['start_at'],
                    'end_at' => $requestedSchedule['end_at'],
                    'membership_id' => $membershipId,
                    'booking_id' => $bookingId
                ]);
                if ($stmt->rowCount() !== 1) {
                    throw new BookingException('Không thể cập nhật lịch tập mới.', 'BOOKING_CHANGE_UPDATE_FAILED', 409);
                }
                $this->recordBookingAudit(
                    $bookingId,
                    $memberId,
                    'change_approved',
                    trim($decisionReason) !== '' ? trim($decisionReason) : null,
                    $before + ['membership_id' => (int) $booking['membership_id']],
                    [
                        'schedule_id' => (int) $requestedSchedule['schedule_id'],
                        'membership_id' => $membershipId,
                        'status' => $booking['status']
                    ]
                );
            } else {
                $this->recordBookingAudit(
                    $bookingId,
                    $memberId,
                    'change_rejected',
                    trim($decisionReason),
                    ['request_id' => $requestId, 'status' => 'pending'],
                    ['request_id' => $requestId, 'status' => 'rejected']
                );
            }

            $stmt = $this->db->prepare(
                "UPDATE booking_change_requests
                 SET status = :status,
                     reviewed_by = :reviewer_id,
                     reviewed_at = UTC_TIMESTAMP(),
                     reject_reason = :decision_reason
                 WHERE id = :request_id"
            );
            $stmt->execute([
                'status' => $approve ? 'approved' : 'rejected',
                'reviewer_id' => $memberId,
                'decision_reason' => trim($decisionReason) !== ''
                    ? trim($decisionReason)
                    : null,
                'request_id' => $requestId
            ]);
            $this->db->commit();
        } catch (Throwable $e) {
            $this->rollBackIfActive();
            throw $e;
        }

        if ($approve && $requestedSchedule !== null) {
            $this->createNotification(
                (int) $booking['member_id'],
                $bookingId,
                'Yêu cầu đổi lịch được duyệt',
                'Lịch tập mới cho Booking #' . $bookingId . ' đã được cập nhật.',
                'Reschedule'
            );
        } else {
            $this->createNotification(
                (int) $booking['member_id'],
                $bookingId,
                'Yêu cầu đổi lịch bị từ chối',
                trim($decisionReason),
                'Reschedule'
            );
        }
        return $approve;
    }

    public function updateBookingAsAdmin(
        int $actorMemberId,
        int $bookingId,
        string $action,
        string $reason,
        string $actorRole = 'admin'
    ): void {
        if (
            $bookingId <= 0
            || !in_array($action, ['confirm', 'cancel'], true)
            || trim($reason) === ''
            || $this->textLength($reason) > 255
            || !in_array($actorRole, ['admin', 'staff'], true)
        ) {
            throw $this->invalidBookingData(
                'Vui lòng chọn thao tác và nhập lý do hợp lệ.'
            );
        }

        $this->db->beginTransaction();

        try {
            $stmt = $this->db->prepare(
                'SELECT member_id, role, status
                 FROM member
                 WHERE member_id = :member_id
                 FOR UPDATE'
            );
            $stmt->execute(['member_id' => $actorMemberId]);
            $actor = $stmt->fetch();
            if (
                !$actor
                || $actor['status'] !== 'active'
                || $actor['role'] !== $actorRole
            ) {
                throw new BookingException(
                    'Tài khoản không có quyền thao tác booking.',
                    'BOOKING_FORBIDDEN',
                    403
                );
            }

            if ($actorRole === 'staff') {
                $permission = $action === 'confirm' ? 'can_confirm' : 'can_cancel';
                $stmt = $this->db->prepare(
                    "SELECT {$permission}
                     FROM booking_staff_permission
                     WHERE member_id = :member_id
                     FOR UPDATE"
                );
                $stmt->execute(['member_id' => $actorMemberId]);
                if ((int) $stmt->fetchColumn() !== 1) {
                    throw new BookingException(
                        'Admin chưa cấp quyền thao tác booking này cho bạn.',
                        'BOOKING_FORBIDDEN',
                        403
                    );
                }
            }

            $parties = $this->getBookingParties($bookingId);
            $this->lockUserRecord((int) $parties['member_id']);
            $this->lockUserRecord((int) $parties['pt_id']);
            $booking = $this->lockBooking($bookingId);

            if ($action === 'confirm') {
                $this->applyBookingTransition(
                    $booking,
                    $actorMemberId,
                    'confirm',
                    trim($reason),
                    $actorRole
                );
            } else {
                if (!in_array($booking['status'], ['pending', 'confirmed'], true)) {
                    throw new BookingException(
                        'Chỉ có thể hủy booking đang chờ hoặc đã xác nhận.',
                        'BOOKING_STATE_INVALID',
                        409
                    );
                }

                $stmt = $this->db->prepare(
                    "UPDATE bookings
                     SET status = 'cancelled',
                         cancel_reason = :reason
                     WHERE id = :booking_id"
                );
                $stmt->execute([
                    'reason' => trim($reason),
                    'booking_id' => $bookingId
                ]);
                $this->requestBookingRefund($bookingId, trim($reason));
                $this->cancelPendingChangeRequests($bookingId);
                $this->recordBookingAudit(
                    $bookingId,
                    $actorMemberId,
                    $actorRole . '_cancelled',
                    trim($reason),
                    $this->bookingSnapshot($booking),
                    ['status' => 'cancelled', 'cancel_reason' => trim($reason)]
                );
            }

            $this->db->commit();
        } catch (Throwable $e) {
            $this->rollBackIfActive();
            throw $e;
        }

        $this->notifyBookingTransition($booking, $action, $reason);
    }

    public function updateBookingAsStaff(
        int $actorMemberId,
        int $bookingId,
        string $action,
        string $reason
    ): void {
        if (!in_array($action, ['confirm', 'cancel'], true)) {
            throw $this->invalidBookingData('Thao tác booking không hợp lệ.');
        }

        $this->updateBookingAsAdmin(
            $actorMemberId,
            $bookingId,
            $action,
            $reason,
            'staff'
        );
    }

    public function createTrainerAccount(
        int $trainerId,
        string $email,
        string $phone,
        string $password
    ): int {
        $email = strtolower(trim($email));
        $phone = trim($phone);
        if (
            $trainerId <= 0
            || !filter_var($email, FILTER_VALIDATE_EMAIL)
            || strlen($email) > 255
            || $phone === ''
            || mb_strlen($phone) > 20
            || strlen($password) < 8
            || strlen($password) > 72
        ) {
            throw $this->invalidBookingData(
                'Email, số điện thoại hoặc mật khẩu tài khoản PT không hợp lệ.'
            );
        }

        $ownsTransaction = !$this->db->inTransaction();
        if ($ownsTransaction) $this->db->beginTransaction();

        try {
            $stmt = $this->db->prepare(
                'SELECT trainer_id, member_id, full_name, is_active
                 FROM personal_trainer
                 WHERE trainer_id = :trainer_id
                 FOR UPDATE'
            );
            $stmt->execute(['trainer_id' => $trainerId]);
            $trainer = $stmt->fetch();
            if (!$trainer) {
                throw new BookingException(
                    'Không tìm thấy huấn luyện viên.',
                    'TRAINER_NOT_FOUND',
                    404
                );
            }
            if ((int) $trainer['is_active'] !== 1) {
                throw new BookingException(
                    'Không thể tạo tài khoản cho huấn luyện viên không hoạt động.',
                    'TRAINER_NOT_AVAILABLE',
                    409
                );
            }
            if ($trainer['member_id'] !== null) {
                throw new BookingException(
                    'Huấn luyện viên này đã có tài khoản đăng nhập.',
                    'TRAINER_ACCOUNT_EXISTS',
                    409
                );
            }

            $stmt = $this->db->prepare(
                'UPDATE users SET email = :email, phone = :phone, password_hash = :password_hash
                 WHERE id = :id AND email IS NULL'
            );
            $stmt->execute([
                'email' => $email,
                'phone' => $phone,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                'id' => $trainerId
            ]);
            if ($stmt->rowCount() !== 1) {
                throw new BookingException('Huấn luyện viên đã có tài khoản.', 'TRAINER_ACCOUNT_EXISTS', 409);
            }
            if ($ownsTransaction) $this->db->commit();

            return $trainerId;
        } catch (PDOException $e) {
            if ($ownsTransaction) $this->rollBackIfActive();
            if (($e->errorInfo[1] ?? null) === 1062) {
                throw new BookingException(
                    'Email hoặc số điện thoại đã được sử dụng.',
                    'ACCOUNT_ALREADY_EXISTS',
                    409
                );
            }
            throw $e;
        } catch (Throwable $e) {
            if ($ownsTransaction) $this->rollBackIfActive();
            throw $e;
        }
    }

    public function createStaffAccount(
        string $fullName,
        string $email,
        string $phone,
        string $password,
        bool $canConfirm,
        bool $canCancel,
        int $actorId
    ): int {
        if (
            trim($fullName) === ''
            || $this->textLength($fullName) > 100
            || !filter_var($email, FILTER_VALIDATE_EMAIL)
            || trim($phone) === ''
            || strlen($password) < 8
        ) {
            throw $this->invalidBookingData(
                'Thông tin tài khoản Staff không hợp lệ.'
            );
        }

        $this->db->beginTransaction();

        try {
            $memberId = $this->insertAccount(
                trim($fullName),
                strtolower(trim($email)),
                trim($phone),
                $password,
                'Staff'
            );
            $this->db->prepare('UPDATE users SET must_change_password = TRUE WHERE id = ?')->execute([$memberId]);
            $this->saveStaffPermissions($memberId, $canConfirm, $canCancel, $actorId);
            $this->db->commit();

            return $memberId;
        } catch (PDOException $e) {
            $this->rollBackIfActive();
            if (($e->errorInfo[1] ?? null) === 1062) {
                throw new BookingException(
                    'Email hoặc số điện thoại đã được sử dụng.',
                    'ACCOUNT_ALREADY_EXISTS',
                    409
                );
            }
            throw $e;
        } catch (Throwable $e) {
            $this->rollBackIfActive();
            throw $e;
        }
    }

    public function updateStaffPermissions(
        int $staffId,
        bool $canConfirm,
        bool $canCancel,
        int $actorId
    ): void {
        if ($staffId <= 0) {
            throw $this->invalidBookingData('Tài khoản Staff không hợp lệ.');
        }

        $stmt = $this->db->prepare(
            "SELECT member_id FROM member WHERE member_id = :member_id AND role = 'staff'"
        );
        $stmt->execute(['member_id' => $staffId]);
        if (!$stmt->fetch()) {
            throw new BookingException(
                'Không tìm thấy tài khoản Staff.',
                'STAFF_NOT_FOUND',
                404
            );
        }

        $this->saveStaffPermissions($staffId, $canConfirm, $canCancel, $actorId);
    }

    private function applyBookingTransition(
        array $booking,
        int $actorMemberId,
        string $action,
        string $reason,
        string $actorRole
    ): void {
        $bookingId = (int) $booking['booking_id'];
        $before = $this->bookingSnapshot($booking);

        if ($action === 'confirm') {
            if ($booking['status'] !== 'pending') {
                throw new BookingException(
                    'Chỉ có thể xác nhận booking đang chờ.',
                    'BOOKING_STATE_INVALID',
                    409
                );
            }

            $this->validateBookingForConfirmation($booking);
            $stmt = $this->db->prepare(
                "UPDATE bookings
                 SET status = 'confirmed',
                     cancel_reason = NULL
                 WHERE id = :booking_id"
            );
            $stmt->execute(['booking_id' => $bookingId]);

            $this->recordBookingAudit(
                $bookingId,
                $actorMemberId,
                $actorRole . '_confirmed',
                trim($reason) !== '' ? trim($reason) : null,
                $before,
                ['status' => 'confirmed']
            );
            return;
        }

        if (in_array($action, ['reject', 'cancel'], true)) {
            $cancel = $action === 'cancel';
            if (
                $booking['status'] !== ($cancel ? 'confirmed' : 'pending')
                || ($cancel && (int) $booking['seconds_until_start'] <= 0)
            ) {
                throw new BookingException(
                    'Booking hiện không thể hủy hoặc từ chối.',
                    'BOOKING_STATE_INVALID',
                    409
                );
            }

            $status = $cancel ? 'cancelled' : 'rejected';
            $stmt = $this->db->prepare(
                "UPDATE bookings
                 SET status = :status,
                     cancel_reason = :reason
                 WHERE id = :booking_id"
            );
            $stmt->execute([
                'status' => $status,
                'reason' => trim($reason),
                'booking_id' => $bookingId
            ]);
            $this->requestBookingRefund($bookingId, trim($reason));
            $this->cancelPendingChangeRequests($bookingId);
            $this->recordBookingAudit(
                $bookingId,
                $actorMemberId,
                'trainer_' . $status,
                trim($reason),
                $before,
                ['status' => $status, 'cancel_reason' => trim($reason)]
            );
            return;
        }

        if ($action === 'complete') {
            if (
                $booking['status'] !== 'confirmed'
                || (int) $booking['seconds_until_end'] > 0
            ) {
                throw new BookingException(
                    'Chỉ có thể hoàn tất booking đã xác nhận sau khi buổi tập kết thúc.',
                    'BOOKING_STATE_INVALID',
                    409
                );
            }

            $earnings = $this->db->prepare(
                "INSERT INTO pt_earnings (pt_id, booking_id, amount)
                 SELECT b.pt_id, b.id, b.fee_snapshot
                 FROM bookings b JOIN payments p ON p.booking_id = b.id AND p.status = 'Success'
                 WHERE b.id = ? AND NOT EXISTS (SELECT 1 FROM refunds r WHERE r.payment_id = p.id)"
            );
            $earnings->execute([$bookingId]);
            if ($earnings->rowCount() !== 1) {
                throw new BookingException('Booking chưa có thanh toán hợp lệ.', 'BOOKING_PAYMENT_UNAVAILABLE', 409);
            }

            $stmt = $this->db->prepare(
                "UPDATE bookings
                 SET status = 'completed'
                 WHERE id = :booking_id"
            );
            $stmt->execute(['booking_id' => $bookingId]);
            $this->db->prepare(
                "UPDATE booking_change_requests
                 SET status = 'Rejected', reviewed_at = UTC_TIMESTAMP(),
                     reject_reason = 'Buổi tập đã hoàn thành.'
                 WHERE booking_id = ? AND status = 'Pending'"
            )->execute([$bookingId]);
            $this->recordBookingAudit(
                $bookingId,
                $actorMemberId,
                'trainer_completed',
                null,
                $before,
                ['status' => 'completed']
            );
        }
    }

    private function validateBookingForConfirmation(array $booking): void
    {
        $payment = $this->db->prepare("SELECT id FROM payments WHERE booking_id = ? AND status = 'Success'");
        $payment->execute([$booking['booking_id']]);
        if ($payment->fetchColumn() === false) {
            throw new BookingException('Booking chưa có thanh toán thành công.', 'BOOKING_PAYMENT_UNAVAILABLE', 409);
        }

        if ((int) $booking['trainer_is_active'] !== 1) {
            throw new BookingException(
                'Huấn luyện viên hiện không hoạt động.',
                'TRAINER_NOT_AVAILABLE',
                409
            );
        }

        if (
            $booking['schedule_status'] !== 'available'
            || (int) $booking['seconds_until_start'] <= 0
        ) {
            throw new BookingException(
                'Khung giờ không còn hợp lệ hoặc đã qua.',
                'TRAINER_NOT_AVAILABLE',
                409
            );
        }

        $this->validateDuration($booking['start_time'], $booking['end_time']);
        $this->validateMembershipForDate(
            (int) $booking['member_id'],
            $booking['work_date']
        );
        $this->assertNoActiveBookingConflict(
            (int) $booking['member_id'],
            (int) $booking['trainer_id'],
            $booking,
            (int) $booking['booking_id']
        );
    }

    private function validateScheduleInput(
        string $workDate,
        string $startTime,
        string $endTime
    ): void {
        if (
            !$this->isValidDate($workDate)
            || !$this->isValidTime($startTime)
            || !$this->isValidTime($endTime)
            || strtotime('1970-01-01 ' . $endTime)
                <= strtotime('1970-01-01 ' . $startTime)
        ) {
            throw $this->invalidBookingData('Ngày hoặc giờ làm việc không hợp lệ.');
        }

        $this->validateDuration($startTime, $endTime);
        $stmt = $this->db->prepare(
            'SELECT TIMESTAMPDIFF(
                SECOND,
                (UTC_TIMESTAMP() + INTERVAL 7 HOUR),
                TIMESTAMP(:work_date, :start_time)
             )'
        );
        $stmt->execute([
            'work_date' => $workDate,
            'start_time' => $startTime
        ]);
        if ((int) $stmt->fetchColumn() <= 0) {
            throw new BookingException(
                'Không thể tạo lịch làm việc trong quá khứ.',
                'BOOKING_IN_PAST',
                422
            );
        }
    }

    private function validateDuration(string $startTime, string $endTime): void
    {
        $start = strtotime('1970-01-01 ' . $startTime);
        $end = strtotime('1970-01-01 ' . $endTime);
        $duration = ($end - $start) / 60;
        $startOffset = $start - strtotime('1970-01-01 00:00:00');

        if (
            $duration < self::MIN_BOOKING_DURATION_MINUTES
            || $duration > self::MAX_BOOKING_DURATION_MINUTES
            || ($end - $start) % 900 !== 0
            || $startOffset % 900 !== 0
        ) {
            throw new BookingException(
                'Lịch tập phải theo bước 15 phút và kéo dài từ 30 đến 180 phút.',
                'INVALID_BOOKING_DURATION',
                422
            );
        }
    }

    private function assertNoScheduleOverlap(
        int $trainerId,
        string $workDate,
        string $startTime,
        string $endTime,
        ?int $excludeScheduleId = null
    ): void {
        $sql = "SELECT schedule_id
                FROM trainer_schedule
                WHERE trainer_id = :trainer_id
                  AND work_date = :work_date
                  AND start_time < :end_time
                  AND end_time > :start_time";
        $params = [
            'trainer_id' => $trainerId,
            'work_date' => $workDate,
            'end_time' => $endTime,
            'start_time' => $startTime
        ];

        if ($excludeScheduleId !== null) {
            $sql .= ' AND schedule_id <> :exclude_schedule_id';
            $params['exclude_schedule_id'] = $excludeScheduleId;
        }

        $stmt = $this->db->prepare($sql . ' LIMIT 1 FOR UPDATE');
        $stmt->execute($params);
        if ($stmt->fetch()) {
            throw new BookingException(
                'Khung giờ làm việc bị trùng với lịch khác của bạn.',
                'TRAINER_SCHEDULE_CONFLICT',
                409
            );
        }

        $leaveStmt = $this->db->prepare(
            'SELECT id
             FROM trainer_leaves
             WHERE pt_id = :trainer_id
               AND leave_date = :work_date
               AND (
                   start_time IS NULL
                   OR end_time IS NULL
                   OR (start_time < :end_time AND end_time > :start_time)
               )
             LIMIT 1 FOR UPDATE'
        );
        $leaveStmt->execute([
            'trainer_id' => $trainerId,
            'work_date' => $workDate,
            'end_time' => $endTime,
            'start_time' => $startTime
        ]);
        if ($leaveStmt->fetch()) {
            throw new BookingException(
                'Khung giờ làm việc trùng với thời gian PT đã đăng ký nghỉ.',
                'TRAINER_LEAVE_CONFLICT',
                409
            );
        }
    }

    private function assertNoActiveBookingConflict(
        int $memberId,
        int $trainerId,
        array $schedule,
        ?int $excludeBookingId = null
    ): void {
        $sql = "SELECT id FROM bookings
                WHERE (status IN ('Pending', 'Confirmed')
                       OR (status = 'AwaitingPayment' AND hold_expires_at > UTC_TIMESTAMP()))
                  AND start_at < :end_at AND end_at > :start_at
                  AND (pt_id = :trainer_id OR member_id = :member_id)";
        $params = [
            'end_at' => $schedule['end_at'],
            'start_at' => $schedule['start_at'],
            'trainer_id' => $trainerId,
            'member_id' => $memberId
        ];

        if ($excludeBookingId !== null) {
            $sql .= ' AND id <> :exclude_booking_id';
            $params['exclude_booking_id'] = $excludeBookingId;
        }

        $stmt = $this->db->prepare($sql . ' LIMIT 1 FOR UPDATE');
        $stmt->execute($params);
        if ($stmt->fetch()) {
            throw new BookingException(
                'Khung giờ vừa được giữ bởi booking khác. Vui lòng chọn giờ khác.',
                'BOOKING_SLOT_UNAVAILABLE',
                409
            );
        }
    }

    private function validateMembershipForDate(int $memberId, string $workDate): int
    {
        $stmt = $this->db->prepare(
            "SELECT membership_id
             FROM membership
             WHERE member_id = :member_id
               AND status = 'active'
               AND start_date <= :start_date
               AND end_date >= :end_date
             ORDER BY end_date DESC, membership_id DESC
             LIMIT 1
             FOR UPDATE"
        );
        $stmt->execute([
            'member_id' => $memberId,
            'start_date' => $workDate,
            'end_date' => $workDate
        ]);
        $membershipId = $stmt->fetchColumn();

        if ($membershipId === false) {
            throw new BookingException(
                'Membership của hội viên không còn hiệu lực vào ngày tập.',
                'MEMBERSHIP_NOT_ACTIVE',
                409
            );
        }

        return (int) $membershipId;
    }

    private function lockAvailableSchedule(int $scheduleId): array
    {
        $stmt = $this->db->prepare(
            "SELECT
                s.schedule_id,
                s.trainer_id,
                s.work_date,
                s.start_time,
                s.end_time,
                s.status,
                stored.start_at,
                stored.end_at,
                t.is_active AS trainer_is_active
             FROM trainer_schedule s
             INNER JOIN schedules stored ON stored.id = s.schedule_id
             INNER JOIN personal_trainer t ON t.trainer_id = s.trainer_id
             WHERE s.schedule_id = :schedule_id
               AND s.status = 'available'
               AND t.is_active = 1
             FOR UPDATE"
        );
        $stmt->execute(['schedule_id' => $scheduleId]);
        $schedule = $stmt->fetch();

        if (!$schedule) {
            throw new BookingException(
                'Khung giờ vừa được đặt hoặc không còn khả dụng.',
                'BOOKING_SLOT_UNAVAILABLE',
                409
            );
        }

        return $schedule;
    }

    private function getBookingParties(int $bookingId): array
    {
        $stmt = $this->db->prepare('SELECT member_id, pt_id FROM bookings WHERE id = ?');
        $stmt->execute([$bookingId]);
        $parties = $stmt->fetch();
        if (!$parties) {
            throw new BookingException('Không tìm thấy booking.', 'BOOKING_NOT_FOUND', 404);
        }
        return $parties;
    }

    private function lockOwnedBooking(int $memberId, int $bookingId): array
    {
        $this->lockMember($memberId);
        $parties = $this->getBookingParties($bookingId);
        if ((int) $parties['member_id'] !== $memberId) {
            throw new BookingException('Không tìm thấy booking của bạn.', 'BOOKING_NOT_FOUND', 404);
        }
        $this->lockUserRecord((int) $parties['pt_id']);
        return $this->lockBooking($bookingId);
    }

    // Lock the owner's user row, then the PT's user row, before reading the booking with locks.
    private function lockUserRecord(int $userId): void
    {
        $stmt = $this->db->prepare('SELECT id FROM users WHERE id = ? FOR UPDATE');
        $stmt->execute([$userId]);
        $stmt->fetchColumn();
    }

    private function lockBooking(int $bookingId): array
    {
        $stmt = $this->db->prepare(
            'SELECT
                b.booking_id,
                b.member_id,
                b.schedule_id,
                b.membership_id,
                b.status,
                b.note,
                b.cancel_reason,
                t.trainer_id,
                t.is_active AS trainer_is_active,
                t.member_id AS trainer_member_id,
                stored.start_at,
                stored.end_at,
                DATE(stored.start_at + INTERVAL 7 HOUR) AS work_date,
                TIME(stored.start_at + INTERVAL 7 HOUR) AS start_time,
                TIME(stored.end_at + INTERVAL 7 HOUR) AS end_time,
                s.status AS schedule_status,
                TIMESTAMPDIFF(
                    SECOND,
                    (UTC_TIMESTAMP() + INTERVAL 7 HOUR),
                    TIMESTAMP(DATE(stored.start_at + INTERVAL 7 HOUR), TIME(stored.start_at + INTERVAL 7 HOUR))
                ) AS seconds_until_start,
                TIMESTAMPDIFF(
                    SECOND,
                    (UTC_TIMESTAMP() + INTERVAL 7 HOUR),
                    TIMESTAMP(DATE(stored.start_at + INTERVAL 7 HOUR), TIME(stored.end_at + INTERVAL 7 HOUR))
                ) AS seconds_until_end
             FROM booking b
             INNER JOIN bookings stored ON stored.id = b.booking_id
             INNER JOIN trainer_schedule s ON s.schedule_id = b.schedule_id
             INNER JOIN personal_trainer t ON t.trainer_id = s.trainer_id
             WHERE b.booking_id = :booking_id
             FOR UPDATE'
        );
        $stmt->execute(['booking_id' => $bookingId]);
        $booking = $stmt->fetch();

        if (!$booking) {
            throw new BookingException(
                'Không tìm thấy booking.',
                'BOOKING_NOT_FOUND',
                404
            );
        }

        return $booking;
    }

    private function lockMember(int $memberId): void
    {
        $stmt = $this->db->prepare(
            "SELECT member_id
             FROM member
             WHERE member_id = :member_id
               AND status = 'active'
             FOR UPDATE"
        );
        $stmt->execute(['member_id' => $memberId]);
        if (!$stmt->fetch()) {
            throw new BookingException(
                'Tài khoản không hoạt động.',
                'MEMBER_NOT_ACTIVE',
                403
            );
        }
    }

    private function lockTrainerForAccount(int $memberId): int
    {
        $this->lockUserRecord($memberId);
        $stmt = $this->db->prepare(
            "SELECT t.trainer_id
             FROM personal_trainer t
             INNER JOIN member m ON m.member_id = t.member_id
             WHERE t.member_id = :member_id
               AND t.is_active = 1
               AND m.role = 'trainer'
               AND m.status = 'active'
             FOR UPDATE"
        );
        $stmt->execute(['member_id' => $memberId]);
        $trainerId = $stmt->fetchColumn();

        if ($trainerId === false) {
            throw new BookingException(
                'Tài khoản chưa được liên kết với huấn luyện viên đang hoạt động.',
                'TRAINER_ACCOUNT_NOT_LINKED',
                403
            );
        }

        return (int) $trainerId;
    }

    private function lockTrainer(int $trainerId): void
    {
        $this->lockUserRecord($trainerId);
        $stmt = $this->db->prepare(
            'SELECT trainer_id
             FROM personal_trainer
             WHERE trainer_id = :trainer_id
               AND is_active = 1
             FOR UPDATE'
        );
        $stmt->execute(['trainer_id' => $trainerId]);
        if (!$stmt->fetch()) {
            throw new BookingException(
                'Huấn luyện viên hiện không hoạt động.',
                'TRAINER_NOT_AVAILABLE',
                409
            );
        }
    }

    private function getTrainerIdForAccount(int $memberId): int
    {
        $stmt = $this->db->prepare(
            "SELECT t.trainer_id
             FROM personal_trainer t
             INNER JOIN member m ON m.member_id = t.member_id
             WHERE t.member_id = :member_id
               AND t.is_active = 1
               AND m.role = 'trainer'
               AND m.status = 'active'
             LIMIT 1"
        );
        $stmt->execute(['member_id' => $memberId]);
        $trainerId = $stmt->fetchColumn();

        if ($trainerId === false) {
            throw new BookingException(
                'Tài khoản chưa được liên kết với huấn luyện viên đang hoạt động.',
                'TRAINER_ACCOUNT_NOT_LINKED',
                403
            );
        }

        return (int) $trainerId;
    }

    private function getTrainerAccountId(int $trainerId): ?int
    {
        $stmt = $this->db->prepare(
            'SELECT member_id
             FROM personal_trainer
             WHERE trainer_id = :trainer_id'
        );
        $stmt->execute(['trainer_id' => $trainerId]);
        $memberId = $stmt->fetchColumn();

        return $memberId === false || $memberId === null
            ? null
            : (int) $memberId;
    }

    private function scheduleHasBookings(int $scheduleId): bool
    {
        $stmt = $this->db->prepare(
            'SELECT booking_id FROM booking WHERE schedule_id = :schedule_id LIMIT 1'
        );
        $stmt->execute(['schedule_id' => $scheduleId]);

        return $stmt->fetchColumn() !== false;
    }

    private function assertNoPendingChangeRequest(int $bookingId): void
    {
        $stmt = $this->db->prepare(
            "SELECT request_id
             FROM booking_change_request
             WHERE booking_id = :booking_id
               AND status = 'pending'
             LIMIT 1
             FOR UPDATE"
        );
        $stmt->execute(['booking_id' => $bookingId]);
        if ($stmt->fetch()) {
            throw new BookingException(
                'Booking đã có yêu cầu đổi lịch đang chờ xử lý.',
                'BOOKING_CHANGE_REQUEST_EXISTS',
                409
            );
        }
    }

    private function requestBookingRefund(int $bookingId, string $reason): void
    {
        $this->db->prepare(
            "INSERT INTO refunds (payment_id, booking_id, amount, reason)
             SELECT id, booking_id, amount, ? FROM payments
             WHERE booking_id = ? AND status = 'Success' AND amount > 0
             ON DUPLICATE KEY UPDATE payment_id = VALUES(payment_id)"
        )->execute([$reason, $bookingId]);
    }

    private function cancelPendingChangeRequests(int $bookingId): void
    {
        $stmt = $this->db->prepare(
            "UPDATE booking_change_requests
             SET status = 'Withdrawn'
             WHERE booking_id = :booking_id
               AND status = 'pending'"
        );
        $stmt->execute(['booking_id' => $bookingId]);
    }

    private function bookingSnapshot(array $booking): array
    {
        return [
            'booking_id' => (int) $booking['booking_id'],
            'member_id' => (int) $booking['member_id'],
            'schedule_id' => (int) $booking['schedule_id'],
            'status' => $booking['status'],
            'work_date' => $booking['work_date'],
            'start_time' => $booking['start_time'],
            'end_time' => $booking['end_time']
        ];
    }

    private function recordBookingAudit(
        int $bookingId,
        ?int $actorMemberId,
        string $action,
        ?string $reason,
        ?array $before,
        ?array $after
    ): void {
        $stmt = $this->db->prepare(
            'INSERT INTO audit_logs
                (entity_id, actor_id, action, entity_type, old_value, new_value)
             VALUES
                (:booking_id, :actor_member_id, :action, \'Booking\', :before_data, JSON_OBJECT(\'reason\', :reason, \'booking\', JSON_EXTRACT(:after_data, \'$\')))'
        );
        $stmt->execute([
            'booking_id' => $bookingId,
            'actor_member_id' => $actorMemberId,
            'action' => $action,
            'reason' => $reason,
            'before_data' => $before === null
                ? null
                : json_encode($before, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'after_data' => $after === null
                ? null
                : json_encode($after, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)
        ]);
    }

    private function notifyBookingTransition(
        array $booking,
        string $action,
        string $reason
    ): void {
        $memberId = (int) $booking['member_id'];
        $bookingId = (int) $booking['booking_id'];
        $details = match ($action) {
            'confirm' => [
                'Lịch tập được xác nhận',
                'Booking của bạn đã được xác nhận.'
            ],
            'reject' => [
                'Yêu cầu đặt lịch bị từ chối',
                'Yêu cầu đặt lịch của bạn bị từ chối: ' . trim($reason)
            ],
            'complete' => [
                'Buổi tập đã hoàn thành',
                'Buổi tập với PT đã được đánh dấu hoàn thành.'
            ],
            'cancel' => [
                'Lịch tập đã bị hủy',
                'Booking của bạn đã bị hủy: ' . trim($reason)
            ],
            default => null
        };

        if ($details === null) {
            throw new LogicException('Trạng thái booking không có thông báo tương ứng.');
        }

        $this->createNotification(
            $memberId,
            $bookingId,
            $details[0],
            $details[1]
        );

        if (isset($booking['trainer_id'])) {
            $trainerAccountId = $this->getTrainerAccountId((int) $booking['trainer_id']);
            if ($trainerAccountId !== null && $trainerAccountId !== $memberId) {
                $this->createNotification(
                    $trainerAccountId,
                    $bookingId,
                    $details[0],
                    $details[1]
                );
            }
        }

        if (in_array($action, ['cancel', 'reject'], true)) {
            $refundStmt = $this->db->prepare('SELECT id, amount FROM refunds WHERE booking_id = ? LIMIT 1');
            $refundStmt->execute([$bookingId]);
            $refundRow = $refundStmt->fetch(PDO::FETCH_ASSOC);
            if ($refundRow) {
                NotificationService::notifyAdmins(
                    $this->db,
                    'Refund',
                    'Yêu cầu hoàn tiền Booking #' . $bookingId,
                    'Booking #' . $bookingId . ' bị ' . ($action === 'reject' ? 'từ chối' : 'hủy') . ', phát sinh hoàn tiền ' . number_format((float) $refundRow['amount'], 0, ',', '.') . ' ₫.',
                    $bookingId
                );
            }
        }
    }

    private function insertAccount(
        string $fullName,
        string $email,
        string $phone,
        string $password,
        string $role
    ): int {
        $stmt = $this->db->prepare(
            'INSERT INTO users
                (full_name, email, phone, password_hash, role)
             VALUES
                (:full_name, :email, :phone, :password_hash, :role)'
        );
        $stmt->execute([
            'full_name' => trim($fullName),
            'email' => strtolower(trim($email)),
            'phone' => trim($phone),
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'role' => $role
        ]);

        return (int) $this->db->lastInsertId();
    }

    private function saveStaffPermissions(int $staffId, bool $canConfirm, bool $canCancel, int $actorId): void
    {
        $ownsTransaction = !$this->db->inTransaction();
        if ($ownsTransaction) {
            $this->db->beginTransaction();
        }
        try {
            $lock = $this->db->prepare('SELECT id FROM users WHERE id = ? FOR UPDATE');
            $lock->execute([$staffId]);
            $lock->fetchColumn();
            $get = $this->db->prepare('SELECT permission FROM staff_permissions WHERE staff_id = ? ORDER BY permission');
            $get->execute([$staffId]);
            $before = $get->fetchAll(PDO::FETCH_COLUMN);
            $remove = $this->db->prepare(
                "DELETE FROM staff_permissions WHERE staff_id = ?
                 AND permission IN ('BOOKING_MANAGE', 'BOOKING_CONFIRM', 'BOOKING_CANCEL')"
            );
            $remove->execute([$staffId]);
            $grant = $this->db->prepare(
                'INSERT INTO staff_permissions (staff_id, permission, granted_by) VALUES (?, ?, ?)'
            );
            foreach (['BOOKING_CONFIRM' => $canConfirm, 'BOOKING_CANCEL' => $canCancel] as $permission => $enabled) {
                if ($enabled) {
                    $grant->execute([$staffId, $permission, $actorId]);
                }
            }
            if (in_array('BOOKING_MANAGE', $before, true) && !in_array('BOOKING_VIEW', $before, true)) {
                $grant->execute([$staffId, 'BOOKING_VIEW', $actorId]);
            }
            $get->execute([$staffId]);
            $after = $get->fetchAll(PDO::FETCH_COLUMN);
            if ($before !== $after) {
                $this->db->prepare(
                    "INSERT INTO audit_logs (actor_id, action, entity_type, entity_id, old_value, new_value)
                     VALUES (?, 'STAFF_PERMISSION_UPDATED', 'User', ?, ?, ?)"
                )->execute([$actorId, $staffId, json_encode($before), json_encode($after)]);
            }
            if ($ownsTransaction) {
                $this->db->commit();
            }
        } catch (Throwable $e) {
            if ($ownsTransaction) {
                $this->rollBackIfActive();
            }
            throw $e;
        }
    }

    private function rollBackIfActive(): void
    {
        if ($this->db->inTransaction()) {
            $this->db->rollBack();
        }
    }

    private function invalidBookingData(string $message): BookingException
    {
        return new BookingException($message, 'INVALID_BOOKING_DATA', 422);
    }

    private function isValidTime(string $time): bool
    {
        return preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/', $time) === 1;
    }

    public function cancelBooking(
        int $memberId,
        int $bookingId,
        string $reason = ''
    ): void {
        $this->expireHolds();
        if (
            $memberId <= 0
            || $bookingId <= 0
            || $this->textLength($reason) > 255
        ) {
            throw new BookingException(
                'Thông tin hủy lịch không hợp lệ.',
                'INVALID_BOOKING_DATA',
                422
            );
        }

        $this->db->beginTransaction();

        try {
            $bookingStmt = $this->db->prepare(
                'SELECT
                    b.status,
                    DATE(stored.start_at + INTERVAL 7 HOUR) AS work_date,
                    TIME(stored.start_at + INTERVAL 7 HOUR) AS start_time,
                    s.trainer_id,
                    t.full_name AS trainer_name,
                    TIMESTAMPDIFF(
                        SECOND,
                        (UTC_TIMESTAMP() + INTERVAL 7 HOUR),
                        TIMESTAMP(DATE(stored.start_at + INTERVAL 7 HOUR), TIME(stored.start_at + INTERVAL 7 HOUR))
                    ) AS seconds_until_start
                 FROM booking b
                 INNER JOIN bookings stored ON stored.id = b.booking_id
                 INNER JOIN trainer_schedule s
                    ON s.schedule_id = b.schedule_id
                 INNER JOIN personal_trainer t
                    ON t.trainer_id = s.trainer_id
                 WHERE b.booking_id = :booking_id
                   AND b.member_id = :member_id
                 FOR UPDATE'
            );
            $bookingStmt->execute([
                'booking_id' => $bookingId,
                'member_id' => $memberId
            ]);
            $booking = $bookingStmt->fetch();

            if (!$booking) {
                throw new BookingException(
                    'Không tìm thấy lịch tập của bạn.',
                    'BOOKING_NOT_FOUND',
                    404
                );
            }

            if (!in_array($booking['status'], ['awaitingpayment', 'pending', 'confirmed'], true)) {
                throw new BookingException(
                    'Chỉ có thể hủy lịch đang chờ xác nhận hoặc đã được xác nhận.',
                    'BOOKING_STATE_INVALID',
                    409
                );
            }

            $minimumSeconds = self::MEMBER_CANCELLATION_LIMIT_HOURS * 3600;

            if ($booking['status'] !== 'awaitingpayment' && (int) $booking['seconds_until_start'] < $minimumSeconds) {
                throw new BookingException(
                    'Bạn chỉ có thể tự hủy lịch trước giờ tập ít nhất 24 tiếng.',
                    'BOOKING_CANCELLATION_DEADLINE_PASSED',
                    409
                );
            }

            $cancelReason = $reason !== '' ? $reason : 'Hội viên hủy lịch.';
            $updateStmt = $this->db->prepare(
                "UPDATE bookings
                 SET status = 'cancelled',
                     cancel_reason = :cancel_reason
                 WHERE id = :booking_id"
            );
            $updateStmt->execute([
                'cancel_reason' => $cancelReason,
                'booking_id' => $bookingId
            ]);
            $this->db->prepare("UPDATE payments SET status = 'Failed' WHERE booking_id = ? AND status = 'Pending'")
                ->execute([$bookingId]);
            $this->requestBookingRefund($bookingId, $cancelReason);
            $this->cancelPendingChangeRequests($bookingId);
            $this->recordBookingAudit(
                $bookingId,
                $memberId,
                'member_cancelled',
                $cancelReason,
                ['status' => $booking['status']],
                ['status' => 'cancelled', 'cancel_reason' => $cancelReason]
            );

            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            throw $e;
        }

        $this->createNotification(
            $memberId,
            $bookingId,
            'Bạn đã hủy lịch tập',
            sprintf(
                'Lịch tập với huấn luyện viên %s lúc %s ngày %s đã được hủy.',
                $booking['trainer_name'],
                substr($booking['start_time'], 0, 5),
                date('d/m/Y', strtotime($booking['work_date']))
            )
        );

        $trainerAccountId = $this->getTrainerAccountId((int) $booking['trainer_id']);
        if ($trainerAccountId !== null) {
            $this->createNotification(
                $trainerAccountId,
                $bookingId,
                'Booking đã bị hội viên hủy',
                'Hội viên đã hủy booking này.'
            );
        }
    }

    private function isValidDate(string $date): bool
    {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);

        return $parsed !== false
            && $parsed->format('Y-m-d') === $date
            && DateTimeImmutable::getLastErrors() === false;
    }

    private function textLength(string $value): int
    {
        $count = preg_match_all('/./us', $value);

        return $count === false ? PHP_INT_MAX : $count;
    }

    private function createNotification(
        int $memberId,
        int $bookingId,
        string $title,
        string $message,
        string $type = 'Booking'
    ): void {
        NotificationService::notifyUser($this->db, $memberId, $type, $title, $message, $bookingId);
    }
}
