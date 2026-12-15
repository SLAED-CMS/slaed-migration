<?php
namespace SlaedMove;

function drupalOpen($loader): array {
    $request = \Symfony\Component\HttpFoundation\Request::createFromGlobals();
    $kernel = \Drupal\Core\DrupalKernel::createFromRequest($request,$loader,'prod');
    $kernel->boot();
    $container = $kernel->getContainer();
    $kernel->preHandle($request);
    $session = $container->get('session');
    $session->start();
    $request->setSession($session);

    $user = $container->get('user.authentication.cookie')->authenticate($request);
    if (!$user || !$user->isAuthenticated() || !$user->hasPermission('administer users')
        || !$user->hasPermission('administer nodes') || !$user->hasPermission('administer site configuration')) {
        fail(tr('loginDrupal'),403);
    }
    $container->get('current_user')->setAccount($user);
    $token = $container->get('csrf_token')->get('slaed-migration');
    $session->save();
    if (!in_array((int)\Drupal::VERSION,[10,11],true)) fail(tr('sourceVersion'));
    $folder = trim(\Drupal\Core\StreamWrapper\PublicStream::basePath(),'/');
    return ['version'=>\Drupal::VERSION,'home'=>$request->getSchemeAndHttpHost().$request->getBasePath(),
        'key'=>$token.'|'.$user->id(),'folder'=>$folder,'media'=>__DIR__.'/'.$folder,
        'guest'=>new \Drupal\Core\Session\AnonymousUserSession(),'kernel'=>$kernel];
}

function drupalArticleVisible($node): bool {
    global $sourceInfo;
    return $node && in_array($node->bundle(),['article','page'],true) && $node->isPublished()
        && $node->access('view',$sourceInfo['guest']) && $node->hasField('body')
        && $node->get('body')->access('view',$sourceInfo['guest']);
}

function drupalBatch(string $mode,int $last,int &$total): array {
    // Reuse the kernel for small text-only chunks, retaining the normal media batch size.
    $started=microtime(true);
    $rows=[];
    for ($i=0;$i<4;++$i) {
        [$part,$last,$more]=drupalChunk($mode,$last);
        $rows=array_merge($rows,$part);
        if (!$more || memory_get_peak_usage(true)>=25165824 || microtime(true)-$started>=1.5) break;
        if ($part && $part[count($part)-1][0]==='photo') break;
    }
    return [$rows,$last,$more];
}

// Prime Drupal's request cache only for fields visible to the guest. The usual entity
// methods below still resolve translations, file URIs, labels and access decisions.
function drupalNodeFields(array $nodes,$manager,$guest): array {
    $visible=$refs=[];
    foreach ($nodes as $id=>$node) {
        if (!drupalArticleVisible($node)) continue;
        $visible[$id]=[];
        foreach ($node->getFieldDefinitions() as $name=>$def) {
            $type=$def->getType();
            if (!in_array($type,['comment','image','entity_reference'],true)) continue;
            $field=$node->get($name);
            if ($field->isEmpty() || !$field->access('view',$guest)) continue;
            $visible[$id][$name]=$def;
            if ($type==='comment') continue;
            $target=$type==='image'?'file':$def->getSetting('target_type');
            if ($target!=='taxonomy_term' && $type!=='image') continue;
            foreach ($field as $ref) if ($ref->target_id) $refs[$target][$ref->target_id]=true;
        }
    }
    foreach ($refs as $target=>$ids) $manager->getStorage($target)->loadMultiple(array_keys($ids));
    return $visible;
}

