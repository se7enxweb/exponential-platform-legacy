<?php

// Declares the database connection of a project as a lazy service: php make-lazy.php src/Kernel.php

declare(strict_types=1);

$code = file_get_contents($argv[1]);
$interface = '\Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface';
$code = preg_replace('/^class Kernel extends \w+(?=\s*\{)/m', '$0 implements ' . addcslashes($interface, '\\'), $code, 1, $classes);
$code = preg_replace('/\}\s*$/D', addcslashes(<<<'PHP'

    public function process(\Symfony\Component\DependencyInjection\ContainerBuilder $container): void
    {
        $container->getDefinition('doctrine.dbal.default_connection')->setLazy(true);
    }
}

PHP, '\\$'), $code, 1, $ends);
if ($classes !== 1 || $ends !== 1 || substr_count($code, 'function process(') !== 1) {
    fwrite(STDERR, "This kernel looks different, nothing was changed.\n");
    exit(1);
}
file_put_contents($argv[1], $code);
