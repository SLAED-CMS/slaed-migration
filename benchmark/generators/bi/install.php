<?php
// Only run on localhost after the operator accepts the respective demo license.
if(PHP_SAPI!=='cli'||getenv('BI_AGREED')!=='yes')exit(1);
$action=$argv[2]??'install';
$argv[2]='inspect';
require __DIR__.'/source.php';
$fixture=$name;
$site="$root/real$cms";
$meta="$root/install-$cms.json";
if(!is_file($meta)){
    if($action!=='install')exit(2);
    $name='bilab'.bin2hex(random_bytes(6));
    $pass=bin2hex(random_bytes(20));
    sql("CREATE DATABASE $name CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
    sql("CREATE USER '$name'@'localhost' IDENTIFIED BY '$pass'");
    sql("GRANT ALL ON $name.* TO '$name'@'localhost'");
    put($meta,json_encode(compact('name','pass')));
}
['name'=>$name,'pass'=>$pass]=json_decode(file_get_contents($meta),true,4,JSON_THROW_ON_ERROR);
if(!preg_match('/^bilab[a-f0-9]{12}$/D',$name))exit(4);
sql("USE $name");
if($action==='drop'){
    sql("DROP DATABASE $name");
    sql("DROP USER '$name'@'localhost'");
    unlink($meta);exit;
}
if($action==='load'){
    sql("SET sql_mode=''");
    foreach($p->query("SHOW TABLES FROM $fixture")->fetchAll(PDO::FETCH_COLUMN) as $t){
        if(!preg_match('/^(in_|b_)[a-z_]+$/D',$t))throw new Exception('bad table name');
        if($t==='in_content_types'){
            print_r($p->query("SELECT name,is_enabled FROM in_content_types WHERE name IN ('news','articles','pages')")->fetchAll(PDO::FETCH_NUM));continue;
        }
        $columns=array_intersect($p->query("SHOW COLUMNS FROM $fixture.$t")->fetchAll(PDO::FETCH_COLUMN),$p->query("SHOW COLUMNS FROM $name.$t")->fetchAll(PDO::FETCH_COLUMN));
        $fields='`'.implode('`,`',$columns).'`';
        // Keep the installed administrator's ID and dependent security records intact.
        $suffix='';
        if($t==='b_user')$suffix=' ON DUPLICATE KEY UPDATE LOGIN=VALUES(LOGIN),EMAIL=VALUES(EMAIL),DATE_REGISTER=VALUES(DATE_REGISTER)';
        else sql("TRUNCATE TABLE $name.$t");
        $n=$p->exec("INSERT INTO $name.$t ($fields) SELECT $fields FROM $fixture.$t WHERE 1 $suffix");
        echo "$t $n\n";
    }
    exit;
}
if($action==='inspect')return;
$host=$d['host'];
$base='http://127.0.0.1:'.($cms==='instant'?18919:18918);
$url=$base.($cms==='instant'?'/install/index.php':'/index.php');
$cookie="$root/$cms-cookie";
$h=curl_init();
function step($form=null,$query=''){
    global $h,$url,$cookie,$cms;
    curl_setopt_array($h,[CURLOPT_URL=>$url.$query,CURLOPT_RETURNTRANSFER=>true,CURLOPT_COOKIEFILE=>$cookie,CURLOPT_COOKIEJAR=>$cookie,
      CURLOPT_TIMEOUT=>240,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_HTTPHEADER=>$cms==='instant'?['X-Requested-With: XMLHttpRequest']:[]]);
    if($form!==null)curl_setopt($h,CURLOPT_POSTFIELDS,http_build_query($form));
    else curl_setopt($h,CURLOPT_HTTPGET,true);
    $s=curl_exec($h);if($s===false)throw new Exception(curl_error($h));return $s;
}
if($cms==='instant'){
    $from=(int)($argv[3]??0);
    $admin=bin2hex(random_bytes(24));
    if(!$from)step(null,'?lang=ru');
    foreach([0=>[],1=>['agree'=>1],2=>[],3=>['paths'=>['root'=>'/','upload'=>'/upload/','cache'=>'/cache/','session_save_path'=>realpath("$root/sessions")],'hosts'=>['root'=>$base,'upload'=>"$base/upload"]],
        4=>['sitename'=>'Instant Lab','hometitle'=>'Test','template'=>'modern','template_admin'=>'admin','is_check_updates'=>0],
        5=>['db'=>['host'=>$host,'user'=>$name,'pass'=>$pass,'base'=>$name,'engine'=>'InnoDB','db_charset'=>'utf8mb4','prefix'=>'in_','users_exists'=>0,'is_install_demo_content'=>1]],
        6=>['nickname'=>'Bench','email'=>'bench@example.org','pass1'=>$admin,'pass2'=>$admin],7=>[],8=>[],9=>[]] as $idx=>$params){
        if($idx<$from)continue;
        $s=step(['step'=>$idx,'submit'=>1]+$params);
        $result=json_decode($s,true);
        echo "Step $idx ".strlen($s)." bytes ";
        if(!$result||!empty($result['error'])){echo substr(strip_tags(str_replace($pass,'...',$result['message']??$s)),0,250)."\n";exit(3);}
        echo "OK\n";
    }
    exit;
}
$save="$root/wizard.html";
function inputs($s){
    $doc=new DOMDocument;
    @$doc->loadHTML('<?xml encoding="UTF-8">'.$s);
    $data=[];
    foreach($doc->getElementsByTagName('input') as $i){
        $n=$i->getAttribute('name');$v=$i->getAttribute('value');
        if(!$n||$n==='StepPrevious'||in_array($i->getAttribute('type'),['radio','checkbox'])&&!$i->hasAttribute('checked'))continue;
        $data[$n]=$v;
    }
    return $data;
}
if(!is_file($save))$s=step();
else {
    $s=file_get_contents($save);
    $form=inputs($s);
    $id=$form['CurrentStepID']??'';
    if($id==='create_modules'){
        $ajax="$root/ajax-bx.txt";
        if(!is_file($ajax))put($ajax,step($form));
        for($n=0;$n<180;$n++){
            $s=file_get_contents($ajax);
            if(!preg_match("~'nextStep':\\s*'([^']*)',\\s*'nextStepStage':\\s*'([^']*)'~",$s,$m))break;
            echo $m[1].' '.$m[2]."\n";
            $form['__wiz_nextStep']=$m[1];
            $form['__wiz_nextStepStage']=$m[2];
            put($ajax,step($form));
        }
        if(!isset(inputs($s)['CurrentStepID']))throw new Exception('Incomplete module install');
        put($save,$s);echo inputs($s)['CurrentStepID']."\n";exit;
    }
    $extra=match($id){
        'welcome'=>[],
        'agreement'=>['__wiz_agree_license'=>'Y'],
        'check_license_key'=>['__wiz_lic_key_variant'=>''],
        'requirements'=>[],
        'create_database'=>['__wiz_host'=>$host,'__wiz_user'=>$name,'__wiz_password'=>$pass,'__wiz_database'=>$name],
        'update_modules'=>['__wiz_nextStepStage'=>'skip'],
        'create_admin'=>['__wiz_login'=>'TestBench','__wiz_admin_password'=>$a='Z1!'.bin2hex(random_bytes(16)),'__wiz_admin_password_confirm'=>$a,'__wiz_email'=>'bench@example.org','__wiz_user_name'=>'Test','__wiz_user_surname'=>'Bench'],
        'select_wizard'=>['__wiz_selected_wizard'=>'bitrix.sitecorporate:bitrix:corp_furniture'],
        default=>throw new Exception('Unknown step '.$id)
    };
    $s=step($extra+$form);
    if($id==='update_modules'&&str_contains($s,"'__finish'"))$s=step(['__wiz_nextStep'=>'__finish','__wiz_nextStepStage'=>'dummy']+$form);
}
put($save,$s);
echo strlen($s)." bytes\n";
foreach(inputs($s) as $k=>$v)echo $k.' '.(in_array($k,['CurrentStepID','NextStepID'])?$v:'')."\n";
