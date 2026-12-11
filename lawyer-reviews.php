<?php

declare(strict_types=1);

$requestedPage = $_GET['page'] ?? '1';
$page = is_string($requestedPage) && ctype_digit($requestedPage) && strlen($requestedPage) <= 6
    ? max(1, (int) $requestedPage)
    : 1;
$profileId = null;
$reviewCount = 0;
$averageRating = null;
$reviews = [];

try {
    $db = database();
    $profileQuery = $db->prepare('SELECT id FROM lawyers WHERE user_id = ? AND deleted_at IS NULL ORDER BY id LIMIT 1');
    $profileQuery->execute([$user['id']]);
    $profileId = $profileQuery->fetchColumn();

    if ($profileId !== false) {
        $summary = $db->prepare('SELECT COUNT(*) AS review_count, AVG(rating) AS average_rating FROM lawyer_reviews WHERE lawyer_id = ? AND is_visible = 1');
        $summary->execute([$profileId]);
        $ratings = $summary->fetch(PDO::FETCH_ASSOC);
        $reviewCount = (int) $ratings['review_count'];
        $averageRating = $ratings['average_rating'] === null ? null : (float) $ratings['average_rating'];

        $query = $db->prepare('SELECT r.rating, r.comment, r.created_at, u.name AS reviewer_name
            FROM lawyer_reviews r
            LEFT JOIN users u ON u.id = r.user_id AND u.deleted_at IS NULL
            WHERE r.lawyer_id = ? AND r.is_visible = 1
            ORDER BY r.created_at DESC, r.id DESC
            LIMIT 12 OFFSET ?');
        $query->bindValue(1, (int) $profileId, PDO::PARAM_INT);
        $query->bindValue(2, ($page - 1) * 12, PDO::PARAM_INT);
        $query->execute();
        $reviews = $query->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (PDOException $exception) {
    error_log('Lawyer reviews database error (SQLSTATE '.$exception->getCode().').');
    http_response_code(503);
    exit('Reviews are currently unavailable.');
}

require __DIR__.'/views/lawyer-reviews.php';
