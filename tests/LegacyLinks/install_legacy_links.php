<?php
/**
 * Runs bin/install-legacy-links in an empty project below the temporary directory.
 *
 * Usage: php tests/LegacyLinks/install_legacy_links.php
 */
declare(strict_types=1);

$project = sys_get_temp_dir() . '/legacy-links-' . bin2hex(random_bytes(6));
$override = 'ezpublish_legacy/settings/override';
$ownFile = 'src/ezpublish_legacy/app/settings/siteaccess/legacy_admin/design.ini.append.php';
$failures = 0;

$check = static function (bool $isRight, string $what) use (&$failures): void {
    echo $isRight ? 'PASS ' : 'FAIL ', $what, "\n";
    $failures += $isRight ? 0 : 1;
};
$run = static function () use ($project): array {
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($project . '/bin/install-legacy-links') . ' 2>&1', $lines, $code);

    return [implode("\n", $lines), $code];
};

foreach (['bin', $override, 'src/LegacySettings/override', dirname($ownFile)] as $directory) {
    mkdir($project . '/' . $directory, 0755, true);
}
copy(dirname(__DIR__, 2) . '/bin/install-legacy-links', $project . '/bin/install-legacy-links');
file_put_contents($project . '/' . $override . '/site.ini.append.php', 'in the way');
file_put_contents($project . '/' . $ownFile, 'of the project');

[$output, $code] = $run();
echo $output, "\n\n";
$check($code === 0, 'Composer goes on with the scripts that follow');
$check(str_contains($output, "NOT LINKED: {$override} "), 'the folder in the way is named');
$check(str_contains($output, "diff -r {$override} src/LegacySettings/override"), 'the command to compare is shown');
$move = "mv {$override} ../ezpublish_legacy-settings-override";
$check(str_contains($output, $move), 'the command to move the folder is shown');
$check(
    !is_link($project . '/' . $override)
        && file_get_contents($project . '/' . $override . '/site.ini.append.php') === 'in the way',
    'the folder is left as it is'
);
$check(file_get_contents($project . '/' . $ownFile) === 'of the project', 'a settings file of the project stays');
$check(!str_contains($output, "NOT LINKED: {$ownFile}"), 'a settings file of the project is no fault');
$check(is_link($project . '/ezpublish_legacy/extension/app'), 'the other links are created');

rename($project . '/' . $override, $project . '-settings-override');
[$output, $code] = $run();
$check($code === 0 && !str_contains($output, 'NOT LINKED'), 'without the folder nothing is reported');
$check(readlink($project . '/' . $override) === '../../src/LegacySettings/override', 'without the folder the link is created');

exit($failures === 0 ? 0 : 1);
