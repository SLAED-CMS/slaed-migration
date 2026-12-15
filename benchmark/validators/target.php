<?php
if(PHP_SAPI!=='cli')exit;
$q=static fn($sql)=>(int)$p->query(str_replace('~',$pr,$sql))->fetchColumn();
switch($op){
case 'draftcheck':
 $valid=$q("SELECT COUNT(*) FROM ~nodes WHERE status=2 AND ((title='Old' AND DATE(created)='1965-09-10') OR (title='Leap day' AND DATE(created)='2024-02-29'))");
 $draft=$q("SELECT COUNT(*) FROM ~nodes WHERE status=0 AND title='Video' AND body='' AND intro=''");
 $empty=$q("SELECT COUNT(*) FROM ~nodes WHERE status=2 AND body='' AND intro=''");
 echo (int)($valid===2 && $draft===1 && !$empty);break;
case 'original':
 $h=hash_init('sha256');
 foreach(['users','nodes'] as $table){
  foreach($p->query("SELECT * FROM ".$pr.$table." WHERE id<=200 ORDER BY id",PDO::FETCH_NUM) as $row)hash_update($h,serialize($row));
 }
 echo hash_final($h);break;
case 'conflicts':
 echo json_encode([$q("SELECT COUNT(*) FROM ~users WHERE name LIKE '%-cms%'"),$q("SELECT COUNT(*) FROM ~nodes WHERE uid=0 AND aname LIKE 'editor%'"),$q("SELECT COUNT(*) FROM ~routes WHERE kind='node' AND oid>200 AND path LIKE '%-2'")]);break;
case 'hold':
 $lock='wpmove-'.substr(hash('sha256',$name.'|'.rtrim($pr,'_')),0,44);
 if(!$q("SELECT GET_LOCK('$lock',1)"))throw new Exception("Unavailable lock");
 echo "locked\n";flush();sleep(5);break;
case 'visible':echo $q("SELECT COUNT(*) FROM ~nodes WHERE status=2");break;
case 'total':echo $q("SELECT COUNT(*) FROM ~nodes");break;
case 'stage':echo $q("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name LIKE '~wpmove%'");break;
case 'failon':$p->exec("CREATE TRIGGER testrollback BEFORE INSERT ON {$pr}nodes FOR EACH ROW BEGIN SET @n=IFNULL(@n,0)+1; IF @n=3 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='bench rollback';END IF; END");break;
case 'failoff':$p->exec("DROP TRIGGER IF EXISTS testrollback");break;
case 'validate':
$r=[];
foreach(['nodes','users','categories','routes','node_categories','comment','node_assets'] as $t)$r[$t]=$q("SELECT COUNT(*) FROM ~$t");
$r['published']=$q("SELECT COUNT(*) FROM ~nodes WHERE status=2");
$r['comments']=$r['comment'];
$r['pending']=$q("SELECT COUNT(*) FROM ~comment WHERE status=0");
$r['replies']=$q("SELECT COUNT(*) FROM ~comment WHERE pid>0");
$r['pages']=$q("SELECT COUNT(*) FROM ~nodes n JOIN ~node_types t ON n.tid=t.id WHERE t.name='content'");
$r['orphans']=0;
foreach(['comment cid nodes','comment pid comment','comment uid users','nodes uid users','nodes cid categories','categories parent categories','node_assets nid nodes','node_categories nid nodes','node_categories cid categories'] as $rel){
 [$t,$key,$other]=explode(' ',$rel);
 $r['orphans']+=$q("SELECT COUNT(*) FROM ~$t a LEFT JOIN ~$other b ON a.$key=b.id WHERE a.$key>0 AND b.id IS NULL");
}
$r['orphans']+=$q("SELECT COUNT(*) FROM ~nodes n LEFT JOIN ~routes r ON r.kind='node' AND r.oid=n.id WHERE r.oid IS NULL");
$r['orphans']+=$q("SELECT COUNT(*) FROM ~comment c JOIN ~comment p ON p.id=c.pid WHERE c.cid<>p.cid OR c.modul<>p.modul");
$r['orphans']+=$q("SELECT COUNT(*) FROM ~nodes n LEFT JOIN (SELECT cid,COUNT(*) n FROM ~comment WHERE status=1 GROUP BY cid) c ON n.id=c.cid WHERE n.comnum<>IFNULL(c.n,0)");
$r['failedFiles']=$r['bytes']=$r['files']=0;
$hashes=[];
foreach(glob("$root/uploads/node/*/*") as $file){
 if(!preg_match('/^(?:cms|wp)-([a-f0-9]{64})[.]\w+$/D',basename($file),$m)||hash_file('sha256',$file)!==$m[1])$r['failedFiles']++;
 else $hashes[$m[1]]=true;
 $r['bytes']+=filesize($file);$r['files']++;
}
$r['uniqueFiles']=count($hashes);
ksort($hashes);
$r['setSHA256']=hash('sha256',implode('',array_keys($hashes)));
$r['bodyImages']=$q("SELECT COUNT(*) FROM ~nodes WHERE CONCAT(intro,body) REGEXP '(wp|cms)-[a-f0-9]{64}[.]'");
$r['empty']=$q("SELECT COUNT(*) FROM ~nodes WHERE intro='' AND body=''");
$r['locked']=$q("SELECT COUNT(DISTINCT password) FROM ~users WHERE password REGEXP '^!slaed-reset![a-f0-9]{64}$'");
$r['withoutAuthor']=$q("SELECT COUNT(*) FROM ~nodes WHERE uid=0");
$r['wrongLinks']=0;
if($q("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='~wpmove'")){
 foreach(['post'=>'nodes','cat'=>'categories','tag'=>'categories','comment'=>'comment'] as $kind=>$table){
   $r['orphans']+=$q("SELECT COUNT(*) FROM ~wpmove s LEFT JOIN ~$table b ON b.id=s.dest WHERE s.kind='$kind' AND b.id IS NULL");
 }
 $r['wrongLinks']+=$q("SELECT COUNT(*) FROM ~wpmove s JOIN ~routes r ON r.oid=s.dest AND r.kind='node' AND r.cur=1 WHERE s.kind='post' AND RIGHT(s.target,CHAR_LENGTH(r.path))<>r.path");
 $r['wrongLinks']+=$q("SELECT COUNT(*) FROM ~wpmove s JOIN ~nodes n ON s.dest=n.id LEFT JOIN ~wpmove a ON a.kind='user' AND a.wid=CAST(JSON_VALUE(s.payload,'$.author') AS UNSIGNED) WHERE s.kind='post' AND n.uid<>IFNULL(a.dest,0)");
 $r['wrongLinks']+=$q("SELECT COUNT(*) FROM ~wpmove s JOIN ~comment c ON s.dest=c.id JOIN ~wpmove a ON a.kind='post' AND a.wid=CAST(JSON_VALUE(s.payload,'$.post') AS UNSIGNED) WHERE s.kind='comment' AND c.cid<>a.dest");
}
if(in_array($site,['modx','evo'],true)){
 $r['parentLinks']=$q("SELECT COUNT(*) FROM ~wpmove s JOIN ~nodes n ON n.id=s.dest JOIN ~wpmove a ON a.kind='post' AND a.wid=CAST(JSON_VALUE(s.payload,'$.parent') AS UNSIGNED) WHERE s.kind='post' AND LOCATE(BINARY CONCAT('](',a.target,')'),n.body)>0");
 $r['inlineLinks']=$q("SELECT COUNT(*) FROM ~wpmove s JOIN ~nodes n ON n.id=s.dest JOIN ~wpmove a ON a.kind='post' AND a.wid=CAST(JSON_VALUE(s.payload,'$.parent') AS UNSIGNED) WHERE s.kind='post' AND LOCATE(BINARY CONCAT('[К разделу](',a.target,')'),CONCAT(n.intro,n.body))>0");
}
if($r['comments'] && $q("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='~wpmove'")){
 $r['wrongLinks']+=$q("SELECT COUNT(*) FROM ~wpmove s JOIN ~comment c ON s.dest=c.id LEFT JOIN ~wpmove a ON a.kind='comment' AND a.wid=CAST(JSON_VALUE(s.payload,'$.parent') AS UNSIGNED) WHERE s.kind='comment' AND c.pid<>IFNULL(a.dest,0)");
}
if($r['files']){
 $media=json_decode(file_get_contents("$base/reports/media.json"),true,8,JSON_THROW_ON_ERROR);
 if($r['setSHA256']!==$media['setSHA256'])$r['failedFiles']++;
 foreach($p->query("SELECT src FROM ".$pr."node_assets") as $asset){
  if(!is_file($root.'/uploads/node/news/'.basename($asset[0])))$r['failedFiles']++;
 }
}
echo json_encode($r,JSON_THROW_ON_ERROR);break;
default:exit(1);
}
