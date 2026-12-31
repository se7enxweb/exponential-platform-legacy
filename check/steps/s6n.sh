git pull
composer install --no-scripts
mv var/cache/prod var/cache/prod.before-update
composer install
yarn install
yarn build:prod
composer ibexa-assets
php bin/console cache:clear
git status
