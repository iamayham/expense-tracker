<?php
declare(strict_types=1);

/*
 * Multiple currencies, receipt photos and monthly exports.
 *
 * Money is still added up in the user's main currency: an expense in another
 * currency keeps its own amount in original_amount / original_currency and is
 * converted once, when it is saved, so every total and chart stays correct.
 */

function ensureExtrasSchema(): void
{
    static $done = false;

    if ($done) {
        return;
    }

    if (schemaChecked('extras')) {
        $done = true;
        return;
    }

    try {
        $columns = [
            "SHOW COLUMNS FROM expenses LIKE 'original_amount'" => 'ALTER TABLE expenses ADD COLUMN original_amount DECIMAL(12, 2) NULL AFTER amount',
            "SHOW COLUMNS FROM expenses LIKE 'original_currency'" => 'ALTER TABLE expenses ADD COLUMN original_currency VARCHAR(3) NULL AFTER original_amount',
        ];

        foreach ($columns as $check => $alter) {
            $result = db()->query($check);

            if ($result !== false && $result->fetch() === false) {
                db()->exec($alter);
            }
        }

        db()->exec(
            "CREATE TABLE IF NOT EXISTS expense_receipts (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                expense_id INT UNSIGNED NOT NULL,
                user_id INT UNSIGNED NOT NULL,
                mime_type VARCHAR(40) NOT NULL,
                file_size INT UNSIGNED NOT NULL,
                file_data MEDIUMBLOB NOT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT fk_receipts_expense FOREIGN KEY (expense_id) REFERENCES expenses(id) ON DELETE CASCADE,
                CONSTRAINT fk_receipts_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
                UNIQUE KEY unique_receipt_expense (expense_id)
            ) ENGINE=InnoDB"
        );
        $done = true;
        markSchemaChecked('extras');
    } catch (PDOException $exception) {
        error_log('Extras schema check failed: ' . $exception->getMessage());
    }
}

/* ---------- currencies ---------- */

function currencySymbol(string $currency): string
{
    return [
        'USD' => '$',
        'SAR' => 'SAR ',
        'PHP' => 'PHP ',
        'EUR' => 'EUR ',
        'GBP' => 'GBP ',
    ][$currency] ?? ($currency . ' ');
}

function formatMoneyIn(float $amount, string $currency): string
{
    $text = currencySymbol($currency) . number_format($amount, 2);

    return isRtl() ? "\u{2066}" . $text . "\u{2069}" : $text;
}

/**
 * Rates per 1 USD. Fetched from a free public source at most twice a day and kept
 * in app_state, so a slow or missing source never blocks saving for long.
 */
function exchangeRates(): array
{
    static $rates;

    if ($rates !== null) {
        return $rates;
    }

    $cached = null;

    try {
        $statement = db()->query('SELECT state_value FROM app_state WHERE state_key = "fx_rates_usd"');
        $value = $statement ? $statement->fetchColumn() : false;
        $cached = is_string($value) ? json_decode($value, true) : null;
    } catch (Throwable $exception) {
        $cached = null;
    }

    if (is_array($cached) && isset($cached['rates'], $cached['fetched']) && time() - (int) $cached['fetched'] < 12 * 3600) {
        return $rates = $cached['rates'];
    }

    $fresh = fetchExchangeRates();

    if ($fresh) {
        try {
            $store = db()->prepare(
                'INSERT INTO app_state (state_key, state_value) VALUES ("fx_rates_usd", :value)
                 ON DUPLICATE KEY UPDATE state_value = VALUES(state_value)'
            );
            $store->execute(['value' => json_encode(['fetched' => time(), 'rates' => $fresh])]);
        } catch (Throwable $exception) {
            error_log('Could not keep exchange rates: ' . $exception->getMessage());
        }

        return $rates = $fresh;
    }

    // The source is down: an older copy is still better than refusing the expense.
    return $rates = (is_array($cached) && isset($cached['rates'])) ? $cached['rates'] : [];
}

