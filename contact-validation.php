<?php

declare(strict_types=1);

function validateContact(array $post, array $validation): array
{
    $rules = [
        'name' => [1, 120],
        'email' => [1, 255],
        'subject' => [1, 160],
        'message' => [10, 2000],
    ];
    $input = [];
    $errors = [];
    foreach ($rules as $field => [$min, $max]) {
        $value = $post[$field] ?? null;
        $input[$field] = is_string($value) && mb_check_encoding($value, 'UTF-8') ? trim($value) : '';
        $attribute = $validation['attributes'][$field];
        if ($value !== null && (! is_string($value) || ! mb_check_encoding($value, 'UTF-8'))) {
            $message = $validation['string'];
        } elseif ($input[$field] === '') {
            $message = $validation['required'];
        } elseif (mb_strlen($input[$field], 'UTF-8') > $max) {
            $message = $validation['max']['string'];
        } elseif (mb_strlen($input[$field], 'UTF-8') < $min) {
            $message = $validation['min']['string'];
        } elseif ($field === 'email' && ! filter_var($input[$field], FILTER_VALIDATE_EMAIL)) {
            $message = $validation['email'];
        } elseif ($field === 'subject' && preg_match('/[\x00-\x1f\x7f]/', $input[$field])) {
            $message = $validation['string'];
        } else {
            continue;
        }
        $errors[$field] = strtr($message, [':attribute' => $attribute, ':min' => (string) $min, ':max' => (string) $max]);
    }

    return [$input, $errors];
}
