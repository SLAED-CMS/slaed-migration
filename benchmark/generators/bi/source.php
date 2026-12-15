<?php
// CLI only. An isolated staging schema for deterministic data, loaded into the real installer tables.
if(PHP_SAPI!=='cli')exit(1);
$bench=dirname(__DIR__,2);
$root="$bench/runtime/bi";
if(!is_dir($root))mkdir($root,0700,true);
if(!is_dir("$root/sessions"))mkdir("$root/sessions",0700,true);
$cms=$argv[1]??'';
if(!in_array($cms,['bitrix','instant'],true))exit(2);
$site="$root/real$cms";
$marker="$root/$cms.json";
function put($name,$data=''){
    if(!is_dir(dirname($name)))mkdir(dirname($name),0700,true);
    if(file_put_contents($name,$data)!==strlen($data))throw new Exception('File write failed');
}
$d=(require (getenv('SLAED_DB_CONFIG') ?: throw new RuntimeException('Set SLAED_DB_CONFIG to a local test configuration')))['db'];
$p=new PDO("mysql:host=".$d['host'].";charset=utf8mb4",$d['uname'],$d['pass']);
function sql($s){global $p;$p->exec($s);}
if(file_exists($marker)){
    $m=json_decode(file_get_contents($marker),true,4,JSON_THROW_ON_ERROR);
    $name=$m['name'];
    if(!preg_match('/^bm(bi|ic)[a-f0-9]{12}$/D',$name)||$m['cms']!==$cms)exit(4);
    if(($argv[2]??'')==='drop'){
        $test=$cms==='bitrix'?'b_iblock':'in_content_types';
        if(!$p->query("SELECT COUNT(*) FROM information_schema.tables WHERE TABLE_SCHEMA='$name' AND TABLE_NAME='$test'")->fetchColumn())exit(5);
        sql("DROP DATABASE $name");
        unlink($marker);
        echo "Isolated staging schema removed\n"; exit;
    }
    sql("USE $name");
    if(($argv[2]??'')==='inspect')return;
    if(($argv[2]??'')==='link'){
        $folder="$root/real$cms/upload/demo";
        if(!is_dir($folder))mkdir($folder,0700,true);
        for($i=1;$i<=10000;$i++){
            $pic=sprintf('%05d.jpg',$i);
            if(!is_file("$bench/runtime/media/$pic"))throw new Exception("Missing media $i");
            if(!is_file("$folder/$pic")&&!link("$bench/runtime/media/$pic","$folder/$pic"))throw new Exception("link $i");
        }
        echo "10000 media linked\n";exit;
    }
    throw new Exception('Lab already exists');
}
if(($argv[2]??'')!=='seed')exit(3);
$name='bm'.($cms==='bitrix'?'bi':'ic').bin2hex(random_bytes(6));
sql("CREATE DATABASE $name CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
put($marker,json_encode(compact('name','cms')));
sql("USE $name");
sql("SET sql_mode=''");
function schema($file,$name,$replace=[]){
    $buf=strtr(file_get_contents($file),$replace);
    if(!preg_match('~CREATE TABLE (?:IF NOT EXISTS )?`?'.$name.'`?\\s*\\(.*?\\)\\s*(?:ENGINE=[^;]*)?;~si',$buf,$m))throw new Exception($name);
    sql($m[0]);
}
function rows($table,$n,$fn){
    $buf=[];
    for($i=1;$i<=$n;$i++){
        $buf[]='('.$fn($i).')';
        if(count($buf)===500||$i===$n){sql("INSERT INTO $table VALUES ".implode(',',$buf));$buf=[];}
    }
}
if($cms==='bitrix'){
    foreach(['b_iblock','b_iblock_section','b_iblock_element','b_iblock_group','b_iblock_section_element'] as $t)schema("$site/bitrix/modules/iblock/install/db/mysql/install.sql",$t);
    foreach(['b_file','b_user'] as $t)schema("$site/bitrix/modules/main/install/mysql/install.sql",$t);
    sql("INSERT INTO b_iblock(ID,IBLOCK_TYPE_ID,LID,NAME,RIGHTS_MODE,DETAIL_PAGE_URL) VALUES
        (1,'news','s1','Новости','S','/news/#ELEMENT_ID#'),(2,'pages','s1','Pages','S','/pages/#ELEMENT_CODE#'),(3,'private','s1','NEVER_EXPORT','E','')");
    sql("INSERT INTO b_iblock_group VALUES(1,2,'R'),(2,2,'R'),(3,2,'R')");
    rows('b_user(ID,LOGIN,EMAIL,DATE_REGISTER)',5000,fn($i)=>"$i,'bi$i','bi$i@example.org','2024-01-01'");
    sql("INSERT INTO b_user(ID,LOGIN,EMAIL,DATE_REGISTER,BLOCKED) VALUES(5001,'NEVER_EXPORT','blocked@example.org',NOW(),'Y')");
    rows('b_file(ID,SUBDIR,FILE_NAME)',10000,fn($i)=>"$i,'demo','".sprintf('%05d.jpg',$i)."'");
    rows('b_iblock_section(ID,IBLOCK_ID,NAME,CODE,IBLOCK_SECTION_ID)',500,fn($i)=>"$i,1,'Section $i','sec-$i',".($i>5?1+($i%5):'NULL'));
    sql("INSERT INTO b_iblock_section(ID,IBLOCK_ID,NAME,GLOBAL_ACTIVE) VALUES(501,1,'NEVER_EXPORT','N')");
    rows('b_iblock_element(ID,IBLOCK_ID,IBLOCK_SECTION_ID,NAME,CODE,DETAIL_TEXT,DETAIL_TEXT_TYPE,DATE_CREATE,CREATED_BY,DETAIL_PICTURE)',51000,function($i){
        $section=$i<=50000?1+($i%500):'NULL';$block=$i<=50000?1:2;
        $photo=$i<=10000?$i:'NULL';$author=1+($i%5000);
        return "$i,$block,$section,'Bitrix $i','bi-$i','<p>Публикация $i. Материал для проверки переноса.</p>','html','2024-05-04',$author,$photo";
    });
    rows('b_iblock_section_element(IBLOCK_SECTION_ID,IBLOCK_ELEMENT_ID)',50000,fn($i)=>(1+($i%500)).",$i");
    sql("INSERT INTO b_iblock_element(ID,IBLOCK_ID,IBLOCK_SECTION_ID,NAME,ACTIVE,ACTIVE_FROM,ACTIVE_TO,WF_STATUS_ID) VALUES
        (51001,1,1,'NEVER_EXPORT','N',NULL,NULL,1),(51002,1,501,'NEVER_EXPORT','Y',NULL,NULL,1),
        (51003,1,1,'NEVER_EXPORT','Y',NOW()+INTERVAL 1 DAY,NULL,1),(51004,1,1,'NEVER_EXPORT','Y',NULL,NOW()-INTERVAL 1 DAY,1),
        (51005,1,1,'NEVER_EXPORT','Y',NULL,NULL,2),(51006,3,NULL,'NEVER_EXPORT','Y',NULL,NULL,1)");
}else{
    $base="$site/install/languages/ru/sql/base";
    foreach(['users','content_types'] as $t)schema("$base.sql","in_$t",['{#}'=>'in_']);
    rows('in_users(id,nickname,email,date_reg)',5000,fn($i)=>"$i,'ic$i','ic$i@example.org','2024-01-01'");
    sql("INSERT INTO in_users(id,nickname,email,date_reg,is_locked) VALUES(5001,'NEVER_EXPORT','blocked@example.org',NOW(),1)");
    foreach(['news'=>25000,'articles'=>25000,'pages'=>1000] as $n=>$count){
        $file=$n==='pages'?"$base.sql":$base.'_demo_modern.sql';
        foreach(['','_cats'] as $suffix)schema($file,"in_con_$n$suffix",['{#}'=>'in_']);
        sql("INSERT INTO in_content_types(name,title,is_enabled) VALUES('$n','$n',1)");
        $table="in_con_$n";$categories=$table.'_cats';
        sql("INSERT INTO $categories(id,parent_id,title,ns_left,ns_right) VALUES(1,0,'Root',1,510)");
        if($n!=='pages'){
            rows("$categories(id,parent_id,title,slug,ns_left,ns_right)",250,fn($i)=>($i+1).",1,'Section $n $i','$n-$i',".($i*2).",".($i*2+1));
            sql("INSERT INTO $categories(id,parent_id,title,ns_left,ns_right,is_hidden) VALUES(252,1,'NEVER_EXPORT',502,505,1),(253,252,'NEVER_EXPORT',503,504,0)");
        }
        rows("$table(id,title,slug,content,user_id,is_private,category_id,date_pub)",$count,function($i)use($n){
            $cat=$n==='pages'?1:2+($i%250);$author=1+($i%5000);
            $media=$n==='news'&&$i<=10000?'<img src="/upload/demo/'.sprintf('%05d.jpg',$i).'">':'';
            return "$i,'Instant $n $i','$n-$i','<p>Материал $n $i. Проверка переноса.</p>$media',$author,0,$cat,'2024-05-04'";
        });
        sql("INSERT INTO $table(title,slug,content,is_private,category_id,is_approved,is_pub,date_pub,date_pub_end) VALUES
            ('NEVER_EXPORT','private','x',1,1,1,1,NOW(),NULL),('NEVER_EXPORT','pending','x',0,1,0,1,NOW(),NULL),
            ('NEVER_EXPORT','draft','x',0,1,1,0,NOW(),NULL),('NEVER_EXPORT','future','x',0,1,1,1,NOW()+INTERVAL 1 DAY,NULL),
            ('NEVER_EXPORT','expired','x',0,1,1,1,NOW(),NOW()-INTERVAL 1 DAY)");
        if($n!=='pages')sql("INSERT INTO $table(title,category_id) VALUES('NEVER_EXPORT',253)");
    }
}
echo "Seeded $cms\n";