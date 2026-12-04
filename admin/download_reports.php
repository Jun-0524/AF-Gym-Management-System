<?php
// Keep PHP notices or accidental whitespace out of the binary XLSX response.
// This buffer is discarded only for a clean export; an unexpected warning causes an error instead.
$xlsxBufferBaseLevel = ob_get_level();
ob_start();
require_once __DIR__ . '/../auth.php';
requireRole('admin');
require_once __DIR__ . '/../export_xlsx_helpers.php';
require_once __DIR__ . '/export_report_queries.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Method not allowed. Return to Export Reports.');
}
if (!gymCsrfValid($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    exit('Invalid form request. Refresh Export Reports and try again.');
}

$definitions = gymReportDefinitions();
$requested = $_POST['sheets'] ?? [];
if (!is_array($requested) || count($requested) > count($definitions)) {
    http_response_code(400);
    exit('Invalid worksheet selection.');
}
$selected = [];
foreach ($requested as $key) {
    if (!is_string($key) || !array_key_exists($key, $definitions) || in_array($key, $selected, true)) {
        http_response_code(400);
        exit('Invalid worksheet selection.');
    }
    $selected[] = $key;
}
if (!$selected) {
    http_response_code(400);
    exit('Please select at least one report.');
}

// No XLSX content is written to the browser until every worksheet is built.
// Keep temporary data OUTSIDE the web-accessible project directory.
date_default_timezone_set('Asia/Kuala_Lumpur');
$xlsxFile = tempnam(sys_get_temp_dir(), 'afgym_export_');
if ($xlsxFile === false) {
    http_response_code(500);
    exit('Cannot prepare Excel download.');
}
$tempSheets = [];
try {
    $conn->query("SET time_zone = '+08:00'");
    $sheets = [];
    // Preserve workbook ordering, regardless of checkbox submission order.
    foreach ($definitions as $key => $definition) {
        if (!in_array($key, $selected, true)) {
            continue;
        }
        $tmp = tempnam(sys_get_temp_dir(), 'afgym_sheet_');
        if ($tmp === false) {
            throw new RuntimeException('Cannot prepare worksheet.');
        }
        $tempSheets[] = $tmp;
        $rows = $key === 'analytics'
            ? gymReportAnalyticsRows($conn)
            : gymReportSqlRows($conn, $definition['sql']);
        gymXlsxWriteSheet($tmp, $definition['name'], $definition['note'], $definition['columns'], $rows);
        $sheets[] = ['name' => $definition['name'], 'path' => $tmp];
    }
    gymXlsxBuild($xlsxFile, $sheets);

    if (!is_file($xlsxFile) || filesize($xlsxFile) < 22) {
        throw new RuntimeException('Generated XLSX file is missing or empty.');
    }
    // An XLSX is a binary ZIP file. Even two blank lines before PK damage it.
    // Some PHP setups have an outer output buffer already active before this script.
    // Discard *all* buffers, not just this route's buffer, before writing the ZIP.
    $strayOutput = ob_get_contents();
    if ($strayOutput !== false && trim($strayOutput) !== '') {
        throw new RuntimeException('Unexpected PHP output before XLSX download.');
    }
    while (ob_get_level() > 0) {
        if (!ob_end_clean()) {
            throw new RuntimeException('Unable to clear PHP output buffers.');
        }
    }
    if (headers_sent($headersFile, $headersLine)) {
        throw new RuntimeException('Headers already sent before the Excel download.');
    }

    $downloadName = 'AF_Gym_Reports_' . date('Ymd_His') . '.xlsx';
    // Do not set Content-Length: an unintended prefix could otherwise truncate
    // the 22-byte ZIP end-of-central-directory record at the response boundary.
    header_remove('Content-Length');
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $downloadName . '"');
    header('Cache-Control: private, no-store, no-cache, max-age=0');
    header('Pragma: no-cache');
    header('X-Content-Type-Options: nosniff');
    readfile($xlsxFile);
} catch (Throwable $exception) {
    if (ob_get_level() > $xlsxBufferBaseLevel) {
        ob_end_clean();
    }
    error_log('AF Gym XLSX export failed: ' . $exception->getMessage());
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/plain; charset=UTF-8');
    }
    echo 'Unable to export the reports. Verify the database and try again.';
} finally {
    foreach ($tempSheets as $tmp) {
        if (is_file($tmp)) unlink($tmp);
    }
    if (is_file($xlsxFile)) unlink($xlsxFile);
}
