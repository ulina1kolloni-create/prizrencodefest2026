<?php

declare(strict_types=1);

try {
    $db = database();
    $query = $db->prepare('SELECT id, slug, name, title, specialization, specialization_description, city, years_experience, languages, summary, biography, services, qualifications, education, email, phone, verified_at FROM lawyers WHERE user_id = ? AND deleted_at IS NULL ORDER BY id LIMIT 1');
    $query->execute([$user['id']]);
    $profile = $query->fetch(PDO::FETCH_ASSOC);
    $requests = [];
    $savedByClientsCount = 0;
    if ($profile !== false) {
        $query = $db->prepare('SELECT c.id, c.status, c.message, c.created_at, u.name AS client_name FROM consultation_requests c LEFT JOIN users u ON u.id = c.user_id AND u.deleted_at IS NULL WHERE c.lawyer_id = ? AND c.deleted_at IS NULL ORDER BY c.created_at DESC, c.id DESC LIMIT 5');
        $query->execute([$profile['id']]);
        $requests = $query->fetchAll(PDO::FETCH_ASSOC);
        $query = $db->prepare('SELECT COUNT(*) FROM saved_lawyers s INNER JOIN users u ON u.id = s.user_id AND u.deleted_at IS NULL WHERE s.lawyer_id = ?');
        $query->execute([$profile['id']]);
        $savedByClientsCount = (int) $query->fetchColumn();
    }
} catch (PDOException $exception) {
    error_log('Lawyer dashboard database error (SQLSTATE '.$exception->getCode().').');
    http_response_code(503);
    exit('The dashboard is currently unavailable.');
}

$sections = [
    ['label' => t('profile_assistant.score_biography'), 'max' => 20, 'score' => 0],
    ['label' => t('profile_assistant.score_specialization'), 'max' => 15, 'score' => 0],
    ['label' => t('profile_assistant.score_experience'), 'max' => 15, 'score' => 0],
    ['label' => t('profile_assistant.score_education'), 'max' => 15, 'score' => 0],
    ['label' => t('profile_assistant.score_services'), 'max' => 20, 'score' => 0],
    ['label' => t('profile_assistant.score_contact'), 'max' => 15, 'score' => 0],
];
if ($profile !== false) {
    $biography = (string) $profile['biography'];
    $biographyLength = mb_strlen(trim($biography));
    $sections[0]['score'] = ($biographyLength > 0 ? 8 : 0)
        + ($biographyLength >= 120 ? 6 : 0)
        + ($biographyLength >= 120 && (preg_match('/[.!?].*[.!?]/s', $biography) || str_contains($biography, "\n")) ? 6 : 0);
    $sections[1]['score'] = (! empty($profile['specialization']) ? 8 : 0)
        + (mb_strlen(trim((string) $profile['specialization_description'])) >= 80 ? 7 : (! empty($profile['specialization_description']) ? 4 : 0));
    $sections[2]['score'] = (! empty($profile['title']) ? 7 : 0) + ($profile['years_experience'] !== null ? 8 : 0);
    $sections[3]['score'] = (! empty($profile['education']) ? 8 : 0) + (! empty($profile['qualifications']) ? 7 : 0);
    $serviceLength = mb_strlen(trim((string) $profile['services']));
    $sections[4]['score'] = ($serviceLength > 0 ? 12 : 0) + ($serviceLength >= 100 ? 8 : 0);
    $languages = json_decode((string) $profile['languages'], true);
    $sections[5]['score'] = (! empty($languages) ? 8 : 0) + (! empty($profile['city']) ? 3 : 0)
        + (! empty($profile['email']) || ! empty($profile['phone']) ? 4 : 0);
}
$profileScore = array_sum(array_column($sections, 'score'));

require __DIR__.'/views/lawyer-dashboard.php';
