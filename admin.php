<?php

declare(strict_types=1);

$sections = [
    'dashboard' => ['/admin', 'dashboard', 'layout.overview'],
    'lawyers' => ['/admin/lawyers', 'lawyers', 'layout.lawyers'],
    'clients' => ['/admin/clients', 'clients', 'layout.clients'],
    'appointments' => ['/admin/appointments', 'appointments', 'layout.appointments'],
    'reviews' => ['/admin/reviews', 'reviews', 'layout.reviews'],
    'contact_messages' => ['/admin/contact-messages', 'contact_messages', 'layout.contact_messages'],
    'verifications' => ['/admin/verifications', 'verifications', 'layout.verification_center'],
    'specializations' => ['/admin/specializations', 'specializations', 'layout.specializations'],
    'administrators' => ['/admin/administrators', 'administrators', 'layout.administrators'],
    'activity' => ['/admin/activity', 'reports', 'layout.audit_reports'],
    'notifications' => ['/admin/notifications', 'notifications', 'layout.notifications'],
];
$section = match ($path) {
    '/admin' => 'dashboard',
    '/admin/lawyers' => 'lawyers',
    '/admin/clients' => 'clients',
    '/admin/appointments' => 'appointments',
    '/admin/reviews' => 'reviews',
    '/admin/contact-messages' => 'contact_messages',
    '/admin/verifications' => 'verifications',
    '/admin/specializations' => 'specializations',
    '/admin/administrators' => 'administrators',
    '/admin/activity' => 'activity',
    '/admin/notifications' => 'notifications',
};
$permission = $section;
if (($section === 'notifications' && ! in_array($user['role'], ['super_admin', 'admin', 'moderator'], true))
    || ($section !== 'notifications' && ! Authentication::hasAdminPermission($user, $permission))) {
    http_response_code(403);
    exit('Forbidden.');
}

$availableSections = array_filter($sections, static fn (array $item, string $key): bool =>
    $key === 'notifications'
        ? in_array($GLOBALS['user']['role'], ['super_admin', 'admin', 'moderator'], true)
        : Authentication::hasAdminPermission($GLOBALS['user'], $item[1]), ARRAY_FILTER_USE_BOTH);
$filters = [];
$records = [];
$total = 0;
$page = 1;
$stats = [];
$months = [];
$specializations = [];
$recentActivity = [];
$specializationOptions = [];
$analytics = [];

