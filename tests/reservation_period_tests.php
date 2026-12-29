<?php
declare(strict_types=1);

require_once __DIR__ . '/../Models/ReservationPeriod.php';
require_once __DIR__ . '/../Models/MarketRequestModel.php';

$cases = [
    ['overlapping dates', '2030-01-10', '2030-01-15', '2030-01-12', '2030-01-14', true],
    ['inclusive shared boundary', '2030-01-10', '2030-01-15', '2030-01-15', '2030-01-20', true],
    ['successive periods', '2030-01-10', '2030-01-15', '2030-01-16', '2030-01-20', false],
    ['same-day period', '2030-01-15', '2030-01-15', '2030-01-15', '2030-01-15', true],
    ['undated legacy accepted request blocks', '2030-01-10', '2030-01-15', null, null, true],
    ['dated request conflicts with undated candidate', null, null, '2030-01-10', '2030-01-15', true],
];

foreach ($cases as [$label, $startA, $endA, $startB, $endB, $expected]) {
    if (ReservationPeriod::overlaps($startA, $endA, $startB, $endB) !== $expected) {
        throw new RuntimeException('Reservation period test failed: ' . $label);
    }
}

$legacyRequest = MarketRequestModel::fromArray([
    'statut' => 'acceptee',
    'start_date' => null,
    'end_date' => null,
]);
if ($legacyRequest->getStatut() !== 'acceptee'
    || $legacyRequest->getStartDate() !== null
    || $legacyRequest->getEndDate() !== null) {
    throw new RuntimeException('Legacy request dates must remain NULL');
}

echo (count($cases) + 1) . " reservation period checks passed\n";