function fetchExchangeRates(): array
{
    if (!function_exists('curl_init')) {
        return [];
    }

    $handle = curl_init('https://open.er-api.com/v6/latest/USD');
    curl_setopt_array($handle, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 6,
        CURLOPT_CONNECTTIMEOUT => 4,
    ]);
    $body = curl_exec($handle);
    $status = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
    curl_close($handle);

    if (!is_string($body) || $status !== 200) {
        return [];
    }

    $payload = json_decode($body, true);
    $result = [];

    foreach (array_keys(availableCurrencies()) as $code) {
        $rate = $payload['rates'][$code] ?? null;

        if (is_numeric($rate) && (float) $rate > 0) {
            $result[$code] = (float) $rate;
        }
    }

    return count($result) === count(availableCurrencies()) ? $result : [];
}

/** Converts between two supported currencies, or returns null when no rate is known. */
function convertCurrency(float $amount, string $from, string $to): ?float
{
    if ($from === $to) {
        return $amount;
    }

    $rates = exchangeRates();

    if (empty($rates[$from]) || empty($rates[$to])) {
        return null;
    }

    return round($amount / $rates[$from] * $rates[$to], 2);
}

/* ---------- receipt photos ---------- */

function receiptMaxBytes(): int
{
    return 3 * 1024 * 1024;
}

/** Checks an uploaded receipt. Returns [errors, ['mime' => ..., 'data' => ...]|null]. */
function readUploadedReceipt(?array $file): array
{
    if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return [[], null];
    }

    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK || !is_uploaded_file((string) ($file['tmp_name'] ?? ''))) {
        $tooBig = in_array($file['error'] ?? 0, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true);

        return [[$tooBig ? t('The receipt photo is too large. Please use one under 3 MB.') : t('The receipt photo could not be uploaded.')], null];
    }

    if ((int) $file['size'] > receiptMaxBytes()) {
        return [[t('The receipt photo is too large. Please use one under 3 MB.')], null];
    }

    $data = (string) file_get_contents((string) $file['tmp_name']);
    $info = @getimagesizefromstring($data);
    $allowed = ['image/jpeg', 'image/png', 'image/webp'];

    if (!$info || !in_array($info['mime'] ?? '', $allowed, true)) {
        return [[t('The receipt must be a photo (JPG, PNG or WebP).')], null];
    }

    return [[], ['mime' => $info['mime'], 'data' => $data]];
}

function saveReceiptForExpense(int $userId, int $expenseId, array $receipt): void
{
    ensureExtrasSchema();
    $statement = db()->prepare(
        'INSERT INTO expense_receipts (expense_id, user_id, mime_type, file_size, file_data)
         VALUES (:expense_id, :user_id, :mime_type, :file_size, :file_data)
         ON DUPLICATE KEY UPDATE mime_type = VALUES(mime_type), file_size = VALUES(file_size),
             file_data = VALUES(file_data), created_at = CURRENT_TIMESTAMP'
    );
    $statement->bindValue('expense_id', $expenseId, PDO::PARAM_INT);
    $statement->bindValue('user_id', $userId, PDO::PARAM_INT);
    $statement->bindValue('mime_type', $receipt['mime']);
    $statement->bindValue('file_size', strlen($receipt['data']), PDO::PARAM_INT);
    $statement->bindValue('file_data', $receipt['data'], PDO::PARAM_LOB);
    $statement->execute();
}

function deleteReceiptForExpense(int $userId, int $expenseId): void
{
    ensureExtrasSchema();
    $statement = db()->prepare('DELETE FROM expense_receipts WHERE expense_id = :expense_id AND user_id = :user_id');
    $statement->execute(['expense_id' => $expenseId, 'user_id' => $userId]);
}

function getReceiptForUser(int $userId, int $expenseId): ?array
{
    ensureExtrasSchema();
    $statement = db()->prepare(
        'SELECT mime_type, file_data FROM expense_receipts WHERE expense_id = :expense_id AND user_id = :user_id LIMIT 1'
    );
    $statement->execute(['expense_id' => $expenseId, 'user_id' => $userId]);
    $row = $statement->fetch();

    return $row ?: null;
}

function receiptUrl(int $expenseId): string
{
    return url('api/receipt.php?id=' . $expenseId);
}

/* ---------- monthly export ---------- */

function validExportMonth(string $month): string
{
    return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) ? $month : date('Y-m');
}

function exportMonthLabel(string $month): string
{
    [$year, $monthNumber] = array_map('intval', explode('-', $month));

    return monthNameLocal($monthNumber) . ' ' . $year;
}

