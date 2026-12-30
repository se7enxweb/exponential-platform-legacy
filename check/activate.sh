# the steps of the README that make the extensions of the project known to its Exponential
cd /p; for c in "ezpublish:legacybundles:install_extensions --relative" "ezpublish:legacy:script bin/php/ezpgenerateautoloads.php" "ezpublish:legacy:script bin/php/ezcache.php --clear-all"; do php -d error_reporting=8191 bin/console $c > /tmp/act 2>&1; echo "activate ${c%% -*}: exit $?"; done
