<?php
// Independent streaming integrity check. No CMS, database or credentials needed.
if (PHP_SAPI!=='cli') exit;
if (empty($argv[1]) || !is_file($argv[1])) {
    fwrite(STDERR,"Usage: php tests/package.php <file.slaed|file.wp2sl>\n");
    exit(2);
}
$stream=fopen($argv[1],'rb');
$counts=[];
$hash=str_repeat('0',64);
$count=0;
$bytes=0;
while (($line=fgets($stream,16777217))!==false) {
    $record=json_decode($line,true,32,JSON_THROW_ON_ERROR);
    if (!is_array($record) || count($record)!==3 || !is_int($record[1]) || $record[1]<=0 || substr($line,-1)!=="\n") {
        throw new RuntimeException("Invalid record at $count");
    }
    [$kind,$id,$item]=$record;
    if ($kind==='end') {
        if (!$count || $count!==$id || $hash!==$item || fgetc($stream)!==false) throw new RuntimeException('Incorrect footer');
        echo json_encode(['source'=>$source,'records'=>$counts,'mediaBytes'=>$bytes],JSON_PRETTY_PRINT),"\n";
        exit(0);
    }
    if (!is_array($item) || (int)($item['id']??0)!==$id) throw new RuntimeException('Invalid ID');
    if ($count===0) {
        if ($kind!=='start' || !in_array($item['format']??'',['SLAED-MIGRATION-1','SLAED-WP-1'],true)) throw new RuntimeException('Unknown format');
        $source=$item['format']==='SLAED-WP-1'?'wordpress':($item['source']??'');
        if (!in_array($source,['wordpress','joomla','drupal','dle','bitrix','typo3','modx','october','instant','evo','tilda','wix','ucoz','wxr','squarespace'],true)) throw new RuntimeException('Unknown source');
    } elseif (!in_array($kind,['post','photo','user','cat','tag','comment'],true)) throw new RuntimeException('Unexpected record');
    $hash=hash('sha256',$hash.$line);
    ++$count;
    if ($kind==='photo') {
        $size=$item['size']??null;
        if (!is_int($size) || $size<0) throw new RuntimeException('Invalid media size');
        if ($size) {
            $ctx=hash_init('sha256');
            if (hash_update_stream($ctx,$stream,$size)!==$size || hash_final($ctx)!==$item['hash']) throw new RuntimeException("Corrupted image $id");
            $bytes+=$size;
        }
    }
    if ($kind==='post' && ($item['type']??'')==='page') $kind='page';
    $counts[$kind]=($counts[$kind]??0)+1;
}
throw new RuntimeException('Incomplete export');