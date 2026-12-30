# line 5: does the conflict of doctrine-schema (core <5.1.6) stop core main and the packages that use it?
export COMPOSER_ALLOW_SUPERUSER=1 COMPOSER_NO_INTERACTION=1 COMPOSER_HOME=/tmp/ch COMPOSER_CACHE_DIR=/cache; K=se7enxweb/exponential-platform-dxp-core; S=se7enxweb/doctrine-schema
mkdir -p /l/schema5 /l/core5; cp /s/composer/schema5.json /l/schema5/composer.json; cp /s/composer/core5.json /l/core5/composer.json
# case <title> <repository> <root version> [folder=package=version]...
case5(){ d=$(mktemp -d /w/c5XXXX); cd $d; echo "=== $1"; curl -sf https://raw.githubusercontent.com/se7enxweb/$2/${REF:-main}/composer.json > composer.json || { echo "NO composer.json"; return; }
 php -r '$j=json_decode(file_get_contents("composer.json"),true); $r=[]; $ex=[]; foreach (array_slice($argv,1) as $x) { [$d,$n,$v]=explode("=",$x); $ex[]=$n; $r[]=["type"=>"path","url"=>"/l/$d","canonical"=>false,"options"=>["symlink"=>false,"versions"=>[$n=>$v]]]; $j[isset($j["require-dev"][$n]) ? "require-dev" : "require"][$n]=$v; } $j["repositories"]=array_merge($r,array_values($j["repositories"]??[]),$ex===[]?[]:[["type"=>"composer","url"=>"https://repo.packagist.org","exclude"=>$ex],["packagist.org"=>false]]); unset($j["scripts"]); file_put_contents("composer.json",json_encode($j,192));' "${@:4}"
 COMPOSER_ROOT_VERSION=$3 php -d memory_limit=3G /composer.phar update --no-install --no-scripts --no-plugins --ignore-platform-reqs > /tmp/o5 2>&1; echo "root $2 $3: exit $?"; grep -E "conflict|Problem" /tmp/o5 | cut -c1-300 | head -8; grep -A6 "Problem 1" /tmp/o5 | cut -c1-400
 [ -f composer.lock ] && php -r '$l=json_decode(file_get_contents("composer.lock"),true); foreach(array_merge($l["packages"],$l["packages-dev"]) as $p) if(in_array($p["name"],["se7enxweb/exponential-platform-dxp-core","se7enxweb/doctrine-schema"])) echo "  ",$p["name"]," ",$p["version"]," ",json_encode($p["conflict"]["se7enxweb/exponential-platform-dxp-core"]??null),"\n";'; }
dev=schema5=$S=5.0.x-dev; tag=schema5=$S=5.0.11.99; core=core5=$K=5.1.6; cdev=core5=$K=5.1.x-dev
case5 "core main as today, nothing new asked for" core 5.1.x-dev
case5 "core main, new schema as branch" core 5.1.x-dev $dev
case5 "core main as today, new schema as release" core 5.1.x-dev $tag
case5 "core main without a root version (a branch of a pull request)" core dev-something $dev
case5 "for comparison: core with root version 5.0.x-dev, expected to be refused" core 5.0.x-dev $dev
REF=5.0; for r in http-cache solr; do
case5 "$r as it is, nothing new asked for" $r 5.0.x-dev
case5 "$r with the new schema as branch and released cores, expected to be refused before core 5.1.6" $r 5.0.x-dev $dev
case5 "$r with the new schema as branch and core main" $r 5.0.x-dev $dev $cdev
case5 "$r with the new schema and core 5.1.6 as releases" $r 5.0.x-dev $tag $core; done
