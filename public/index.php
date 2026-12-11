<?php

declare(strict_types=1);

if (PHP_SAPI === 'cli-server') {
    $assetPath = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    if (is_string($assetPath) && preg_match('~^/assets/[a-zA-Z0-9._-]+$~', $assetPath) && is_file(__DIR__.$assetPath)) {
        return false;
    }
}

$base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (! is_string($path) || ($base !== '' && $path !== $base && ! str_starts_with($path, $base.'/'))) {
    http_response_code(400);
    exit('Invalid request path.');
}
$path = substr($path, strlen($base)) ?: '/';

require dirname(__DIR__).'/app/SessionAuthentication.php';
require dirname(__DIR__).'/app/Authentication.php';
SessionAuthentication::start($base);

function url(string $path): string
{
    global $base;

    return $base.$path;
}

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$locale = $_SESSION['locale'] ?? 'sq';
if (! in_array($locale, ['sq', 'en'], true)) {
    $locale = 'sq';
}
$translations = require dirname(__DIR__).'/lang/'.$locale.'/app.php';

function t(string $key, array $parameters = []): string
{
    global $translations;

    $value = $translations;
    foreach (explode('.', $key) as $part) {
        if (! is_array($value) || ! array_key_exists($part, $value)) {
            return $key;
        }
        $value = $value[$part];
    }

    return is_string($value) ? strtr($value, array_combine(
        array_map(static fn (string $name): string => ':'.$name, array_keys($parameters)),
        array_map(static fn (mixed $item): string => (string) $item, array_values($parameters)),
    ) ?: []) : $key;
}

function specialtyTranslationKeys(): array
{
    return [
        'Administrative Law' => 'administrative-law',
        'Business and Corporate Law' => 'business-and-corporate-law',
        'Civil Disputes' => 'civil-disputes',
        'Contract Law' => 'contract-law',
        'Criminal Law' => 'criminal-law',
        'Employment and Labor Law' => 'employment-and-labor-law',
        'Family and Divorce Law' => 'family-and-divorce-law',
        'Immigration Law' => 'immigration-law',
        'Inheritance and Estate Law' => 'inheritance-and-estate-law',
        'Personal Injury Law' => 'personal-injury-law',
        'Property and Real Estate Law' => 'property-and-real-estate-law',
    ];
}

function adminT(string $key, array $parameters = []): string
{
    global $adminTranslations;
    $value = $adminTranslations;
    foreach (explode('.', $key) as $part) {
        if (! is_array($value) || ! array_key_exists($part, $value)) {
            return $key;
        }
        $value = $value[$part];
    }

    return is_string($value) ? strtr($value, array_combine(
        array_map(static fn (string $name): string => ':'.$name, array_keys($parameters)),
        array_map(static fn (mixed $item): string => (string) $item, array_values($parameters)),
    ) ?: []) : $key;
}

function specialtyLabel(string $name): string
{
    $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($name)), '-');
    $key = 'specialties.'.$slug;

    return t($key) === $key ? $name : t($key);
}

function dashboardDate(string $value, bool $withTime = false): string
{
    global $locale;
    $date = new DateTimeImmutable($value, new DateTimeZone('UTC'));
    $months = $locale === 'sq'
        ? ['janar', 'shkurt', 'mars', 'prill', 'maj', 'qershor', 'korrik', 'gusht', 'shtator', 'tetor', 'nëntor', 'dhjetor']
        : ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];

    return $date->format('j').' '.$months[(int) $date->format('n') - 1].' '.$date->format('Y').($withTime ? $date->format(', H:i') : '');
}

function database(): PDO
{
    $config = require dirname(__DIR__).'/config.php';
    $db = $config['database'];
    try {
        return new PDO(
            'mysql:host='.$db['host'].';port='.$db['port'].';dbname='.$db['name'].';charset=utf8mb4',
            $db['username'],
            $db['password'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false],
        );
    } catch (PDOException $exception) {
        error_log('Database connection failed: '.$exception->getMessage());
        http_response_code(503);
        exit('The database is currently unavailable.');
    }
}

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

