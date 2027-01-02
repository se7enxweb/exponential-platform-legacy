<?php

/**
 * Signs in to the administration of the Platform and opens the given pages. Every one has to answer with the status 200
 * and without the text of an error.
 *
 *   php tests/DualKernel/admin_pages.php <base URL> <path of the administration> <page>...
 *   php tests/DualKernel/admin_pages.php http://127.0.0.1:8080 /admin /dashboard /nglayouts/admin/layouts/list
 *
 * Only for an installation made for tests: it uses the account of a new installation. Prints PASS or FAIL for every
 * page and exits 0 or 1.
 */

declare(strict_types=1);

if (!isset($argv[3])) {
    fwrite(STDERR, "usage: {$argv[0]} <base URL> <path of the administration> <page>...\n");
    exit(2);
}
$base = rtrim($argv[1], '/');
$admin = $base . $argv[2];

$curl = curl_init();
curl_setopt_array($curl, [
    CURLOPT_COOKIEFILE => '',
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_FOLLOWLOCATION => true,
    CURLOPT_TIMEOUT => 180,
    // What a browser sends with a form of the same site
    CURLOPT_HTTPHEADER => ['Origin: ' . $base],
    CURLOPT_REFERER => $admin . '/login',
]);
$open = static function (string $url, ?array $form = null) use ($curl): array {
    curl_setopt_array($curl, $form === null
        ? [CURLOPT_HTTPGET => true, CURLOPT_URL => $url]
        : [CURLOPT_POSTFIELDS => http_build_query($form), CURLOPT_URL => $url]);
    $html = (string) curl_exec($curl);

    return [curl_getinfo($curl, CURLINFO_RESPONSE_CODE), $html, str_contains($html, 'name="_username"')];
};

[, $html] = $open($admin . '/login');
$form = ['_username' => 'admin', '_password' => 'publish'];
if (preg_match('/<input[^>]*name="_csrf_token"[^>]*>/', $html, $input) && preg_match('/value="([^"]*)"/', $input[0], $value)) {
    $form['_csrf_token'] = html_entity_decode($value[1]);
}
[$status, , $hasForm] = $open($admin . '/login_check', $form);
if ($status !== 200 || $hasForm) {
    echo "FAIL administration: sign-in (HTTP $status)\n";
    exit(1);
}
echo "PASS administration: sign-in\n";

$failures = 0;
foreach (array_slice($argv, 3) as $page) {
    [$status, $html, $hasForm] = $open($admin . $page);
    $error = preg_match('/\([45]\d\d [A-Z][A-Za-z ]+\)|(?:Fatal|Parse) error|Allowed memory size of/', $html, $found) ? $found[0] : '';
    $isRight = $status === 200 && !$hasForm && $error === '';
    echo $isRight ? 'PASS' : 'FAIL', " administration: $page (HTTP $status", $hasForm ? ', sign-in form' : '', $error === '' ? '' : ", $error", ")\n";
    $failures += $isRight ? 0 : 1;
}
exit($failures === 0 ? 0 : 1);
