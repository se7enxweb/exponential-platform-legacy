# repeat.sh <mysql|pgsql> <server version> <repeat|bookmarks>: every step has its expected exit code and text; a deviation makes the job fail
export DB=$1 SV=$2 COMPOSER_ALLOW_SUPERUSER=1; KIND=$3; T=/out/table.txt; : > $T; BAD=0
C="php -d error_reporting=8191 bin/console"
if [ $DB = pgsql ]; then RE=7; RT='SQLSTATE\[42P07\]'; else RE=255; RT='1061 Duplicate key name'; fi
note(){ printf '%-5s %-7s %-34s %-22s %s\n' "$1" "$2" "$3" "$4" "$5" >> $T; [ "$1" = ok ] || BAD=1; }
# use <project> <copy> [core]: a fresh copy of the project in /p, with the core of the given folder
use(){ cd /; mkdir -p /ov/$2/u /ov/$2/w; sudo mount -t overlay overlay -o lowerdir=/sites/$1,upperdir=/ov/$2/u,workdir=/ov/$2/w /p || exit 1; cd /p
export APP_ENV=prod APP_DEBUG=0 SERVER_ENVIRONMENT=dev EXP_SETUP_TELEMETRY=0 ADMIN_PW="Aa1-$(openssl rand -hex 12)" SECOND_FILE=/out/none; mkdir -p /old/$2; mv var/cache /old/$2/cache; mkdir var/cache
printf 'webpack_encore:\n    strict_mode: false\n' > config/packages/zz_proof.yaml; touch .env.local; sed -i '/^DATABASE_/d' .env.local
[ $DB = pgsql ] && U="postgresql://site@127.0.0.1:5432/NAME?serverVersion=16&charset=utf8" || U="mysql://root@127.0.0.1:3306/NAME?serverVersion=$SV&charset=utf8mb4"
printf 'APP_SECRET=0123456789abcdef0123456789abcdef\nMESSENGER_TRANSPORT_DSN=sync://\nDATABASE_URL="%s"\n' "$U" >> .env.local
if [ -n "$3" ]; then \cp -r /src/$3/src vendor/se7enxweb/exponential-platform-dxp-core/; php /composer.phar dump-autoload > /out/autoload-$2.txt 2>&1 || exit 1; fi; ACTIVE=; }
leave(){ cd /; sudo umount -l /p; }
db(){ N=$1; sed -i "s#\(:[0-9]*\)/[A-Za-z0-9_]*?#\1/$N?#" .env.local; $C cache:clear > /out/cc-$N.txt 2>&1 || note BAD $N cache:clear "" "see cc-$N.txt"; }
# step <name> <expected code> <expected text> <forbidden text> <command...>
step(){ local n=$1 e=$2 t=$3 f=$4 o c r=ok x=; shift 4; I=$((I+1)); o=/out/$N-$I-$n.txt; "$@" > $o 2>&1; c=$?
[ $c = $e ] || r=BAD; [ -z "$t" ] || grep -v '"message"' $o | grep -qE "$t" || { r=BAD; x="missing: $t"; }; [ -z "$f" ] || ! grep -v '"message"' $o | grep -qE "$f" || { r=BAD; x="$x found: $f"; }
note $r $N "$n" "exit $c, expected $e" "$x"; echo "--- $N $n: exit $c"; grep -v '"message"' $o | grep -E "^LEGACY|SQLSTATE|ERROR|belongs to|Nothing was" | cut -c1-300 | head -6; [ $r = ok ] || { grep -v '"message"' $o | tail -25 | cut -c1-300; }; php /s/ren.php state $N | grep -v "recorded in" | tee /out/$N-$I-state.txt; }
# rows <text>: the state after the last step must contain this
rows(){ grep -qE "$1" /out/$N-$I-state.txt && note ok $N "  state" "" "$1" || note BAD $N "  state" "" "missing: $1"; }
legacy(){ [ -n "$ACTIVE" ] || { bash /s/activate.sh; ACTIVE=1; }; \cp /s/$1.php ezpublish_legacy/var/; }
inst(){ $C exponential:install --no-interaction $1; }; script(){ $C --siteaccess=legacy_admin ezpublish:legacy:script var/$1.php; }
STOP='belongs to an Exponential|The settings say'; TR='LEGACY database class: QueryTranslator'
if [ $KIND = repeat ]; then
use 5 from5; for v in old new; do php /s/ren.php create o_$v; db o_$v; step install-oss-with-5 0 "" "" inst exponential-oss; done; leave
for v in old new; do [ $v = new ] && use 6 six$v small || use 6 six$v
for n in m_$v v_$v; do php /s/ren.php create $n; done
db m_$v; step media 0 "" "" inst exponential-media; rows 'eztags 31'; step media-again $RE "$RT" "$STOP" inst exponential-media; rows 'eztags NO TABLE'; rows 'ibexa_content 290'
db v_$v; step media 0 "" "" inst exponential-media; legacy legacy; step read-by-exponential 0 "$TR" "object 1: NOT FOUND|admin NOT FOUND" script legacy
legacy version; step version-by-exponential 0 "$TR" "" script version; rows '^  ibexa_site_data: .*ezpublish-version'; step media-again-after-version $RE "$RT" "$STOP" inst exponential-media
db o_$v; step migrate 0 "" "" $C ibexa:doctrine:migrations:migrate --no-interaction --allow-no-migration; rows 'ibexa_content 12'; legacy legacy; step read-by-exponential 0 "$TR" "object 1: NOT FOUND|admin NOT FOUND" script legacy
step oss-again $RE "$RT" "$STOP" inst exponential-oss; rows 'ibexa_content 12'
leave; done
else
q(){ php -r '$p=new PDO("mysql:host=127.0.0.1;dbname=".$argv[1],"root","",[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]); $s=$p->query($argv[2]); if($s->columnCount()) foreach($s->fetchAll(PDO::FETCH_NUM) as $r) echo implode("|",$r),"\n";' $N "$1"; }
list(){ php -r 'require "vendor/autoload.php"; (new Symfony\Component\Dotenv\Dotenv())->bootEnv(".env"); require "/s/list.php";'; }
for w in 5 6; do use $w b$w; php /s/ren.php create b$w; db b$w; step install 0 "" "" inst exponential-oss
q "select constraint_name from information_schema.table_constraints where table_schema=database() and table_name='ibexa_content_bookmark'"
legacy page; step bookmark-with-key 0 "$TR" "LEGACY bookmark: made" script page; grep -q "ibexa_content_bookmark_location_fk" /out/b$w-$I-*.txt && note ok b$w "  reason" "" "the key on the location" || note BAD b$w "  reason" "" "not the key on the location"
step list-with-key 0 "PLATFORM list: 1 item" "" list
q "alter table ibexa_content_bookmark drop foreign key ibexa_content_bookmark_location_fk"
step bookmark-without-key 0 "LEGACY bookmark: made" "" script page; q "select user_id,node_id from ibexa_content_bookmark" | tee /out/b$w-rows.txt; grep -q '^14|0$' /out/b$w-rows.txt && note ok b$w "  row" "" "node_id 0 in ibexa_content_bookmark" || note BAD b$w "  row" "" "no row with node_id 0"
step list-without-key 0 "PLATFORM list: 1 item" "" list; leave; done; fi
echo; echo "SUMMARY $DB $SV $KIND (old = published 6.0.0.5, new = 6.0.0.6)"; cat $T; exit $BAD
