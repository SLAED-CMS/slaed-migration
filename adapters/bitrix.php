<?php
namespace SlaedMove;

function bitrixBatch(string $mode,int $last,int &$total): array {
    global $sourceInfo;
    $ids=implode(',',array_map('intval',$sourceInfo['pick']));
    $public="e.IBLOCK_ID IN ($ids) AND e.ACTIVE='Y' AND e.WF_STATUS_ID=1 AND e.WF_PARENT_ELEMENT_ID IS NULL
        AND (e.ACTIVE_FROM IS NULL OR e.ACTIVE_FROM<=NOW()) AND (e.ACTIVE_TO IS NULL OR e.ACTIVE_TO>NOW())
        AND (e.IBLOCK_SECTION_ID IS NULL OR EXISTS (SELECT 1 FROM b_iblock_section s WHERE s.ID=e.IBLOCK_SECTION_ID
        AND s.IBLOCK_ID=e.IBLOCK_ID AND s.GLOBAL_ACTIVE='Y' AND s.ACTIVE='Y'))";
    $queries=[
        'excluded'=>"SELECT COUNT(*)-(SELECT COUNT(*) FROM b_iblock_element e WHERE $public) n
            FROM b_iblock_element WHERE IBLOCK_ID IN ($ids)",
        'user'=>"SELECT ID id,LOGIN login,EMAIL email,UNIX_TIMESTAMP(DATE_REGISTER) stamp FROM b_user
            WHERE ACTIVE='Y' AND BLOCKED='N' AND ID>$last",
        'cat'=>"SELECT ID id,NAME title,CODE slug,IBLOCK_SECTION_ID parent FROM b_iblock_section
            WHERE IBLOCK_ID IN ($ids) AND ACTIVE='Y' AND GLOBAL_ACTIVE='Y' AND ID>$last",
        // Read elements in cursor order first. Starting with each selected block
        // can force a full sort of all remaining elements on every request.
        'post'=>"SELECT e.ID id,e.NAME title,e.CODE slug,e.CREATED_BY author,e.IBLOCK_SECTION_ID section_id,
            UNIX_TIMESTAMP(COALESCE(e.ACTIVE_FROM,e.DATE_CREATE)) stamp,UNIX_TIMESTAMP(e.TIMESTAMP_X) modified,
            e.PREVIEW_TEXT intro,e.PREVIEW_TEXT_TYPE it,e.DETAIL_TEXT body,e.DETAIL_TEXT_TYPE bt,
            CONCAT('/upload/',f.SUBDIR,'/',f.FILE_NAME) image,i.DETAIL_PAGE_URL pattern,i.CODE block_code,e.IBLOCK_ID block_id
            FROM b_iblock_element e STRAIGHT_JOIN b_iblock i ON i.ID=e.IBLOCK_ID
            LEFT JOIN b_file f ON f.ID=COALESCE(NULLIF(e.DETAIL_PICTURE,0),e.PREVIEW_PICTURE)
            WHERE $public AND e.ID>$last"
    ];
    return sourceBatch($mode,$last,$queries,static function($r,$kind) use ($sourceInfo) {
        if ($kind==='cat') return $r;
        $r['intro']=textOrHtml($r['intro'],$r['it']);
        $r['body']=textOrHtml($r['body'],$r['bt']);
        $r['cats']=array_map('intval',array_column(sourceQuery("SELECT x.IBLOCK_SECTION_ID id FROM b_iblock_section_element x
            JOIN b_iblock_section s ON s.ID=x.IBLOCK_SECTION_ID AND s.IBLOCK_ID=? AND s.GLOBAL_ACTIVE='Y'
            WHERE x.IBLOCK_ELEMENT_ID=? AND x.ADDITIONAL_PROPERTY_ID IS NULL ORDER BY x.IBLOCK_SECTION_ID",[$r['block_id'],$r['id']]),'id'));
        if ($r['section_id']) $r['cats']=array_values(array_unique(array_merge([(int)$r['section_id']],$r['cats'])));
        $path=strtr((string)$r['pattern'],['#SITE_DIR#'=>'/','#ELEMENT_ID#'=>$r['id'],'#ID#'=>$r['id'],
            '#CODE#'=>$r['slug'],'#ELEMENT_CODE#'=>$r['slug'],'#IBLOCK_ID#'=>$r['block_id'],'#IBLOCK_CODE#'=>$r['block_code'],
            '#SECTION_ID#'=>$r['section_id']]);
        if ($path!=='' && strpos($path,'#')===false && substr($path,0,1)==='/') $r['url']=$sourceInfo['home'].$path;
        unset($r['it'],$r['bt'],$r['section_id'],$r['block_id'],$r['block_code'],$r['pattern']);
        return $r;
    });
}
