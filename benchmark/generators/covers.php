<?php
// Synthetic destination-only test. Use the existing JPEG set, without a CMS installation.
if (PHP_SAPI !== 'cli') exit;
$base = dirname(__DIR__);
$home = 'https://media.example.org';
$file = "$base/runtime/packages/covers.slaed";
if (file_exists($file)) throw new RuntimeException('Use a clean output directory');
$out = fopen($file.'.part', 'xb');
if (!$out) throw new RuntimeException('Cannot start a new package');
$chain = str_repeat('0',64);
$count = 0;
$write = static function (array $row) use ($out): string {
    $line = json_encode($row, JSON_THROW_ON_ERROR)."\n";
    if (fwrite($out,$line) !== strlen($line)) throw new RuntimeException('Write failed');
    return $line;
};
$row = static function (string $kind,int $id,array $data) use ($write,&$chain,&$count): void {
    $chain = hash('sha256',$chain.$write([$kind,$id,['id'=>$id]+$data]));
    ++$count;
};
$row('start',1,['format'=>'SLAED-MIGRATION-1','source'=>'wordpress','home'=>$home,'excluded'=>0]);
for ($i=1; $i<=10000; $i++) {
    $row('post',$i,[
        'title'=>'Photo '.$i,'type'=>'post','url'=>"$home/story/$i",'slug'=>'photo-'.$i,'intro'=>'',
        'body'=>$i%2 ? "<img src='$home/img/$i.jpg' alt='View'>" : '',
        'author'=>0,'stamp'=>'1965-09-10 12:00:00','modified'=>'2024-01-01 11:00:00',
        'cover'=>$i%2 ? 0 : $i,'cats'=>[],'tags'=>[],'discussion'=>'closed','sticky'=>false,'parent'=>0
    ]);
}
for ($i=1; $i<=10000; $i++) {
    $jpg = file_get_contents(sprintf('%s/runtime/media/%05d.jpg',$base,$i));
    if (!$jpg) throw new RuntimeException("Missing image $i");
    $row('photo',$i,['size'=>strlen($jpg),'url'=>"$home/img/$i.jpg",'hash'=>hash('sha256',$jpg)]);
    if (fwrite($out,$jpg) !== strlen($jpg)) throw new RuntimeException("Image $i write failed");
}
$write(['end',$count,$chain]);
if (!fclose($out) || !rename($file.'.part',$file)) throw new RuntimeException('Package not saved');
echo "Built 10,000 posts and 10,000 images\n";
