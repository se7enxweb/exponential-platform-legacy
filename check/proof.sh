# proof.sh <driver> <server version> <kind>
export DB=$1 SV=$2 KIND=$3 COMPOSER_ALLOW_SUPERUSER=1 APP_ENV=prod APP_DEBUG=0 SERVER_ENVIRONMENT=dev EXP_SETUP_TELEMETRY=0 ADMIN_PW="Aa1-$(openssl rand -hex 12)"; T=/out/table.txt; : > $T
C="php -d error_reporting=8191 bin/console"
note(){ printf '%-5s %-78s %s\n' "$1" "$2" "$3" | tee -a $T; }
want(){ echo "$3" | grep -qE -- "$2" && note ok "$1" "$(echo "$3" | tr '\n' ' ' | cut -c1-150)" || note DIFF "$1" "wanted /$2/, got: $(echo "$3" | tr '\n' ' ' | cut -c1-600)"; }
q(){ php /s/q.php "$@"; }
use(){ # use <line> <database>
    cd /sites/$1; W=$1; N=$2; touch .env.local; sed -i '/^DATABASE_/d; /^APP_SECRET/d; /^MESSENGER/d' .env.local
    case $DB in mysql) u="mysql://root@127.0.0.1:3306/$N?serverVersion=$SV&charset=utf8mb4";; pgsql) u="postgresql://site@127.0.0.1:5432/$N?serverVersion=$SV&charset=utf8";; sqlite) u="sqlite:////db/$N.db";; esac
    printf 'APP_SECRET=0123456789abcdef0123456789abcdef\nMESSENGER_TRANSPORT_DSN=sync://\nDATABASE_URL="%s"\n' "$u" >> .env.local
    mkdir -p var/old public/build; [ -d var/cache ] && mv var/cache var/old/$(date +%s%N); [ -e public/build/manifest.json ] || echo '{}' > public/build/manifest.json; bash /s/activate.sh; }
copy(){ case $KIND in
    mysql) docker exec db mysql -uroot -e "CREATE DATABASE $2 CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_520_ci"; docker exec db sh -c "mysqldump -uroot $1 | mysql -uroot $2";;
    maria) docker exec db mariadb -uroot -e "CREATE DATABASE $2 CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_520_ci"; docker exec db sh -c "mariadb-dump -uroot $1 | mariadb -uroot $2";;
    pgsql) docker exec db createdb -U site -T $1 $2;; sqlite) \cp /db/$1.db /db/$2.db;; esac; }
install(){ q $2 create; use $1 $2; $C exponential:install --no-interaction exponential-oss > /out/install-$2.txt 2>&1; c=$?; want "line $1, published: installation" "^0$" "$c"; [ $c = 0 ] || tail -25 /out/install-$2.txt; }
migrate(){ $C ibexa:doctrine:migrations:migrate --no-interaction > /out/migrate-$W-$N.txt 2>&1; c=$?; want "$1" "^0$" "$c"; [ $c = 0 ] || grep -vi deprec /out/migrate-$W-$N.txt | tail -25; }
page(){ for f in view-table page; do \cp /s/$f.php ezpublish_legacy/var/; $C --siteaccess=legacy_admin ezpublish:legacy:script var/$f.php > /out/$f-$W-$N.txt 2>&1; done; grep -E "^LEGACY bookmark" /out/page-$W-$N.txt || grep -vi deprec /out/page-$W-$N.txt | tail -3; }
list(){ php -r 'require "vendor/autoload.php"; (new Symfony\Component\Dotenv\Dotenv())->bootEnv(".env"); require "/s/list.php";' 2>&1 | grep -E "PLATFORM|rror|xception" | head -3; }
swap(){ cd /sites/$1; mkdir -p /out; \cp config/bundles.php /out/bundles-$1-before.php; composer config repositories.changed "{\"type\":\"path\",\"url\":\"/src/core$1\",\"options\":{\"symlink\":false,\"versions\":{\"se7enxweb/exponential-platform-dxp-core\":\"$2\"}}}"
    composer update se7enxweb/exponential-platform-dxp-core -W --no-scripts --no-progress > /out/swap-$1.txt 2>&1 || tail -30 /out/swap-$1.txt
    \cp config/bundles.php /out/bundles-$1-after.php; diff /out/bundles-$1-before.php /out/bundles-$1-after.php; \cp /out/bundles-$1-before.php config/bundles.php
    want "line $1: the change is installed" yes "$([ -e vendor/se7enxweb/exponential-platform-dxp-core/src/bundle/RepositoryInstaller/Migration/BookmarkLocationForeignKeyTrait.php ] && echo yes)"
    printf 'ibexa:\n    orm:\n        hide_platform_tables: true\n' > config/packages/zz_hide.yaml
    # A filter of the project that hides the bookmarks, not together with MariaDB, to see the setting alone
    [ $KIND = maria ] || printf "doctrine:\n    dbal:\n        schema_filter: '~^(?!ezcontentbrowsebookmark|ibexa_content_bookmark)~'\n" > config/packages/zz_filter.yaml; }
