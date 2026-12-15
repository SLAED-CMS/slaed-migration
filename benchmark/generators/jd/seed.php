<?php
if(PHP_SAPI!=='cli')exit;
$site=$argv[1]??'';
if(!in_array($argv[2]??'',['smoke','full','link'],true))exit(2);
if(!in_array($site,['joomla5','joomla6','drupal'],true))exit(2);
if(!chdir(dirname(__DIR__,2).'/runtime/jd'))exit(2);
$full=($argv[2]??'')==='full';
$n=$full?50000:30; $users=$full?5000:5; $cats=$full?500:5; $tags=$full?2000:5; $media=$full?10000:3; $pages=$full?1000:3;
$imageRoot=$site==='drupal'?'drupal-11.3.0/sites/default/files/jd':$site.'/images/jd';
if(!is_dir($imageRoot))mkdir($imageRoot,0755,true);
$creds=json_decode(file_get_contents('site.json'),false,16,JSON_THROW_ON_ERROR);
if(!preg_match('/^jd[a-f0-9]{12}$/D',$creds->id)) exit(2);
$prefix=$site.'-';
if($site==='drupal'){
 if(!is_file('drupal-11.3.0/sites/default/files/.sqlite'))throw new RuntimeException('Install Drupal first');
 $pdo=new PDO("sqlite:drupal-11.3.0/sites/default/files/.sqlite");
 $pdo->exec('PRAGMA synchronous=OFF');
 $pdo->exec('PRAGMA journal_mode=WAL');
}else{
 $pdo=new PDO("mysql:host=".$creds->host.";dbname=".$creds->id."_$site;charset=utf8mb4",$creds->id,$creds->pw);
}

// Bounded INSERT groups keep memory independent of fixture size.
function batch(string $table,string $cols,int $count,callable $fn){
 global $pdo;
 $fields=explode(',',$cols);
 $row='('.implode(',',array_fill(0,count($fields),'?')).')';
 $stmts=[];$size=200;
 for($start=1;$start<=$count;$start+=$size){
  $len=min($size,$count-$start+1);
  $params=[];
  for($i=$start;$i<$start+$len;$i++)array_push($params,...$fn($i));
  if(!isset($stmts[$len]))$stmts[$len]=$pdo->prepare("INSERT INTO $table ($cols) VALUES ".implode(',',array_fill(0,$len,$row)));
  $stmts[$len]->execute($params);
 }
 echo "$table $count\n";
}
function photo(int $id):string{return sprintf('%05d.jpg',$id);}
if(($argv[2]??'')==='link'||!$full){
 $amount=($argv[2]??'')==='link'?10000:$media;
 for($i=1;$i<=$amount;$i++){
  $file=photo($i);$src="../media/$file";$dst="$imageRoot/$file";
  if(file_exists($dst))continue;
  for($k=0;$k<600&&!file_exists($src);$k++)sleep(1);
  if(!link($src,$dst))throw new RuntimeException("link $file");
  if($i%1000===0)echo "linked $i\n";
 }
 if($amount===10000)exit;
}
$time='2025-08-22 07:45:00';
$pdo->beginTransaction();
if($site==='drupal'){
 require __DIR__.'/drupal.php';
}else{
 $admin=(int)$pdo->query("SELECT min(id) FROM jd_users")->fetchColumn();
 if(!$admin||$admin>=10000)throw new RuntimeException("Missing admin");
 // A clean installation contains one administrator and no sample content.
 $pdo->exec('DELETE FROM jd_contentitem_tag_map');
 $pdo->exec('DELETE FROM jd_content');
 $pdo->exec('DELETE FROM jd_categories WHERE id>=10000');
 $pdo->exec('DELETE FROM jd_tags WHERE id>1');
 $pdo->exec('DELETE FROM jd_user_usergroup_map WHERE user_id>=10000');
 $pdo->exec('DELETE FROM jd_users WHERE id>=10000');
 $pdo->exec("UPDATE jd_categories SET rgt=".(11+$cats*2)." WHERE id=1");
 $pdo->exec("UPDATE jd_tags SET rgt=".(1+$tags*2)." WHERE id=1");
 batch('jd_users','id,name,username,email,registerDate,params,block',$users,fn($i)=>[$i+10000,"Author $i",$prefix."author$i",$prefix."user$i@example.org",$time,'{}',(int)($i===$users)]);
 batch('jd_user_usergroup_map','user_id,group_id',$users,fn($i)=>[$i+10000,2]);
 batch('jd_categories','id,title,alias,description,params,metadesc,metadata,created_time,modified_time,language,access,published,parent_id,lft,rgt,extension,level,path',$cats,fn($i)=>[$i+10000,"Категория $i",$prefix."cat$i","Lab $i",'{}','','{}',$time,$time,'*',1,1,1,9+2*$i,10+2*$i,'com_content',1,$prefix."cat$i"]);
 batch('jd_tags','id,title,alias,description,params,metadesc,metadata,created_time,modified_time,images,urls,language,access,published,parent_id,lft,rgt,level,path',$tags,fn($i)=>[$i+1,"Тег $i",$prefix."tag$i",'','{}','','{}',$time,$time,'{}','{}','*',1,1,1,2*$i-1,2*$i,1,$prefix."tag$i"]);
 // Three negative controls follow the visible content (draft, restricted, future).
 batch('jd_content','id,title,alias,introtext,' . chr(96).'fulltext'.chr(96).',created,created_by,modified,images,urls,attribs,metadesc,metadata,language,state,access,catid,publish_up',$n+3,fn($i)=>[$i,$i>$n?'NEVER_EXPORT':"Публикация $i",$prefix."post$i","<p>Анонс $i</p>","<p>Контроль $prefix$i · Łódź • Français</p><p><a href=\"/index.php?option=com_content&amp;view=article&amp;id=1\">First</a></p>",$time,$i%$users===0?$admin:10000+$i%$users,$time,($i<=$media)?json_encode(['image_intro'=>'images/jd/'.photo($i)]):'{}','{}','{}','','{}','*',$i===$n+1?0:1,$i===$n+2?2:1,10001+(($i-1)%$cats),$i===$n+3?'2099-01-01 01:00:00':null]);
 batch('jd_contentitem_tag_map','core_content_id,content_item_id,tag_id,type_id,type_alias',$n,fn($i)=>[$i,$i,2+(($i-1)%$tags),1,'com_content.article']);
}
$pdo->commit();
