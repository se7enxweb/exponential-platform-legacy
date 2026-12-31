<?php
$d=json_decode(file_get_contents('/w/var-q.json'),true); $b='http://127.0.0.1:8983/solr/t';
$post=function($u,$body,$type){$c=curl_init($u);curl_setopt_array($c,[CURLOPT_POSTFIELDS=>$body,CURLOPT_RETURNTRANSFER=>1,CURLOPT_HTTPHEADER=>['Content-Type: '.$type]]);return json_decode(curl_exec($c),true);};
$docs=[];foreach($d['names'] as $i=>$n)$docs[]=['id'=>"d$i",'document_type_id'=>'content','meta_content__name_s'=>$n];
$r=$post("$b/update?commit=true&wt=json",json_encode($docs),'application/json'); if (($r["responseHeader"]["status"]??1)!==0){echo "not indexed: ",json_encode($r),"\n";exit(1);}
$ask=function($q)use($post,$b){$o=[];foreach(['{!lucene}'.$q,'{!lucene}(document_type_id:content AND '.$q.')','{!lucene}(document_type_id:content AND NOT '.$q.')'] as $x){
 $r=$post("$b/select",http_build_query(['q'=>$x,'rows'=>500,'fl'=>'meta_content__name_s','sort'=>'id asc','wt'=>'json']),'application/x-www-form-urlencoded');
 $o[]=isset($r['response'])?array_column($r['response']['docs'],'meta_content__name_s'):'ERROR '.($r['error']['code']??'').' '.substr($r['error']['msg']??json_encode($r),0,90);} return $o;};
$s=function($a){if(is_array($a))sort($a);return $a;};$bad=['old'=>0,'new'=>0];
foreach($d['cases'] as $c){$exp=$s($c['exp']);$not=$s(array_values(array_diff($d['names'],$c['exp'])));$l=[];
 foreach(['old','new'] as $k){$a=array_map($s,$ask($c[$k]));$ok=$a[0]===$exp&&$a[1]===$exp&&$a[2]===$not;$bad[$k]+=!$ok;$l[$k]=$ok?'ok':(is_string($a[0])?$a[0]:($a[0]===$exp?'ALONE OK, COMBINED: '.json_encode(array_slice($a,1),320):json_encode($a[0],320)));}
 if($l['old']!=='ok'||$l['new']!=='ok')echo json_encode($c['p'],320),' expected ',json_encode($exp,320),"\n   before: ",$l['old'],"\n   after:  ",$l['new'],"\n";}
echo count($d['cases'])," searches, wrong before {$bad['old']}, wrong after {$bad['new']}\n";