try {
    $db = database();
    if ($section === 'dashboard') {
        require_once __DIR__.'/admin-insights-data.php';
        try {
            $range = adminInsightsDateRange($_GET);
        } catch (DomainException $exception) {
            http_response_code(422);
            exit(e(adminT('insights.'.$exception->getMessage())));
        }
        $analytics = adminInsightsDashboardData($db, $range['from'], $range['to'], $locale);
        $stats = [
            'lawyers' => (int) $db->query('SELECT COUNT(*) FROM lawyers WHERE is_demo = 0 AND deleted_at IS NULL')->fetchColumn(),
            'clients' => (int) $db->query("SELECT COUNT(*) FROM users WHERE role = 'client' AND deleted_at IS NULL")->fetchColumn(),
            'active_lawyers' => (int) $db->query("SELECT COUNT(*) FROM lawyers WHERE is_demo = 0 AND deleted_at IS NULL AND account_status = 'active' AND verification_status = 'approved'")->fetchColumn(),
            'pending_lawyers' => (int) $db->query("SELECT COUNT(*) FROM lawyers WHERE is_demo = 0 AND deleted_at IS NULL AND verification_status IN ('pending', 'documents_requested')")->fetchColumn(),
            'rejected_lawyers' => (int) $db->query("SELECT COUNT(*) FROM lawyers WHERE is_demo = 0 AND deleted_at IS NULL AND verification_status = 'rejected'")->fetchColumn(),
            'suspended_accounts' => (int) $db->query("SELECT (SELECT COUNT(*) FROM users WHERE is_active = 0 AND deleted_at IS NULL) + (SELECT COUNT(*) FROM lawyers WHERE is_demo = 0 AND deleted_at IS NULL AND account_status = 'suspended')")->fetchColumn(),
            'appointments' => (int) $db->query('SELECT COUNT(*) FROM consultation_requests WHERE deleted_at IS NULL')->fetchColumn(),
            'pending_appointments' => (int) $db->query("SELECT COUNT(*) FROM consultation_requests WHERE deleted_at IS NULL AND status = 'pending'")->fetchColumn(),
            'completed_appointments' => (int) $db->query("SELECT COUNT(*) FROM consultation_requests WHERE deleted_at IS NULL AND status = 'completed'")->fetchColumn(),
            'cancelled_appointments' => (int) $db->query("SELECT COUNT(*) FROM consultation_requests WHERE deleted_at IS NULL AND status IN ('cancelled', 'declined')")->fetchColumn(),
            'users' => (int) $db->query('SELECT COUNT(*) FROM users WHERE deleted_at IS NULL')->fetchColumn(),
            'new_week' => (int) $db->query('SELECT COUNT(*) FROM users WHERE deleted_at IS NULL AND created_at >= DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY)')->fetchColumn(),
            'new_month' => (int) $db->query('SELECT COUNT(*) FROM users WHERE deleted_at IS NULL AND created_at >= DATE_FORMAT(CURDATE(), "%Y-%m-01")')->fetchColumn(),
        ];
        $monthly = $db->query("SELECT DATE_FORMAT(created_at, '%Y-%m') AS period, COUNT(*) AS users,
            SUM(role = 'lawyer') AS lawyers, SUM(role = 'client') AS clients
            FROM users WHERE deleted_at IS NULL AND created_at >= DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 5 MONTH), '%Y-%m-01')
            GROUP BY period ORDER BY period")->fetchAll(PDO::FETCH_ASSOC);
        $monthlyByPeriod = array_column($monthly, null, 'period');
        for ($offset = 5; $offset >= 0; $offset--) {
            $date = new DateTimeImmutable('first day of this month', new DateTimeZone('UTC'));
            $date = $date->modify('-'.$offset.' months');
            $period = $date->format('Y-m');
            $month = $monthlyByPeriod[$period] ?? ['users' => 0, 'lawyers' => 0, 'clients' => 0];
            $appointments = $db->prepare("SELECT COUNT(*) FROM consultation_requests WHERE deleted_at IS NULL AND created_at >= ? AND created_at < ?");
            $appointments->execute([$date->format('Y-m-01'), $date->modify('+1 month')->format('Y-m-01')]);
            $months[] = [
                'label' => $date->format('M'),
                'users' => (int) $month['users'],
                'lawyers' => (int) $month['lawyers'],
                'clients' => (int) $month['clients'],
                'appointments' => (int) $appointments->fetchColumn(),
            ];
        }
        $specializations = $db->query('SELECT specialization, COUNT(*) AS total FROM lawyers WHERE is_demo = 0 AND deleted_at IS NULL GROUP BY specialization ORDER BY total DESC, specialization LIMIT 8')->fetchAll(PDO::FETCH_ASSOC);
        $activity = $db->query("SELECT title, detail, created_at FROM (
            SELECT CASE role WHEN 'lawyer' THEN 'Lawyer registered' WHEN 'client' THEN 'Client registered' ELSE 'Administrator registered' END AS title,
                name AS detail, created_at FROM users WHERE deleted_at IS NULL
            UNION ALL
            SELECT CONCAT('Appointment ', status) AS title, CONCAT(COALESCE(u.name, 'Client'), ' · ', COALESCE(l.name, 'Lawyer')) AS detail, c.created_at
                FROM consultation_requests c LEFT JOIN users u ON u.id = c.user_id LEFT JOIN lawyers l ON l.id = c.lawyer_id WHERE c.deleted_at IS NULL
            ) activity ORDER BY created_at DESC LIMIT 12")->fetchAll(PDO::FETCH_ASSOC);
        $recentActivity = $activity;
    } else {
        $requestedPage = $_GET['page'] ?? '1';
        $page = is_string($requestedPage) && ctype_digit($requestedPage) && strlen($requestedPage) <= 6 ? max(1, (int) $requestedPage) : 1;
        $q = $_GET['q'] ?? '';
        $q = is_string($q) ? mb_substr(trim($q), 0, 120, 'UTF-8') : '';
        $filters['q'] = $q;
        $where = [];
        $parameters = [];
        if ($section === 'lawyers' || $section === 'verifications') {
            if ($section === 'lawyers') {
                $specializationOptions = $db->query('SELECT name FROM specializations ORDER BY name')->fetchAll(PDO::FETCH_COLUMN);
            }
            $where[] = 'l.is_demo = 0 AND l.deleted_at IS NULL';
            if ($section === 'verifications') {
                $where[] = "l.verification_status IN ('pending', 'documents_requested')";
            }
            if ($q !== '') {
                $where[] = '(l.name LIKE :q_name OR l.specialization LIKE :q_specialization OR l.city LIKE :q_city OR l.email LIKE :q_email OR u.email LIKE :q_user_email)';
                foreach (['q_name', 'q_specialization', 'q_city', 'q_email', 'q_user_email'] as $key) {
                    $parameters[$key] = '%'.$q.'%';
                }
            }
            $status = $_GET['status'] ?? '';
            if (is_string($status) && in_array($status, ['pending', 'approved', 'rejected', 'documents_requested', 'active', 'inactive', 'suspended'], true)) {
                $field = in_array($status, ['active', 'inactive', 'suspended'], true) ? 'account_status' : 'verification_status';
                $where[] = 'l.'.$field.' = :status';
                $parameters['status'] = $status;
                $filters['status'] = $status;
            }
            $clause = implode(' AND ', $where);
            $count = $db->prepare('SELECT COUNT(*) FROM lawyers l LEFT JOIN users u ON u.id = l.user_id WHERE '.$clause);
            $count->execute($parameters);
            $total = (int) $count->fetchColumn();
            $query = $db->prepare('SELECT l.id, l.user_id, l.name, l.title, l.specialization, l.city, l.years_experience,
                    l.summary, l.biography, l.qualifications, l.education, l.phone, l.languages, l.consultation_fee,
                    l.is_featured, l.verification_status, l.verification_notes, l.account_status, l.created_at,
                    COALESCE(u.email, l.email) AS email
                FROM lawyers l LEFT JOIN users u ON u.id = l.user_id WHERE '.$clause.' ORDER BY l.created_at DESC, l.id DESC LIMIT 15 OFFSET :offset');
            foreach ($parameters as $key => $value) {
                $query->bindValue(':'.$key, $value);
            }
            $query->bindValue(':offset', ($page - 1) * 15, PDO::PARAM_INT);
            $query->execute();
            $records = $query->fetchAll(PDO::FETCH_ASSOC);
            if ($section === 'verifications' && $records !== []) {
                $lawyerIds = array_map(static fn (array $record): int => (int) $record['id'], $records);
                $placeholders = implode(',', array_fill(0, count($lawyerIds), '?'));
                $documentsQuery = $db->prepare('SELECT id, lawyer_id, original_name FROM lawyer_documents WHERE lawyer_id IN ('.$placeholders.') ORDER BY created_at DESC, id DESC');
                $documentsQuery->execute($lawyerIds);
                $documents = [];
                foreach ($documentsQuery->fetchAll(PDO::FETCH_ASSOC) as $document) {
                    $documents[(int) $document['lawyer_id']][] = $document;
                }
                foreach ($records as &$record) {
                    $record['documents'] = $documents[(int) $record['id']] ?? [];
                }
                unset($record);
            }
        } elseif ($section === 'clients') {
            $where[] = "u.role = 'client' AND u.deleted_at IS NULL";
            if ($q !== '') {
                $where[] = '(u.name LIKE :q_name OR u.email LIKE :q_email)';
                $parameters['q_name'] = '%'.$q.'%';
                $parameters['q_email'] = '%'.$q.'%';
            }
            $clause = implode(' AND ', $where);
            $count = $db->prepare('SELECT COUNT(*) FROM users u WHERE '.$clause);
            $count->execute($parameters);
            $total = (int) $count->fetchColumn();
            $query = $db->prepare('SELECT u.id, u.name, u.email, u.is_active, u.created_at, u.phone, u.city, COUNT(c.id) AS appointments
                FROM users u LEFT JOIN consultation_requests c ON c.user_id = u.id AND c.deleted_at IS NULL
                WHERE '.$clause.' GROUP BY u.id, u.name, u.email, u.is_active, u.created_at, u.phone, u.city ORDER BY u.created_at DESC, u.id DESC LIMIT 15 OFFSET :offset');
            foreach ($parameters as $key => $value) {
                $query->bindValue(':'.$key, $value);
            }
            $query->bindValue(':offset', ($page - 1) * 15, PDO::PARAM_INT);
            $query->execute();
            $records = $query->fetchAll(PDO::FETCH_ASSOC);
        } elseif ($section === 'appointments') {
            $where[] = 'c.deleted_at IS NULL';
            if ($q !== '') {
                $where[] = '(u.name LIKE :q_client_name OR u.email LIKE :q_client_email OR l.name LIKE :q_lawyer_name)';
                $parameters['q_client_name'] = '%'.$q.'%';
                $parameters['q_client_email'] = '%'.$q.'%';
                $parameters['q_lawyer_name'] = '%'.$q.'%';
            }
            $status = $_GET['status'] ?? '';
            if (is_string($status) && in_array($status, ['pending', 'accepted', 'completed', 'declined', 'cancelled'], true)) {
                $where[] = 'c.status = :status';
                $parameters['status'] = $status;
                $filters['status'] = $status;
            }
            $clause = implode(' AND ', $where);
            $count = $db->prepare('SELECT COUNT(*) FROM consultation_requests c LEFT JOIN users u ON u.id = c.user_id LEFT JOIN lawyers l ON l.id = c.lawyer_id WHERE '.$clause);
            $count->execute($parameters);
            $total = (int) $count->fetchColumn();
            $query = $db->prepare('SELECT c.id, c.status, c.message, c.appointment_at, c.created_at, u.name AS client_name, u.email AS client_email, l.name AS lawyer_name, l.specialization
                FROM consultation_requests c LEFT JOIN users u ON u.id = c.user_id LEFT JOIN lawyers l ON l.id = c.lawyer_id
                WHERE '.$clause.' ORDER BY c.created_at DESC, c.id DESC LIMIT 15 OFFSET :offset');
            foreach ($parameters as $key => $value) {
                $query->bindValue(':'.$key, $value);
            }
            $query->bindValue(':offset', ($page - 1) * 15, PDO::PARAM_INT);
            $query->execute();
            $records = $query->fetchAll(PDO::FETCH_ASSOC);
        } elseif ($section === 'reviews') {
            $where[] = '1 = 1';
            $status = $_GET['status'] ?? '';
            if (is_string($status) && in_array($status, ['visible', 'hidden'], true)) {
                $where[] = 'r.is_visible = :is_visible';
                $parameters['is_visible'] = $status === 'visible' ? 1 : 0;
                $filters['status'] = $status;
            }
            if ($q !== '') {
                $where[] = '(u.name LIKE :q_reviewer OR l.name LIKE :q_lawyer OR r.comment LIKE :q_comment)';
                $parameters['q_reviewer'] = '%'.$q.'%';
                $parameters['q_lawyer'] = '%'.$q.'%';
                $parameters['q_comment'] = '%'.$q.'%';
            }
            $clause = implode(' AND ', $where);
            $count = $db->prepare('SELECT COUNT(*) FROM lawyer_reviews r
                LEFT JOIN users u ON u.id = r.user_id LEFT JOIN lawyers l ON l.id = r.lawyer_id WHERE '.$clause);
            $count->execute($parameters);
            $total = (int) $count->fetchColumn();
            $query = $db->prepare('SELECT r.id, r.rating, r.comment, r.is_visible, r.created_at,
                    u.name AS reviewer_name, l.name AS lawyer_name
                FROM lawyer_reviews r LEFT JOIN users u ON u.id = r.user_id
                LEFT JOIN lawyers l ON l.id = r.lawyer_id WHERE '.$clause.'
                ORDER BY r.created_at DESC, r.id DESC LIMIT 15 OFFSET :offset');
            foreach ($parameters as $key => $value) {
                $query->bindValue(':'.$key, $value);
            }
            $query->bindValue(':offset', ($page - 1) * 15, PDO::PARAM_INT);
            $query->execute();
            $records = $query->fetchAll(PDO::FETCH_ASSOC);
        } elseif ($section === 'contact_messages') {
            $where[] = '1 = 1';
            $status = $_GET['status'] ?? '';
            if (is_string($status) && in_array($status, ['new', 'read', 'closed'], true)) {
                $where[] = 'm.status = :status';
                $parameters['status'] = $status;
                $filters['status'] = $status;
            }
            if ($q !== '') {
                $where[] = '(m.name LIKE :q_name OR m.email LIKE :q_email OR m.subject LIKE :q_subject)';
                $parameters['q_name'] = '%'.$q.'%';
                $parameters['q_email'] = '%'.$q.'%';
                $parameters['q_subject'] = '%'.$q.'%';
            }
            $clause = implode(' AND ', $where);
            $count = $db->prepare('SELECT COUNT(*) FROM contact_messages m WHERE '.$clause);
            $count->execute($parameters);
            $total = (int) $count->fetchColumn();
            $query = $db->prepare('SELECT m.id, m.name, m.email, m.subject, m.message, m.status, m.created_at
                FROM contact_messages m WHERE '.$clause.' ORDER BY m.created_at DESC, m.id DESC
                LIMIT 15 OFFSET :offset');
            foreach ($parameters as $key => $value) {
                $query->bindValue(':'.$key, $value);
            }
            $query->bindValue(':offset', ($page - 1) * 15, PDO::PARAM_INT);
            $query->execute();
            $records = $query->fetchAll(PDO::FETCH_ASSOC);
        } elseif ($section === 'specializations') {
            $count = $db->query('SELECT COUNT(*) FROM specializations');
            $total = (int) $count->fetchColumn();
            $query = $db->prepare('SELECT s.id, s.name, s.slug, s.description, s.created_at,
                    (SELECT COUNT(*) FROM lawyers l WHERE l.specialization = s.name) AS lawyers_count
                FROM specializations s ORDER BY s.name LIMIT 15 OFFSET :offset');
            $query->bindValue(':offset', ($page - 1) * 15, PDO::PARAM_INT);
            $query->execute();
            $records = $query->fetchAll(PDO::FETCH_ASSOC);
        } elseif ($section === 'administrators') {
            $count = $db->query("SELECT COUNT(*) FROM users WHERE role IN ('super_admin', 'admin', 'moderator') AND deleted_at IS NULL");
            $total = (int) $count->fetchColumn();
            $query = $db->prepare("SELECT id, name, email, role, is_active, admin_permissions, created_at
                FROM users WHERE role IN ('super_admin', 'admin', 'moderator') AND deleted_at IS NULL
                ORDER BY FIELD(role, 'super_admin', 'admin', 'moderator'), created_at DESC, id DESC
                LIMIT 15 OFFSET :offset");
            $query->bindValue(':offset', ($page - 1) * 15, PDO::PARAM_INT);
            $query->execute();
            $records = $query->fetchAll(PDO::FETCH_ASSOC);
        } elseif ($section === 'activity') {
            $count = $db->query('SELECT COUNT(*) FROM admin_audit_logs');
            $total = (int) $count->fetchColumn();
            $query = $db->prepare('SELECT a.id, a.action, a.subject_type, a.subject_id, a.created_at, u.name AS admin_name
                FROM admin_audit_logs a LEFT JOIN users u ON u.id = a.admin_id
                ORDER BY a.created_at DESC, a.id DESC LIMIT 30 OFFSET :offset');
            $query->bindValue(':offset', ($page - 1) * 30, PDO::PARAM_INT);
            $query->execute();
            $records = $query->fetchAll(PDO::FETCH_ASSOC);
        } else {
            $count = $db->prepare('SELECT COUNT(*) FROM admin_notifications WHERE recipient_id = ?');
            $count->execute([(int) $user['id']]);
            $total = (int) $count->fetchColumn();
            $query = $db->prepare('SELECT id, type, title, body, read_at, created_at
                FROM admin_notifications WHERE recipient_id = :recipient_id
                ORDER BY created_at DESC, id DESC LIMIT 15 OFFSET :offset');
            $query->bindValue(':recipient_id', (int) $user['id'], PDO::PARAM_INT);
            $query->bindValue(':offset', ($page - 1) * 15, PDO::PARAM_INT);
            $query->execute();
            $records = $query->fetchAll(PDO::FETCH_ASSOC);
        }
    }
} catch (PDOException $exception) {
    error_log('Administrator page database error (SQLSTATE '.$exception->getCode().').');
    http_response_code(503);
    exit('Administrator data is currently unavailable.');
}

require __DIR__.'/views/'.($section === 'dashboard' ? 'admin-dashboard.php' : 'admin-records.php');
