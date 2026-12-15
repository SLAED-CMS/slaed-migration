<?php
if (PHP_SAPI !== 'cli') exit;
chdir(dirname(__DIR__,2).'/runtime/jd');
$creds=json_decode(file_get_contents('site.json'));
$results=[];
foreach(['joomla5','joomla6'] as $site) {
    $db=new PDO("mysql:host=".$creds->host.";dbname=".$creds->id."_$site;charset=utf8mb4",$creds->id,$creds->pw);
    $mysql=$db->getAttribute(PDO::ATTR_SERVER_VERSION);
    $hint=str_contains($mysql,'MariaDB')?'SQL_NO_CACHE':'';
    foreach([0,9996,12500,30000,49992,50000] as $last) {
        $baseline=null;
        foreach(['original','ordered'] as $version) {
            $join=$version==='original'?'JOIN':'FORCE INDEX (PRIMARY) STRAIGHT_JOIN';
            $query="SELECT $hint p.id,p.title,p.alias slug,p.created_by author,p.catid,p.introtext intro,p.fulltext body,p.created stamp,
            p.modified,p.featured sticky,p.images FROM jd_content p $join jd_categories c ON c.id=p.catid
            WHERE c.extension='com_content' AND c.published=1 AND c.access IN (1,5)
            AND NOT EXISTS (SELECT 1 FROM jd_categories a WHERE a.lft<c.lft AND a.rgt>c.rgt
            AND a.extension='com_content' AND (a.published<>1 OR a.access NOT IN (1,5))) AND p.state=1 AND p.access IN (1,5)
            AND (p.publish_up IS NULL OR p.publish_up<=UTC_TIMESTAMP()) AND (p.publish_down IS NULL OR p.publish_down>UTC_TIMESTAMP())
            AND p.id>$last ORDER BY 1 LIMIT 12";
            $plan=$db->query("EXPLAIN $query")->fetchAll(PDO::FETCH_ASSOC);
            foreach($plan as &$step)if($step['ref'])$step['ref']=str_replace($creds->id,'lab',$step['ref']);
            unset($step);
            $start=microtime(true);
            $rows=$db->query($query)->fetchAll(PDO::FETCH_ASSOC);
            $read=microtime(true);
            $map=[];
            if ($version==='ordered' && $rows) {
                $ids=implode(',',array_column($rows,'id'));
                $types=$db->query("SELECT $hint type_id FROM jd_content_types WHERE type_alias='com_content.article'")->fetchAll(PDO::FETCH_COLUMN);
                $filter=$types?' AND type_id IN (0,'.implode(',',$types).')':'';
                $sql="SELECT $hint content_item_id,tag_id FROM jd_contentitem_tag_map
                    WHERE type_alias='com_content.article' AND content_item_id IN ($ids)$filter";
                foreach($db->query($sql) as $row)$map[$row['content_item_id']][]=$row['tag_id'];
            }
            foreach($rows as &$row) {
                $id=$row['id'];
                $row['tags']=$version==='original'?$db->query("SELECT $hint tag_id FROM jd_contentitem_tag_map
                    WHERE type_alias='com_content.article' AND content_item_id=$id")->fetchAll(PDO::FETCH_COLUMN):($map[$id]??[]);
            }
            unset($row);
            $stop=microtime(true);
            if($version==='original')$baseline=$rows;
            if($rows!==$baseline)throw new RuntimeException("Mismatch $site $last");
            $results[$site][$last][$version]=['count'=>count($rows),'postsMs'=>round(1000*($read-$start),2),
                'tagsMs'=>round(1000*($stop-$read),2),'sha256'=>hash('sha256',serialize($rows)),'plan'=>$plan];
            echo "$site $last $version ".round(1000*($stop-$start),2)." ms\n";
        }
    }
}
file_put_contents('../../reports/jd-plan.json',json_encode($results,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)."\n");