function drupalChunk(string $mode,int $last): array {
    global $sourceInfo;
    $home=$sourceInfo['home'];
    $guest=$sourceInfo['guest'];
    $manager=\Drupal::entityTypeManager();
    if ($mode==='start') {
        $base=$manager->getStorage('node')->getQuery()->accessCheck(false);
        $excluded=(int)(clone $base)->count()->execute() - (int)$base->condition('status',1)->condition('type',['article','page'],'IN')->count()->execute();
        return records($mode,[manifest($excluded)],0,false);
    }
    $type=['post'=>'node','user'=>'user','cat'=>'taxonomy_term','tag'=>'taxonomy_term','comment'=>'comment'][$mode];
    if (!$manager->hasDefinition($type)) return records($mode,[],0,false);
    $store=$manager->getStorage($type);
    $key=$manager->getDefinition($type)->getKey('id');
    $limit=$mode==='post'?12:40;
    $query=$store->getQuery()->accessCheck(false)->condition($key,$last,'>')->sort($key)->range(0,$limit);
    if ($type==='node') $query->condition('type',['article','page'],'IN')->condition('status',1);
    if ($type==='user') $query->condition('status',1);
    if ($type==='taxonomy_term') $query->condition('vid','tags',$mode==='tag'?'=':'<>')->condition('status',1);
    if ($type==='comment') $query->condition('entity_type','node');
    $ids=array_values($query->execute());
    $out=$photos=[];
    $entities=$store->loadMultiple($ids);
    if ($type==='node') $fields=drupalNodeFields($entities,$manager,$guest);
    if ($type==='comment' && $entities) {
        $nodes=$owners=[];
        foreach ($entities as $comment) {
            if ($id=$comment->getCommentedEntityId()) $nodes[$id]=true;
            if ($uid=$comment->getOwnerId()) $owners[$uid]=true;
        }
        if ($nodes) $manager->getStorage('node')->loadMultiple(array_keys($nodes));
        if ($owners) $manager->getStorage('user')->loadMultiple(array_keys($owners));
    }
    foreach ($ids as $id) {
        $last=(int)$id;
        $entity=$entities[$id]??null;
        if (!$entity) continue;
        $item=['id'=>$last];
        if ($type==='user') {
            $item+=['login'=>$entity->getAccountName(),'email'=>(string)$entity->getEmail(),'stamp'=>stamp($entity->getCreatedTime())];
        } elseif ($type==='taxonomy_term') {
            if (!$entity->access('view',$guest)) continue;
            $item+=['title'=>$entity->label(),'intro'=>'','parent'=>(int)$entity->get('parent')->target_id,
                'url'=>$home.'/taxonomy/term/'.$id,'slug'=>$entity->label()];
        } elseif ($type==='node') {
            if (!isset($fields[$id])) continue;
            $alias=\Drupal::service('path_alias.manager')->getAliasByPath('/node/'.$id,$entity->language()->getId());
            $item+=['title'=>$entity->label(),'slug'=>basename($alias),'type'=>$entity->bundle()==='page'?'page':'post',
                'url'=>$home.$alias,'author'=>(int)$entity->getOwnerId(),'intro'=>(string)$entity->body->summary,
                'body'=>(string)$entity->body->value,'sticky'=>$entity->isSticky(),'stamp'=>stamp($entity->getCreatedTime()),
                'modified'=>stamp($entity->getChangedTime()),'cats'=>[],'tags'=>[]];
            $image='';
            foreach ($fields[$id] as $name=>$def) {
                $field=$entity->get($name);
                if ($def->getType()==='comment') $item['discussion']=((int)$field->status===2)?'open':'closed';
                if ($def->getType()==='entity_reference' && $def->getSetting('target_type')==='taxonomy_term') {
                    foreach ($field->referencedEntities() as $term) {
                        if ($term->isPublished() && $term->access('view',$guest))
                            $item[$term->bundle()==='tags'?'tags':'cats'][]=(int)$term->id();
                    }
                }
                if ($def->getType()==='image') {
                    foreach ($field->referencedEntities() as $file) {
                        $uri=$file->getFileUri();
                        if (strpos($uri,'public://')!==0) continue;
                        $url=$home.'/'.$sourceInfo['folder'].'/'.substr($uri,9);
                        if (!$image) $image=$url;
                        else $item['body'].='<p><img src="'.htmlspecialchars($url,ENT_QUOTES,'UTF-8').'"></p>';
                    }
                }
            }
            $item=article($item,$image,$photos);
        } else {
            $node=$entity->getCommentedEntity();
            if (!drupalArticleVisible($node) || !$entity->hasField('comment_body')) continue;
            if ($entity->isPublished() && (!$entity->access('view',$guest) || !$entity->get('comment_body')->access('view',$guest))) continue;
            $item+=['post'=>(int)$node->id(),'author'=>(int)$entity->getOwnerId(),'parent'=>(int)$entity->pid->target_id,
                'guest'=>(string)$entity->getAuthorName(),'body'=>(string)$entity->comment_body->value,
                'approved'=>(int)$entity->isPublished(),'stamp'=>stamp($entity->getCreatedTime())];
        }
        $out[]=$item;
    }
    return records($mode,$out,$last,count($ids)===$limit,$photos);
}
