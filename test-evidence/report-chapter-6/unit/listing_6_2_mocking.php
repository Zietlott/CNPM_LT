<?php

final class BookingUnitTests
{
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
}
