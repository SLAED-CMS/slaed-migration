<?php
if(PHP_SAPI!=='cli')exit;
$bench=dirname(__DIR__,2);
if(!chdir($bench.'/runtime/wd'))exit(1);
$c=json_decode(file_get_contents('wd.json'));
if(!preg_match('/^wd[a-f0-9]{10}$/D',$c->id))exit(2);
if(!in_array($argv[1],['wordpress','dle'],true))exit(3);
$wp=$argv[1]==='wordpress';
$db=$c->id.($wp?'_wp':'_dle');
$p=new PDO("mysql:host=".$c->host.";dbname=$db;charset=utf8mb4",$c->id,$c->pw);
if($p->query('SELECT DATABASE()')->fetchColumn()!==$db)exit(4);
function q($sql){global $p;$p->exec($sql);}
function seed($table,$columns,$select,$min,$max){
 for($n=$min;$n<=$max;$n+=2500){
  q("INSERT INTO $table ($columns) SELECT $select FROM seq WHERE n BETWEEN $n AND ".min($n+2499,$max));
 }
 echo $table,' ',($max-$min+1),"\n";
}
q("SET sql_mode=''");
q('CREATE TEMPORARY TABLE digits(n INT PRIMARY KEY)');
q('INSERT INTO digits VALUES(0),(1),(2),(3),(4),(5),(6),(7),(8),(9)');
q('CREATE TEMPORARY TABLE seq(n INT PRIMARY KEY)');
q('INSERT INTO seq SELECT 1+a.n+10*b.n+100*c.n+1000*d.n+10000*e.n FROM digits a,digits b,digits c,digits d,digits e');
$date="'2023-08-03 14:52:11'";
$cat='MOD(n-1,500)+1';
$tag='MOD(n-1,2000)+1';
$user='MOD(n-1,4999)+2';
$img="CONCAT(LPAD(n,5,'0'),'.jpg')";
$intro="CONCAT('Публикация № ',n,' — Zürich, Łódź, Львів, Paris.')";
$body="CONCAT('<p>Материал ',n,'</p><p>',REPEAT('Multi-language. Пример текста. ',8),'</p>')";
$comment="CONCAT('Response ',n,' — сообщение')";
if($wp){
 foreach(['commentmeta','comments','termmeta','term_relationships','term_taxonomy','terms','postmeta','posts'] as $t)q("TRUNCATE TABLE wp_$t");
 q("DELETE FROM wp_usermeta WHERE user_id>1");q("DELETE FROM wp_users WHERE ID>1");
 q("UPDATE wp_options SET option_value='' WHERE option_name='permalink_structure'");
 seed('wp_users','ID,user_login,user_pass,user_nicename,user_email,user_registered,display_name',"n,CONCAT('user',n),'!',CONCAT('user',n),CONCAT('user',n,'@example.org'),$date,CONCAT('User ',n)",2,5000);
 seed('wp_usermeta','user_id,meta_key,meta_value',"n,'wp_capabilities','a:1:{s:10:\"subscriber\";b:1;}'",2,5000);
 seed('wp_terms','term_id,name,slug',"n,CONCAT('Term ',n),CONCAT('term-',n)",1,2500);
 seed('wp_term_taxonomy','term_taxonomy_id,term_id,taxonomy,parent,count',"n,n,IF(n<=500,'category','post_tag'),IF(n>10 AND n<=500,MOD(n-1,10)+1,0),IF(n<=500,100,25)",1,2500);
 $fields='ID,post_type,post_author,post_date,post_date_gmt,post_modified,post_modified_gmt,post_status,post_title,post_name,post_excerpt,post_content,post_parent,guid,comment_status,comment_count';
 seed('wp_posts',$fields,"n,IF(n<=50000,'post','page'),$user,$date,$date,$date,$date,'publish',CONCAT('Load WP ',n),CONCAT('wp-',n),$intro,IF(n<=10000,CONCAT($body,'<img alt=\"photo\" src=\"http://127.0.0.1:18920/wp-content/uploads/',$img,'\">'),$body),IF(n>50001,50001,0),CONCAT('http://127.0.0.1:18920/?p=',n),'open',IF(n<=50000,2,0)",1,51000);
 seed('wp_posts',$fields.',post_password',"n+51000,'post',1,$date,$date,$date,$date,ELT(n,'draft','pending','private','future','publish'),'NEVER_EXPORT',CONCAT('skip',n),'','NEVER_EXPORT',0,'','closed',0,IF(n=5,'locked','')",1,5);
 seed('wp_posts',$fields.',post_mime_type',"n+60000,'attachment',1,$date,$date,$date,$date,'inherit',CONCAT('Image ',n),CONCAT('photo-',n),'','',n,CONCAT('http://127.0.0.1:18920/wp-content/uploads/',$img),'closed',0,'image/jpeg'",1,10000);
 seed('wp_postmeta','post_id,meta_key,meta_value',"n+60000,'_wp_attached_file',$img",1,10000);
 seed('wp_postmeta','post_id,meta_key,meta_value',"n,'_thumbnail_id',n+60000",1,10000);
 seed('wp_term_relationships','object_id,term_taxonomy_id',"n,$cat",1,50000);
 seed('wp_term_relationships','object_id,term_taxonomy_id',"n,500+$tag",1,50000);
 seed('wp_comments','comment_ID,comment_post_ID,comment_author,comment_date,comment_date_gmt,comment_content,comment_approved,comment_type,comment_parent,user_id',"n,MOD(n-1,50000)+1,CONCAT('user',$user),$date,$date,$comment,IF(n>95000,'0','1'),'comment',IF(n<=50000,0,n-50000),$user",1,100000);
}else{
 foreach(['comments','tags','post_extras_cats','post_extras','post','category','static'] as $t)q("TRUNCATE TABLE dle_$t");
 q('DELETE FROM dle_users WHERE user_id>1');
 seed('dle_users','user_id,email,password,name,user_group,reg_date,banned,restricted',"n,CONCAT('user',n,'@example.org'),'!',CONCAT('user',n),4,UNIX_TIMESTAMP($date),'',0",2,5000);
 seed('dle_category','id,parentid,name,alt_name,active,fulldescr',"n,IF(n>10,MOD(n-1,10)+1,0),CONCAT('Cat ',n),CONCAT('cat-',n),1,''",1,500);
 seed('dle_post','id,autor,date,short_story,full_story,title,category,alt_name,comm_num,allow_comm,approve,tags',"n,CONCAT('user',$user),$date,$intro,IF(n<=10000,CONCAT($body,'<img alt=\"photo\" src=\"/uploads/posts/',$img,'\">'),$body),CONCAT('Load DLE ',n),$cat,CONCAT('dle-',n),2,1,1,CONCAT('Tag ',$tag)",1,50000);
 seed('dle_post','id,autor,date,short_story,full_story,title,category,alt_name,comm_num,allow_comm,approve',"n,'labadmin',IF(n=50002,'2099-01-01 01:00:00',$date),'NEVER_EXPORT',IF(n=50005,'[hide]NEVER_EXPORT[/hide]','locked'),'NEVER_EXPORT','1',CONCAT('skip',n),0,1,IF(n=50001,0,1)",50001,50005);
 seed('dle_post_extras','news_id,access,user_id,need_pass,allowed_country,not_allowed_country',"n,IF(n=50003,'1',''),$user,IF(n=50004,1,0),'',''",1,50005);
 seed('dle_post_extras_cats','news_id,cat_id',"n,$cat",1,50005);
 seed('dle_tags','id,news_id,tag',"n,n,CONCAT('Tag ',$tag)",1,50000);
 seed('dle_static','id,name,descr,template,grouplevel,date,password',"n,CONCAT('page-',n),CONCAT('Page ',n),$body,'all',UNIX_TIMESTAMP($date),''",1,1000);
 seed('dle_comments','id,post_id,user_id,date,autor,email,text,ip,is_register,approve,parent',"n,MOD(n-1,50000)+1,$user,$date,CONCAT('user',$user),CONCAT('user',$user,'@example.org'),$comment,'127.0.0.1',1,IF(n>95000,0,1),IF(n<=50000,0,n-50000)",1,100000);
 seed('dle_tags','id,news_id,tag',"n,n,'NEVER_EXPORT'",50001,50005);
 seed('dle_comments','id,post_id,user_id,date,autor,email,text,ip,is_register,approve,parent',"n+50000,n,$user,$date,CONCAT('user',$user),CONCAT('user',$user,'@example.org'),'NEVER_EXPORT','127.0.0.1',1,1,0",50001,50005);
}
