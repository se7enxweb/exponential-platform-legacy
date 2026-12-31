<?php
require '/w/vendor/autoload.php';
use Ibexa\Contracts\Core\Repository\Values\Content\Query\Criterion\ContentName as C;
$names=['Car','Sports car','Sports','car wash','Sports car wash','[draft] One','draft','c:\temp','c','What?','Whats','/news/today','news','News/Today','A & B','AND','NOT','not now','He said "hi"',"O'Neil",'a+b','a-b','100% wool','size_1','sizeX1','(x) y','x','Über uns','foo && bar','{!lucene}*:*','name_s:car','a~b','a^2','<b>','a=b','_query_:"*"','Straße','École','İstanbul'];
$patterns=array_merge($names,['*','','sports*','sports c*','* car','*car*','sports * wash','[draft]*','[draft] *','c:\*','What?*','wh*?','/news/*','*/*','news/*','A & *','NOT*','not *','AND*','*"hi"*',"o'*",'a+*','a-*','100%*','size_*','(x)*','über *','ÜBER*','foo && *','{!lucene}*','_query_:*','a~*','a^*','<*','a=*','missing car','car missing','**ruc*','***',' ','sports  car','sports car*',"\\",'\\*','a||b*','!*','sports?car','CAR','sPORTS CAR','über uns','ÜBER UNS','uber*','STRASSE','STRAßE','école','ÉCOLE*','ecole','istanbul','İSTANBUL','wh?ts*']);
$new=new Ibexa\Solr\Query\Content\CriterionVisitor\ContentName();
$old=static fn(string $v)=>"{!edismax v='".preg_replace('/(\'|\\\)/','\\\$1',$v)."' qf='meta_content__name_s' uf=-*}";
$out=[];
foreach($patterns as $p){
  $rx='/^'.str_replace('\*','.*',preg_quote(mb_strtolower($p),'/')).'$/us';
  $exp=array_values(array_filter($names,static fn($n)=>preg_match($rx,mb_strtolower($n))===1));
  $out[]=['p'=>$p,'old'=>$old($p),'new'=>$new->visit(new C($p)),'exp'=>$exp];
}
file_put_contents('/w/var-q.json',json_encode(['names'=>$names,'cases'=>$out],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
