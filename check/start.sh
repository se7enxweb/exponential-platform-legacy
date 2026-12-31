# start.sh <version>, in the Solr container; follows .github/init_solr.sh of the package
v=$1; cd /tmp; mkdir -p home; cp /opt/solr/server/solr/solr.xml home/; case $v in 9.*|10.*) d=template/conf;; *) d=template;; esac
ALLOW_URLS=localhost:8983/solr bash /w/bin/generate-solr-config.sh --solr-install-dir=/opt/solr --solr-version=$v --destination-dir=/tmp/$d
export SOLR_JETTY_HOST=0.0.0.0; /opt/solr/bin/solr start -p 8983 -s /tmp/home; /opt/solr/bin/solr create_core -p 8983 -c t -d /tmp/template && touch /tmp/ready; sleep 1200
