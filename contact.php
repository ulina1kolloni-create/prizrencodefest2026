<?php

declare(strict_types=1);

use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mime\Email;

require __DIR__.'/vendor/autoload.php';
require __DIR__.'/contact-validation.php';

$connection = database();
$now = time();
$key = hash('sha256', 'contact:'.($_SERVER['REMOTE_ADDR'] ?? ''));
try {
    $limit = $connection->prepare('INSERT INTO request_limits (limiter_key, attempts, window_start) VALUES (?, 1, ?) ON DUPLICATE KEY UPDATE attempts = IF(window_start <= ?, 1, attempts + 1), window_start = IF(window_start <= ?, ?, window_start)');
    $limit->execute([$key, $now, $now - 60, $now - 60, $now]);
    $check = $connection->prepare('SELECT attempts FROM request_limits WHERE limiter_key = ?');
    $check->execute([$key]);
    if ((int) $check->fetchColumn() > 3) {
        http_response_code(429);
        header('Retry-After: 60');
        exit('Too many requests. Please try again later.');
    }
} catch (PDOException $exception) {
    error_log('Contact rate limit failed: '.$exception->getMessage());
    http_response_code(503);
    exit('The contact form is currently unavailable.');
}

$validation = require __DIR__.'/lang/'.$locale.'/validation.php';
[$input, $errors] = validateContact($_POST, $validation);

if ($errors !== []) {
    $_SESSION['contact_errors'] = $errors;
    $_SESSION['contact_old'] = array_map(fn (string $value): string => mb_substr($value, 0, 2000, 'UTF-8'), $input);
    header('Location: '.url('/contact'), true, 303);
    exit;
}

try {
    $insert = $connection->prepare("INSERT INTO contact_messages (name, email, subject, message, status, created_at, updated_at) VALUES (?, ?, ?, ?, 'new', NOW(), NOW())");
    $insert->execute([$input['name'], $input['email'], $input['subject'], $input['message']]);
    $messageId = $connection->lastInsertId();
} catch (PDOException $exception) {
    error_log('Could not save contact message (SQLSTATE '.$exception->getCode().').');
    http_response_code(503);
    exit('Your message could not be saved.');
}

$mail = (require __DIR__.'/config.php')['mail'];
if (! filter_var($mail['username'], FILTER_VALIDATE_EMAIL) || $mail['password'] === '' || ! filter_var($mail['to'], FILTER_VALIDATE_EMAIL)) {
    error_log('Contact message '.$messageId.' saved, but SMTP is not configured.');
    $_SESSION['contact_errors'] = ['email' => t('contact.email_not_configured')];
    $_SESSION['contact_old'] = $input;
    header('Location: '.url('/contact'), true, 303);
    exit;
}

$html = '<!doctype html><html lang="'.e($locale).'"><body>'
    .'<h1>'.e(t('contact.email_heading')).'</h1>'
    .'<p><strong>'.e(t('contact.your_name')).':</strong> '.e($input['name']).'</p>'
    .'<p><strong>'.e(t('contact.email_address')).':</strong> '.e($input['email']).'</p>'
    .'<p><strong>'.e(t('contact.subject')).':</strong> '.e($input['subject']).'</p>'
    .'<p><strong>'.e(t('contact.message')).':</strong></p>'
    .'<div style="white-space: pre-wrap">'.e($input['message']).'</div></body></html>';
$email = (new Email())
    ->from($mail['username'])
    ->to($mail['to'])
    ->replyTo($input['email'])
    ->subject(str_replace(':subject', $input['subject'], t('contact.email_subject')))
    ->html($html);
$transport = new EsmtpTransport('smtp.gmail.com', 587, false);
$transport->setRequireTls(true)->setUsername($mail['username'])->setPassword($mail['password']);
try {
    (new Mailer($transport))->send($email);
} catch (TransportExceptionInterface $exception) {
    error_log('Contact message '.$messageId.' saved, but SMTP delivery failed.');
    $_SESSION['contact_errors'] = ['email' => t('contact.email_delivery_failed')];
    $_SESSION['contact_old'] = $input;
    header('Location: '.url('/contact'), true, 303);
    exit;
}

$_SESSION['contact_status'] = t('contact.success_message');
header('Location: '.url('/contact'), true, 303);
