<?php

class BookingCapacity
{
    public static function calculateAvailableSpaces(
        int $capacity,
        int $occupied
    ): int {
        return max(0, $capacity - $occupied);
    }

    public static function hasAvailableSpace(
        int $capacity,
        int $occupied
    ): bool {
        return self::calculateAvailableSpaces(
            $capacity,
            $occupied
        ) > 0;
    }
}