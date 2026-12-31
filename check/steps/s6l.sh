git pull
composer install --no-scripts
git checkout HEAD -- symfony.lock .env .env.dev .gitignore config src
mv var/cache/prod var/cache/prod.before-update
composer install
yarn install
yarn build
yarn ibexa:build
php bin/console cache:clear
git status
