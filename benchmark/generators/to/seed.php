<?php
require __DIR__.'/db.php';
if(!in_array($action,['seed','files'],true))exit(1);
$isT=$cms==='typo3';
$posts=$isT?51000:50000;
$path=$root.($isT?'/fileadmin':'/storage/app/media');
if(!is_dir($path))mkdir($path,0777,true);
function addRows(string $table,string $fields,int $n,callable $fn):void{
 global $p;
 $values=[];$columns=substr_count($fields,',')+1;$row='('.implode(',',array_fill(0,$columns,'?')).')';
 for($i=1;$i<=$n;$i++){
  $data=$fn($i); if(count($data)!==$columns)throw new RuntimeException($table);
  array_push($values,...$data);
  if($i%300===0||$i===$n){
   $stmt=$p->prepare("INSERT INTO $table ($fields) VALUES ".implode(',',array_fill(0,count($values)/$columns,$row)));
   $stmt->execute($values); $values=[];
  }
 }
 echo "$table $n rows\n";
}
function pageBody(int $n):string{
 return "<p>Public material #$n. Данные для проверки UTF-8. Übertragung. Français, Łódź, Київ.</p><p>".str_repeat("Item number $n for public import only. ",8).'</p>';
}
function imageName(int $n):string{return sprintf('%05d.jpg',$n);}
if($isT){
 if($action==='seed'){
 addRows('pages','uid,pid,doktype,title,slug,crdate,tstamp,hidden,is_siteroot,sorting',51003,static function($n){
 $parent=$n===1?0:($n<=1000?1:2+($n%999));if($n===51002)$parent=51001;
 return [$n,$parent,1,"TYPO3 page $n",$n===1?'/':'/typo3-'.$n,1700000000+$n,1700000000+$n,(int)($n===51001),(int)($n===1),$n*5];
 });
 $p->exec('UPDATE pages SET starttime=2080000000 WHERE uid=51003');
 addRows('fe_users','uid,username,email,crdate,disable,deleted,starttime',5003,static function($n){
 return [$n,"typo3_".$n,"typo3_$n@example.org",1700000000+$n,(int)($n===5001),(int)($n===5002),$n===5003?2080000000:0];
 });
 addRows('tt_content','uid,pid,CType,header,bodytext,colPos,sorting,hidden,fe_group',51005,static function($n){
 $blocked=$n>51000;
 return [$n,$n<=51003?$n:1,$n%5===0&&$n<=50000?'textpic':'text',"Header $n",$blocked?'NEVER_EXPORT':pageBody($n),0,1,(int)($n===51004),$n===51005?'12':''];
 });
 if(!$p->query('SELECT COUNT(*) FROM sys_file_storage WHERE uid=1')->fetchColumn())$p->exec("INSERT INTO sys_file_storage(uid,name,driver,is_public,is_online) VALUES (1,'fileadmin','Local',1,1)");
 exit;
 }
 addRows('sys_file','uid,storage,identifier,identifier_hash,type,name,extension,mime_type,size,sha1',10000,static function($n)use($path){
 $file=imageName($n);$filePath="$path/$file";
 return [$n,1,"/$file",sha1("/$file"),2,$file,'jpg','image/jpeg',filesize($filePath),sha1_file($filePath)];
 });
 addRows('sys_file_reference','uid,pid,uid_local,uid_foreign,tablenames,fieldname,sorting_foreign',10000,static fn($n)=>[$n,5*$n,$n,5*$n,'tt_content','image',1]);
}elseif($action==='seed'){
 addRows('rainlab_blog_categories','id,name,slug,description,parent_id',500,static fn($n)=>[$n,"Category $n","category-$n","Category intro $n",$n>100?$n%100+1:null]);
 addRows('rainlab_blog_posts','id,title,slug,excerpt,content,content_html,published_at,updated_at,published',50003,static function($n){
 $date=gmdate('Y-m-d H:i:s',1700000000+$n);
 $body=$n<=50000?pageBody($n):'NEVER_EXPORT';
 if($n%5===0)$body.='<img alt="Photo" src="october://media/'.imageName(intdiv($n,5)).'">';
 return [$n,"RainLab material $n","rainlab-$n","Brief $n",$body,$body,$n===50002?null:($n===50003?'2032-01-01 00:00:00':$date),$date,(int)($n!==50001)];
 });
 addRows('rainlab_blog_posts_categories','post_id,category_id',50000,static fn($n)=>[$n,($n-1)%500+1]);
}
