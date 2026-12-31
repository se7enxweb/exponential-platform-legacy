# hidden.sh <driver> <server version>: the columns of the bookmark table after an installation, with and without a filter
export DB=$1 SV=$2 COMPOSER_ALLOW_SUPERUSER=1 APP_ENV=prod APP_DEBUG=0 SERVER_ENVIRONMENT=dev EXP_SETUP_TELEMETRY=0
C="php -d error_reporting=8191 bin/console"
one(){ # one <line> <database> <what>
    cd /sites/$1; php /s/q.php $2 create; touch .env.local; sed -i '/^DATABASE_/d; /^APP_SECRET/d; /^MESSENGER/d' .env.local
    case $DB in mysql) u="mysql://root@127.0.0.1:3306/$2?serverVersion=$SV&charset=utf8mb4";; pgsql) u="postgresql://site@127.0.0.1:5432/$2?serverVersion=$SV&charset=utf8";; esac
    printf 'APP_SECRET=0123456789abcdef0123456789abcdef\nMESSENGER_TRANSPORT_DSN=sync://\nDATABASE_URL="%s"\n' "$u" >> .env.local
    mkdir -p var/old public/build; [ -d var/cache ] && mv var/cache var/old/$(date +%s%N); [ -e public/build/manifest.json ] || echo '{}' > public/build/manifest.json; bash /s/activate.sh
    $C exponential:install --no-interaction exponential-oss > /out/$2.txt 2>&1; c=$?
    t=ezcontentbrowsebookmark; [ $1 = 5 ] && t=ibexa_content_bookmark
    s="table_schema=database()"; [ $DB = pgsql ] && s="table_schema='public'"
    printf 'line %s, %-34s exit %s, %s: %s\n' $1 "$3" $c $t "$(php /s/q.php $2 run "select column_name from information_schema.columns where $s and table_name='$t' order by ordinal_position" | tr '\n' ' ')"
    [ $c = 0 ] || grep -m2 -E 'SQLSTATE' /out/$2.txt; }
filter(){ printf "doctrine:\n    dbal:\n        schema_filter: '~^(?!ezcontentbrowsebookmark|ibexa_content_bookmark)~'\n" > /sites/$1/config/packages/zz_filter.yaml; }
for l in 4 5; do
    printf 'webpack_encore:\n    strict_mode: false\n' > /sites/$l/config/packages/zz_proof.yaml
    one $l plain$l "published, no filter"
    filter $l; one $l hidden$l "published, filter"
    cd /sites/$l; v=4.6.33.99; [ $l = 5 ] && v=5.1.99
    \cp config/bundles.php /out/bundles$l.php; composer config repositories.changed "{\"type\":\"path\",\"url\":\"/src/core$l\",\"options\":{\"symlink\":false,\"versions\":{\"se7enxweb/exponential-platform-dxp-core\":\"$v\"}}}"
    composer update se7enxweb/exponential-platform-dxp-core -W --no-scripts --no-progress > /out/swap$l.txt 2>&1 || tail -30 /out/swap$l.txt
    diff /out/bundles$l.php config/bundles.php; \cp /out/bundles$l.php config/bundles.php
    grep -q listAllTableNames vendor/se7enxweb/exponential-platform-dxp-core/src/bundle/RepositoryInstaller/Installer/DbBasedInstaller.php && echo "line $l: the change is installed"
    one $l changed$l "changed, filter"
    mv config/packages/zz_filter.yaml /out/filter$l.yaml; one $l changedplain$l "changed, no filter"
done