if [ $DB = sqlite ]; then AFTER='node_id,user_id'; PAGE0=made; else AFTER=': user_id$'; PAGE0=FAILED; fi
for l in 4 5 6; do printf 'webpack_encore:\n    strict_mode: false\n' > /sites/$l/config/packages/zz_proof.yaml; done
swapped(){ [ $1 = 4 ] && echo 4.6.33.99; [ $1 = 5 ] && echo 5.1.99; [ $1 = 6 ] && echo 6.0.0.99; }

for l in 4 5 6; do
    install $l new$l
    want "line $l, published: the key is there" "node_id,user_id" "$(q new$l keys)"
    want "line $l, published: Exponential bookmarks a system page" "$PAGE0" "$(page)"
    [ $l = 4 ] && migrate "line 4, published: its own migrations"
    [ $DB = pgsql ] && q new$l run "ALTER TABLE $(q new$l keys | cut -d: -f1) RENAME CONSTRAINT $(q new$l keys | cut -d: -f1)_location_fk TO another_name"
    [ $l = 4 ] && { copy new4 key5; copy new4 key6; }
    swap $l $(swapped $l); use $l new$l
    migrate "line $l, changed: migrations"
    want "line $l, changed: only the key to the users is left (SQLite: both)" "$AFTER" "$(q new$l keys)"
    want "line $l, changed: the migration is recorded once" "^1$" "$(q new$l recorded DropBookmarkLocationForeignKeyMigration)"
    migrate "line $l, changed: migrations a second time"
    want "line $l, changed: Exponential bookmarks a system page" made "$(page)"
    want "line $l, changed: the platform lists its bookmarks" "1 item.s., count 1, locations 2" "$(list)"
    [ $l = 4 ] && { copy new4 nokey5; copy new4 nokey6; }
    [ $l = 4 ] || for x in key$l nokey$l; do use $l $x; migrate "from 4.6 to line $l, $x: migrations"
        want "from 4.6 to line $l, $x: keys afterwards" "ibexa_content_bookmark(: |)$AFTER" "$(q $x keys)"
        want "from 4.6 to line $l, $x: Exponential bookmarks a system page" made "$(page)"; done
done
# A new installation with the change has no key
for l in 4 5 6; do q fresh$l create; use $l fresh$l; $C exponential:install --no-interaction exponential-oss > /out/fresh$l.txt 2>&1; want "line $l, changed: new installation" "^0$" "$?"; want "line $l, changed: new installation without the key" ': user_id$' "$(q fresh$l keys)"; done
if [ $DB = sqlite ]; then for l in 4 5 6; do t=$(q new$l keys | cut -d: -f1)
    want "line $l: SQLite with foreign keys enforced refuses location 0" "FOREIGN KEY" "$(php -r '$d=new PDO("sqlite:/db/".$argv[1].".db"); $d->exec("PRAGMA foreign_keys=ON"); try { $d->exec("INSERT INTO $argv[2] (node_id,user_id,name) VALUES (0,14,\"x\")"); echo "stored"; } catch (PDOException $e) { echo $e->getMessage(); }' new$l $t)"; done
    for l in 5 6; do use $l new$l; echo "foreign keys on the connection of the platform, line $l: $(php -r 'require "vendor/autoload.php"; (new Symfony\Component\Dotenv\Dotenv())->bootEnv(".env"); $k=new App\Kernel("prod",false); $k->boot(); echo $k->getContainer()->get("doctrine")->getConnection()->fetchOne("PRAGMA foreign_keys");' 2>/dev/null)"; done; fi
echo; echo "SUMMARY $KIND"; cat $T; ! grep -q "^DIFF" $T
