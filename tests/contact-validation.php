<?php

declare(strict_types=1);

require dirname(__DIR__).'/contact-validation.php';
$translations = require dirname(__DIR__).'/lang/sq/validation.php';

$valid = ['name' => 'Jane', 'email' => 'jane@example.com', 'subject' => 'Question', 'message' => 'A valid message'];
[$input, $errors] = validateContact($valid, $translations);
if ($errors !== [] || $input !== $valid) {
    throw new RuntimeException('Valid contact data was rejected.');
}

[, $errors] = validateContact([], $translations);
if (count($errors) !== 4 || $errors['name'] !== 'Fusha emri është e detyrueshme.') {
    throw new RuntimeException('Required field errors were not localized.');
}

[, $errors] = validateContact(array_replace($valid, [
    'name' => str_repeat('a', 121),
    'email' => 'not-an-email',
    'subject' => "Subject\r\nInjected",
    'message' => 'short',
]), $translations);
if (count($errors) !== 4) {
    throw new RuntimeException('Invalid lengths, email, or header characters were accepted.');
}

[, $errors] = validateContact(array_replace($valid, ['name' => ['invalid'], 'subject' => "\xff"]), $translations);
if (! isset($errors['name'], $errors['subject'])) {
    throw new RuntimeException('Non-string or invalid UTF-8 input was accepted.');
}

echo "Contact validation tests passed.\n";
