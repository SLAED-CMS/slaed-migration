<?php
namespace SlaedMove;
$argv=['','typo3','bench'];
require __DIR__.'/db.php';
function sourceBatch($mode,$last,$queries,$map){
 if($mode==='start')return sourceQuery($queries['excluded']);
 $rows=sourceQuery($queries['post']." ORDER BY 1 LIMIT 10");
 return array_filter(array_map($map,$rows));
}
function sourceQuery($sql,$params=[]){
 global $p;
 $stmt=$p->prepare($sql);
 $stmt->execute($params);
 return $stmt->fetchAll(\PDO::FETCH_ASSOC);
}
$sourceInfo=['pick'=>[1],'home'=>'http://localhost'];
$total=0;
require $bench.'/../adapters/typo3.php';
$checks=[];
foreach([0,25000,50995] as $at){
 $start=hrtime(true);
 $rows=typo3Batch('post',$at,$total);
 if(array_column($rows,'id')!=range($at+1,min($at+10,51000)))throw new \RuntimeException('Bad IDs');
 $checks[]=['cursor'=>$at,'rows'=>count($rows),'ms'=>round((hrtime(true)-$start)/1000000,2)];
}
$p->beginTransaction();
try{
 // Ten candidates after the cursor. Only the last one belongs to selected root 1.
 $pages=[51004=>0,51005=>51004,51006=>51007,51007=>51006,51008=>99000,51009=>1,51010=>51009,51011=>51001,51012=>51011,51013=>2];
 $stmt=$p->prepare('INSERT INTO pages(uid,pid,title,slug,doktype,fe_group) VALUES(?,?,?,?,1,?)');
 foreach($pages as $id=>$pid)$stmt->execute([$id,$pid,"Check $id","/check-$id",$id===51009?'7':'']);
 foreach([1=>[51013],51004=>[51004,51005]] as $rootId=>$expected){
  $sourceInfo['pick']=[$rootId];
  $ids=array_column(typo3Batch('post',51003,$total),'id');
  if($ids!==$expected)throw new \RuntimeException('Bad ancestor filter');
  $excluded=(int)typo3Batch('start',0,$total)[0]['n'];
  if($excluded!==51013-count($expected)-($rootId===1?51000:0))throw new \RuntimeException('Bad exclusions');
  $checks[]=['selected_root'=>$rootId,'ids'=>$ids,'excluded'=>$excluded];
 }
}finally{$p->rollBack();}
echo json_encode($checks,JSON_PRETTY_PRINT),"\n";
