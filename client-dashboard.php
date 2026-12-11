<?php

declare(strict_types=1);

try {
    $db = database();
    $query = $db->prepare('SELECT l.name, l.slug, l.specialization, l.city, l.summary FROM lawyers l INNER JOIN saved_lawyers s ON s.lawyer_id = l.id WHERE s.user_id = ? AND l.deleted_at IS NULL ORDER BY l.created_at DESC LIMIT 3');
    $query->execute([$user['id']]);
    $savedLawyers = $query->fetchAll(PDO::FETCH_ASSOC);
    $query = $db->prepare('SELECT c.id, c.status, c.message, c.created_at, c.appointment_at, l.name AS lawyer_name, l.slug AS lawyer_slug, r.id AS review_id, r.rating AS review_rating FROM consultation_requests c LEFT JOIN lawyers l ON l.id = c.lawyer_id AND l.deleted_at IS NULL LEFT JOIN lawyer_reviews r ON r.consultation_request_id = c.id WHERE c.user_id = ? AND c.deleted_at IS NULL ORDER BY c.created_at DESC LIMIT 4');
    $query->execute([$user['id']]);
    $recentRequests = $query->fetchAll(PDO::FETCH_ASSOC);
    $preferredSpecializations = [];
    $questionnaire = $_SESSION['questionnaire_answers'] ?? [];
    if (is_array($questionnaire['recommendations'] ?? null)) {
        $preferredSpecializations = array_values(array_filter(
            array_keys($questionnaire['recommendations']),
            static fn (mixed $name): bool => is_string($name) && trim($name) !== '',
        ));
    }
    if ($preferredSpecializations === []) {
        $history = $db->prepare('SELECT l.specialization, COUNT(*) AS requests
            FROM consultation_requests c
            INNER JOIN lawyers l ON l.id = c.lawyer_id AND l.deleted_at IS NULL
            WHERE c.user_id = ? AND c.deleted_at IS NULL
            GROUP BY l.specialization ORDER BY requests DESC, l.specialization LIMIT 3');
        $history->execute([$user['id']]);
        $preferredSpecializations = $history->fetchAll(PDO::FETCH_COLUMN);
    }
    if ($preferredSpecializations === []) {
        $popular = $db->query("SELECT s.name
            FROM specializations s
            LEFT JOIN lawyers l ON l.specialization = s.name AND l.is_demo = 0 AND l.account_status = 'active'
                AND l.verification_status = 'approved' AND l.verified_at IS NOT NULL AND l.deleted_at IS NULL
            LEFT JOIN consultation_requests c ON c.lawyer_id = l.id AND c.deleted_at IS NULL
            GROUP BY s.id, s.name
            ORDER BY COUNT(DISTINCT c.id) DESC, COUNT(DISTINCT l.id) DESC, s.name LIMIT 3");
        $preferredSpecializations = $popular->fetchAll(PDO::FETCH_COLUMN);
    }
    $preferredSpecializations = array_slice(array_values(array_unique($preferredSpecializations)), 0, 3);
    $recommendedLawyers = [];
    if ($preferredSpecializations !== []) {
        $placeholders = implode(', ', array_fill(0, count($preferredSpecializations), '?'));
        $query = $db->prepare('SELECT l.name, l.slug, l.specialization, l.city, l.summary
            FROM lawyers l
            LEFT JOIN users u ON u.id = l.user_id
            WHERE l.specialization IN ('.$placeholders.')
                AND l.is_demo = 0 AND l.account_status = \'active\' AND l.verification_status = \'approved\'
                AND l.verified_at IS NOT NULL AND l.deleted_at IS NULL
                AND (l.user_id IS NULL OR (u.is_active = 1 AND u.deleted_at IS NULL))
            ORDER BY FIELD(l.specialization, '.$placeholders.'), l.years_experience DESC, l.id DESC LIMIT 3');
        $query->execute(array_merge($preferredSpecializations, $preferredSpecializations));
        $recommendedLawyers = $query->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (PDOException $exception) {
    error_log('Client dashboard database error (SQLSTATE '.$exception->getCode().').');
    http_response_code(503);
    exit('The dashboard is currently unavailable.');
}

require __DIR__.'/views/client-dashboard.php';
