cd /p; export APP_ENV=prod APP_DEBUG=0 SERVER_ENVIRONMENT=dev EXP_SETUP_TELEMETRY=0 ADMIN_PW="Aa1-$(openssl rand -hex 12)" SECOND_FILE=/out/none; C="php -d error_reporting=8191 bin/console"; mkdir -p var/cache-old; mv var/cache var/cache-old/$(date +%s); mkdir var/cache
printf 'webpack_encore:\n    strict_mode: false\n' > config/packages/zz_proof.yaml; touch .env.local; sed -i '/^DATABASE_/d' .env.local
printf 'APP_SECRET=0123456789abcdef0123456789abcdef\nMESSENGER_TRANSPORT_DSN=sync://\nDATABASE_URL="mysql://root@127.0.0.1:3306/%s?serverVersion=8.4.0&charset=utf8mb4"\n' $N >> .env.local
$C exponential:install --no-interaction exponential-oss > /out/sp-$N-install.txt 2>&1; echo "install: exit $?"
bash /s/activate.sh
q(){ php -r '$p=new PDO("mysql:host=127.0.0.1;dbname=".$argv[1],"root","",[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]); $s=$p->query($argv[2]); if($s->columnCount()) foreach($s->fetchAll(PDO::FETCH_NUM) as $r) echo "  ",implode(" | ",$r),"\n";' $N "$1"; }
T=$([ $W = 4 ] && echo ezcontentbrowsebookmark || echo ibexa_content_bookmark)
l(){ \cp /s/$1 ezpublish_legacy/var/; $C --siteaccess=legacy_admin ezpublish:legacy:script var/$1 > /out/sp-$N-$1.txt 2>&1; echo "$1: exit $?"; grep -E "^LEGACY" /out/sp-$N-$1.txt || grep -vi deprec /out/sp-$N-$1.txt | tail -3 | cut -c1-300; grep -rhiE "1452|foreign key" ezpublish_legacy/var/log/error.log ezpublish_legacy/var/*/log/error.log 2>/dev/null | tail -1 | cut -c1-300; }
echo "keys:"; q "select constraint_name from information_schema.table_constraints where table_schema=database() and table_name='$T'"
echo "--- as installed"; l page.php; l view-table.php; l page.php; q "select id,user_id,node_id,name from $T"
php -r 'require "vendor/autoload.php"; (new Symfony\Component\Dotenv\Dotenv())->bootEnv(".env"); require "/s/list.php";' 2>&1 | grep -E "PLATFORM|rror|xception" | cut -c1-300 | head -3
echo "--- without the key on the location"; q "alter table $T drop foreign key ${T}_location_fk"; l page.php; q "select id,user_id,node_id,name from $T"
php -r 'require "vendor/autoload.php"; (new Symfony\Component\Dotenv\Dotenv())->bootEnv(".env"); require "/s/list.php";' 2>&1 | grep -E "PLATFORM|rror|xception" | cut -c1-300 | head -3