$authPaths = ['/register', '/register/client', '/register/lawyer', '/login', '/login/client', '/login/lawyer', '/admin/sign-in', '/logout'];
$sessions = null;
$user = null;
if (in_array($path, $authPaths, true) || isset($_SESSION['user_id']) || isset($_COOKIE['counsel_php_remember'])) {
    try {
        $sessions = new SessionAuthentication(new Authentication(database()));
        $user = $sessions->currentUser();
    } catch (PDOException $exception) {
        error_log('Authentication database error (SQLSTATE '.$exception->getCode().').');
        http_response_code(503);
        exit('Authentication is currently unavailable.');
    }
}

if ($path === '/' && $_SERVER['REQUEST_METHOD'] === 'GET' && $user !== null) {
    $homeDestination = match ($user['role']) {
        'lawyer' => '/lawyer/dashboard',
        'super_admin', 'admin', 'moderator' => '/admin',
        default => null,
    };
    if ($homeDestination !== null) {
        header('Location: '.url($homeDestination), true, 302);
        exit;
    }
}

if (in_array($path, ['/language', '/contact', '/login', '/register', '/logout'], true) && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['_token'] ?? '';
    if (! is_string($token) || ! hash_equals($_SESSION['csrf'], $token)) {
        header('HTTP/1.1 419 Page Expired', true, 419);
        exit('Invalid request token.');
    }

    if ($path === '/contact') {
        require dirname(__DIR__).'/contact.php';
        exit;
    }

    if ($path !== '/language') {
        require dirname(__DIR__).'/auth.php';
        exit;
    }

    $requestedLocale = $_POST['locale'] ?? '';
    if (! is_string($requestedLocale) || ! in_array($requestedLocale, ['sq', 'en'], true)) {
        http_response_code(422);
        exit('Unsupported language.');
    }
    $_SESSION['locale'] = $requestedLocale;
    $returnTo = $_POST['return_to'] ?? '/';
    if (! is_string($returnTo) || (! in_array($returnTo, array_merge(['/', '/about', '/specializations', '/contact', '/dashboard', '/appointments', '/profile', '/document-analyzer', '/questionnaire', '/lawyer/dashboard', '/lawyer/appointments', '/lawyer/clients', '/lawyer/messages', '/lawyer/reviews', '/lawyer/settings', '/lawyer/availability', '/messages', '/admin', '/admin/lawyers', '/admin/clients', '/admin/appointments', '/admin/verifications', '/admin/reviews', '/admin/contact-messages', '/admin/specializations', '/admin/administrators', '/admin/activity', '/admin/notifications'], $authPaths), true)
        && ! preg_match('~^/consultation-requests/[1-9][0-9]*/messages$~', $returnTo))) {
        $returnTo = '/';
    }
    header('Location: '.url($returnTo), true, 303);
    exit;
}

if (in_array($path, ['/ai-assistant/message', '/ai-assistant/reset'], true) && $_SERVER['REQUEST_METHOD'] === 'POST') {
    require dirname(__DIR__).'/legal-chat.php';
    exit;
}

if (in_array($path, $authPaths, true) && $path !== '/logout' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    if ($user !== null) {
        header('Location: '.url(match ($user['role']) {
            'super_admin', 'admin', 'moderator' => '/admin',
            'lawyer' => '/lawyer/dashboard',
            default => '/dashboard',
        }), true, 302);
        exit;
    }
    if ($path === '/register') {
        require dirname(__DIR__).'/views/choose-role.php';
    } else {
        $mode = str_starts_with($path, '/register/') ? 'register' : 'login';
        $role = $path === '/admin/sign-in' ? 'administrator' : (str_contains($path, '/') && in_array(basename($path), ['lawyer', 'client'], true) ? basename($path) : 'client');
        require dirname(__DIR__).'/views/auth-form.php';
    }
    exit;
}

