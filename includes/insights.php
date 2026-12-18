<?php
declare(strict_types=1);

/*
 * Smart monthly summary: a few plain sentences built from the user's own data.
 * This month so far is compared with the same days of last month, so a half-finished
 * month is never set against a full one. No outside service is used.
 */

/** An amount kept in its own direction, so Arabic sentences show it cleanly. */
function insightMoney(float $amount): string
{
    $text = formatCurrency($amount);

    return appLang() === 'ar' ? "\u{2068}" . $text . "\u{2069}" : $text;
}

/** Expense totals per category between two dates (inclusive). */
function insightCategoryTotals(int $userId, string $from, string $to): array
{
    $statement = db()->prepare(
        'SELECT COALESCE(c.name, "Uncategorized") AS category_name, SUM(e.amount) AS total
         FROM expenses e
         LEFT JOIN categories c ON c.id = e.category_id
         WHERE e.user_id = :user_id
           AND e.expense_date BETWEEN :from_date AND :to_date
         GROUP BY category_name'
    );
    $statement->execute(['user_id' => $userId, 'from_date' => $from, 'to_date' => $to]);
    $totals = [];

    foreach ($statement->fetchAll() as $row) {
        $totals[(string) $row['category_name']] = (float) $row['total'];
    }

    return $totals;
}

/**
 * Up to four short sentences, each ['text' => string, 'tone' => good|warn|bad|neutral].
 * $now is only for tests.
 */
