# STEPS: "<database>:<step>,<step>..." with install, adopt, migrate, convert, legacy
cd /p; export APP_ENV=prod APP_DEBUG=0 SERVER_ENVIRONMENT=dev EXP_SETUP_TELEMETRY=0 ADMIN_PW="Aa1-$(openssl rand -hex 12)" SECOND_FILE=/out/none; C="php -d error_reporting=8191 bin/console"; mkdir -p var/cache-old; mv var/cache var/cache-old/$(date +%s); mkdir var/cache
printf 'webpack_encore:\n    strict_mode: false\n' > config/packages/zz_proof.yaml; touch .env.local; sed -i '/^DATABASE_/d' .env.local
[ $DB = pgsql ] && U='postgresql://site@127.0.0.1:5432/DBNAME?serverVersion=16&charset=utf8' || U='mysql://root@127.0.0.1:3306/DBNAME?serverVersion='"${SV:-8.4.0}"'&charset=utf8mb4'
printf 'APP_SECRET=0123456789abcdef0123456789abcdef\nMESSENGER_TRANSPORT_DSN=sync://\nDATABASE_URL="%s"\n' "$U" >> .env.local
[ -n "$SCHEMA" ] && { mkdir -p /old/$ID; mv vendor/se7enxweb/doctrine-schema /old/$ID/ds; \cp -r /src/$SCHEMA vendor/se7enxweb/doctrine-schema; }
[ -n "$NEW" ] && \cp -r /src/$NEW/src vendor/se7enxweb/exponential-platform-dxp-core/
[ -n "$NEW$SCHEMA" ] && php /composer.phar dump-autoload > /tmp/da 2>&1
for x in $STEPS; do n=${x%%:*}; sed -i "s#\(:[0-9]*\)/[A-Za-z0-9_]*?#\1/$n?#" .env.local; $C cache:clear > /tmp/cc 2>&1 || { echo "cache:clear failed"; grep -vi deprec /tmp/cc | tail -4 | cut -c1-250; }
echo "=== line $W${NEW:+ changed}, $n"
for s in $(echo ${x#*:} | tr , ' '); do o=/out/ren4-${OD:-$DB}-$W-$n-$s-$ID.txt; case $s in
install) $C exponential:install --no-interaction exponential-oss > $o 2>&1;; base) $C exponential:install --no-interaction ibexa-oss > $o 2>&1;; media) $C exponential:install --no-interaction exponential-media > $o 2>&1;;
state) true > $o; php /s/ren.php state $n;; tags) php /s/ren.php tags $n > $o 2>&1; cat $o;;
version) \cp /s/version.php ezpublish_legacy/var/; $C --siteaccess=legacy_admin ezpublish:legacy:script var/version.php > $o 2>&1;; adopt) $C exponential:database:adopt --apply --backup-exists --no-interaction > $o 2>&1;;
migrate) $C ibexa:doctrine:migrations:migrate --no-interaction --allow-no-migration > $o 2>&1;; convert) $C exponential:database:convert --apply --backup-exists --no-interaction > $o 2>&1;;
flag) printf 'ibexa:\n    shared_database:\n        used_by_exponential: true\n' > config/packages/zz_flag.yaml; $C cache:clear > $o 2>&1;; unflag) mkdir -p /old; mv config/packages/zz_flag.yaml /old/$ID.yaml; $C cache:clear > $o 2>&1;;
dropdb) $C doctrine:database:drop --force > $o 2>&1;;
update) $C doctrine:schema:update --dump-sql > $o 2>&1;; force) $C doctrine:schema:update --force > $o 2>&1;; diff) $C ibexa:doctrine:migrations:diff --no-interaction > $o 2>&1;;
legacy) [ -e /p/.activated ] || { bash /s/activate.sh; touch /p/.activated; }; \cp /s/legacy.php ezpublish_legacy/var/; $C --siteaccess=legacy_admin ezpublish:legacy:script var/legacy.php > $o 2>&1;; esac
echo "$s: exit $?, DROP TABLE: $(grep -c "DROP TABLE" $o)"; grep -E "^\[error|migrations executed|belongs to|^LEGACY|Recorded|ERROR|WARNING|SQLSTATE|was not run|uses this|The settings say|Emptying|Nothing was|was changed|not installed|no layouts-core" $o | grep -v '"message"' | cut -c1-420 | tail -4; done; php /s/ren.php state $n; done