if (preg_match('~^/(?:admin(?:/|$)|lawyer(?:/|$)|lawyers(?:/|$)|dashboard$|appointments$|profile$|saved-lawyers(?:/|$)|questionnaire$|document-analyzer(?:/|$)|messages$|consultation-requests(?:/|$))~', $path)) {
    if ($user === null) {
        if ($_SERVER['REQUEST_METHOD'] === 'GET') {
            $query = $_SERVER['QUERY_STRING'] ?? '';
            if (is_string($query) && ! preg_match('/[\r\n]/', $query)) {
                $_SESSION['intended'] = $path.($query === '' ? '' : '?'.$query);
            }
        }
        header('Location: '.url('/login'), true, 302);
        exit;
    }
    if ((preg_match('~^/admin(?:/|$)~', $path) && ! in_array($user['role'], ['super_admin', 'admin', 'moderator'], true))
        || (preg_match('~^/lawyer(?:/|$)~', $path) && $user['role'] !== 'lawyer')
        || (preg_match('~^/(?:dashboard$|appointments$|profile$|saved-lawyers(?:/|$)|messages$|document-analyzer(?:/|$))~', $path) && $user['role'] !== 'client')) {
        http_response_code(403);
        exit('Forbidden.');
    }
}

if (in_array($path, [
    '/lawyer/profile-assistant/analyze',
    '/lawyer/profile-assistant/write',
    '/lawyer/profile-assistant/save',
], true) && in_array($_SERVER['REQUEST_METHOD'], ['POST', 'PATCH'], true)) {
    $expectedMethod = $path === '/lawyer/profile-assistant/save' ? 'PATCH' : 'POST';
    if ($_SERVER['REQUEST_METHOD'] !== $expectedMethod) {
        http_response_code(405);
        exit('Method not allowed.');
    }
    require dirname(__DIR__).'/lawyer-profile-assistant.php';
    exit;
}

if (preg_match('~\A/lawyer/cases(?:/[1-9][0-9]{0,17}(?:/(?:summary|summary/save|chat|tasks|tasks/[1-9][0-9]{0,17}/complete))?)?\z~', $path)) {
    $method = $_SERVER['REQUEST_METHOD'];
    $isRead = $method === 'GET';
    $isWrite = $method === 'POST' && (
        ($_POST['_method'] ?? null) === 'PATCH'
        || ! in_array(basename($path), ['lawyer', 'cases'], true)
    );
    if (! $isRead && ! $isWrite) {
        http_response_code(405);
        exit('Method not allowed.');
    }
    if ($isWrite) {
        $token = $_POST['_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        if (! is_string($token) || ! hash_equals($_SESSION['csrf'], $token)) {
            header('HTTP/1.1 419 Page Expired', true, 419);
            exit('Invalid request token.');
        }
    }
    require dirname(__DIR__).'/case-assistant.php';
    exit;
}

if (($path === '/document-analyzer' && in_array($_SERVER['REQUEST_METHOD'], ['GET', 'POST'], true))
    || (preg_match('~\A/document-analyzer/[1-9][0-9]{0,17}/(?:translate|delete)\z~', $path)
        && $_SERVER['REQUEST_METHOD'] === 'POST')) {
    require dirname(__DIR__).'/document-analyzer.php';
    exit;
}

if ($path === '/dashboard' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    require dirname(__DIR__).'/client-dashboard.php';
    exit;
}

if ($path === '/profile' && in_array($_SERVER['REQUEST_METHOD'], ['GET', 'POST'], true)) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (($_POST['_method'] ?? null) !== 'PUT') {
            http_response_code(405);
            exit('Method not allowed.');
        }
        $token = $_POST['_token'] ?? '';
        if (! is_string($token) || ! hash_equals($_SESSION['csrf'], $token)) {
            header('HTTP/1.1 419 Page Expired', true, 419);
            exit('Invalid request token.');
        }
    }
    require dirname(__DIR__).'/client-profile.php';
    exit;
}

if ($path === '/lawyer/dashboard' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    require dirname(__DIR__).'/lawyer-dashboard.php';
    exit;
}

if ($path === '/lawyer/profile/edit' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    require dirname(__DIR__).'/lawyer-profile.php';
    exit;
}

