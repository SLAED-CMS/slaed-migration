<?php
// The supplied connection is used only to provision and remove two disposable lab schemas.
if (PHP_SAPI!=='cli') exit;
$action=$argv[1]??'';
if (!in_array($action,['create','dispose'],true)) exit(2);
$dir=dirname(__DIR__,2).'/runtime/jd';
if (!is_dir($dir) && !mkdir($dir,0700,true)) exit(2);
if (!chdir($dir)) exit(2);
$config=getenv('SLAED_DB_CONFIG');
if (!$config || !is_file($config)) throw new RuntimeException('Point SLAED_DB_CONFIG at the local lab DB config');
$db=(require $config)['db'];
$root=new PDO('mysql:host='.$db['host'].';charset=utf8mb4',$db['uname'],$db['pass']);
$sites=['joomla5','joomla6'];
if ($action==='create') {
    if (is_file('site.json')) exit(1);
    $id='jd'.bin2hex(random_bytes(6));
    $pw='Mx4'.bin2hex(random_bytes(14));
    $host=$db['host'];
    if (!file_put_contents('site.json',json_encode(compact('id','pw','host'),JSON_THROW_ON_ERROR))) exit(1);
    $root->exec("CREATE USER '$id'@'localhost' IDENTIFIED BY '$pw'");
    foreach ($sites as $label) {
        $root->exec("CREATE DATABASE {$id}_$label CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $root->exec("GRANT ALL ON `{$id}\\_$label`.* TO '$id'@'localhost'");
    }
    exit;
}
$c=json_decode(file_get_contents('site.json'),false,16,JSON_THROW_ON_ERROR);
$id=$c->id;
if ($c->host!==$db['host'] || !preg_match('/^jd[a-f0-9]{12}$/D',$id)) exit(1);
foreach ($sites as $label) {
    $q="SELECT COUNT(*) FROM information_schema.tables WHERE TABLE_SCHEMA='{$id}_$label' AND TABLE_NAME='jd_content'";
    if (!$root->query($q)->fetchColumn()) exit(2);
}
foreach ($sites as $label) $root->exec("DROP DATABASE {$id}_$label");
$root->exec("DROP USER '$id'@'localhost'");
unlink('site.json');
