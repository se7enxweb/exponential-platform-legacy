<?php

/**
 * Dual kernel check, users. The Platform kernel creates an administrator with a random password, who then signs in
 * to the Exponential 6 (Legacy) administration over HTTP. On MySQL and MariaDB the log of the database server also
 * has to show that Exponential reads the user from the table of the Platform.
 *
 *   php tests/DualKernel/sign_in.php <base URL> [siteaccess of the administration]
 *
 * Only for an installation made for tests. The password is never printed. Prints PASS or FAIL for every step and
 * exits 0 or 1.
 */

declare(strict_types=1);

use App\Kernel;
use Ibexa\Contracts\Core\Repository\Exceptions\ContentFieldValidationException;
use Ibexa\Contracts\Core\Repository\Repository;
use Symfony\Component\Dotenv\Dotenv;

$root = dirname(__DIR__, 2);
require $root . '/vendor/autoload.php';
(new Dotenv())->bootEnv($root . '/.env');

if (!isset($argv[1])) {
    fwrite(STDERR, "usage: {$argv[0]} <base URL> [siteaccess of the administration]\n");
    exit(2);
}
$admin = rtrim($argv[1], '/') . '/' . ($argv[2] ?? 'legacy_admin');

$failures = 0;
$check = static function (bool $isRight, string $what, string $found = '') use (&$failures): void {
    echo $isRight ? 'PASS' : 'FAIL', ' sign-in: ', $what, $isRight || $found === '' ? '' : " ($found)", "\n";
    $failures += $isRight ? 0 : 1;
};

$login = 'sign-in-check-' . bin2hex(random_bytes(4));
$password = 'Aa1!' . bin2hex(random_bytes(12));

$kernel = new Kernel((string) $_SERVER['APP_ENV'], false);
$kernel->boot();
/** @var Repository $repository */
$repository = $kernel->getContainer()->get('ezpublish.api.repository');
try {
    $repository->sudo(static function (Repository $repository) use ($login, $password): void {
        $userService = $repository->getUserService();
        $struct = $userService->newUserCreateStruct($login, $login . '@example.com', $password, 'eng-GB');
        $struct->setField('first_name', 'Sign-in');
        $struct->setField('last_name', 'Check');
        $groups = $userService->loadUserGroupsOfUser($userService->loadUserByLogin('admin'));
        $userService->createUser($struct, is_array($groups) ? $groups : iterator_to_array($groups));
    });
} catch (Throwable $e) {
    // Without this the error handler of Exponential prints one general sentence only.
    $reason = $e::class . ': ' . $e->getMessage();
    if ($e instanceof ContentFieldValidationException) {
        $reason .= ' ' . json_encode($e->getFieldErrors(), JSON_PARTIAL_OUTPUT_ON_ERROR);
    }
    $check(false, 'the Platform creates the user', $reason);
    exit(1);
}

// Errors from here on are shown as well.
set_exception_handler(static function (Throwable $e): void {
    echo 'FAIL sign-in: ', $e::class, ': ', $e->getMessage(), "\n";
    exit(1);
});

/** A browser of its own for every sign-in, so that no session is shared. */
$browser = static function (): callable {
    $curl = curl_init();
    curl_setopt_array($curl, [
        CURLOPT_COOKIEFILE => '',
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT => 120,
    ]);

    return static function (string $url, ?array $form = null) use ($curl): array {
        curl_setopt_array($curl, $form === null
            ? [CURLOPT_HTTPGET => true, CURLOPT_URL => $url]
            : [CURLOPT_POSTFIELDS => http_build_query($form), CURLOPT_URL => $url]);
        $html = (string) curl_exec($curl);

        return [
            curl_getinfo($curl, CURLINFO_RESPONSE_CODE),
            str_contains($html, 'name="loginform"'),
            str_contains($html, '/user/logout'),
            (string) parse_url((string) curl_getinfo($curl, CURLINFO_EFFECTIVE_URL), PHP_URL_PATH),
        ];
    };
};
$describe = static fn (array $page): string => sprintf(
    'HTTP %d at %s, sign-in form: %s, sign-out link: %s',
    $page[0],
    $page[3],
    $page[1] ? 'yes' : 'no',
    $page[2] ? 'yes' : 'no'
);
$form = static fn (string $password): array => [
    'Login' => $login,
    'Password' => $password,
    'LoginButton' => 'Log in',
    'RedirectURI' => '',
];

$connection = $kernel->getContainer()->get('doctrine')->getConnection();
$hasServerLog = str_contains(strtolower($connection->getDatabasePlatform()::class), 'mysql')
    || str_contains(strtolower($connection->getDatabasePlatform()::class), 'mariadb');
if ($hasServerLog) {
    $connection->executeStatement("SET GLOBAL log_output = 'TABLE'");
    $connection->executeStatement('TRUNCATE TABLE mysql.general_log');
    $connection->executeStatement('SET GLOBAL general_log = 1');
}

$visit = $browser();
$page = $visit($admin . '/content/dashboard');
$check($page[1] && !$page[2], 'the dashboard asks a visitor to sign in', $describe($page));
$visit($admin . '/user/login');
$page = $visit($admin . '/user/login', $form('not-' . $password));
$check($page[1] && !$page[2], 'a wrong password is refused', $describe($page));
$page = $visit($admin . '/content/dashboard');
$check($page[1] && !$page[2], 'the dashboard stays closed after a wrong password', $describe($page));

$visit = $browser();
$visit($admin . '/user/login');
$page = $visit($admin . '/user/login', $form($password));
$check($page[0] === 200 && !$page[1], 'the right password is accepted', $describe($page));
$page = $visit($admin . '/content/dashboard');
$check($page[0] === 200 && !$page[1] && $page[2], 'the dashboard opens with the session', $describe($page));

if ($hasServerLog) {
    $connection->executeStatement('SET GLOBAL general_log = 0');
    $statements = $connection->fetchFirstColumn(
        "SELECT CONVERT(argument USING utf8mb4) FROM mysql.general_log WHERE command_type IN ('Query', 'Prepare', 'Execute')"
    );
    $connection->executeStatement('TRUNCATE TABLE mysql.general_log');
    // Only statements that look for the user of this check: other parts may name the tables for other reasons.
    $tables = [];
    foreach ($statements as $statement) {
        if (str_contains($statement, $login) && preg_match_all('/\b(?:ibexa_user|ezuser)\b/', $statement, $names)) {
            foreach ($names[0] as $name) {
                $tables[$name] = ($tables[$name] ?? 0) + 1;
            }
        }
    }
    // An empty list is a failure: then nothing was measured.
    $check(
        isset($tables['ibexa_user']) && !isset($tables['ezuser']),
        'Exponential reads the user from the table of the Platform',
        count($statements) . ' statements in the log, tables: ' . (json_encode($tables) ?: '')
    );
    echo 'tables read for the user: ', json_encode($tables), "\n";
}

exit($failures === 0 ? 0 : 1);
