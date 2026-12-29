<?php
declare(strict_types=1);

require_once __DIR__ . '/../Models/RequestPriority.php';

$now = new DateTimeImmutable('2030-01-21 12:00:00', new DateTimeZone('UTC'));
$assert = static function (bool $condition, string $label): void {
    if (!$condition) {
        throw new RuntimeException('Request priority test failed: ' . $label);
    }
};

$scoreCases = [
    ['2030-01-21 12:00:00+00:00', 0, '0 h scores zero'],
    ['2030-01-21 10:01:00+00:00', 0, '1 h 59 scores zero'],
    ['2030-01-21 10:00:00+00:00', 5, '2 h score five'],
    ['2030-01-21 08:00:00+00:00', 10, '4 h score ten'],
    ['2030-01-20 22:00:00+00:00', 35, '14 h score thirty-five'],
    ['2030-01-19 20:00:00+00:00', 100, '40 h score capped at one hundred'],
];
foreach ($scoreCases as [$createdAt, $expectedScore, $label]) {
    $assert(RequestPriority::score($createdAt, $now) === $expectedScore, $label);
}
$details = RequestPriority::details('2030-01-20 22:00:00+00:00', $now);
$assert($details['hours'] === 14 && $details['score'] === 35, 'priority details report hours and score');
$assert(RequestPriority::score('2030-01-19 20:00:00+00:00', $now) === 100, 'forty hours cap at one hundred');
$assert(RequestPriority::score('2030-01-21 12:00:01+00:00', $now) === 0, 'future creation timestamp does not produce negative priority');
$assert(RequestPriority::level(30) === 'faible', '30 points is low priority');
$assert(RequestPriority::level(35) === 'moyenne', '35 points is medium priority');
$assert(RequestPriority::level(65) === 'moyenne', '65 points is medium priority');
$assert(RequestPriority::level(70) === 'elevee', '70 points is high priority');
$assert(RequestPriority::level(100) === 'elevee', '100 points is high priority');

$request = static function (int $id, string $createdAt, string $status = 'en_attente'): MarketRequestModel {
    return MarketRequestModel::fromArray([
        'id' => $id,
        'created_at' => $createdAt,
        'statut' => $status,
    ]);
};

$sorted = RequestPriority::sortPending([
    $request(20, '2030-01-21 10:30:00+00:00'),
    $request(30, '2030-01-20 22:00:00+00:00'),
    $request(10, '2030-01-21 10:00:00+00:00'),
    $request(40, '2030-01-21 12:00:00+00:00', 'acceptee'),
    $request(5, '2030-01-19 20:00:00+00:00'),
    $request(11, '2030-01-21 10:00:00+00:00'),
], $now);
$sortedIds = array_map(static function (MarketRequestModel $item): int {
    return $item->getId();
}, $sorted);
$assert($sortedIds === [5, 30, 10, 11, 20, 40], 'priority score, oldest-first ties, and non-pending placement');

echo "15 request priority checks passed\n";