/** Expenses of one month, oldest first, with the rows an export needs. */
function monthExpensesForExport(int $userId, string $month): array
{
    $from = $month . '-01';
    $to = date('Y-m-t', (int) strtotime($from));
    $rows = listExpensesForUser($userId, ['from_date' => $from, 'to_date' => $to]);

    return array_reverse($rows);
}

/** Builds a small .xlsx file (one sheet) without any extra PHP extension. */
function buildXlsx(array $header, array $rows, array $totalRow, bool $rtl): string
{
    $cell = static function (string $ref, $value, int $style = 0): string {
        $styleAttr = $style ? ' s="' . $style . '"' : '';

        if (is_int($value) || is_float($value)) {
            return '<c r="' . $ref . '"' . $styleAttr . '><v>' . $value . '</v></c>';
        }

        $text = htmlspecialchars((string) $value, ENT_XML1 | ENT_QUOTES, 'UTF-8');

        return '<c r="' . $ref . '" t="inlineStr"' . $styleAttr . '><is><t xml:space="preserve">' . $text . '</t></is></c>';
    };
    $column = static fn (int $index): string => chr(65 + $index);

    $sheetRows = [];
    $all = array_merge([$header], $rows, [[], $totalRow]);

    foreach ($all as $rowIndex => $values) {
        $number = $rowIndex + 1;
        $cells = '';

        foreach (array_values($values) as $colIndex => $value) {
            if ($value === null || $value === '') {
                continue;
            }

            $style = $rowIndex === 0 || $rowIndex === count($all) - 1 ? 1 : 0;

            if (is_float($value)) {
                $style = $style === 1 ? 3 : 2;
            }

            $cells .= $cell($column($colIndex) . $number, $value, $style);
        }

        $sheetRows[] = '<row r="' . $number . '">' . $cells . '</row>';
    }

    $widths = [14, 32, 18, 14, 16, 12, 12];
    $cols = '';

    foreach (array_slice($widths, 0, count($header)) as $index => $width) {
        $cols .= '<col min="' . ($index + 1) . '" max="' . ($index + 1) . '" width="' . $width . '" customWidth="1"/>';
    }

    $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<sheetViews><sheetView workbookViewId="0"' . ($rtl ? ' rightToLeft="1"' : '') . '>'
        . '<pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
        . '<cols>' . $cols . '</cols>'
        . '<sheetData>' . implode('', $sheetRows) . '</sheetData></worksheet>';

    $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<numFmts count="1"><numFmt numFmtId="164" formatCode="#,##0.00"/></numFmts>'
        . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
        . '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
        . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
        . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        . '<cellXfs count="4">'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
        . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
        . '<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
        . '<xf numFmtId="164" fontId="1" fillId="0" borderId="0" xfId="0" applyNumberFormat="1" applyFont="1"/>'
        . '</cellXfs>'
        . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
        . '</styleSheet>';

    $files = [
        '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>',
        '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>',
        'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="Expenses" sheetId="1" r:id="rId1"/></sheets></workbook>',
        'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>',
        'xl/worksheets/sheet1.xml' => $sheet,
        'xl/styles.xml' => $styles,
    ];

    return buildZip($files);
}

/** A plain zip archive with deflated entries, enough for an .xlsx file. */
function buildZip(array $files): string
{
    $body = '';
    $directory = '';
    $count = 0;
    $time = 0;
    $date = ((2026 - 1980) << 9) | (1 << 5) | 1;

    foreach ($files as $name => $content) {
        $compressed = gzdeflate($content, 6);
        $crc = crc32($content);
        $offset = strlen($body);
        $nameLength = strlen($name);
        $header = pack('VvvvvvVVVvv', 0x04034b50, 20, 0x0800, 8, $time, $date, $crc, strlen($compressed), strlen($content), $nameLength, 0);
        $body .= $header . $name . $compressed;
        $directory .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0x0800, 8, $time, $date, $crc, strlen($compressed), strlen($content), $nameLength, 0, 0, 0, 0, 0, $offset) . $name;
        $count++;
    }

    return $body . $directory . pack('VvvvvVVv', 0x06054b50, 0, 0, $count, $count, strlen($directory), strlen($body), 0);
}