if ($path === '/lawyer/profile' && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['_method'] ?? null) === 'PUT') {
    $token = $_POST['_token'] ?? '';
    if (! is_string($token) || ! hash_equals($_SESSION['csrf'], $token)) {
        header('HTTP/1.1 419 Page Expired', true, 419);
        exit('Invalid request token.');
    }
    require dirname(__DIR__).'/lawyer-profile.php';
    exit;
}

if ((in_array($path, ['/lawyers', '/saved-lawyers', '/saved-lawyers/compare'], true) && $_SERVER['REQUEST_METHOD'] === 'GET')
    || (preg_match('~^/lawyers/([a-z0-9-]+)(?:/(consultation|save))?$~', $path, $matches)
        && in_array($_SERVER['REQUEST_METHOD'], ['GET', 'POST'], true))) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $token = $_POST['_token'] ?? '';
        if (! is_string($token) || ! hash_equals($_SESSION['csrf'], $token)) {
            header('HTTP/1.1 419 Page Expired', true, 419);
            exit('Invalid request token.');
        }
    }
    require dirname(__DIR__).'/directory.php';
    exit;
}

if ($path === '/admin/reports/insights.csv' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    require dirname(__DIR__).'/admin-insights-export.php';
    exit;
}

if (preg_match('~\A/admin/assistant/(ask|confirm|discard)\z~', $path)
    && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $adminTranslations = require dirname(__DIR__).'/lang/'.$locale.'/admin.php';
    require dirname(__DIR__).'/admin-assistant.php';
    exit;
}

if (($path === '/admin/insights' && $_SERVER['REQUEST_METHOD'] === 'GET')
    || ($path === '/admin/insights/chat' && $_SERVER['REQUEST_METHOD'] === 'POST')) {
    $adminTranslations = require dirname(__DIR__).'/lang/'.$locale.'/admin.php';
    require dirname(__DIR__).'/admin-insights.php';
    exit;
}

if (preg_match('~^/admin(?:/(lawyers|clients|appointments|verifications|reviews|contact-messages|specializations|administrators|activity|notifications))?$~', $path) && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $adminTranslations = require dirname(__DIR__).'/lang/'.$locale.'/admin.php';
    require dirname(__DIR__).'/admin.php';
    exit;
}

if (preg_match('~^/admin/reports/export/(lawyers|clients|appointments|verifications|registrations|suspensions)$~', $path)
    && $_SERVER['REQUEST_METHOD'] === 'GET') {
    require dirname(__DIR__).'/admin-report-export.php';
    exit;
}

if (($path === '/admin/notifications/read-all'
        || preg_match('~^/admin/notifications/[1-9][0-9]{0,17}/read$~', $path))
    && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['_token'] ?? '';
    if (! is_string($token) || ! hash_equals($_SESSION['csrf'], $token)) {
        header('HTTP/1.1 419 Page Expired', true, 419);
        exit('Invalid request token.');
    }
    require dirname(__DIR__).'/admin-notification-action.php';
    exit;
}

if (preg_match('~^/admin/lawyers/([1-9][0-9]{0,17})/verification$~', $path, $matches)
    && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['_method'] ?? null) === 'PATCH') {
    $token = $_POST['_token'] ?? '';
    if (! is_string($token) || ! hash_equals($_SESSION['csrf'], $token)) {
        header('HTTP/1.1 419 Page Expired', true, 419);
        exit('Invalid request token.');
    }
    require dirname(__DIR__).'/admin-verification.php';
    exit;
}

if (preg_match('~^/admin/lawyers/([1-9][0-9]{0,17})/credentials$~', $path, $matches)
    && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['_token'] ?? '';
    if (! is_string($token) || ! hash_equals($_SESSION['csrf'], $token)) {
        header('HTTP/1.1 419 Page Expired', true, 419);
        exit('Invalid request token.');
    }
    require dirname(__DIR__).'/admin-credential-upload.php';
    exit;
}

if (preg_match('~^/admin/lawyers/([1-9][0-9]{0,17})/credentials/([1-9][0-9]{0,17})$~', $path, $matches)
    && $_SERVER['REQUEST_METHOD'] === 'GET') {
    require dirname(__DIR__).'/admin-credential.php';
    exit;
}

