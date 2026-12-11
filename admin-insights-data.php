<?php

declare(strict_types=1);

function adminInsightsDateRange(array $query): array
{
    $utc = new DateTimeZone('UTC');
    $today = new DateTimeImmutable('today', $utc);
    $defaultFrom = $today->modify('first day of this month')->modify('-5 months');
    $values = [
        'from' => $query['from'] ?? $defaultFrom->format('Y-m-d'),
        'to' => $query['to'] ?? $today->format('Y-m-d'),
    ];
    $dates = [];

    foreach ($values as $name => $value) {
        if (! is_string($value) || preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $value) !== 1) {
            throw new DomainException('invalid_date');
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, $utc);
        $errors = DateTimeImmutable::getLastErrors();
        if ($date === false || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
            || $date->format('Y-m-d') !== $value) {
            throw new DomainException('invalid_date');
        }
        $dates[$name] = $date;
    }

    if ($dates['from'] > $dates['to']) {
        throw new DomainException('invalid_range');
    }
    if ($dates['from']->diff($dates['to'])->days > 365) {
        throw new DomainException('range_too_large');
    }

    return $dates;
}

function adminInsightsGrowth(int $current, int $previous): array
{
    $change = $current - $previous;

    return [
        'current' => $current,
        'previous' => $previous,
        'change' => $change,
        'percent' => $previous > 0 ? round(($change / $previous) * 100, 1) : null,
        'direction' => $change > 0 ? 'up' : ($change < 0 ? 'down' : 'flat'),
    ];
}

