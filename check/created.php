<?php
// Says on the error output which of the command classes were loaded
register_shutdown_function(static function (): void {
    $n = 'eZ\Bundle\EzPublishLegacyBundle\Command\Legacy';
    $all = ['Netgen\Bundle\IbexaSearchExtraBundle\Command\IndexPagesCommand', $n . 'EmbedScriptCommand', $n . 'BundleInstallCommand', $n . 'ConfigurationCommand', $n . 'InitCommand', $n . 'SrcSymlinkCommand', $n . 'WrapperInstallCommand'];
    $loaded = array_filter($all, static fn (string $c): bool => class_exists($c, false));
    fwrite(STDERR, 'LOADED ' . count($loaded) . "\n");
});
