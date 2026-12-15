<?php
namespace SlaedMove;

function joomlaOpen(): array {
    $container = \Joomla\CMS\Factory::getContainer();
    foreach (['session.web','session','JSession',\Joomla\CMS\Session\Session::class,
        \Joomla\Session\Session::class,\Joomla\Session\SessionInterface::class] as $alias) {
        $container->alias($alias,'session.web.administrator');
    }
    $app = $container->get(\Joomla\CMS\Application\AdministratorApplication::class);
    \Joomla\CMS\Factory::$application = $app;
    $session = $app->getSession();
    $user = $session->get('user');
    if (!$user || $user->guest || !$user->id) fail(tr('loginJoomla'),403);
    $active = $container->get(\Joomla\CMS\User\UserFactoryInterface::class)->loadUserById((int)$user->id);
    if (!$active->id || $active->block || !$active->authorise('core.admin')) fail(tr('loginJoomla'),403);
    $app->loadIdentity($active);
    $db = $container->get(\Joomla\Database\DatabaseInterface::class);
    if ($db->getServerType() !== 'mysql') fail(tr('sourceVersion'),422);
    $version = (new \Joomla\CMS\Version())->getShortVersion();
    if (!in_array((int)$version,[5,6],true)) fail(tr('sourceVersion'),422);
    $levels = array_map('intval',\Joomla\CMS\Access\Access::getAuthorisedViewLevels(0));
    if (!$levels) fail(tr('read'));
    return ['version'=>$version,'home'=>siteRoot(),'db'=>$db,'levels'=>implode(',',$levels),
        'folder'=>'images','media'=>__DIR__.'/images','key'=>$session->getToken().'|'.$active->id];
}

function joomlaRows(string $query): array {
    global $sourceInfo;
    return $sourceInfo['db']->setQuery($query)->loadAssocList();
}

function joomlaBatch(string $mode,int $last,int &$total): array {
    global $sourceInfo;
    $home = $sourceInfo['home'];
    $levels = $sourceInfo['levels'];
    $time = "'".gmdate('Y-m-d H:i:s')."'";
    $cats = "c.extension='com_content' AND c.published=1 AND c.access IN ($levels)
        AND NOT EXISTS (SELECT 1 FROM #__categories a WHERE a.lft<c.lft AND a.rgt>c.rgt
        AND a.extension='com_content' AND (a.published<>1 OR a.access NOT IN ($levels)))";
    // Read one primary-key range per cursor. A category-first plan sorts all remaining articles.
    $join = $mode==='post' ? 'FORCE INDEX (PRIMARY) STRAIGHT_JOIN' : 'JOIN';
    $posts = "FROM #__content p $join #__categories c ON c.id=p.catid WHERE $cats AND p.state=1 AND p.access IN ($levels)
        AND (p.publish_up IS NULL OR p.publish_up<=$time) AND (p.publish_down IS NULL OR p.publish_down>$time)";
    $tags = "t.id>1 AND t.published=1 AND t.access IN ($levels) AND NOT EXISTS
        (SELECT 1 FROM #__tags a WHERE a.id>1 AND a.lft<t.lft AND a.rgt>t.rgt AND (a.published<>1 OR a.access NOT IN ($levels)))";
    if ($mode==='start') {
        $n = joomlaRows("SELECT (SELECT COUNT(*) FROM #__content WHERE state<>-2)-(SELECT COUNT(*) $posts) excluded")[0];
        return records('start',[manifest((int)$n['excluded'])],0,false);
    }
    $queries = [
        'user'=>"SELECT id,username login,email,registerDate stamp FROM #__users WHERE block=0 AND id>$last",
        'cat'=>"SELECT c.id,c.title,c.alias slug,c.description intro,IF(c.parent_id=1,0,c.parent_id) parent FROM #__categories c WHERE $cats AND c.id>$last",
        'tag'=>"SELECT t.id,t.title,t.alias slug,t.description intro,0 parent FROM #__tags t WHERE $tags AND t.id>$last",
        'post'=>"SELECT p.id,p.title,p.alias slug,p.created_by author,p.catid,p.introtext intro,p.fulltext body,p.created stamp,
            p.modified,p.featured sticky,p.images $posts AND p.id>$last"
    ];
    if (!isset($queries[$mode])) return records($mode,[],0,false);
    $limit = $mode==='post'?12:40;
    $rows = joomlaRows($queries[$mode].' ORDER BY 1 LIMIT '.$limit);
    $out = $photos = $tagMap = [];
    if ($mode==='post' && $rows) {
        $ids = implode(',',array_map('intval',array_column($rows,'id')));
        // Joomla indexes the map by (type_id, content_item_id, tag_id). Resolve the local
        // article type and also accept legacy rows with type_id=0. Keep the alias check.
        $types = joomlaRows("SELECT type_id FROM #__content_types WHERE type_alias='com_content.article'");
        $filter = '';
        if ($types) {
            $typeIds = implode(',',array_map('intval',array_column($types,'type_id')));
            $filter = " AND type_id IN (0,$typeIds)";
        }
        $map = joomlaRows("SELECT content_item_id,tag_id FROM #__contentitem_tag_map
            WHERE type_alias='com_content.article' AND content_item_id IN ($ids)$filter");
        foreach ($map as $row) $tagMap[(int)$row['content_item_id']][] = (int)$row['tag_id'];
    }
    foreach ($rows as $item) {
        $id = $last = (int)$item['id'];
        if ($mode==='cat' || $mode==='tag') {
            $item['url'] = $home.'/index.php?option='.($mode==='cat'?'com_content&view=category':'com_tags&view=tag').'&id='.$id;
        } elseif ($mode==='post') {
            $item['url'] = $home.'/index.php?option=com_content&view=article&id='.$id;
            $item['cats'] = [(int)$item['catid']];
            $item['tags'] = $tagMap[$id]??[];
            $images = json_decode($item['images'],true);
            $cover = ($images['image_fulltext']??'') ?: ($images['image_intro']??'');
            unset($item['images'],$item['catid']);
            if ($item['body']==='') { $item['body']=$item['intro']; $item['intro']=''; }
            $item = article($item,$cover,$photos);
        }
        $out[] = $item;
    }
    return records($mode,$out,$last,count($rows)===$limit,$photos);
}
