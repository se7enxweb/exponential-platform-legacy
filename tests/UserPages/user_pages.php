<?php

/**
 * Opens the user pages as a visitor and looks whether every page and mail of the site bundle has its template.
 *
 * Usage, in the project: php tests/UserPages/user_pages.php http://127.0.0.1:8080
 */

declare(strict_types=1);

$base = rtrim($argv[1] ?? 'http://127.0.0.1:8080', '/');
$failed = false;
$check = static function (string $name, bool $passed, string $detail) use (&$failed): void {
    echo $passed ? 'PASS ' : 'FAIL ', $name, ': ', $detail, PHP_EOL;
    $failed = $failed || !$passed;
};

// A page can answer with the status 200 and still show an error
$errorText = '/\([45]\d\d [A-Z][A-Za-z ]+\)|(Fatal|Parse) error|Allowed memory size of/';

$madeUp = '/user/activate/0123456789abcdef0123456789abcdef';
foreach (['/user/forgotpassword', '/user/activate', $madeUp, '/user/register'] as $path) {
    $context = stream_context_create(['http' => ['ignore_errors' => true, 'follow_location' => 0, 'timeout' => 200]]);
    $page = file_get_contents($base . $path, false, $context);
    $headers = function_exists('http_get_last_response_headers') ? http_get_last_response_headers() : $http_response_header;
    $status = (int) explode(' ', $headers[0] ?? '0 0')[1];
    $location = '';
    foreach ($headers as $header) {
        if (stripos($header, 'Location:') === 0) {
            $location = trim(substr($header, 9));
        }
    }

    if ($path === $madeUp) {
        // A code that nobody got may be refused, but not with an error of the server
        $isRight = $status >= 200 && $status < 500 && preg_match('/\(5\d\d [A-Z][A-Za-z ]+\)|(Fatal|Parse) error/', (string) $page) === 0;
        $check('/user/activate/ with a made-up code', $isRight, "HTTP $status");

        continue;
    }

    if ($path === '/user/register' && $status === 302) {
        // Visitors have no permission to register in a new project
        $check($path, substr($location, -6) === '/login', "HTTP $status, $location");

        continue;
    }

    $works = $status === 200 && is_string($page) && preg_match($errorText, $page) === 0 && strpos($page, 'type="email"') !== false;
    $check($path, $works, "HTTP $status");
}

// The settings that name a page or a mail must point to a file of the project
$settings = file_get_contents('config/packages/netgen_site_user.yaml');
preg_match_all('#(ngsite\.default\.template\.user\.[a-z_.]+): "@@ibexadesign/([^"]+)"#', $settings, $matches, PREG_SET_ORDER);
$missing = array_filter($matches, static fn (array $match): bool => !is_file('templates/themes/standard/' . $match[2]));
$check('templates', count($matches) === 22 && $missing === [], count($matches) . ' settings, missing: ' . (implode(', ', array_column($missing, 2)) ?: 'none'));

exit($failed ? 1 : 0);
