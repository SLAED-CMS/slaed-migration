<?php
// Adapter regression test against temporary copies of DLE 21's actual table layouts.
namespace SlaedMove;
if(PHP_SAPI!=='cli')exit;
$bench=dirname(__DIR__,2);
if(!chdir($bench.'/runtime/wd'))exit(1);
$c=json_decode(file_get_contents('wd.json'));
if(!preg_match('/^wd[a-f0-9]{10}$/D',$c->id))exit(2);
$name=$c->id.'_dle';
$db=new class("mysql:host=".$c->host.";dbname=$name;charset=utf8mb4",$c->id,$c->pw) extends \PDO {
    public function super_query(string $sql,bool $all): array {
        return $this->query($sql)->fetchAll(\PDO::FETCH_ASSOC);
    }
};
if($db->query('SELECT DATABASE()')->fetchColumn()!==$name)exit(4);
define('PREFIX','qa');
define('USERPREFIX','qa');
function checkImport($ok,$msg){if(!$ok)throw new \RuntimeException($msg);}
function tr($msg){return $msg;}
require $bench.'/../core/package.php';
require $bench.'/../adapters/dle.php';
foreach(['post'=>'id','post_extras'=>'news_id','post_extras_cats'=>'news_id','category'=>'id','tags'=>'id','comments'=>'id','static'=>'id'] as $table=>$key){
    $db->exec("CREATE TEMPORARY TABLE qa_$table AS SELECT * FROM dle_$table WHERE $key<=8");
}
$db->exec("SET sql_mode=''");
$db->exec("UPDATE qa_post SET full_story=REPEAT('a',600000),category=IF(id=3,'1,2',category)");
$db->exec("UPDATE qa_category SET active=0 WHERE id=4");
$db->exec("UPDATE qa_post SET approve=0 WHERE id=1");
$db->exec("UPDATE qa_post_extras SET need_pass=1 WHERE news_id=5");
$db->exec("UPDATE qa_post_extras SET allowed_country='DE' WHERE news_id=6");
$db->exec("UPDATE qa_post SET full_story='[hide]secret[/hide]' WHERE id=7");
$db->exec("DELETE FROM qa_post_extras_cats WHERE news_id=3");
$db->exec("INSERT INTO qa_post_extras_cats(id,news_id,cat_id) VALUES(9,3,1),(10,3,2)");
$db->exec("UPDATE qa_tags SET tag='Shared' WHERE id IN (1,2,3,8)");
$db->exec("INSERT INTO qa_tags(id,news_id,tag) VALUES(9,1,'Private'),(10,3,'Shared')");
$db->exec("INSERT INTO qa_comments(id,post_id,text) VALUES(9,8,'[group=1]secret[/group]')");
$db->exec("UPDATE qa_static SET password='locked' WHERE id=1");
$db->exec("UPDATE qa_static SET template=REPEAT('b',600000) WHERE id IN (2,3)");
$sourceInfo=['home'=>'http://127.0.0.1:18921','version'=>'21.0'];
$wmCms='dle';
$report=[];
foreach(['all'=>[2,3,8],'1,8'=>[8],'1,2,8'=>[2,3,8],'1,3'=>[]] as $acl=>$visible){
    $sourceInfo['guest']=$acl;
    $tag=$visible?min($visible):0;
    $counts=[];
    foreach(['post'=>array_map(fn($v)=>$v*2,$visible),'tag'=>$tag?[$tag]:[],'comment'=>$visible,'page'=>[5,7,9,11,13,15,17]] as $mode=>$expected){
        $last=$total=$calls=0;
        $actual=[];
        do{
            [$batch,$at,$more]=dleBatch($mode,$last,$total);
            checkImport(!$more||$at>$last,'Cursor stalled');
            if($mode==='post')checkImport(count($batch)<=1,'Large posts grouped');
            foreach($batch as [$kind,$row]){
                $actual[]=(int)$row['id'];
                if($mode==='post')checkImport($row['tags']===[$tag],'Wrong public tag');
            }
            $last=$at;
            ++$calls;
        }while($more);
        checkImport($actual===$expected,"Wrong $mode for $acl: ".json_encode($actual));
        $counts[$mode]=['ids'=>$actual,'batches'=>$calls];
    }
    $report[$acl]=$counts;
}
file_put_contents('../../reports/wd-dle-acl.json',json_encode($report,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)."\n");
echo "Passed ",count($report)," guest category policies\n";
