// WordPress WXR and Squarespace's WordPress export. Read only direct children
// in the expected namespaces. Email, IPs, credentials and arbitrary metadata stay local.
const wpNamespace=/^https?:\/\/(?:www\.)?wordpress\.(?:org|com)\/export\/1\.[012]\/?$/i;
function wxrBatch(){
    return {authors:new Map(),terms:new Map(),media:new Map(),rows:[],home:'',count:0,ignored:0};
}
function readWxr(s,batch){
    const channel=xmlChannel(s),fields=n=>Array.from(n.children);
    const wp=(e,k)=>e.localName===k&&wpNamespace.test(e.namespaceURI||'');
    const bad=()=>{throw Error(L.badWxr)};
    function field(a,k,kind='wp',trim=true){
        const nodes=a.filter(e=>{
            if(e.localName!==k)return false;
            const ns=e.namespaceURI||'';
            if(kind==='wp')return wp(e,k);
            if(kind==='plain')return ns==='';
            if(kind==='dc')return /^https?:\/\/purl\.org\/dc\/elements\/1\.1\/?$/.test(ns);
            if(kind==='content')return /^https?:\/\/purl\.org\/rss\/1\.0\/modules\/content\/?$/.test(ns);
            return /^https?:\/\/(?:www\.)?wordpress\.(org|com)\/export\/1\.[012]\/excerpt\/?$/.test(ns);
        });
        if(nodes.length>1)bad();
        const value=nodes[0]?.textContent||'';
        return trim?value.trim():value;
    }
    const parts=fields(channel);
    if(!/^1\.[012]$/.test(field(parts,'wxr_version')))bad();
    const site=validAddress(field(parts,'base_blog_url')||field(parts,'link','plain')).replace(/\/+$/,'');
    if(!site||/[?#]/.test(site)||batch.home&&batch.home!==site)bad();
    batch.home=site;
    const validId=id=>/^[1-9]\d*$/.test(id)&&Number.isSafeInteger(Number(id))?Number(id):0;
    const publicName=name=>name.includes('@')||/[<>]|&#|&commat;/i.test(name)?'':name.slice(0,100);
    const bounded=()=>{if(++batch.count>50000)throw Error(L.externalLimit)};
    function when(a,key,fallback){
        const raw=field(a,key+'_gmt');
        const date=raw&&!raw.startsWith('0000-')?raw:(fallback||field(a,key));
        if(!date||date.startsWith('0000-'))return null;
        if(/^\d{4}-\d\d-\d\d/.test(date)&&Number(date.slice(0,4))<1970){
            const parsed=Date.parse(date.replace(' ','T').replace(/^(\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d)$/,'$1Z'));
            return Number.isFinite(parsed)?new Date(parsed).toISOString().slice(0,19).replace('T',' '):'';
        }
        return fileDate(date);
    }
    for(const node of parts){
        if(wp(node,'author')){
            const a=fields(node),login=field(a,'author_login');
            if(login)batch.authors.set(login,publicName(field(a,'author_display_name')));
        }else if(wp(node,'category')||wp(node,'tag')){
            const a=fields(node),cat=wp(node,'category');
            const slug=field(a,cat?'category_nicename':'tag_slug'),title=field(a,cat?'cat_name':'tag_name');
            if(slug&&title)batch.terms.set((cat?'cat:':'tag:')+slug,{slug,title,parent:cat?field(a,'category_parent'):'',id:validId(field(a,'term_id'))});
        }else if(node.localName==='item'&&!node.namespaceURI){
            bounded();
            const a=fields(node),rawId=field(a,'post_id'),status=field(a,'status'),type=field(a,'post_type');
            // Some exporters start at zero. Zero is reserved for absent parents in SLAED.
            const id=rawId==='0'?Number.MAX_SAFE_INTEGER:validId(rawId);
            const protectedPost=field(a,'post_password','wp',false)!=='';
            if(type==='attachment'){
                const link=validAddress(field(a,'attachment_url'),site+'/');
                if(id&&link&&!protectedPost&&['inherit','publish'].includes(status))batch.media.set(id,link);
                continue;
            }
            if(!['post','page'].includes(type))continue;
            const stamp=when(a,'post_date',field(a,'pubDate','plain'));
            if(status!=='publish'||protectedPost||stamp===''){batch.ignored++;continue}
            if(!id)bad();
            const creator=field(a,'creator','dc');
            const post={id,type,title:field(a,'title','plain'),slug:field(a,'post_name'),url:validAddress(field(a,'link','plain'),site+'/'),
                body:field(a,'encoded','content'),intro:field(a,'encoded','excerpt'),stamp:stamp||'',modified:when(a,'post_modified')||stamp||'',
                author:0,parent:type==='page'?validId(field(a,'post_parent')):0,discussion:field(a,'comment_status')==='open'?'open':'closed',
                sticky:field(a,'is_sticky')==='1',cats:[],tags:[],cover:0};
            const terms=[],comments=[];
            let thumbnail=0;
            for(const elem of a){
                if(!elem.namespaceURI&&elem.localName==='category'&&type==='post'){
                    const domain=elem.getAttribute('domain')||'category';
                    const kind=domain==='category'?'cat':['tag','post_tag'].includes(domain)?'tag':'';
                    const title=elem.textContent.trim(),slug=elem.getAttribute('nicename')||title;
                    if(kind&&title)terms.push({kind,title,slug});
                }else if(wp(elem,'postmeta')){
                    const m=fields(elem);
                    if(field(m,'meta_key')==='_thumbnail_id')thumbnail=validId(field(m,'meta_value'));
                }else if(wp(elem,'comment')){
                    bounded();
                    const m=fields(elem),cid=validId(field(m,'comment_id')),body=field(m,'comment_content');
                    const date=when(m,'comment_date');
                    if(!cid||!body||date===''||field(m,'comment_approved')!=='1'||!['','comment'].includes(field(m,'comment_type'))){
                        batch.ignored++;continue;
                    }
                    comments.push({id:cid,post:id,author:0,guest:publicName(field(m,'comment_author')),stamp:date||'',
                        approved:1,body,parent:validId(field(m,'comment_parent'))});
                }
            }
            batch.rows.push({post,creator,fallback:publicName(creator),terms,comments,thumbnail});
        }
    }
}
function normalizeWxr(batch,home){
    const posts=[],comments=[],groups={cat:new Map(),tag:new Map()},used={cat:new Set(),tag:new Set()};
    const postIds=new Set(),commentIds=new Set();
    function term(kind,slug,title,trail=new Set()){
        if(trail.has(slug)||trail.size>=64)throw Error(L.badWxr);
        if(groups[kind].has(slug))return groups[kind].get(slug).id;
        const meta=batch.terms.get(kind+':'+slug);
        let id=meta?.id||groups[kind].size+1;
        while(used[kind].has(id))id++;
        used[kind].add(id);
        const row={id,slug,title:meta?.title||title,intro:'',parent:0};
        groups[kind].set(slug,row);
        if(meta?.parent&&batch.terms.has('cat:'+meta.parent)){
            trail.add(slug);row.parent=term('cat',meta.parent,'',trail);
        }
        return id;
    }
    for(const {post,terms,comments:thread,creator,fallback,thumbnail} of batch.rows){
        if(postIds.has(post.id))throw Error(L.badWxr);
        postIds.add(post.id);
        const item={...post,byline:batch.authors.get(creator)??fallback};
        const cats=new Set(),tags=new Set();
        for(const t of terms)(t.kind==='cat'?cats:tags).add(term(t.kind,t.slug,t.title));
        item.cats=[...cats];item.tags=[...tags];
        const src=batch.media.get(thumbnail);
        if(src&&!item.body.includes(src)&&!item.intro.includes(src)){
            item.body+='<p><img src="'+src.replaceAll('&','&amp;').replaceAll('"','&quot;')+'"></p>';
        }
        posts.push(item);
        const threadIds=new Set(thread.map(c=>c.id));
        for(const c of thread){
            if(commentIds.has(c.id))throw Error(L.badWxr);
            commentIds.add(c.id);
            comments.push({...c,parent:threadIds.has(c.parent)&&c.id!==c.parent?c.parent:0});
        }
    }
    for(const item of posts)if(item.id===item.parent||!postIds.has(item.parent))item.parent=0;
    if(!posts.length)throw Error(L.badWxr);
    return {home,excluded:batch.ignored,posts,comments,cats:[...groups.cat.values()],tags:[...groups.tag.values()]};
}
