<?php
require __DIR__.'/db.php';
if($cms!=='october'||$action!=='migrate')exit(1);
require $dir.'/lib/vendor/autoload.php';
$blog=getenv('RAINLAB_BLOG')?:$dir.'/blog-plugin';
$cfg=['driver'=>'mysql','host'=>$host,'database'=>$name,'username'=>$name,'password'=>$pass,'charset'=>'utf8mb4','collation'=>'utf8mb4_unicode_ci'];
$capsule=new Illuminate\Database\Capsule\Manager;
$capsule->addConnection($cfg);
$capsule->setAsGlobal();
class_alias(Illuminate\Database\Schema\Blueprint::class,'October\Rain\Database\Schema\Blueprint');
class_alias(Illuminate\Database\Migrations\Migration::class,'October\Rain\Database\Updates\Migration');
class Schema {
 public static function create($name,$callback){ Illuminate\Database\Capsule\Manager::schema()->create($name,$callback); }
}
$files=[
 '000001_create_posts.php'=>'192274613258c1526a94586eb407f7913ce8c35ecbfc0859d901f982a4b586a9',
 '000002_create_categories.php'=>'dd5abf5f12f68e45b1d3a3b4e318b23d89cb1b040a0b455fa2b007f1b26735bd',
 '000003_create_posts_categories.php'=>'eb62836665741cd6c7bcaa2130828626202893b5e6bb9e8d403ea83637b1584c',
];
foreach($files as $script=>$digest){
 $file=$blog.'/updates/'.$script;
 if(!is_file($file)||hash_file('sha256',$file)!==$digest)throw new RuntimeException("Unexpected migration $script");
 $migration=require $file;
 $migration->up();
 echo basename($file),' ',hash_file('sha256',$file),PHP_EOL;
}
foreach(['/modules/cms','/storage/app/media'] as $d)if(!is_dir($root.$d))mkdir($root.$d,0777,true);
file_put_contents($root.'/index.php',"<?php http_response_code(404);");
file_put_contents($root.'/modules/cms/ServiceProvider.php',"<?php // Standalone RainLab Blog test marker only.");
file_put_contents($root.'/.env',"DB_HOST=$host\nDB_DATABASE=$name\nDB_USERNAME=$name\nDB_PASSWORD=$pass\n");
