git status
git add .env .env.dev .gitignore composer.json composer.lock symfony.lock config src templates assets translations
git commit -m "Before the update"
# edit composer.json
git commit -m "composer.json of the new version" composer.json
