<?php

final class BookingUnitTests
{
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
}