function buildMonthlyInsights(int $userId, ?DateTimeImmutable $now = null): array
{
    $today = ($now ?? new DateTimeImmutable('today'))->setTime(0, 0);
    $day = (int) $today->format('j');
    $daysInMonth = (int) $today->format('t');
    $monthStart = $today->modify('first day of this month');
    $monthEnd = $today->modify('last day of this month');
    $lastStart = $monthStart->modify('-1 month');
    $lastSameDay = $lastStart->modify('+' . (min($day, (int) $lastStart->format('t')) - 1) . ' days');

    $thisByCategory = insightCategoryTotals($userId, $monthStart->format('Y-m-d'), $today->format('Y-m-d'));
    $lastByCategory = insightCategoryTotals($userId, $lastStart->format('Y-m-d'), $lastSameDay->format('Y-m-d'));
    $thisTotal = array_sum($thisByCategory);
    $lastTotal = array_sum($lastByCategory);
    $insights = [];

    // 1. Spending so far, compared with the same point last month.
    if ($thisTotal <= 0) {
        $insights[] = ['text' => t('No spending recorded yet this month.'), 'tone' => 'neutral'];
    } elseif ($lastTotal <= 0) {
        $insights[] = ['text' => t('You have spent {amount} so far this month.', ['amount' => insightMoney($thisTotal)]), 'tone' => 'neutral'];
    } else {
        $change = ($thisTotal - $lastTotal) / $lastTotal * 100;
        $vars = ['amount' => insightMoney($thisTotal), 'pct' => number_format(abs($change), 0)];

        if (abs($change) < 5) {
            $insights[] = ['text' => t('You have spent {amount} so far this month, about the same as by this point last month.', $vars), 'tone' => 'neutral'];
        } elseif ($change > 0) {
            $insights[] = ['text' => t('You have spent {amount} so far this month, {pct}% more than by this point last month.', $vars), 'tone' => 'warn'];
        } else {
            $insights[] = ['text' => t('You have spent {amount} so far this month, {pct}% less than by this point last month.', $vars), 'tone' => 'good'];
        }
    }

    // 2. The category that changed the most, or the biggest category when there is nothing to compare.
    if ($thisTotal > 0 && $lastTotal > 0) {
        $biggestName = '';
        $biggestDelta = 0.0;

        foreach (array_unique(array_merge(array_keys($thisByCategory), array_keys($lastByCategory))) as $name) {
            $delta = ($thisByCategory[$name] ?? 0.0) - ($lastByCategory[$name] ?? 0.0);
            if (abs($delta) > abs($biggestDelta)) {
                $biggestDelta = $delta;
                $biggestName = (string) $name;
            }
        }

        // Ignore tiny moves: under 1 unit or under 3% of last month's spending so far.
        if ($biggestName !== '' && abs($biggestDelta) >= max(1, $lastTotal * 0.03)) {
            $vars = ['category' => categoryLabel($biggestName), 'amount' => insightMoney(abs($biggestDelta))];
            $insights[] = $biggestDelta > 0
                ? ['text' => t('The biggest change is {category}, up {amount} on the same days last month.', $vars), 'tone' => 'warn']
                : ['text' => t('The biggest change is {category}, down {amount} on the same days last month.', $vars), 'tone' => 'good'];
        }
    } elseif ($thisTotal > 0 && count($thisByCategory) > 1) {
        arsort($thisByCategory);
        $topName = (string) array_key_first($thisByCategory);
        $insights[] = ['text' => t('Most of your spending this month went to {category} ({pct}%).', [
            'category' => categoryLabel($topName),
            'pct' => number_format($thisByCategory[$topName] / $thisTotal * 100, 0),
        ]), 'tone' => 'neutral'];
    }

    // 3. Budget: this month's spending against this month's income.
    $incomeStatement = db()->prepare(
        'SELECT COALESCE(SUM(amount), 0) FROM income
         WHERE user_id = :user_id AND income_date BETWEEN :from_date AND :to_date'
    );
    $incomeStatement->execute(['user_id' => $userId, 'from_date' => $monthStart->format('Y-m-d'), 'to_date' => $monthEnd->format('Y-m-d')]);
    $income = (float) $incomeStatement->fetchColumn();

    $spentStatement = db()->prepare(
        'SELECT COALESCE(SUM(amount), 0) FROM expenses
         WHERE user_id = :user_id AND expense_date BETWEEN :from_date AND :to_date'
    );
    $spentStatement->execute(['user_id' => $userId, 'from_date' => $monthStart->format('Y-m-d'), 'to_date' => $monthEnd->format('Y-m-d')]);
    $spent = (float) $spentStatement->fetchColumn();

    if ($income <= 0) {
        if ($spent > 0) {
            $insights[] = ['text' => t('Add this month\'s income to see how much you have left.'), 'tone' => 'neutral'];
        }
    } elseif ($spent > $income) {
        $insights[] = ['text' => t('You are {amount} over this month\'s income.', ['amount' => insightMoney($spent - $income)]), 'tone' => 'bad'];
    } else {
        $used = number_format($spent / $income * 100, 0);
        // A projection only means something once a good part of the month has passed.
        $projected = $day >= 10 ? $thisTotal / $day * $daysInMonth : 0.0;

        if ($projected > $income) {
            $insights[] = ['text' => t('You have used {pct}% of this month\'s income. At this pace you would go over by about {amount}.', [
                'pct' => $used,
                'amount' => insightMoney($projected - $income),
            ]), 'tone' => 'warn'];
        } else {
            $insights[] = ['text' => t('You have used {pct}% of this month\'s income and have {amount} left.', [
                'pct' => $used,
                'amount' => insightMoney($income - $spent),
            ]), 'tone' => 'good'];
        }
    }

    // 4. Bills still to pay before the month ends.
    if (function_exists('ensureBillsTable')) {
        try {
            ensureBillsTable();
            $billStatement = db()->prepare(
                'SELECT COUNT(*) AS bill_count, COALESCE(SUM(amount), 0) AS bill_total FROM bills
                 WHERE user_id = :user_id AND status = "upcoming" AND due_date <= :month_end'
            );
            $billStatement->execute(['user_id' => $userId, 'month_end' => $monthEnd->format('Y-m-d')]);
            $bills = $billStatement->fetch() ?: ['bill_count' => 0, 'bill_total' => 0];

            if ((int) $bills['bill_count'] > 0) {
                $insights[] = ['text' => tn((int) $bills['bill_count'], '{n} bill of {amount} is still to pay this month.', '{n} bills totalling {amount} are still to pay this month.', [
                    'amount' => insightMoney((float) $bills['bill_total']),
                ]), 'tone' => 'neutral'];
            }
        } catch (Throwable $exception) {
            error_log('Monthly insights bills failed: ' . $exception->getMessage());
        }
    }

    return array_slice($insights, 0, 4);
}
