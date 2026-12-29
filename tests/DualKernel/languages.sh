#!/usr/bin/env bash
# The language section of the book (8.8) with a separate Exponential installation on the same
# SQLite database: a language added on one side is missing on the other side until the command
# of the book has run there. Start it in the project folder, after the installation.
set -eu
project=$PWD; separate=$project/var/separate_legacy; db=$project/var/data_prod.db
test -s "$db"
cp -a ezpublish_legacy "$separate"
ln -s "$project/vendor" "$separate/vendor" # its libraries, as its own composer install would bring them
sed -i "1a [DatabaseSettings]\nDatabaseImplementation=sqlite3\nDatabase=$db\n" "$separate/settings/override/site.ini.append.php"

platform() { php tests/DualKernel/languages_symfony.php "$@" | grep '^languages: '; }
bridged() { php bin/console --siteaccess=legacy_admin ezpublish:legacy:script ../tests/DualKernel/languages_legacy.php "$@" | grep '^languages: '; }
separate() { (cd "$separate" && php "$project/tests/DualKernel/languages_legacy.php" "$@" | grep '^languages: '); }
knows() { case "$2 " in *" $3 "*) echo "ok: $1 knows $3";; *) echo "FAILED: $1 does not know $3: $2"; exit 1;; esac; }
old() { case "$2 " in *" $3 "*) echo "FAILED: $1 already knows $3, the book is wrong"; exit 1;; *) echo "ok: $1 has the old list, without $3";; esac; }

platform list; bridged --mode=list; separate --mode=list
echo "== a language is added in the separate installation"
separate --mode=add --language=hun-HU
old "the Platform" "$(platform list)" hun-HU
php bin/console cache:clear > /dev/null
php bin/console ezpublish:legacy:script bin/php/ezcache.php --clear-id=content_language
knows "the Platform after its command" "$(platform list)" hun-HU
knows "the project's Exponential after its command" "$(bridged --mode=list)" hun-HU
echo "== a language is added on the Platform"
platform add cze-CZ
old "the separate installation" "$(separate --mode=list)" cze-CZ
php bin/console ezpublish:legacy:script bin/php/ezcache.php --clear-id=content_language
knows "the project's Exponential after its command" "$(bridged --mode=list)" cze-CZ
old "the separate installation after the command of the project" "$(separate --mode=list)" cze-CZ
(cd "$separate" && php bin/php/ezcache.php --clear-id=content_language)
knows "the separate installation after its own command" "$(separate --mode=list)" cze-CZ
echo "== a language is added in Exponential through the bridge"
bridged --mode=add --language=slk-SK
knows "the Platform without a command" "$(platform list)" slk-SK
