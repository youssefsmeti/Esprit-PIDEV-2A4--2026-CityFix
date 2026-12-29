<?php
declare(strict_types=1);

require_once __DIR__ . '/MarketRequestModel.php';

final class RequestPriority
{
    public static function hoursWaiting(string $createdAt, DateTimeImmutable $now): int
    {
        $created = self::parseCreatedAt($createdAt);
        $elapsedSeconds = max(0, $now->getTimestamp() - $created->getTimestamp());
        return intdiv($elapsedSeconds, 3600);
    }

    public static function score(string $createdAt, DateTimeImmutable $now): int
    {
        return min(100, 5 * intdiv(self::hoursWaiting($createdAt, $now), 2));
    }

    public static function details(string $createdAt, DateTimeImmutable $now): array
    {
        $hours = self::hoursWaiting($createdAt, $now);
        $score = min(100, 5 * intdiv($hours, 2));

        return [
            'hours' => $hours,
            'score' => $score,
            'level' => self::level($score),
        ];
    }

    public static function level(int $score): string
    {
        if ($score <= 30) {
            return 'faible';
        }
        if ($score <= 65) {
            return 'moyenne';
        }
        return 'elevee';
    }

    /**
     * Place pending requests first, ordered by score descending and creation time ascending.
     *
     * @param MarketRequestModel[] $requests
     * @return MarketRequestModel[]
     */
    public static function sortPending(array $requests, DateTimeImmutable $now): array
    {
        $pending = [];
        $other = [];

        foreach ($requests as $request) {
            if (!$request instanceof MarketRequestModel) {
                throw new InvalidArgumentException('Expected MarketRequestModel instances.');
            }

            if ($request->isPending()) {
                $pending[] = $request;
            } else {
                $other[] = $request;
            }
        }

        usort($pending, static function (MarketRequestModel $left, MarketRequestModel $right) use ($now): int {
            $scoreOrder = self::score($right->getCreatedAt(), $now)
                <=> self::score($left->getCreatedAt(), $now);
            if ($scoreOrder !== 0) {
                return $scoreOrder;
            }

            $dateOrder = self::parseCreatedAt($left->getCreatedAt())->getTimestamp()
                <=> self::parseCreatedAt($right->getCreatedAt())->getTimestamp();
            return $dateOrder !== 0 ? $dateOrder : $left->getId() <=> $right->getId();
        });

        return array_merge($pending, $other);
    }

    private static function parseCreatedAt(string $createdAt): DateTimeImmutable
    {
        if (trim($createdAt) === '') {
            throw new InvalidArgumentException('Request creation date cannot be empty.');
        }

        return new DateTimeImmutable($createdAt);
    }
}
