<?php

declare(strict_types=1);

$db = database();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    try {
        $query = $db->prepare('SELECT * FROM lawyers WHERE user_id = ? AND deleted_at IS NULL LIMIT 1');
        $query->execute([$user['id']]);
        $profile = $query->fetch(PDO::FETCH_ASSOC) ?: null;
        $documents = [];
        if ($profile !== null) {
            $profile['languages'] = json_decode((string) $profile['languages'], true) ?: [];
            $query = $db->prepare('SELECT original_name, created_at FROM lawyer_documents WHERE lawyer_id = ? ORDER BY created_at DESC, id DESC');
            $query->execute([$profile['id']]);
            $documents = $query->fetchAll(PDO::FETCH_ASSOC);
        }
        $categories = $db->query('SELECT name FROM specializations ORDER BY name')->fetchAll(PDO::FETCH_COLUMN);
    } catch (PDOException $exception) {
        error_log('Lawyer profile form database error (SQLSTATE '.$exception->getCode().').');
        http_response_code(503);
        exit('The profile form is currently unavailable.');
    }

    $errors = $_SESSION['form_errors'] ?? [];
    $old = $_SESSION['form_old'] ?? [];
    unset($_SESSION['form_errors'], $_SESSION['form_old']);
    $title = t($profile === null ? 'ui.create_profile' : 'ui.edit_profile').' — '.t('brand');
    require __DIR__.'/views/lawyer-profile-form.php';
    exit;
}

$requiredFields = ['name', 'title', 'specialization', 'city', 'languages', 'summary', 'biography'];
$limits = [
    'name' => 120,
    'title' => 120,
    'specialization' => 100,
    'city' => 100,
    'languages' => 200,
    'summary' => 300,
    'biography' => 10000,
    'specialization_description' => 1200,
    'services' => 5000,
    'qualifications' => 2000,
    'education' => 200,
    'public_email' => 255,
    'phone' => 40,
    'photo_url' => 2048,
];
$errors = [];
$data = [];
$old = [];
$messageFor = static fn (string $english, string $albanian): string => $locale === 'sq' ? $albanian : $english;

foreach ($limits as $field => $limit) {
    $value = $_POST[$field] ?? '';
    if (! is_string($value) || ! mb_check_encoding($value, 'UTF-8')) {
        $errors[$field] = $messageFor('Enter valid text.', 'Shkruani tekst të vlefshëm.');
        $data[$field] = '';
        $old[$field] = '';
        continue;
    }
    $value = trim($value);
    $data[$field] = $value;
    $old[$field] = $value;
    if (in_array($field, $requiredFields, true) && $value === '') {
        $errors[$field] = $messageFor('This field is required.', 'Kjo fushë është e detyrueshme.');
    } elseif (mb_strlen($value, 'UTF-8') > $limit) {
        $errors[$field] = $messageFor('This field is too long.', 'Kjo fushë është shumë e gjatë.');
    }
}

$experience = $_POST['years_experience'] ?? '';
$old['years_experience'] = is_string($experience) ? $experience : '';
$experienceNumber = is_string($experience) && ctype_digit($experience) ? (int) $experience : null;
if ($experienceNumber === null || $experienceNumber > 60) {
    $errors['years_experience'] = $messageFor('Enter a whole number from 0 to 60.', 'Shkruani numër të plotë nga 0 deri në 60.');
}

$feeValue = $_POST['consultation_fee'] ?? '';
if (! is_string($feeValue)) {
    $errors['consultation_fee'] = $messageFor('Enter a valid consultation fee.', 'Shkruani tarifë të vlefshme konsultimi.');
    $data['consultation_fee'] = '';
    $old['consultation_fee'] = '';
} else {
    $data['consultation_fee'] = trim($feeValue);
    $old['consultation_fee'] = $data['consultation_fee'];
}

$languages = array_values(array_filter(array_map('trim', explode(',', $data['languages'])), static fn (string $language): bool => $language !== ''));
if (in_array('languages', $requiredFields, true) && $languages === [] && ! isset($errors['languages'])) {
    $errors['languages'] = $messageFor('Enter at least one language.', 'Shkruani të paktën një gjuhë.');
}
if (mb_strlen($data['biography'], 'UTF-8') < 40 && ! isset($errors['biography'])) {
    $errors['biography'] = $messageFor('The biography must be at least 40 characters.', 'Biografia duhet të ketë të paktën 40 karaktere.');
}

