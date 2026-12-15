<?php
// Run only after the complete package is closed and independently verified.
if(PHP_SAPI!=='cli'||!isset($pd,$request,$token))exit(1);
ensure((int)$pd->query("SELECT COUNT(*) FROM me_site_content")->fetchColumn()===51006,'fixture count');
ensure((int)$pd->query("SELECT COUNT(*) FROM me_document_groups")->fetchColumn()===0,'expected empty group map');
$pd->exec('INSERT INTO me_document_groups(document_group,document) VALUES(1,2)');
$group=(int)$pd->lastInsertId();
try{
    $params=['op'=>'export','token'=>$token,'profiles'=>'0','cursor'=>''];
    $ids=[];$denied=false;$excluded=0;
    for($i=0;$i<5;$i++){
        [$headers,$body]=$request(200,$params);
        ensure(preg_match('~^X-WM-Cursor: (.+)$~mi',$headers,$matches)===1,'privacy cursor');
        $params['cursor']=trim($matches[1]);
        if(!$i){
            $request(422,['profiles'=>'1']+$params);
            $denied=true;
        }
        foreach(explode("\n",trim($body)) as $line){
            if($line==='')continue;
            [$kind,$id,$item]=json_decode($line,true,32,JSON_THROW_ON_ERROR);
            if($kind==='start'){
                $excluded=$item['excluded'];
                continue;
            }
            ensure($kind==='post'&&$item['author']===0&&$item['type']==='page','profile leaked');
            $ids[]=$id;
        }
    }
    ensure($denied&&$excluded===7&&$ids===[1,3,4,5,6,7,8,9,10,11],'restriction mismatch');
    $result=['site'=>$cms,'mode'=>'privacy','build'=>hash_file('sha256',"$site/migrate.php"),
        'requests'=>5,'changedProfileOptionStatus'=>422,'profiles'=>false,'userRecords'=>0,
        'authorIdsZero'=>true,'excluded'=>$excluded,'restrictedDocument'=>2,'firstPageIds'=>$ids,'verified'=>true];
    ensure(file_put_contents("$base/reports/me-$cms-privacy.json",json_encode($result,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT)."\n")!==false,'privacy report');
    echo "$cms privacy verified\n";
}finally{
    $pd->exec("DELETE FROM me_document_groups WHERE id=$group AND document_group=1 AND document=2");
}
