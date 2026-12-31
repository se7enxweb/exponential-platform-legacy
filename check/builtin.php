<?php
// the same searches with the statement of the built-in search, on the database of DATABASE_URL
require '/w/vendor/autoload.php';
$f=null; foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator('/w/vendor/se7enxweb/exponential-platform-dxp-core/src')) as $x) if($x->getFilename()==='LikePattern.php') $f=$x->getPathname();
preg_match('/^namespace (.+);/m',file_get_contents($f),$m); $class=$m[1].'\\LikePattern';
$c=Doctrine\DBAL\DriverManager::getConnection((new Doctrine\DBAL\Tools\DsnParser(['sqlite'=>'pdo_sqlite','mysql'=>'pdo_mysql','postgresql'=>'pdo_pgsql']))->parse(getenv('DATABASE_URL')));
$d=json_decode(file_get_contents('/w/var-q.json'),true);
$c->executeStatement('CREATE TABLE names_check (name VARCHAR(255))'); foreach($d['names'] as $n)$c->insert('names_check',['name'=>$n]);
$diff=0; foreach($d['cases'] as $q){
 $r=$c->fetchFirstColumn('SELECT name FROM names_check WHERE LOWER(name) LIKE LOWER(:p) ESCAPE '.(str_starts_with($class::ESCAPE,"'")?$class::ESCAPE:"'".$class::ESCAPE."'"),['p'=>$class::fromWildcards($q['p'],$c->getDatabasePlatform())]);
 $e=$q['exp']; sort($r); sort($e); if($r!==$e){$diff++; echo json_encode($q['p'],320),' expected ',json_encode($e,320),' built-in ',json_encode($r,320),"\n";}}
echo count($d['cases'])," searches, $diff differ from the expectation\n";
