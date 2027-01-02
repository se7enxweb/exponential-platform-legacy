#!/usr/bin/env bash
# The first page after a start of the web server is complete, and cache:clear works, with PHP's own settings for
# development (php.ini-development). Run it in the folder of an installed project, with PHP 8.4:
# bash <checkout of the template>/tests/QuickStart/first-page.sh
#
# PHP 8.4 with OPcache prints the messages about deprecated code of a class it compiles without calling the
# error handler, and only the first request after a server start compiles it: a second one would hide the fault.
set -eu
log=$PWD/var/messages-of-php.log
ini="-c /usr/lib/php/8.4/php.ini-development -d memory_limit=-1 -d date.timezone=UTC -d error_log=$log"
php $ini -i > var/php-info.txt
for line in '/usr/lib/php/8.4/php.ini-development' '^display_errors => (On|STDOUT)' '^opcache.enable => On'; do
    grep -qE "$line" var/php-info.txt || { echo "::error::PHP runs without $line"; exit 1; }
done
# One more message before the error handler exists. It must reach the log of PHP, and nothing else may show it.
early='sent before the error handler exists'
cp vendor/autoload_runtime.php var/autoload_runtime.php
sed -i "1a trigger_error('$early', E_USER_DEPRECATED);" vendor/autoload_runtime.php
fail=0
in_the_log() { # what ran, its output
    echo "$1: $(grep -cE '(Deprecated|Warning)(</b>)?:' "$2" || true) messages of PHP in the output, $(grep -cE 'PHP (Deprecated|Warning):' "$log" || true) in its log"
    if grep -qE '(Deprecated|Warning)(</b>)?:' "$2"; then echo "::error::$1 shows messages of PHP"; head -c 1500 "$2"; fail=1; fi
    grep -q "$early" "$log" || { echo "::error::$1: the early message is not in the log of PHP"; fail=1; }
}
: > "$log"
php $ini bin/console cache:clear > var/console.txt 2>&1 || { echo "::error::cache:clear failed"; tail -n 20 var/console.txt; fail=1; }
in_the_log cache:clear var/console.txt
: > "$log"
php $ini -S 127.0.0.1:8002 -t public > var/first-server.log 2>&1 &
server=$!
for i in $(seq 1 60); do (exec 3<>/dev/tcp/127.0.0.1/8002) 2>/dev/null && break; sleep 1; done
code=$(curl -s -L -o var/first.html -w '%{http_code}' http://127.0.0.1:8002/) || true
kill "$server"
echo "first page: HTTP $code, $(stat -c %s var/first.html) bytes"
in_the_log 'first page' var/first.html
if [ "$code" != 200 ] || ! tail -c 300 var/first.html | grep -q '</html>'; then
    echo "::error::the first page after a server start is not complete"; head -c 1500 var/first.html; fail=1
fi
cp var/autoload_runtime.php vendor/autoload_runtime.php
exit "$fail"
