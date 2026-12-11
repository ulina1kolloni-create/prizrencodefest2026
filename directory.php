<?php

declare(strict_types=1);

$action = $matches[2] ?? '';
$slug = $matches[1] ?? '';
if ($user['role'] === 'lawyer' && $path === '/lawyers') {
    header('Location: '.url('/lawyer/dashboard'), true, 303);
    exit;
}
if ($action !== '' && $user['role'] !== 'client') {
    http_response_code(403);
    exit('Forbidden.');
}

$db = database();
$visible = "l.verification_status = 'approved' AND l.verified_at IS NOT NULL AND l.account_status = 'active'
    AND l.deleted_at IS NULL AND (l.user_id IS NULL OR (u.is_active = 1 AND u.deleted_at IS NULL))";

try {
if ($action === 'save' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $query = $db->prepare('SELECT l.id FROM lawyers l LEFT JOIN users u ON u.id = l.user_id WHERE l.slug = ? AND '.$visible.' LIMIT 1');
    $query->execute([$slug]);
    $lawyerId = $query->fetchColumn();
    if ($lawyerId === false) {
        http_response_code(404);
        exit('Not found.');
    }
    $save = $db->prepare('INSERT INTO saved_lawyers (user_id, lawyer_id, created_at, updated_at) VALUES (?, ?, NOW(), NOW())
        ON DUPLICATE KEY UPDATE updated_at = NOW()');
    $save->execute([$user['id'], $lawyerId]);
    $_SESSION['status'] = t('ui.lawyer_saved_success');
    header('Location: '.url('/lawyers/'.rawurlencode($slug)), true, 303);
    exit;
}

if ($path === '/saved-lawyers' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $filters = ['q' => '', 'specialization' => '', 'location' => '', 'experience' => '', 'language' => '', 'max_price' => '', 'sort' => 'relevance'];
    $pageValue = $_GET['page'] ?? '1';
    $page = is_string($pageValue) && ctype_digit($pageValue) ? max(1, (int) $pageValue) : 1;
    $count = $db->prepare('SELECT COUNT(*) FROM saved_lawyers s INNER JOIN lawyers l ON l.id = s.lawyer_id LEFT JOIN users u ON u.id = l.user_id
        WHERE s.user_id = ? AND '.$visible);
    $count->execute([$user['id']]);
    $total = (int) $count->fetchColumn();
    $pageCount = max(1, (int) ceil($total / 9));
    $page = min($page, $pageCount);
    $query = $db->prepare('SELECT l.id, l.slug, l.name, l.title, l.specialization, l.city, l.years_experience, l.languages,
        l.summary, l.photo_url, l.consultation_fee, l.is_demo, l.verified_at
        FROM saved_lawyers s INNER JOIN lawyers l ON l.id = s.lawyer_id LEFT JOIN users u ON u.id = l.user_id
        WHERE s.user_id = ? AND '.$visible.' ORDER BY s.created_at DESC, l.id DESC LIMIT 9 OFFSET ?');
    $query->execute([$user['id'], ($page - 1) * 9]);
    $lawyers = $query->fetchAll(PDO::FETCH_ASSOC);
    foreach ($lawyers as &$lawyer) {
        $lawyer['languages'] = json_decode((string) $lawyer['languages'], true) ?: [];
    }
    unset($lawyer);
    $categories = $db->query('SELECT name FROM specializations ORDER BY name')->fetchAll(PDO::FETCH_COLUMN);
    $pageTitle = t('saved_lawyers_title');
    $showFilters = false;
    $title = $pageTitle.' — '.t('brand');
    require __DIR__.'/views/directory-index.php';
    exit;
}

if ($path === '/saved-lawyers/compare' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $rawIds = $_GET['ids'] ?? '';
    $ids = is_string($rawIds) ? array_values(array_unique(array_filter(
        array_map(static fn (string $id): int => ctype_digit($id) ? (int) $id : 0, explode(',', $rawIds)),
        static fn (int $id): bool => $id > 0,
    ))) : [];
    $ids = array_slice($ids, 0, 3);
    $lawyers = [];
    if ($ids !== []) {
        $placeholders = implode(', ', array_fill(0, count($ids), '?'));
        $query = $db->prepare('SELECT l.id, l.slug, l.name, l.specialization, l.city, l.years_experience, l.consultation_fee
            FROM saved_lawyers s INNER JOIN lawyers l ON l.id = s.lawyer_id LEFT JOIN users u ON u.id = l.user_id
            WHERE s.user_id = ? AND l.id IN ('.$placeholders.') AND '.$visible.' ORDER BY s.created_at DESC, l.id DESC');
        $query->execute(array_merge([$user['id']], $ids));
        $lawyers = $query->fetchAll(PDO::FETCH_ASSOC);
    }
    $title = t('ui.compare_saved_lawyers').' — '.t('brand');
    require __DIR__.'/views/compare-lawyers.php';
    exit;
}

if ($action === 'consultation' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $query = $db->prepare('SELECT l.id, l.name FROM lawyers l LEFT JOIN users u ON u.id = l.user_id WHERE l.slug = ? AND '.$visible.' LIMIT 1');
    $query->execute([$slug]);
    $lawyer = $query->fetch(PDO::FETCH_ASSOC);
    if ($lawyer === false) {
        http_response_code(404);
        exit('Not found.');
    }
    $message = $_POST['message'] ?? '';
    $appointmentAt = $_POST['appointment_at'] ?? '';
    $errors = [];
    if (! is_string($message) || ! mb_check_encoding($message, 'UTF-8') || mb_strlen(trim($message), 'UTF-8') < 20 || mb_strlen($message, 'UTF-8') > 5000) {
        $errors['message'] = $locale === 'sq' ? 'Shkruani një mesazh prej 20 deri në 5000 karaktere.' : 'Enter a message between 20 and 5000 characters.';
    }
    $appointmentDate = null;
    if (is_string($appointmentAt) && $appointmentAt !== '') {
        try {
            $appointmentDate = new DateTimeImmutable($appointmentAt, new DateTimeZone('UTC'));
        } catch (Exception) {
            $appointmentDate = null;
        }
    }
    if ($appointmentDate === null || $appointmentDate <= new DateTimeImmutable('now', new DateTimeZone('UTC'))) {
        $errors['appointment_at'] = $locale === 'sq' ? 'Zgjidhni një orar të vlefshëm në të ardhmen.' : 'Choose a valid time in the future.';
    }
    if ($appointmentDate !== null) {
        $schedule = $db->prepare('SELECT start_time, end_time FROM lawyer_availability WHERE lawyer_id = ? AND weekday = ?');
        $schedule->execute([(int) $lawyer['id'], (int) $appointmentDate->format('w')]);
        $hours = $schedule->fetch(PDO::FETCH_ASSOC);
        if ($hours !== false && ($appointmentDate->format('H:i:s') < $hours['start_time']
            || $appointmentDate->format('H:i:s') >= $hours['end_time'])) {
            $errors['appointment_at'] = t('availability.outside_hours');
        }
    }
    if ($errors !== []) {
        $_SESSION['form_errors'] = $errors;
        $_SESSION['form_old'] = ['message' => is_string($message) ? mb_substr($message, 0, 5000, 'UTF-8') : '', 'appointment_at' => is_string($appointmentAt) ? $appointmentAt : ''];
        header('Location: '.url('/lawyers/'.rawurlencode($slug).'/consultation'), true, 303);
        exit;
    }
    $insert = $db->prepare('INSERT INTO consultation_requests (user_id, lawyer_id, message, appointment_at, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, NOW(), NOW())');
    $insert->execute([$user['id'], $lawyer['id'], trim($message), $appointmentDate->format('Y-m-d H:i:s'), 'pending']);
    $_SESSION['status'] = t('ui.consultation_saved_success');
    header('Location: '.url('/dashboard'), true, 303);
    exit;
}

    if ($path === '/lawyers') {
        $filters = [];
        foreach (['q', 'specialization', 'location', 'language', 'sort'] as $field) {
            $value = $_GET[$field] ?? '';
            $filters[$field] = is_string($value) ? mb_substr(trim($value), 0, 120, 'UTF-8') : '';
        }
        foreach (['experience', 'max_price'] as $field) {
            $value = $_GET[$field] ?? '';
            $filters[$field] = is_string($value) && ctype_digit($value) ? (int) $value : '';
        }
        if (! in_array($filters['sort'], ['relevance', 'experience', 'price'], true)) {
            $filters['sort'] = 'relevance';
        }
        $terms = array_values(array_diff(
            preg_split('/\s+/', mb_strtolower($filters['q'], 'UTF-8'), -1, PREG_SPLIT_NO_EMPTY) ?: [],
            ['lawyer', 'lawyers', 'attorney', 'attorneys', 'law', 'legal'],
        ));
        $where = [$visible];
        $parameters = [];
        foreach ($terms as $term) {
            $where[] = '(l.name LIKE ? OR l.title LIKE ? OR l.specialization LIKE ? OR l.summary LIKE ? OR l.city LIKE ?)';
            array_push($parameters, ...array_fill(0, 5, '%'.$term.'%'));
        }
        if ($filters['specialization'] !== '') {
            $where[] = 'l.specialization = ?';
            $parameters[] = $filters['specialization'];
        }
        if ($filters['location'] !== '') {
            $where[] = 'l.city LIKE ?';
            $parameters[] = '%'.$filters['location'].'%';
        }
        if ($filters['experience'] !== '') {
            $where[] = 'l.years_experience >= ?';
            $parameters[] = $filters['experience'];
        }
        if ($filters['language'] !== '') {
            $where[] = 'JSON_CONTAINS(l.languages, JSON_QUOTE(?))';
            $parameters[] = $filters['language'];
        }
        if ($filters['max_price'] !== '') {
            $where[] = 'l.consultation_fee IS NOT NULL AND l.consultation_fee <= ?';
            $parameters[] = $filters['max_price'];
        }
        $order = match ($filters['sort']) {
            'experience' => 'l.years_experience DESC, l.is_demo ASC, l.id DESC',
            'price' => 'l.consultation_fee IS NULL ASC, l.consultation_fee ASC, l.is_demo ASC, l.id DESC',
            default => 'l.is_demo ASC, l.years_experience DESC, l.id DESC',
        };
        $orderParameters = [];
        if ($filters['sort'] === 'relevance' && $terms !== []) {
            $order = 'CASE WHEN l.specialization LIKE ? THEN 0 WHEN l.title LIKE ? THEN 1 WHEN l.name LIKE ? THEN 2 ELSE 3 END, '.$order;
            array_push($orderParameters, '%'.$terms[0].'%', '%'.$terms[0].'%', '%'.$terms[0].'%');
        }
        $whereSql = implode(' AND ', $where);
        $count = $db->prepare('SELECT COUNT(*) FROM lawyers l LEFT JOIN users u ON u.id = l.user_id WHERE '.$whereSql);
        $count->execute($parameters);
        $total = (int) $count->fetchColumn();
        $pageValue = $_GET['page'] ?? '1';
        $page = is_string($pageValue) && ctype_digit($pageValue) ? max(1, (int) $pageValue) : 1;
        $pageCount = max(1, (int) ceil($total / 9));
        $page = min($page, $pageCount);
        $query = $db->prepare('SELECT l.id, l.slug, l.name, l.title, l.specialization, l.city, l.years_experience, l.languages,
            l.summary, l.photo_url, l.consultation_fee, l.is_demo, l.verified_at
            FROM lawyers l LEFT JOIN users u ON u.id = l.user_id WHERE '.$whereSql.'
            ORDER BY '.$order.' LIMIT 9 OFFSET ?');
        $query->execute(array_merge($parameters, $orderParameters, [($page - 1) * 9]));
        $lawyers = $query->fetchAll(PDO::FETCH_ASSOC);
        foreach ($lawyers as &$lawyer) {
            $lawyer['languages'] = json_decode((string) $lawyer['languages'], true) ?: [];
        }
        unset($lawyer);
        $categories = $db->query('SELECT name FROM specializations ORDER BY name')->fetchAll(PDO::FETCH_COLUMN);
        $title = t('directory.page_title').' — '.t('brand');
        require __DIR__.'/views/directory-index.php';
        exit;
    }

    $query = $db->prepare('SELECT l.* FROM lawyers l LEFT JOIN users u ON u.id = l.user_id WHERE l.slug = ? AND '.$visible.' LIMIT 1');
    $query->execute([$slug]);
    $lawyer = $query->fetch(PDO::FETCH_ASSOC);
    if ($lawyer === false) {
        http_response_code(404);
        exit('Not found.');
    }
    $lawyer['languages'] = json_decode((string) $lawyer['languages'], true) ?: [];
    if ($action === 'consultation') {
        $availabilityQuery = $db->prepare('SELECT weekday, start_time, end_time FROM lawyer_availability WHERE lawyer_id = ? ORDER BY weekday');
        $availabilityQuery->execute([$lawyer['id']]);
        $lawyerAvailability = $availabilityQuery->fetchAll(PDO::FETCH_ASSOC);
        $errors = $_SESSION['form_errors'] ?? [];
        $old = $_SESSION['form_old'] ?? [];
        unset($_SESSION['form_errors'], $_SESSION['form_old']);
        $title = t('ui.request_consultation').' — '.t('brand');
        require __DIR__.'/views/consultation.php';
        exit;
    }
    if ($action === 'save') {
        $title = t('ui.save_profile').' — '.t('brand');
        require __DIR__.'/views/save-confirmation.php';
        exit;
    }
    $reviewsQuery = $db->prepare('SELECT rating, comment, created_at FROM lawyer_reviews WHERE lawyer_id = ? AND is_visible = 1 ORDER BY created_at DESC LIMIT 12');
    $reviewsQuery->execute([$lawyer['id']]);
    $reviews = $reviewsQuery->fetchAll(PDO::FETCH_ASSOC);
    $ratingQuery = $db->prepare('SELECT COUNT(*), AVG(rating) FROM lawyer_reviews WHERE lawyer_id = ? AND is_visible = 1');
    $ratingQuery->execute([$lawyer['id']]);
    [$reviewCount, $averageRating] = $ratingQuery->fetch(PDO::FETCH_NUM);
    $availabilityQuery = $db->prepare('SELECT weekday, start_time, end_time FROM lawyer_availability WHERE lawyer_id = ? ORDER BY weekday');
    $availabilityQuery->execute([$lawyer['id']]);
    $lawyerAvailability = $availabilityQuery->fetchAll(PDO::FETCH_ASSOC);
    $eligibleReviewId = null;
    if ($user['role'] === 'client') {
        $eligible = $db->prepare('SELECT c.id FROM consultation_requests c LEFT JOIN lawyer_reviews r ON r.consultation_request_id = c.id
            WHERE c.user_id = ? AND c.lawyer_id = ? AND c.status = ? AND r.id IS NULL AND c.deleted_at IS NULL
            ORDER BY c.created_at DESC LIMIT 1');
        $eligible->execute([$user['id'], $lawyer['id'], 'completed']);
        $eligibleReviewId = $eligible->fetchColumn();
    }
    $title = $lawyer['name'].' — '.t('ui.profile').' — '.t('brand');
    require __DIR__.'/views/directory-show.php';
} catch (PDOException $exception) {
    error_log('Lawyer directory database error (SQLSTATE '.$exception->getCode().').');
    http_response_code(503);
    exit('Lawyer directory data is currently unavailable.');
}