/* ---------- small form pieces shared by the add and edit forms ---------- */

function currencySelect(string $id, string $selected, bool $rememberLast = false): string
{
    $html = '<select id="' . e($id) . '" name="currency" class="currency-select" aria-label="' . e(t('Currency')) . '"'
        . ' data-main-currency="' . e(currentUserCurrency()) . '"' . ($rememberLast ? ' data-remember-currency' : '') . '>';

    foreach (array_keys(availableCurrencies()) as $code) {
        $html .= '<option value="' . e($code) . '"' . ($code === $selected ? ' selected' : '') . '>' . e($code) . '</option>';
    }

    return $html . '</select>';
}

function receiptPicker(string $id): string
{
    $camera = '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">'
        . '<path d="M4 8h3l2-3h6l2 3h3a1 1 0 0 1 1 1v10a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V9a1 1 0 0 1 1-1z"/><circle cx="12" cy="14" r="3.5"/></svg>';

    return '<div class="receipt-picker" data-receipt-picker>'
        . '<input id="' . e($id) . '" class="receipt-file" type="file" name="receipt" accept="image/*" data-receipt-input>'
        . '<label for="' . e($id) . '" class="receipt-button">' . $camera
        . '<span data-receipt-label data-empty-label="' . e(t('Add receipt photo (optional)')) . '">' . e(t('Add receipt photo (optional)')) . '</span></label>'
        . '<button type="button" class="receipt-clear" data-receipt-clear hidden aria-label="' . e(t('Remove photo')) . '">&times;</button>'
        . '</div>';
}

/** The original amount (when it was typed in another currency) and the receipt link, under an expense's amount. */
function expenseExtrasHtml(array $expense): string
{
    $parts = [];

    if (!empty($expense['original_currency']) && $expense['original_amount'] !== null) {
        $parts[] = '<span class="expense-original">' . e(formatMoneyIn((float) $expense['original_amount'], (string) $expense['original_currency'])) . '</span>';
    }

    if (!empty($expense['has_receipt'])) {
        $parts[] = '<a class="receipt-link" href="' . e(receiptUrl((int) $expense['id'])) . '">' . e(t('Receipt')) . '</a>';
    }

    return $parts ? '<div class="expense-extras">' . implode('', $parts) . '</div>' : '';
}

/** One-tap Paid / Not paid button on an expense in the list, so nobody has to open Edit for it. */
function expenseStatusFormHtml(array $expense, bool $small = false): string
{
    $isPaid = ($expense['payment_status'] ?? 'pending') === 'paid';
    $classes = ($isPaid ? 'button secondary' : 'button') . ' expense-status-button' . ($small ? ' button-sm' : '');

    return '<form method="post" class="inline-form" data-expense-status-form>'
        . '<input type="hidden" name="csrf_token" value="' . e(csrfToken()) . '">'
        . '<input type="hidden" name="action" value="toggle_status">'
        . '<input type="hidden" name="expense_id" value="' . e((string) $expense['id']) . '">'
        . '<button class="' . $classes . '" type="submit" data-status-toggle>'
        . e($isPaid ? t('Mark as not paid') : t('Mark as paid'))
        . '</button></form>';
}

/** The small Paid / Not paid label shown on each expense. */
function expenseStatusBadgeHtml(array $expense): string
{
    $isPaid = ($expense['payment_status'] ?? 'pending') === 'paid';

    return '<span class="badge ' . ($isPaid ? 'badge-success' : 'badge-warning') . '" data-status-badge>'
        . e($isPaid ? t('Paid') : t('Not Paid')) . '</span>';
}

/** Data attributes the edit form reads: the amount and currency as the user typed them. */
function expenseEditAttributes(array $expense): string
{
    $hasOriginal = !empty($expense['original_currency']) && $expense['original_amount'] !== null;

    return ' data-expense-amount="' . e((string) ($hasOriginal ? $expense['original_amount'] : $expense['amount'])) . '"'
        . ' data-expense-currency="' . e($hasOriginal ? (string) $expense['original_currency'] : currentUserCurrency()) . '"'
        . ' data-expense-receipt="' . e(!empty($expense['has_receipt']) ? receiptUrl((int) $expense['id']) : '') . '"';
}
