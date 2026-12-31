mv var/cache/prod var/cache/prod.before-update
php bin/console list
composer install
yarn install
yarn build
yarn ibexa:build
php bin/console cache:clear
