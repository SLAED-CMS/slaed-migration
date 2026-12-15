<?php
namespace SlaedMove;
if(PHP_SAPI!=='cli')exit(1);
$argv[1]='bitrix';$argv[2]='inspect';
require __DIR__.'/source.php';
require dirname(__DIR__,3).'/adapters/bitrix.php';
function sourceBatch($mode,$last,$queries,$callback){
    global $p;
    $q=$queries['post'].' ORDER BY 1 LIMIT 10';
    $a='e JOIN b_iblock i';
    $b='e STRAIGHT_JOIN b_iblock i';
    $both=[str_replace($b,$a,$q),str_replace($a,$b,$q)];
    $rows=[];
    foreach($both as $i=>$sql){
        if($last===0){
            echo "Plan $i\n";
            foreach($p->query("EXPLAIN ".$sql)->fetchAll(\PDO::FETCH_ASSOC) as $r)echo implode(' ',array_intersect_key($r,array_flip(['table','type','key','rows','Extra'])))."\n";
        }
        $t=microtime(true);$rows[]=$p->query($sql)->fetchAll(\PDO::FETCH_ASSOC);
        printf("cursor=%d plan=%d %.2fms\n",$last,$i,1000*(microtime(true)-$t));
    }
    if($rows[0]!==$rows[1])throw new \RuntimeException('Different rows');
    return [];
}
$keys=array_column(array_filter($p->query("SHOW KEYS FROM b_iblock_element")->fetchAll(\PDO::FETCH_ASSOC),fn($r)=>$r['Key_name']==='PRIMARY'),'Column_name');
if($keys!==['ID'])throw new \RuntimeException('Unexpected key');
echo 'b_iblock_element PRIMARY ID'."\n";
$total=0;
foreach([[1,2],[1],[2]] as $pick){
    $sourceInfo=compact('pick');echo 'IBLOCK_ID '.implode(',',$pick)."\n";
    foreach([0,10000,30000,49996,50998,51000] as $last)bitrixBatch('post',$last,$total);
}
echo "All rows equal\n";