$fee = null;
if ($data['consultation_fee'] !== '') {
    $fee = ctype_digit($data['consultation_fee']) ? (int) $data['consultation_fee'] : null;
    if ($fee === null || $fee > 1000000) {
        $errors['consultation_fee'] = $messageFor('Enter a whole number up to 1,000,000.', 'Shkruani numër të plotë deri në 1,000,000.');
    }
}
if ($data['public_email'] !== '' && filter_var($data['public_email'], FILTER_VALIDATE_EMAIL) === false) {
    $errors['public_email'] = $messageFor('Enter a valid email address.', 'Shkruani adresë të vlefshme email-i.');
}
if ($data['photo_url'] !== '' && filter_var($data['photo_url'], FILTER_VALIDATE_URL) === false) {
    $errors['photo_url'] = $messageFor('Enter a valid profile photo URL.', 'Shkruani lidhje të vlefshme për fotografinë e profilit.');
}

$credential = $_FILES['credential'] ?? null;
$credentialMime = null;
$credentialName = null;
if ($credential !== null) {
    if (! is_array($credential) || ! isset($credential['error'], $credential['size'], $credential['tmp_name'], $credential['name']) || ! is_int($credential['error'])) {
        $errors['credential'] = $messageFor('The credential upload is invalid.', 'Ngarkimi i dokumentit është i pavlefshëm.');
    } elseif ($credential['error'] !== UPLOAD_ERR_NO_FILE) {
        if ($credential['error'] !== UPLOAD_ERR_OK || ! is_int($credential['size']) || $credential['size'] < 1 || $credential['size'] > 5 * 1024 * 1024) {
            $errors['credential'] = $messageFor('Choose a file up to 5 MB.', 'Zgjidhni dokument deri në 5 MB.');
        } elseif (! is_string($credential['tmp_name']) || ! is_uploaded_file($credential['tmp_name'])) {
            $errors['credential'] = $messageFor('The uploaded file could not be verified.', 'Nuk mund të verifikohej dokumenti i ngarkuar.');
        } elseif (! extension_loaded('fileinfo')) {
            error_log('Lawyer credential upload requires the PHP fileinfo extension.');
            http_response_code(503);
            exit('Credential uploads are currently unavailable.');
        } else {
            $fileInfo = new finfo(FILEINFO_MIME_TYPE);
            $credentialMime = $fileInfo->file($credential['tmp_name']);
            $allowedMimes = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'];
            if (! is_string($credentialMime) || ! isset($allowedMimes[$credentialMime])) {
                $errors['credential'] = $messageFor('Upload a PDF, JPG, or PNG document.', 'Ngarkoni dokument PDF, JPG ose PNG.');
            } else {
                $credentialName = mb_substr(
                    preg_replace('/[\x00-\x1F\x7F]/u', '', basename(str_replace('\\', '/', (string) $credential['name']))) ?: 'credential',
                    0,
                    255,
                    'UTF-8',
                );
            }
        }
    }
}

if ($errors !== []) {
    $_SESSION['form_errors'] = $errors;
    $_SESSION['form_old'] = $old;
    header('Location: '.url('/lawyer/profile/edit'), true, 303);
    exit;
}

$storedFile = null;
if ($credentialMime !== null) {
    $storageDirectory = dirname(__DIR__).'/storage/private/lawyer-credentials';
    if (! is_dir($storageDirectory) && ! mkdir($storageDirectory, 0750, true) && ! is_dir($storageDirectory)) {
        error_log('Could not create private lawyer credential storage directory.');
        http_response_code(500);
        exit('The credential document could not be stored.');
    }
    if (! is_writable($storageDirectory)) {
        error_log('Private lawyer credential storage directory is not writable.');
        http_response_code(500);
        exit('The credential document could not be stored.');
    }
    $fileName = bin2hex(random_bytes(16)).'.'.match ($credentialMime) {
        'application/pdf' => 'pdf',
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
    };
    $storedFile = [
        'path' => $storageDirectory.DIRECTORY_SEPARATOR.$fileName,
        'database_path' => 'lawyer-credentials/'.$fileName,
        'original_name' => $credentialName,
    ];
    if (! move_uploaded_file($credential['tmp_name'], $storedFile['path'])) {
        error_log('Could not move uploaded lawyer credential into private storage.');
        http_response_code(500);
        exit('The credential document could not be stored.');
    }
}

