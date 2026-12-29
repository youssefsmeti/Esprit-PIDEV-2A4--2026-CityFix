<?php
declare(strict_types=1);

final class ReservationPeriod
{
    public static function overlaps(
        ?string $startA,
        ?string $endA,
        ?string $startB,
        ?string $endB
    ): bool {
        if ($startA !== null && $endB !== null && $startA > $endB) {
            return false;
        }
        if ($startB !== null && $endA !== null && $startB > $endA) {
            return false;
        }
        return true;
    }
}
