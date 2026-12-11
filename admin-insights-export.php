<?php

declare(strict_types=1);

if (! Authentication::hasAdminPermission($user, 'reports')) {
    http_response_code(403);
    exit('Forbidden.');
}

$adminTranslations = require __DIR__.'/lang/'.$locale.'/admin.php';
require_once __DIR__.'/admin-insights-data.php';

try {
    $range = adminInsightsDateRange($_GET);
} catch (DomainException $exception) {
    http_response_code(422);
    exit(e(adminT('insights.'.$exception->getMessage())));
}

try {
    $data = adminInsightsDashboardData(database(), $range['from'], $range['to'], $locale);
} catch (PDOException $exception) {
    error_log('Administrator insights export failed (SQLSTATE '.$exception->getCode().').');
    http_response_code(503);
    exit('The analytics report is currently unavailable.');
}

$filename = 'platform-insights-'.$data['filters']['from'].'-'.$data['filters']['to'].'.csv';
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="'.$filename.'"');
header('X-Content-Type-Options: nosniff');
$output = fopen('php://output', 'wb');
if ($output === false) {
    http_response_code(500);
    exit('The analytics report could not be generated.');
}
fwrite($output, "\xEF\xBB\xBF");

$safeCell = static function (mixed $value): string {
    $cell = (string) ($value ?? '');

    return preg_match('/^[\s]*[=+\-@]/u', $cell) ? "'".$cell : $cell;
};
$writeRow = static function (array $row) use ($output, $safeCell): void {
    fputcsv($output, array_map($safeCell, $row));
};
$period = $data['filters']['from'].' to '.$data['filters']['to'];
$writeRow(['Category', 'Metric', 'Value', 'Period']);
foreach ([
    ['Lawyer accounts', 'Total', $data['metrics']['lawyers']['accounts']],
    ['Lawyer accounts', 'Active', $data['metrics']['lawyers']['active_accounts']],
    ['Lawyer accounts', 'Inactive', $data['metrics']['lawyers']['inactive_accounts']],
    ['Lawyer profiles', 'Total', $data['metrics']['lawyers']['profiles']],
    ['Lawyer profiles', 'Available', $data['metrics']['lawyers']['available_profiles']],
    ['Lawyer applications', 'Pending review', $data['metrics']['lawyers']['pending_applications']],
    ['Clients', 'Total', $data['metrics']['clients']['total']],
    ['Clients', 'Active', $data['metrics']['clients']['active']],
    ['Clients', 'Inactive', $data['metrics']['clients']['inactive']],
    ['Clients', 'Active in period', $data['metrics']['clients']['active_in_period']],
    ['Accounts', 'Lawyers per client', $data['metrics']['lawyer_client_ratio'] ?? 'Not available'],
    ['Bookings', 'Total', $data['metrics']['bookings']['total']],
    ['Bookings', 'Pending', $data['metrics']['bookings']['pending']],
    ['Bookings', 'Accepted', $data['metrics']['bookings']['accepted']],
    ['Bookings', 'Completed', $data['metrics']['bookings']['completed']],
    ['Bookings', 'Cancelled or declined', $data['metrics']['bookings']['cancelled']],
] as [$category, $metric, $value]) {
    $writeRow([$category, $metric, $value, $period]);
}
foreach (['registrations' => 'Platform registrations', 'bookings' => 'Booking requests'] as $metric => $label) {
    $growth = $data['metrics']['growth'][$metric];
    $writeRow(['Period comparison', $label.' change', $growth['change'], $period]);
    $writeRow(['Period comparison', $label.' previous period', $growth['previous'], $period]);
    $writeRow(['Period comparison', $label.' selected period', $growth['current'], $period]);
}
foreach ($data['monthly'] as $month) {
    foreach (['users', 'lawyers', 'clients', 'appointments', 'active_clients'] as $metric) {
        $writeRow(['Monthly trend', $month['label'].' '.$metric, $month[$metric], $period]);
    }
}
foreach ($data['specializations'] as $specialization) {
    $writeRow([
        'Specialization',
        $specialization['name'],
        'profiles='.$specialization['lawyers'].'; available='.$specialization['available_lawyers'].'; bookings='.$specialization['requests'].'; previous_period_bookings='.$specialization['previous_requests'],
        $period,
    ]);
}
foreach ($data['locations'] as $location) {
    $writeRow(['Location', $location['name'], $location['lawyers'], $period]);
}
fclose($output);
exit;
