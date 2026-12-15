<?php
// Verify generated fixture semantics independently of the transport checks in tests/package.php.
if(PHP_SAPI!=='cli')exit;
$cms=$argv[1]??'';
if(!in_array($cms,['wordpress','dle'],true))exit(2);
$wp=$cms==='wordpress';
chdir(dirname(__DIR__,2).'/runtime/wd');
$file=$cms.'.partial';
if(!is_file($file))$file='../packages/'.$cms.'.slaed';
$stream=fopen($file,'rb');
if(!$stream)throw new RuntimeException('Package missing');
$hashes=[];
foreach(glob('../media/manifest-*.json') as $path){
    $hashes+=json_decode(file_get_contents($path),true,4,JSON_THROW_ON_ERROR)['hashes'];
}
if(count($hashes)!==10000)throw new RuntimeException('Expected 10000 distinct original photos');
$checks=['news'=>0,'pages'=>0,'replies'=>0,'pending'=>0,'comments'=>0,'images'=>0,'authors'=>0,'cats'=>0,'tags'=>0];
function verify($ok,$msg){
    if(!$ok)throw new RuntimeException($msg.' at #'.($GLOBALS['id']??'-'));
}
while(($line=fgets($stream,16777217))!==false){
    [$kind,$id,$item]=json_decode($line,true,32,JSON_THROW_ON_ERROR);
    verify(!str_contains($line,'NEVER_EXPORT'),'Restricted data');
    if($kind==='start'){
        verify($item['source']===$cms&&$item['excluded']===5,'Visibility');
    }elseif($kind==='post'&&$item['type']==='post'){
        $n=++$checks['news'];
        verify($id===($wp?$n:2*$n)&&$item['slug']===($wp?'wp-':'dle-').$n,'Post ID');
        verify((int)$item['author']===($n-1)%4999+2,'Author');
        verify(array_map('intval',$item['cats'])===[($n-1)%500+1],'Category');
        verify(array_map('intval',$item['tags'])===[($n-1)%2000+($wp?501:1)],'Tag');
        verify(str_contains($item['body'],"Материал $n</p>")&&str_contains($item['intro'],'Zürich, Łódź, Львів, Paris.'),'Unicode');
        if($n<=10000){
            verify(str_contains($item['body'],sprintf('/%05d.jpg',$n)),'Inline image');
            if($wp)verify($item['cover']===60000+$n,'Featured image');
        }
    }elseif($kind==='post'){
        $n=++$checks['pages'];
        verify($item['type']==='page'&&$id===($wp?50000+$n:2*$n+1),'Page');
        if($wp&&$n>1)verify((int)$item['parent']===50001,'Page hierarchy');
    }elseif($kind==='comment'){
        $n=++$checks['comments'];
        verify($id===$n&&(int)$item['post']===(($n-1)%50000+1)*($wp?1:2),'Comment');
        verify((int)$item['author']===($n-1)%4999+2,'Comment author');
        verify((int)$item['parent']===max(0,$n-50000),'Thread');
        verify((int)$item['approved']===(int)($n<=95000),'Moderation');
        if($item['parent'])++$checks['replies'];
        if(!$item['approved'])++$checks['pending'];
    }elseif($kind==='photo'){
        $n=++$checks['images'];
        verify(($hashes[$item['hash']]??0)===$n,'Image source manifest');
        unset($hashes[$item['hash']]);
        verify(fseek($stream,$item['size'],SEEK_CUR)===0,'Image length');
    }elseif($kind==='cat'){
        $n=++$checks['cats'];
        verify($id===$n&&(int)$item['parent']===($n<=10?0:($n-1)%10+1),'Category tree');
    }elseif($kind==='tag'){
        $n=++$checks['tags'];
        verify($id===$n+($wp?500:0),'Tag ID');
    }elseif($kind==='user'){
        $n=++$checks['authors'];
        verify($id===$n&&($n===1||$item['login']==='user'.$n),'Author ID');
    }elseif($kind==='end'){
        verify(!$hashes&&$checks===['news'=>50000,'pages'=>1000,'replies'=>50000,'pending'=>5000,'comments'=>100000,'images'=>10000,'authors'=>5000,'cats'=>500,'tags'=>2000],'Final counts');
        $result=json_encode($checks,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT)."\n";
        file_put_contents('../../reports/wd-'.$cms.'-audit.json',$result);
        echo $result;
        exit(0);
    }
}
throw new RuntimeException('Package incomplete');
