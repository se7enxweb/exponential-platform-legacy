#!/usr/bin/env bash
# The three search tests in the core itself: with the built-in search, then with Solr
set -e
env -u COMPOSER_NO_AUDIT composer require --dev --no-progress 'se7enxweb/solr:^6.0.0.2' > /tmp/install 2>&1 || { tail -40 /tmp/install; exit 1; }
composer show | grep -E '^se7enxweb/(solr|test-core) '
python3 - <<'P'
import re
s=open('tests/integration/Core/TestKernel.php').read()
s=s.replace('final class TestKernel','final class SolrCheckKernel')
b='        yield new DAMADoctrineTestBundle();'; assert s.count(b)==1
s=s.replace(b,b+'\n        yield new \\Ibexa\\Bundle\\Solr\\IbexaSolrBundle();')
a='    public function registerBundles(): iterable'; assert s.count(a)==1
s=s.replace(a,'''    public function boot(): void
    {
        parent::boot();
        // Solr knows no rollback: every test starts with an empty index
        file_get_contents('http://localhost:8983/solr/core0/update?commit=true', false, stream_context_create(['http' => ['method' => 'POST', 'header' => 'Content-Type: text/xml', 'content' => '<delete><query>*:*</query></delete>']]));
    }

'''+a)
b="            $container->setParameter('ibexa.test.fixture_files', ["; assert s.count(b)==1
s=s.replace(b,'''            $container->loadFromExtension('ibexa_solr', [
                'endpoints' => ['one' => ['dsn' => 'http://localhost:8983/solr', 'core' => 'core0']],
                'connections' => ['default' => ['entry_endpoints' => ['one'], 'mapping' => ['default' => 'one']]],
            ]);
            $container->loadFromExtension('ibexa', ['repositories' => ['default' => ['search' => ['engine' => 'solr', 'connection' => 'default']]]]);
'''+b)
open('tests/integration/Core/SolrCheckKernel.php','w').write(s)
# None of the tests asks for a commit: make every change visible at once
f='vendor/se7enxweb/solr/src/lib/Gateway/Native.php'; s=open(f).read()
n,c=re.subn(r"'/update\?wt=json',(\s+new Message\(\s+\[\s+'Content-Type' => 'application/' \. \$this->updateSerializer)",r"'/update?wt=json&softCommit=true',\1",s); assert c==1
open(f,'w').write(n)
P
php -l tests/integration/Core/SolrCheckKernel.php
F='PrioritizedLanguagesTest|SearchedTextWithWildcardsTest|ExtraLanguagesReadingTest'
set +e
one() { echo "== $1"; KERNEL_CLASS=$2 SEARCH_ENGINE=$3 vendor/bin/phpunit -c phpunit-integration.xml --testdox --filter "$F" > /tmp/$3 2>&1; echo "exit $?"; grep -vE '^\s*$|^   │ .*vendor/|^   │ */home' /tmp/$3 | cut -c1-260 | tail -$4; }
one 'built-in search' 'Ibexa\Tests\Integration\Core\TestKernel' legacy 45
one 'Solr' 'Ibexa\Tests\Integration\Core\SolrCheckKernel' solr 260
echo "== documents left in Solr"; curl -s 'http://localhost:8983/solr/core0/select?q=*:*&rows=0' | grep -oE '"numFound": ?[0-9]*'
