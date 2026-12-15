<?php
namespace SlaedMove;
if(PHP_SAPI!=='cli')exit(1);
$argv[1]='instant';
$argv[2]='inspect';
require __DIR__.'/source.php';
require dirname(__DIR__,3).'/core/package.php';
require dirname(__DIR__,3).'/core/hosting.php';
require dirname(__DIR__,3).'/adapters/instant.php';
$sourceInfo=['db'=>$p,'prefix'=>'in_','home'=>'https://example.org','profiles'=>true,'folder'=>'upload','media'=>$root.'/no-media','version'=>'2.18.3'];
$wmCms='instant';$total=$cases=0;
foreach(['news','articles','pages'] as $name){
    $keys=array_filter($p->query("SHOW KEYS FROM in_con_$name")->fetchAll(\PDO::FETCH_ASSOC),fn($r)=>$r['Key_name']==='PRIMARY');
    if(array_column($keys,'Column_name')!==['id'])throw new \Exception('Unexpected key');
}
for($mask=1;$mask<=7;$mask++){
    $pick=[];$post=$cat=[];
    foreach(['news'=>1,'articles'=>2,'pages'=>3] as $name=>$suffix){
        if(!($mask&(1<<($suffix-1))))continue;
        $pick[]=$name;
        for($n=1;$n<=($suffix===3?1000:25000);$n++)$post[]=$n*10+$suffix;
        if($suffix!==3)for($n=2;$n<=251;$n++)$cat[]=$n*10+$suffix;
    }
    $sourceInfo['pick']=$pick;
    foreach(['post'=>[0,11,12,13,31,42,99,9991,9992,9993,10001,10002,10003,10004,249982,250001,250002],
             'cat'=>[0,11,21,22,23,2402,2511,2512,2513]] as $mode=>$keys){
        $set=$$mode;sort($set);
        foreach($keys as $last){
            [$rows,$at,$more]=instantBatch($mode,$last,$total);
            $found=array_values(array_map(fn($row)=>(int)$row[1]['id'],array_filter($rows,fn($row)=>$row[0]===$mode)));
            $expected=array_slice(array_filter($set,fn($id)=>$id>$last),0,$mode==='post'?10:40);
            if($found!==$expected||($expected&&$at!==end($expected)))throw new \Exception("Mask $mask $mode cursor $last");
            ++$cases;
        }
    }
    echo implode('+',$pick)." OK\n";
}
echo "$cases cursor comparisons passed\n";