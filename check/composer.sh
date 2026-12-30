export COMPOSER_ALLOW_SUPERUSER=1 COMPOSER_NO_INTERACTION=1 COMPOSER_HOME=/tmp/ch COMPOSER_CACHE_DIR=/cache; mkdir -p /l/core /l/schema /w; \cp /s/composer/core.json /l/core/composer.json; \cp /s/composer/schema.json /l/schema/composer.json
C="php -d memory_limit=3G /composer.phar"; K=se7enxweb/exponential-platform-dxp-core; S=se7enxweb/doctrine-schema
start(){ cd /; [ -d /w/p ] && mv /w/p /w/old$RANDOM; mkdir -p /w/p; \cp /p/composer.json /p/composer.lock /w/p/; cd /w/p; echo "=== $1"
 php -r '$j=json_decode(file_get_contents("composer.json"),true); $r=[]; foreach (array_slice($argv,1) as $x) { [$d,$n,$v]=explode("=",$x); $r[]=["type"=>"path","url"=>"/l/$d","canonical"=>false,"options"=>["symlink"=>false,"versions"=>[$n=>$v]]]; } $j["repositories"]=array_merge($r,array_values($j["repositories"]??[])); unset($j["scripts"]); foreach ($j as $k => $x) { if ($x === []) { unset($j[$k]); } } file_put_contents("composer.json",json_encode($j,192));' "${@:2}"; }
v(){ php -r '$l=json_decode(file_get_contents("composer.lock"),true); foreach($l["packages"] as $p) if(in_array($p["name"],["se7enxweb/exponential-platform-dxp-core","se7enxweb/doctrine-schema"])) echo "  ",$p["name"]," ",$p["version"],"\n";'; }
u(){ $C update "$@" --no-install --no-scripts --no-plugins --ignore-platform-reqs > /tmp/o 2>&1; echo "composer: exit $?"; grep -E "conflict|Problem|(exponential-platform-dxp-core|doctrine-schema) \(" /tmp/o | cut -c1-260 | head -12; { grep -qE "Upgrading|Locking|Nothing to modify" /tmp/o || { cp /tmp/o /tmp/bad; tail -15 /tmp/o | cut -c1-400; }; }; v; }
c=core=$K=6.0.0.6; s=schema=$S=6.0.0.3
start "locked now"; v
start "core held at 6.0.0.5 and schema 6.0.0.3 asked for: must be refused" $s; u $K:6.0.0.5 $S:6.0.0.3 --with $K:6.0.0.5 --with $S:6.0.0.3
start "only the schema 6.0.0.3 is out: must stay on 6.0.0.5 with 6.0.0.2" $s; u $K $S
start "only core 6.0.0.6 is out" $c; u $K $S
start "both are out: must take 6.0.0.6 and 6.0.0.3" $c $s; u $K $S
start "both are out, whole project" $c $s; u
