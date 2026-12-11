<?php

declare(strict_types=1);

if (! Authentication::hasAdminPermission($user, 'reports')) {
    http_response_code(403);
    exit('Forbidden.');
}

if (! preg_match('~\A/admin/reports/export/(lawyers|clients|appointments|verifications|registrations|suspensions)\z~', $path, $match)) {
    http_response_code(404);
    exit('Report not found.');
}

$type = $match[1];
$db = database();
$reports = [
    'lawyers' => [
        ['Name', 'Email', 'Phone', 'City', 'Specialization', 'Years of experience', 'Verification', 'Account status', 'Registered'],
        'SELECT l.name, COALESCE(u.email, l.email), l.phone, l.city, l.specialization, l.years_experience,
            l.verification_status, l.account_status, l.created_at
         FROM lawyers l LEFT JOIN users u ON u.id = l.user_id
         WHERE l.is_demo = 0 AND l.deleted_at IS NULL ORDER BY l.id',
    ],
    'verifications' => [
        ['Name', 'Email', 'Phone', 'City', 'Specialization', 'Years of experience', 'Verification', 'Account status', 'Registered'],
        'SELECT l.name, COALESCE(u.email, l.email), l.phone, l.city, l.specialization, l.years_experience,
            l.verification_status, l.account_status, l.created_at
         FROM lawyers l LEFT JOIN users u ON u.id = l.user_id
         WHERE l.is_demo = 0 AND l.deleted_at IS NULL ORDER BY l.id',
    ],
    'clients' => [
        ['Name', 'Email', 'Phone', 'City', 'Account status', 'Registered'],
        "SELECT name, email, phone, city, IF(is_active = 1, 'active', 'inactive'), created_at
         FROM users WHERE role = 'client' AND deleted_at IS NULL ORDER BY id",
    ],
    'registrations' => [
        ['Name', 'Email', 'Role', 'Account status', 'Registered'],
        "SELECT name, email, role, IF(is_active = 1, 'active', 'inactive'), created_at
         FROM users WHERE deleted_at IS NULL ORDER BY id",
    ],
    'suspensions' => [
        ['Account', 'Name', 'Email', 'City', 'Status', 'Updated'],
        "SELECT role, name, email, city, 'suspended', updated_at
         FROM users WHERE is_active = 0 AND deleted_at IS NULL
         UNION ALL
         SELECT 'lawyer', name, email, city, 'suspended', updated_at
         FROM lawyers WHERE is_demo = 0 AND account_status = 'suspended' AND deleted_at IS NULL
         ORDER BY 1, 2",
    ],
    'appointments' => [
        ['Lawyer', 'Client', 'Appointment time', 'Status', 'Requested'],
        'SELECT l.name, u.name, c.appointment_at, c.status, c.created_at
         FROM consultation_requests c
         LEFT JOIN users u ON u.id = c.user_id
         LEFT JOIN lawyers l ON l.id = c.lawyer_id
         WHERE c.deleted_at IS NULL ORDER BY c.id',
    ],
];

try {
    $query = $db->query($reports[$type][1]);
} catch (PDOException $exception) {
    error_log('Administrator report query failed (SQLSTATE '.$exception->getCode().').');
    http_response_code(503);
    exit('The report is currently unavailable.');
}

$filename = 'platform-'.$type.'-'.gmdate('Y-m-d').'.csv';
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="'.$filename.'"');
header('X-Content-Type-Options: nosniff');
$output = fopen('php://output', 'wb');
if ($output === false) {
    http_response_code(500);
    exit('The report could not be generated.');
}
fwrite($output, "\xEF\xBB\xBF");
fputcsv($output, $reports[$type][0]);
while (($row = $query->fetch(PDO::FETCH_NUM)) !== false) {
    $cells = array_map(static function (mixed $value): string {
        $cell = (string) ($value ?? '');

        return preg_match('/^[\s]*[=+\-@]/u', $cell) ? "'".$cell : $cell;
    }, $row);
    fputcsv($output, $cells);
}
fclose($output);
exit;