function adminInsightsDashboardData(PDO $db, DateTimeImmutable $from, DateTimeImmutable $to, string $locale): array
{
    $start = $from->format('Y-m-d 00:00:00');
    $endExclusive = $to->modify('+1 day')->format('Y-m-d 00:00:00');
    $durationDays = $from->diff($to)->days + 1;
    $previousStart = $from->modify('-'.$durationDays.' days')->format('Y-m-d 00:00:00');
    $previousEnd = $start;

    $registrationCounts = static function (string $rangeStart, string $rangeEnd) use ($db): array {
        $query = $db->prepare("SELECT role, COUNT(*) AS total
            FROM users WHERE role IN ('lawyer', 'client') AND deleted_at IS NULL
                AND created_at >= ? AND created_at < ?
            GROUP BY role");
        $query->execute([$rangeStart, $rangeEnd]);

        return array_column($query->fetchAll(PDO::FETCH_ASSOC), 'total', 'role');
    };
    $currentRegistrationsByRole = $registrationCounts($start, $endExclusive);
    $previousRegistrations = array_sum($registrationCounts($previousStart, $previousEnd));
    $currentRegistrations = array_sum($currentRegistrationsByRole);

    $bookingCounts = static function (string $rangeStart, string $rangeEnd) use ($db): array {
        $query = $db->prepare('SELECT status, COUNT(*) AS total FROM consultation_requests
            WHERE deleted_at IS NULL AND created_at >= ? AND created_at < ? GROUP BY status');
        $query->execute([$rangeStart, $rangeEnd]);

        return array_column($query->fetchAll(PDO::FETCH_ASSOC), 'total', 'status');
    };
    $currentBookingStatuses = $bookingCounts($start, $endExclusive);
    $previousBookings = array_sum($bookingCounts($previousStart, $previousEnd));
    $currentBookings = array_sum($currentBookingStatuses);

    $activeClientsQuery = $db->prepare("SELECT COUNT(DISTINCT c.user_id)
        FROM consultation_requests c
        JOIN users u ON u.id = c.user_id
        WHERE c.deleted_at IS NULL AND u.deleted_at IS NULL AND u.role = 'client' AND u.is_active = 1
            AND c.created_at >= ? AND c.created_at < ?");
    $activeClientsQuery->execute([$start, $endExclusive]);
    $periodActiveClients = (int) $activeClientsQuery->fetchColumn();

    $accountCounts = $db->query("SELECT role, COUNT(*) AS total, SUM(is_active = 1) AS active
        FROM users WHERE role IN ('lawyer', 'client') AND deleted_at IS NULL GROUP BY role")->fetchAll(PDO::FETCH_ASSOC);
    $accounts = [];
    foreach ($accountCounts as $row) {
        $accounts[$row['role']] = ['total' => (int) $row['total'], 'active' => (int) $row['active']];
    }
    $lawyerProfileCounts = $db->query("SELECT
            COUNT(*) AS total,
            SUM(l.account_status = 'active' AND (l.user_id IS NULL OR (u.id IS NOT NULL AND u.is_active = 1))) AS active,
            SUM(l.verification_status IN ('pending', 'documents_requested')) AS pending,
            SUM(l.verification_status = 'approved' AND l.verified_at IS NOT NULL AND l.account_status = 'active'
                AND (l.user_id IS NULL OR (u.id IS NOT NULL AND u.is_active = 1))) AS available
        FROM lawyers l
        LEFT JOIN users u ON u.id = l.user_id AND u.deleted_at IS NULL
        WHERE l.is_demo = 0 AND l.deleted_at IS NULL")->fetch(PDO::FETCH_ASSOC);

    $monthly = [];
    $month = $from->modify('first day of this month');
    $lastMonth = $to->modify('first day of this month');
    $monthNames = $locale === 'sq'
        ? ['jan', 'shk', 'mar', 'pri', 'maj', 'qer', 'kor', 'gus', 'sht', 'tet', 'nën', 'dhj']
        : ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
    while ($month <= $lastMonth) {
        $monthStartDate = $month > $from ? $month : $from;
        $nextMonth = $month->modify('first day of next month');
        $monthEndDate = $nextMonth <= $to->modify('+1 day') ? $nextMonth : $to->modify('+1 day');
        $monthStart = $monthStartDate->format('Y-m-d 00:00:00');
        $monthEnd = $monthEndDate->format('Y-m-d 00:00:00');
        $userCounts = $registrationCounts($monthStart, $monthEnd);
        $bookingQuery = $db->prepare("SELECT COUNT(*) AS total, COUNT(DISTINCT CASE
                WHEN u.role = 'client' AND u.is_active = 1 AND u.deleted_at IS NULL THEN c.user_id END) AS active_clients
            FROM consultation_requests c LEFT JOIN users u ON u.id = c.user_id
            WHERE c.deleted_at IS NULL AND c.created_at >= ? AND c.created_at < ?");
        $bookingQuery->execute([$monthStart, $monthEnd]);
        $bookingData = $bookingQuery->fetch(PDO::FETCH_ASSOC);
        $monthly[] = [
            'label' => $monthNames[(int) $month->format('n') - 1].' '.$month->format('y'),
            'users' => (int) ($userCounts['lawyer'] ?? 0) + (int) ($userCounts['client'] ?? 0),
            'lawyers' => (int) ($userCounts['lawyer'] ?? 0),
            'clients' => (int) ($userCounts['client'] ?? 0),
            'appointments' => (int) $bookingData['total'],
            'active_clients' => (int) $bookingData['active_clients'],
        ];
        $month = $nextMonth;
    }

    $profileQuery = $db->query("SELECT l.specialization, COUNT(*) AS lawyers,
            SUM(l.verification_status = 'approved' AND l.verified_at IS NOT NULL AND l.account_status = 'active'
                AND (l.user_id IS NULL OR (u.id IS NOT NULL AND u.is_active = 1))) AS available_lawyers
        FROM lawyers l
        LEFT JOIN users u ON u.id = l.user_id AND u.deleted_at IS NULL
        WHERE l.is_demo = 0 AND l.deleted_at IS NULL AND l.specialization IS NOT NULL AND l.specialization <> ''
        GROUP BY l.specialization");
    $specializations = [];
    foreach ($profileQuery->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $specializations[$row['specialization']] = [
            'name' => $row['specialization'],
            'lawyers' => (int) $row['lawyers'],
            'available_lawyers' => (int) $row['available_lawyers'],
            'requests' => 0,
            'previous_requests' => 0,
        ];
    }
    foreach ($db->query('SELECT name FROM specializations ORDER BY name')->fetchAll(PDO::FETCH_COLUMN) as $name) {
        if (! isset($specializations[$name])) {
            $specializations[$name] = ['name' => $name, 'lawyers' => 0, 'available_lawyers' => 0, 'requests' => 0, 'previous_requests' => 0];
        }
    }
    $demandQuery = $db->prepare("SELECT l.specialization,
            SUM(c.created_at >= ? AND c.created_at < ?) AS requests,
            SUM(c.created_at >= ? AND c.created_at < ?) AS previous_requests
        FROM consultation_requests c
        JOIN lawyers l ON l.id = c.lawyer_id AND l.deleted_at IS NULL AND l.is_demo = 0
        WHERE c.deleted_at IS NULL AND l.specialization IS NOT NULL AND l.specialization <> ''
            AND c.created_at >= ? AND c.created_at < ?
        GROUP BY l.specialization");
    $demandQuery->execute([$start, $endExclusive, $previousStart, $previousEnd, $previousStart, $endExclusive]);
    foreach ($demandQuery->fetchAll(PDO::FETCH_ASSOC) as $row) {
        if (! isset($specializations[$row['specialization']])) {
            $specializations[$row['specialization']] = [
                'name' => $row['specialization'], 'lawyers' => 0, 'available_lawyers' => 0, 'requests' => 0, 'previous_requests' => 0,
            ];
        }
        $specializations[$row['specialization']]['requests'] = (int) $row['requests'];
        $specializations[$row['specialization']]['previous_requests'] = (int) $row['previous_requests'];
    }
    usort($specializations, static fn (array $left, array $right): int =>
        $right['lawyers'] <=> $left['lawyers'] ?: strcmp($left['name'], $right['name']));

    $locations = $db->query("SELECT city AS name, COUNT(*) AS lawyers FROM lawyers
        WHERE is_demo = 0 AND deleted_at IS NULL AND city IS NOT NULL AND city <> ''
        GROUP BY city ORDER BY lawyers DESC, city ASC LIMIT 10")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($locations as &$location) {
        $location['lawyers'] = (int) $location['lawyers'];
    }
    unset($location);

    $lawyerTotal = (int) ($accounts['lawyer']['total'] ?? 0);
    $clientTotal = (int) ($accounts['client']['total'] ?? 0);
    $metrics = [
        'lawyers' => [
            'accounts' => $lawyerTotal,
            'active_accounts' => (int) ($accounts['lawyer']['active'] ?? 0),
            'inactive_accounts' => $lawyerTotal - (int) ($accounts['lawyer']['active'] ?? 0),
            'profiles' => (int) $lawyerProfileCounts['total'],
            'active_profiles' => (int) $lawyerProfileCounts['active'],
            'available_profiles' => (int) $lawyerProfileCounts['available'],
            'pending_applications' => (int) $lawyerProfileCounts['pending'],
            'new_registrations' => (int) ($currentRegistrationsByRole['lawyer'] ?? 0),
        ],
        'clients' => [
            'total' => $clientTotal,
            'active' => (int) ($accounts['client']['active'] ?? 0),
            'inactive' => $clientTotal - (int) ($accounts['client']['active'] ?? 0),
            'new_registrations' => (int) ($currentRegistrationsByRole['client'] ?? 0),
            'active_in_period' => $periodActiveClients,
        ],
        'bookings' => [
            'total' => $currentBookings,
            'pending' => (int) ($currentBookingStatuses['pending'] ?? 0),
            'accepted' => (int) ($currentBookingStatuses['accepted'] ?? 0),
            'completed' => (int) ($currentBookingStatuses['completed'] ?? 0),
            'cancelled' => (int) ($currentBookingStatuses['cancelled'] ?? 0) + (int) ($currentBookingStatuses['declined'] ?? 0),
        ],
        'growth' => [
            'registrations' => adminInsightsGrowth($currentRegistrations, $previousRegistrations),
            'bookings' => adminInsightsGrowth($currentBookings, $previousBookings),
        ],
        'period_registrations' => $currentRegistrations,
        'period_lawyer_registrations' => (int) ($currentRegistrationsByRole['lawyer'] ?? 0),
        'period_client_registrations' => (int) ($currentRegistrationsByRole['client'] ?? 0),
        'period_active_clients' => $periodActiveClients,
        'lawyer_client_ratio' => $clientTotal > 0 ? round($lawyerTotal / $clientTotal, 2) : null,
    ];
    $topRequested = array_values(array_filter($specializations, static fn (array $row): bool => $row['requests'] > 0));
    usort($topRequested, static fn (array $left, array $right): int => $right['requests'] <=> $left['requests']);

    return [
        'filters' => ['from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d')],
        'metrics' => $metrics,
        'monthly' => $monthly,
        'specializations' => array_values($specializations),
        'locations' => $locations,
        'top_requested' => array_slice($topRequested, 0, 6),
    ];
}
