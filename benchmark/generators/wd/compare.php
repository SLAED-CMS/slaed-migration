<?php
// Compare the original and revised DLE 21 comment visibility plans.
namespace SlaedMove;
if(PHP_SAPI!=='cli')exit;
$bench=dirname(__DIR__,2);
if(!chdir($bench.'/runtime/wd'))exit(1);
$c=json_decode(file_get_contents('wd.json'));
if(!preg_match('/^wd[a-f0-9]{10}$/D',$c->id))exit(2);
$name=$c->id.'_dle';
$db=new class("mysql:host=".$c->host.";dbname=$name;charset=utf8mb4",$c->id,$c->pw) extends \PDO {
    public function super_query(string $sql,bool $all): array {
        $GLOBALS['lastQuery']=$sql; return $this->query($sql)->fetchAll(\PDO::FETCH_ASSOC);
    }
};
if($db->query('SELECT DATABASE()')->fetchColumn()!==$name)exit(4);
define('PREFIX' ,'dle');
define('USERPREFIX' ,'dle');
function checkImport($ok,$msg){if(!$ok)throw new \RuntimeException($msg);}
function tr($msg){return $msg;}
require $bench.'/../core/package.php';
require $bench.'/../adapters/dle.php';

$sourceInfo=['home'=>'http://127.0.0.1:18921','version'=>'21.0','guest'=>'all'];
$total=0;
dleBatch('comment',50001,$total);
$new=preg_replace('~LIMIT [0-9]+$~','LIMIT 40',$lastQuery);
$old=str_replace(['d.id>50001 AND (SELECT 1 FROM dle_post n','AND n.id=d.post_id LIMIT 1)=1','AND (SELECT 1 FROM dle_post_extras_cats k','AND (SELECT 1 FROM dle_category c',' LIMIT 1) IS NULL'],['d.id>50001 AND post_id IN (SELECT n.id FROM dle_post n',')','AND NOT EXISTS (SELECT 1 FROM dle_post_extras_cats k','AND NOT EXISTS (SELECT 1 FROM dle_category c',')'],$new);
checkImport($old!==$new&&str_contains($old,'post_id IN (')&&str_contains($old,'LIMIT 40'),'SQL rewrite');
$report=['version'=>$db->query('SELECT VERSION()')->fetchColumn(),'cursor'=>50001,'batch'=>40,'query'=>'single comment detail select, no CMS startup'];
foreach(['old'=>$old,'new'=>$new] as $variant=>$sql){
    $plan=[];
    foreach($db->query('EXPLAIN '.$sql, \PDO::FETCH_ASSOC) as $row)$plan[]=array_intersect_key($row,array_flip(['select_type','table','type','key','rows','Extra']));
    $t=hrtime(true);
    $res=$db->query($sql)->fetchAll(\PDO::FETCH_ASSOC);
    $elapsed=(hrtime(true)-$t)/1e6;
    if(count($res)!==40 || isset($previous)&&$previous!==$res)throw new RuntimeException('Unexpected rows');
    $previous=$res;
    $report[$variant]=['elapsed_ms'=>round($elapsed,2),'plan'=>$plan];
    echo $variant,' ',round($elapsed,2)," ms\n";
}
$report['identicalRows']=true;
file_put_contents('../../reports/wd-dle-query.json',json_encode($report,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)."\n");