try {
    $db->beginTransaction();
    $query = $db->prepare('SELECT id FROM lawyers WHERE user_id = ? AND deleted_at IS NULL LIMIT 1');
    $query->execute([$user['id']]);
    $profileId = $query->fetchColumn();
    $profileData = [
        'name' => $data['name'],
        'title' => $data['title'],
        'specialization' => $data['specialization'],
        'specialization_description' => $data['specialization_description'] !== '' ? $data['specialization_description'] : null,
        'city' => $data['city'],
        'years_experience' => $experienceNumber,
        'languages' => json_encode($languages, JSON_THROW_ON_ERROR),
        'summary' => $data['summary'],
        'biography' => $data['biography'],
        'services' => $data['services'] !== '' ? $data['services'] : null,
        'qualifications' => $data['qualifications'] !== '' ? $data['qualifications'] : null,
        'education' => $data['education'] !== '' ? $data['education'] : null,
        'email' => $data['public_email'] !== '' ? $data['public_email'] : null,
        'phone' => $data['phone'] !== '' ? $data['phone'] : null,
        'photo_url' => $data['photo_url'] !== '' ? $data['photo_url'] : null,
        'consultation_fee' => $fee,
    ];
    if ($profileId === false) {
        $slugBase = trim((string) preg_replace('/[^a-z0-9]+/i', '-', strtolower($data['name'])), '-');
        $slug = ($slugBase !== '' ? $slugBase : 'lawyer').'-'.$user['id'];
        $insert = $db->prepare('INSERT INTO lawyers
            (user_id, slug, name, title, specialization, specialization_description, city, years_experience, languages, summary,
             biography, services, qualifications, education, email, phone, photo_url, consultation_fee, is_demo, verified_at,
             verification_status, created_at, updated_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, NULL, ?, NOW(), NOW())');
        $insert->execute([
            $user['id'], $slug, $profileData['name'], $profileData['title'], $profileData['specialization'],
            $profileData['specialization_description'], $profileData['city'], $profileData['years_experience'],
            $profileData['languages'], $profileData['summary'], $profileData['biography'], $profileData['services'],
            $profileData['qualifications'], $profileData['education'], $profileData['email'], $profileData['phone'],
            $profileData['photo_url'], $profileData['consultation_fee'], 'pending',
        ]);
        $profileId = $db->lastInsertId();
    } else {
        $update = $db->prepare('UPDATE lawyers SET name = ?, title = ?, specialization = ?, specialization_description = ?,
            city = ?, years_experience = ?, languages = ?, summary = ?, biography = ?, services = ?, qualifications = ?,
            education = ?, email = ?, phone = ?, photo_url = ?, consultation_fee = ?, is_demo = 0, verified_at = NULL,
            verification_status = ?, updated_at = NOW() WHERE id = ? AND user_id = ? AND deleted_at IS NULL');
        $update->execute([
            $profileData['name'], $profileData['title'], $profileData['specialization'], $profileData['specialization_description'],
            $profileData['city'], $profileData['years_experience'], $profileData['languages'], $profileData['summary'],
            $profileData['biography'], $profileData['services'], $profileData['qualifications'], $profileData['education'],
            $profileData['email'], $profileData['phone'], $profileData['photo_url'], $profileData['consultation_fee'],
            'pending', $profileId, $user['id'],
        ]);
    }

    if ($storedFile !== null) {
        $document = $db->prepare('INSERT INTO lawyer_documents (lawyer_id, uploaded_by, file_path, original_name, created_at, updated_at)
            VALUES (?, ?, ?, ?, NOW(), NOW())');
        $document->execute([$profileId, $user['id'], $storedFile['database_path'], $storedFile['original_name']]);
    }

    $notification = $db->prepare('INSERT INTO admin_notifications
        (recipient_id, type, title, body, subject_type, subject_id, created_at, updated_at)
        SELECT id, ?, ?, ?, ?, ?, NOW(), NOW() FROM users
        WHERE is_active = 1 AND deleted_at IS NULL
          AND (role = ? OR (role = ? AND JSON_CONTAINS(COALESCE(admin_permissions, JSON_ARRAY()), JSON_QUOTE(?))) OR role = ?)');
    $notification->execute([
        'verifications', 'Lawyer verification requested', $profileData['name'].' submitted a profile for credential review.',
        'App\\Models\\Lawyer', $profileId, 'super_admin', 'admin', 'verifications', 'moderator',
    ]);
    $db->commit();
} catch (PDOException $exception) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    if ($storedFile !== null && is_file($storedFile['path']) && ! unlink($storedFile['path'])) {
        error_log('Could not remove an uncommitted lawyer credential upload.');
    }
    error_log('Lawyer profile save database error (SQLSTATE '.$exception->getCode().').');
    http_response_code(503);
    exit('The profile could not be saved right now.');
} catch (JsonException $exception) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    if ($storedFile !== null && is_file($storedFile['path']) && ! unlink($storedFile['path'])) {
        error_log('Could not remove an uncommitted lawyer credential upload.');
    }
    error_log('Lawyer profile language serialization failed.');
    http_response_code(500);
    exit('The profile could not be saved right now.');
}

$_SESSION['status'] = t('ui.profile_saved_status');
header('Location: '.url('/lawyer/dashboard'), true, 303);
