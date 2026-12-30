# run <id> <site> <steps> [core] [schema]: the steps in a fresh copy of the project
export DB=$1 OD=$2 SV=$3; export COMPOSER_ALLOW_SUPERUSER=1
run(){ export ID=$1 W=$2 STEPS=$3 NEW=$4 SCHEMA=$5; mkdir -p /ov/$1/u /ov/$1/w /p; sudo mount -t overlay overlay -o lowerdir=/sites/$2,upperdir=/ov/$1/u,workdir=/ov/$1/w /p || exit 1; echo "::group::$1"; bash /s/${6:-steps.sh} 2>&1; echo "::endgroup::"; cd /; sudo umount -l /p; }
load(){ for n in "$@"; do php /s/ren.php load $n; done; }; create(){ for n in "$@"; do php /s/ren.php create $n; done; }; release(){ for n in "$@"; do php /s/ren.php release $n; done; }
cd /; load adp5 adp6 adp7 adp8 sadp6 alone6 alone7 left5 left6 sleft6; release left5 left6 sleft6; create leg5 legm5 legm6 new6 old6 new63 media6 mold6 oss5 med5
run version46 4 "leg5:install legm5:install,migrate legm6:install,migrate adp5:adopt adp6:adopt adp8:adopt sadp6:adopt"
run adopt46 4 "adp7:adopt adp8:adopt" core46
echo "######## release 6.0.0.6"
run old6 6 "old6:install,migrate,legacy,install,state mold6:media,state,legacy,media,state alone7:tags,state,media" "" schema6002
run from5 5 "oss5:install,legacy med5:media,legacy"
run small6 6 "new6:install,migrate,update,legacy,version,state,install,legacy old6:migrate,legacy media6:media,state,legacy,media,state,legacy,version,state,media,legacy oss5:migrate,state,legacy,install,state,version,state,install,legacy med5:migrate,state,legacy,media,state,version,state,media,legacy alone6:tags,state,base,install,media,state,update,force,diff,dropdb,migrate sleft6:tags,state,flag,base,install,media,state,update,force,diff,dropdb,migrate,unflag sadp6:migrate,convert,migrate,legacy" small schema6002
run small6schema3 6 "new6:migrate,update,legacy old6:migrate,legacy alone6:update,force,diff,dropdb,migrate sadp6:migrate,legacy new63:install,migrate,update,legacy" small schema6003
echo "######## line 5"
run line5 5 "leg5:migrate,legacy legm5:migrate,legacy adp5:migrate,convert,migrate,legacy adp7:migrate,convert,migrate,legacy adp8:migrate,convert,migrate,legacy left5:flag,migrate,dropdb,unflag" core5
echo "######## line 6"
run line6 6 "legm6:migrate,legacy adp6:migrate,convert,migrate,legacy left6:flag,migrate,dropdb,unflag new6:migrate,legacy old6:migrate,legacy sadp6:migrate,legacy" core6 schema6003
if [ $OD = mysql ]; then echo "######## bookmarks of system pages"; for w in 4 5 6; do php -r '(new PDO("mysql:host=127.0.0.1","root",""))->exec("create database sp$argv[1] character set utf8mb4");' $w; export N=sp$w; run bookmarks$w $w "" "" "" bookmarks.sh; done; fi
