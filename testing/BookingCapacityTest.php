<?php

require_once __DIR__ . "/../includes/BookingCapacity.php";

use PHPUnit\Framework\TestCase;

class BookingCapacityTest extends TestCase
{
    public function testOneSpaceRemainsWhenThreeOfFourSpacesAreOccupied(): void
    {
        self::assertSame(
            1,
            BookingCapacity::calculateAvailableSpaces(4, 3)
        );

        self::assertTrue(
            BookingCapacity::hasAvailableSpace(4, 3)
        );
    }

    public function testNoSpaceRemainsWhenRoomIsFull(): void
    {
        self::assertSame(
            0,
            BookingCapacity::calculateAvailableSpaces(4, 4)
        );

        self::assertFalse(
            BookingCapacity::hasAvailableSpace(4, 4)
        );
    }

    public function testAvailableSpacesCannotBeNegative(): void
    {
        self::assertSame(
            0,
            BookingCapacity::calculateAvailableSpaces(4, 5)
        );

        self::assertFalse(
            BookingCapacity::hasAvailableSpace(4, 5)
        );
    }

    public function testAllSpacesAreAvailableWhenRoomIsEmpty(): void
    {
        self::assertSame(
            4,
            BookingCapacity::calculateAvailableSpaces(4, 0)
        );

        self::assertTrue(
            BookingCapacity::hasAvailableSpace(4, 0)
        );
    }
}