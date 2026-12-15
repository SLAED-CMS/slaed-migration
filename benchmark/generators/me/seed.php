<?php
if(PHP_SAPI!=='cli'||!isset($pd))exit(1);
function insertRows(PDO $pd,string $table,array $rows):void{
    if(!$rows)return;
    $sql='INSERT INTO me_'.$table.' ('.implode(',',array_keys($rows[0])).') VALUES ';
    $parts=[];
    foreach($rows as $row){
        $parts[]='('.implode(',',array_map(fn($v)=>is_int($v)?$v:$pd->quote($v),$row)).')';
    }
    $pd->exec($sql.implode(',',$parts));
}
ensure((int)$pd->query("SELECT COUNT(*) FROM me_users")->fetchColumn()===1,'requires fresh install');
ensure((int)$pd->query("SELECT id FROM me_users")->fetchColumn()===1,'admin id');
ensure((int)$pd->query("SELECT COUNT(*) FROM me_site_content")->fetchColumn()===1,'requires demo homepage only');
$modx=$cms==='modx';
$pd->exec("UPDATE me_users SET username='{$cms}user1' WHERE id=1");
$pd->exec("UPDATE me_user_attributes SET email='{$cms}user1@example.org' WHERE internalKey=1");
$users=$attributes=[];
for($i=2;$i<=5001;$i++){
    $username=$i===5001?'NEVER_EXPORT':"{$cms}user$i";
    $user=['id'=>$i,'username'=>$username,'password'=>bin2hex(random_bytes(24))];
    if($modx)$user['active']=1;
    $users[]=$user;
    $attributes[]=['internalKey'=>$i,'fullname'=>"Тест $i",'email'=>$username.'@example.org','blocked'=>(int)($i===5001)]+($modx?['address'=>'','comment'=>'']:[]);
    if(count($users)===250){
        insertRows($pd,'users',$users);
        insertRows($pd,'user_attributes',$attributes);
        $users=$attributes=[];
    }
}
$pd->exec("DELETE FROM me_site_content WHERE id=1");
$rows=[];
for($i=1;$i<=51006;$i++){
    $parent=$i<=1000?0:1+($i-1001)%1000;
    $date=1680000000+$i*600;
    $title=$i>51000?'NEVER_EXPORT':strtoupper($cms).($parent?' Материал ':' Раздел ').$i;
    $slug="$cms-$i";
    $text="<p>$title — «Заметки о путешествиях». Düsseldorf · İstanbul · Київ 🏞️</p>";
    $text.=str_repeat("<p>Глава $i. Морской берег, сосновый лес и узкие улочки старого города.</p>",5);
    if($parent && $i%5===0)$text.=sprintf('<img src="/assets/me/%05d.jpg" alt="Фото %d">',intdiv($i-1000,5),$i);
    if($parent && $i%100===0)$text.='<a href="'.($modx?"[[~$parent]]":"[~$parent~]").'">К разделу</a>';
    $row=['id'=>$i,'parent'=>$parent,'type'=>$i===51003?'reference':'document','pagetitle'=>$title,
        'alias'=>$slug,'description'=>'','introtext'=>"Анонс $i",'content'=>$text,'createdby'=>1+($i-1)%5000,
        'createdon'=>$date,'editedon'=>$date+600,'pub_date'=>$i===51004?2000000000:$date,
        'unpub_date'=>$i===51005?1700000000:0,'published'=>(int)($i!==51001),'deleted'=>(int)($i===51002),'isfolder'=>(int)!$parent];
    if($modx)$row+=['uri'=>($parent?"$cms-$parent/":'').$slug.($parent?'.html':'/'),'context_key'=>$i===51006?'mgr':'web','class_key'=>'MODX\Revolution\modDocument'];
    else $row['privateweb']=(int)($i===51006);
    $rows[]=$row;
    if(count($rows)===200||$i===51006){
        insertRows($pd,'site_content',$rows);
        $rows=[];
    }
}
echo "Seeded $cms\n";