if (preg_match('~^/admin/(clients|appointments)(?:/([1-9][0-9]{0,17}))?$~', $path, $matches)
    && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['_token'] ?? '';
    if (! is_string($token) || ! hash_equals($_SESSION['csrf'], $token)) {
        header('HTTP/1.1 419 Page Expired', true, 419);
        exit('Invalid request token.');
    }
    require dirname(__DIR__).'/admin-management.php';
    exit;
}

if ((preg_match('~^/admin/(lawyers|specializations|administrators)(?:/([1-9][0-9]{0,17}))?$~', $path, $matches)
        || preg_match('~^/admin/administrators/([1-9][0-9]{0,17})/status$~', $path, $matches))
    && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['_token'] ?? '';
    if (! is_string($token) || ! hash_equals($_SESSION['csrf'], $token)) {
        header('HTTP/1.1 419 Page Expired', true, 419);
        exit('Invalid request token.');
    }
    require dirname(__DIR__).'/admin-management-extended.php';
    exit;
}

if (preg_match('~^/admin/(reviews|contact-messages)/([1-9][0-9]{0,17})$~', $path, $matches)
    && $_SERVER['REQUEST_METHOD'] === 'POST'
    && in_array($_POST['_method'] ?? '', ['PATCH', 'DELETE'], true)) {
    $token = $_POST['_token'] ?? '';
    if (! is_string($token) || ! hash_equals($_SESSION['csrf'], $token)) {
        header('HTTP/1.1 419 Page Expired', true, 419);
        exit('Invalid request token.');
    }
    require dirname(__DIR__).'/admin-content-management.php';
    exit;
}

if ($path === '/lawyer/appointments' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    require dirname(__DIR__).'/lawyer-appointments.php';
    exit;
}

if ($path === '/lawyer/clients' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    require dirname(__DIR__).'/lawyer-clients.php';
    exit;
}

if ($path === '/lawyer/reviews' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    require dirname(__DIR__).'/lawyer-reviews.php';
    exit;
}

if ($path === '/lawyer/settings' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    require dirname(__DIR__).'/lawyer-settings.php';
    exit;
}

if ($path === '/lawyer/settings' && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['_method'] ?? null) === 'PUT') {
    $token = $_POST['_token'] ?? '';
    if (! is_string($token) || ! hash_equals($_SESSION['csrf'], $token)) {
        header('HTTP/1.1 419 Page Expired', true, 419);
        exit('Invalid request token.');
    }
    require dirname(__DIR__).'/lawyer-settings.php';
    exit;
}

if ($path === '/lawyer/availability' && in_array($_SERVER['REQUEST_METHOD'], ['GET', 'POST'], true)) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (($_POST['_method'] ?? null) !== 'PUT') {
            http_response_code(405);
            exit('Method not allowed.');
        }
        $token = $_POST['_token'] ?? '';
        if (! is_string($token) || ! hash_equals($_SESSION['csrf'], $token)) {
            header('HTTP/1.1 419 Page Expired', true, 419);
            exit('Invalid request token.');
        }
    }
    require dirname(__DIR__).'/lawyer-availability.php';
    exit;
}

if (in_array($path, ['/messages', '/lawyer/messages'], true) && $_SERVER['REQUEST_METHOD'] === 'GET') {
    require dirname(__DIR__).'/messages.php';
    exit;
}

if (preg_match('~^/consultation-requests/([1-9][0-9]*)/messages$~', $path, $matches)
    && in_array($_SERVER['REQUEST_METHOD'], ['GET', 'POST'], true)) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $token = $_POST['_token'] ?? '';
        if (! is_string($token) || ! hash_equals($_SESSION['csrf'], $token)) {
            header('HTTP/1.1 419 Page Expired', true, 419);
            exit('Invalid request token.');
        }
    }
    require dirname(__DIR__).'/conversation.php';
    exit;
}

if ($path === '/appointments' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    require dirname(__DIR__).'/client-appointments.php';
    exit;
}

