git pull
composer install --no-scripts
mv var/cache/prod var/cache/prod.before-update
php bin/console cache:clear
links "after cache:clear"
composer run-script post-install-cmd
yarn install
yarn build
yarn ibexa:build
php bin/console cache:clear
