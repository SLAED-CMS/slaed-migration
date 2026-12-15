<?php
if(PHP_SAPI!=='cli')exit;
$pdo->sqliteCreateCollation('NOCASE_UTF8',fn($a,$b)=>strcmp(mb_strtolower($a),mb_strtolower($b)));
$ts=1755848700;
$uuid=fn($kind,$id)=>sprintf('edc13%03d-aaaa-4231-8c37-%012d',$kind,$id);
$term=fn($i)=>$i<=$cats?'section':'tags';
$nt=fn($i)=>$i<=$n?'article':'page';
$nodes=$n+$pages+1;
foreach(['cache_entity','comment__comment_body','comment_field_data','comment','node__comment','node_revision__comment','node__field_tags','node_revision__field_tags','node__body','node_revision__body','node_field_data','node_field_revision','node_revision','node','taxonomy_term__parent','taxonomy_term_revision__parent','taxonomy_term_field_data','taxonomy_term_field_revision','taxonomy_term_revision','taxonomy_term_data'] as $table)$pdo->exec("DELETE FROM $table");
foreach(['users','users_field_data'] as $table)$pdo->exec("DELETE FROM $table WHERE uid>1");
batch('users','uid,uuid,langcode',$users,fn($i)=>[$i+1,$uuid(1,$i),'en']);
batch('users_field_data','uid,langcode,preferred_langcode,name,mail,status,created,changed,access,default_langcode',$users,fn($i)=>[$i+1,'en','en',$prefix."author$i",$prefix."user$i@example.org",(int)($i<$users),$ts,$ts,0,1]);
batch('taxonomy_term_data','tid,revision_id,vid,uuid,langcode',$cats+$tags,fn($i)=>[$i,$i,$term($i),$uuid(2,$i),'en']);
batch('taxonomy_term_revision','tid,revision_id,langcode,revision_user,revision_created,revision_default',$cats+$tags,fn($i)=>[$i,$i,'en',1,$ts,1]);
batch('taxonomy_term_field_data','tid,revision_id,vid,langcode,status,name,weight,changed,default_langcode',$cats+$tags,fn($i)=>[$i,$i,$term($i),'en',1,$term($i)." $i",0,$ts,1]);
$pdo->exec('INSERT INTO taxonomy_term_field_revision (tid,revision_id,langcode,status,name,changed,default_langcode) SELECT tid,revision_id,langcode,status,name,changed,default_langcode FROM taxonomy_term_field_data');
batch('taxonomy_term__parent','bundle,deleted,entity_id,revision_id,langcode,delta,parent_target_id',$cats+$tags,fn($i)=>[$term($i),0,$i,$i,'en',0,0]);
batch('node','nid,vid,type,uuid,langcode',$nodes,fn($i)=>[$i,$i,$nt($i),$uuid(3,$i),'en']);
batch('node_field_data','nid,vid,type,langcode,status,uid,title,created,changed,promote,sticky,default_langcode',$nodes,fn($i)=>[$i,$i,$nt($i),'en',(int)($i<$nodes),1+($i%$users),$i===$nodes?'NEVER_EXPORT':"Публикация $i",$ts,$ts,1,0,1]);
$pdo->exec('INSERT INTO node_field_revision (nid,vid,langcode,status,uid,title,created,changed,promote,sticky,default_langcode) SELECT nid,vid,langcode,status,uid,title,created,changed,promote,sticky,default_langcode FROM node_field_data');
batch('node_revision','nid,vid,langcode,revision_uid,revision_timestamp,revision_default',$nodes,fn($i)=>[$i,$i,'en',1,$ts,1]);
batch('node__body','bundle,deleted,entity_id,revision_id,langcode,delta,body_value,body_summary,body_format',$nodes,fn($i)=>[$nt($i),0,$i,$i,'en',0,"<p>Контроль $prefix$i · Łódź • Français</p><p><a href=\"/node/1\">First</a></p>".($i<=$media?'<img src="/sites/default/files/jd/'.photo($i).'">':''),"Анонс $i",'full_html']);
batch('node__field_tags','bundle,deleted,entity_id,revision_id,langcode,delta,field_tags_target_id',$n,fn($i)=>['article',0,$i,$i,'en',0,1+($i-1)%$cats]);
batch('node__field_tags','bundle,deleted,entity_id,revision_id,langcode,delta,field_tags_target_id',$n,fn($i)=>['article',0,$i,$i,'en',1,$cats+1+($i-1)%$tags]);
batch('node__comment','bundle,deleted,entity_id,revision_id,langcode,delta,comment_status',$n,fn($i)=>['article',0,$i,$i,'en',0,2]);
foreach(['taxonomy_term__parent','node__body','node__field_tags','node__comment'] as $table){
 $rev=str_replace('__','_revision__',$table);
 $pdo->exec("INSERT INTO $rev SELECT * FROM $table");
}
batch('comment','cid,comment_type,uuid,langcode',2*$n,fn($i)=>[$i,'comment',$uuid(4,$i),'en']);
batch('comment_field_data','cid,comment_type,langcode,status,uid,pid,entity_id,subject,created,changed,thread,entity_type,field_name,default_langcode',2*$n,fn($i)=>[$i,'comment','en',(int)($i%10!==0),1+($i%$users),$i%2?null:$i-1,intdiv($i+1,2),"Ответ $i",$ts,$ts,$i%2?'01/':'01.01/','node','comment',1]);
batch('comment__comment_body','bundle,deleted,entity_id,revision_id,langcode,delta,comment_body_value,comment_body_format',2*$n,fn($i)=>['comment',0,$i,$i,'en',0,"<p>Тест $i</p>",'basic_html']);
