<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bills.php';

$today = new DateTimeImmutable('2026-12-19', new DateTimeZone('Asia/Manila'));
$bill = static fn(int $id, string $due, string $amount, string $status = 'upcoming'): array =>
    ['id' => $id, 'due_date' => $due, 'amount' => $amount, 'status' => $status];
$summary = billsWindowSummary([
    $bill(1, '2026-12-18', '0.05'),
    $bill(2, '2026-12-19', '119.00'),
    $bill(3, '2026-12-28', '6000.00'),
    $bill(4, '2027-01-10', '115.00'),
    $bill(5, '2027-01-16', '199.00'),
    $bill(6, '2027-01-18', '900.00', 'paid'),
    $bill(7, '2027-01-19', '1290.00'),
], $today);
function assertSameValue($expected, $actual, string $name): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($name . ': ' . var_export($actual, true));
    }
}
assertSameValue('2026-12-19', $summary['from'], 'Range starts today');
assertSameValue('2027-01-18', $summary['through'], 'Range crosses year boundary');
assertSameValue([2, 3, 4, 5], array_column($summary['due_bills'], 'id'), 'Rows match the card and stay in due-date order');
assertSameValue(4, $summary['month_count'], 'Count');
assertSameValue(6433.0, (float) $summary['month_total'], 'Unpaid amount');
assertSameValue(0.05, (float) $summary['overdue_total'], 'Overdue does not enter the upcoming card');
assertSameValue(1, $summary['overdue_count'], 'Overdue count');
$endOnly = billsWindowSummary([$bill(8, '2027-01-18', '0.01')], $today);
assertSameValue(0.01, (float) $endOnly['month_total'], 'End date is included, retaining cents');
assertSameValue(0, billsWindowSummary([], $today)['month_count'], 'No bills means an empty period');
echo "9 bill window checks passed\n";