if (preg_match('~^/consultation-requests/([1-9][0-9]*)(/cancel)?$~', $path, $matches)) {
    if ($user['role'] !== 'client') {
        http_response_code(403);
        exit('Forbidden.');
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || ($_POST['_method'] ?? null) !== 'PATCH') {
        http_response_code(405);
        exit('Method not allowed.');
    }
    $token = $_POST['_token'] ?? '';
    if (! is_string($token) || ! hash_equals($_SESSION['csrf'], $token)) {
        header('HTTP/1.1 419 Page Expired', true, 419);
        exit('Invalid request token.');
    }
    require dirname(__DIR__).'/client-appointments.php';
    exit;
}

if (preg_match('~^/lawyer/appointments/([1-9][0-9]*)/status$~', $path, $matches)
    && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['_method'] ?? null) === 'PATCH') {
    $token = $_POST['_token'] ?? '';
    if (! is_string($token) || ! hash_equals($_SESSION['csrf'], $token)) {
        header('HTTP/1.1 419 Page Expired', true, 419);
        exit('Invalid request token.');
    }
    require dirname(__DIR__).'/lawyer-appointment-status.php';
    exit;
}

if (preg_match('~^/consultation-requests/([1-9][0-9]*)/review$~', $path, $matches) && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($user['role'] !== 'client') {
        http_response_code(403);
        exit('Forbidden.');
    }
    $token = $_POST['_token'] ?? '';
    if (! is_string($token) || ! hash_equals($_SESSION['csrf'], $token)) {
        header('HTTP/1.1 419 Page Expired', true, 419);
        exit('Invalid request token.');
    }
    require dirname(__DIR__).'/review.php';
    exit;
}

if ($path === '/questionnaire' && in_array($_SERVER['REQUEST_METHOD'], ['GET', 'POST'], true)) {
    require dirname(__DIR__).'/questionnaire.php';
    exit;
}

if ($path === '/how-it-works' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    header('Location: '.url('/about').'#how-it-works', true, 302);
    exit;
}

if (! in_array($path, ['/', '/about', '/specializations', '/contact'], true) || $_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(404);
    exit('Not found.');
}

if ($path === '/' || $path === '/specializations') {
    try {
        $db = database();
        $categories = $db->query('SELECT name, slug, description FROM specializations ORDER BY name')->fetchAll(PDO::FETCH_ASSOC);
        $featuredLawyers = [];
        if ($user !== null) {
            $publicLawyer = "l.verification_status = 'approved' AND l.verified_at IS NOT NULL
                AND l.account_status = 'active' AND l.deleted_at IS NULL
                AND (l.user_id IS NULL OR (u.is_active = 1 AND u.deleted_at IS NULL))";
            $hasFeatured = $db->query('SELECT EXISTS(
                SELECT 1 FROM lawyers l LEFT JOIN users u ON u.id = l.user_id
                WHERE '.$publicLawyer.' AND l.is_featured = 1
            )')->fetchColumn();
            $featuredFilter = (int) $hasFeatured === 1 ? ' AND l.is_featured = 1' : '';
            $featuredQuery = $db->query('SELECT l.id, l.slug, l.name, l.title, l.specialization, l.city,
                l.years_experience, l.languages, l.summary, l.photo_url, l.consultation_fee,
                l.is_demo, l.verified_at
                FROM lawyers l LEFT JOIN users u ON u.id = l.user_id
                WHERE '.$publicLawyer.$featuredFilter.'
                ORDER BY l.created_at DESC, l.id DESC LIMIT 3');
            $featuredLawyers = $featuredQuery->fetchAll(PDO::FETCH_ASSOC);
            foreach ($featuredLawyers as &$lawyer) {
                $lawyer['languages'] = json_decode((string) $lawyer['languages'], true) ?: [];
            }
            unset($lawyer);
        }
    } catch (PDOException $exception) {
        error_log('Could not load specializations: '.$exception->getMessage());
        http_response_code(503);
        exit('The database is currently unavailable.');
    }
}

$view = match ($path) {
    '/' => 'home',
    '/about' => 'about',
    '/specializations' => 'specializations',
    '/contact' => 'contact',
};
require dirname(__DIR__).'/views/'.$view.'.php';
