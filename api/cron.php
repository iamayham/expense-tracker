<?php
declare(strict_types=1);

/*
 * Called on a schedule (GitHub Actions, twice a day) so bill reminders and the
 * monthly summary go out even when nobody opens the site.
 * It needs no login: each job runs at most once an hour and sends every
 * reminder only once, so an extra call does no harm.
 */

require_once __DIR__ . '/../includes/functions.php';

runScheduledNotifications();
runBillReminders();

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
echo json_encode(['ok' => true, 'ran_at' => date('c')]);
