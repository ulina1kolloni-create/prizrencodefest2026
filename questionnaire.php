<?php

declare(strict_types=1);

function questionnaireRedirect(): never
{
    header('Location: '.url('/questionnaire'), true, 303);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['_token'] ?? '';
    if (! is_string($token) || ! hash_equals($_SESSION['csrf'] ?? '', $token)) {
        header('HTTP/1.1 419 Page Expired', true, 419);
        exit('Invalid request token.');
    }

    $legalNeed = $_POST['legal_need'] ?? '';
    $urgency = $_POST['urgency'] ?? '';
    $location = $_POST['location'] ?? '';
    $matters = $_POST['matters'] ?? [];
    $errors = [];
    if (! is_string($legalNeed) || ! mb_check_encoding($legalNeed, 'UTF-8') || mb_strlen($legalNeed, 'UTF-8') > 100) {
        $errors['legal_need'] = t('ui.contact_form_error');
    }
    if (! is_string($urgency) || ! in_array($urgency, ['', 'immediate', 'soon', 'not-urgent'], true)) {
        $errors['urgency'] = t('ui.contact_form_error');
    }
    if (! is_string($location) || ! mb_check_encoding($location, 'UTF-8') || mb_strlen($location, 'UTF-8') > 100) {
        $errors['location'] = t('ui.contact_form_error');
    }
    if (! is_array($matters) || count($matters) > 20) {
        $errors['matters'] = t('ui.contact_form_error');
        $matters = [];
    }

    try {
        $categories = database()->query('SELECT name FROM specializations ORDER BY name')->fetchAll(PDO::FETCH_COLUMN);
    } catch (PDOException $exception) {
        error_log('Questionnaire specialization lookup failed (SQLSTATE '.$exception->getCode().').');
        http_response_code(503);
        exit('The questionnaire is currently unavailable.');
    }

    $selected = [];
    foreach ($matters as $matter) {
        if (! is_string($matter) || ! mb_check_encoding($matter, 'UTF-8') || mb_strlen($matter, 'UTF-8') > 100) {
            $errors['matters'] = t('ui.contact_form_error');
            continue;
        }
        if (in_array($matter, $categories, true)) {
            $selected[$matter] = $matter;
        }
    }
    $selected = array_values($selected);

    if ($errors !== []) {
        $_SESSION['form_errors'] = $errors;
        $_SESSION['form_old'] = [
            'legal_need' => is_string($legalNeed) ? mb_substr($legalNeed, 0, 100, 'UTF-8') : '',
            'urgency' => is_string($urgency) ? $urgency : '',
            'location' => is_string($location) ? mb_substr($location, 0, 100, 'UTF-8') : '',
            'matters' => $selected,
        ];
        questionnaireRedirect();
    }

    $keywords = [
        'Criminal Law' => ['crime', 'charge', 'court', 'arrest', 'misdemeanor', 'offense', 'penalty'],
        'Family and Divorce Law' => ['family', 'divorce', 'custody', 'child', 'marriage', 'domestic'],
        'Property and Real Estate Law' => ['house', 'property', 'lease', 'real estate', 'home', 'mortgage'],
        'Business and Corporate Law' => ['business', 'company', 'contract', 'startup', 'corporate', 'partnership'],
        'Employment and Labor Law' => ['job', 'workplace', 'employment', 'termination', 'harassment', 'wage'],
        'Immigration Law' => ['visa', 'residency', 'citizenship', 'immigration', 'migration', 'passport'],
        'Personal Injury Law' => ['injury', 'accident', 'medical', 'negligence', 'damages', 'claim'],
        'Civil Disputes' => ['dispute', 'debts', 'civil', 'agreement', 'claim', 'conflict'],
        'Inheritance and Estate Law' => ['estate', 'inheritance', 'will', 'probate', 'family property', 'beneficiary'],
        'Contract Law' => ['contract', 'agreement', 'terms', 'supplier', 'service', 'consulting'],
    ];
    $scores = array_fill_keys($categories, 0);
    $inputText = strtolower(trim($legalNeed));
    foreach ($scores as $category => $_score) {
        foreach ($keywords[$category] ?? [] as $keyword) {
            if (str_contains($inputText, $keyword)) {
                $scores[$category] += 2;
            }
        }
        foreach ($selected as $matter) {
            if (str_contains(strtolower($category), strtolower($matter))) {
                $scores[$category] += 2;
            }
        }
    }
    arsort($scores, SORT_NUMERIC);
    $recommendations = array_slice($scores, 0, 3, true);

    $_SESSION['questionnaire_answers'] = [
        'legal_need' => trim($legalNeed),
        'urgency' => $urgency,
        'location' => trim($location),
        'matters' => $selected,
        'recommendations' => $recommendations,
        'max_score' => $scores === [] ? 0 : max($scores),
    ];
    $_SESSION['status'] = t('questionnaire.saved');
    questionnaireRedirect();
}

try {
    $categories = database()->query('SELECT name FROM specializations ORDER BY name')->fetchAll(PDO::FETCH_COLUMN);
} catch (PDOException $exception) {
    error_log('Questionnaire specialization lookup failed (SQLSTATE '.$exception->getCode().').');
    http_response_code(503);
    exit('The questionnaire is currently unavailable.');
}

$answers = is_array($_SESSION['questionnaire_answers'] ?? null) ? $_SESSION['questionnaire_answers'] : [];
$errors = is_array($_SESSION['form_errors'] ?? null) ? $_SESSION['form_errors'] : [];
$old = is_array($_SESSION['form_old'] ?? null) ? $_SESSION['form_old'] : [];
$status = $_SESSION['status'] ?? null;
unset($_SESSION['form_errors'], $_SESSION['form_old'], $_SESSION['status']);
$title = t('questionnaire.title').' — '.t('brand');
require __DIR__.'/views/questionnaire.php';
