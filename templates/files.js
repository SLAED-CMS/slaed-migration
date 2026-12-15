// File-only sources are converted locally into the same checksummed record stream.
// No URL from a feed is fetched. Only the resulting package reaches the authenticated import.
let external=null,readSerial=0;
const formats={tilda:'CSV',wix:'CSV',wixrss:'RSS',ucoz:'RSS',wxr:'WXR',squarespace:'WXR'};
function changeFormat(){
    ++readSerial;
    const mode=el('format').value,type=formats[mode];
    el('origin').value='';
    file.multiple=type==='WXR';
    file.accept=file.multiple?'.xml,.wxr':type==='CSV'?'.csv':type?'.xml,.rss':'.slaed,.wp2sl';
    show('externalFields',!!type);show('externalMap',false);show('where',!type);
    el('fileHint').textContent=type?L[mode+'Hint']+' '+(file.multiple?L.wxrLimit:L.externalLimit):'';
    el('lead').textContent=type?L.externalLead:state.phase==='upload'?fmt('same',mb(state.pos),mb(state.size)):L.uploadInfo;
    el('filename').textContent=type||L.drag;
    el('columns').replaceChildren();el('publicFile').checked=false;
    file.value='';external=chosen=null;msg.textContent='';
}
function parseCsv(s){
    const first=s.split(/[\r\n]/,1)[0],sep=(first.split(';').length>first.split(',').length)?';':',';
    const rows=[];let row=[],v='',quoted=false,closed=false;
    for(let i=0;i<=s.length;i++){
        const c=s[i];
        if(quoted){
            if(c==='"'){
                if(s[i+1]==='"'){v+='"';i++}else{quoted=false;closed=true}
            }else if(c===undefined)throw Error(L.badExternal);
            else v+=c;
        }else if(c===sep||c==='\n'||c==='\r'||c===undefined){
            row.push(v.trim());v='';closed=false;
            if(row.length>256)throw Error(L.externalLimit);
            if(c===sep)continue;
            if(c==='\r'&&s[i+1]==='\n')i++;
            if(row.some(Boolean)){
                if(rows.length&&row.length!==rows[0].length)throw Error(L.badExternal);
                rows.push(row);
                if(rows.length>50001||rows.length*row.length>1500000)throw Error(L.externalLimit);
            }
            row=[];
        }else if(closed){if(!/\s/.test(c))throw Error(L.badExternal)}
        else if(c==='"'&&!v)quoted=true;
        else v+=c;
    }
    const header=rows.shift()?.map(v=>v.trim());
    if(!header||header.length<2||!rows.length||new Set(header.map(x=>x.toLowerCase())).size!==header.length)throw Error(L.badExternal);
    return {header,rows};
}
function xmlChannel(s){
    if(/<!DOCTYPE|<!ENTITY|<\?xml-stylesheet/i.test(s))throw Error(L.badExternal);
    const doc=new DOMParser().parseFromString(s,'application/xml');
    const channel=doc.querySelector('rss > channel');
    if(!channel||doc.querySelector('parsererror'))throw Error(L.badExternal);
    if(doc.documentElement.localName!=='rss'||channel.parentElement!==doc.documentElement||doc.querySelectorAll('rss > channel').length!==1)throw Error(L.badExternal);
    return channel;
}
function parseFeed(s){
    const channel=xmlChannel(s);
    // WXR is an RSS dialect which can contain drafts, passwords and private posts.
    if([...channel.getElementsByTagName('*')].some(n=>wpNamespace.test(n.namespaceURI||'')||n.localName==='wxr_version'))throw Error(L.badWxr);
    const get=(n,key)=>[...n.children].find(x=>x.localName===key)?.textContent.trim()||'';
    const items=[...channel.children].filter(x=>x.localName==='item');
    if(!items.length)throw Error(L.badExternal);
    if(items.length>50000)throw Error(L.externalLimit);
    const rows=items.map(n=>({
        title:get(n,'title'),body:get(n,'encoded')||get(n,'description'),url:get(n,'link'),
        date:get(n,'pubDate')||get(n,'date'),author:get(n,'creator'),
        category:[...n.children].filter(x=>x.localName==='category').map(x=>x.textContent.trim()).join('|')
    }));
    return {rows,home:get(channel,'link')};
}
function mapFields(header){
    const aliases={title:['title','name','заголовок','название'],body:['text','body','content','текст','содержание'],
        description:['description','excerpt','описание'],date:['date','publish date','created date','_createddate','дата'],
        category:['category','categories','категория'],author:['author name','author','автор'],
        url:['direct link','url','link','ссылка'],slug:['alias','slug'],status:['visibility','published','status','видимость','_publishstatus'],
        image:['thumb image','image','media','изображение']};
    const optional=document.createElement('details'),summary=document.createElement('summary');
    summary.textContent=L.extraColumns;optional.append(summary);
    const lower=header.map(x=>x.toLowerCase());
    for(const [key,names] of Object.entries(aliases)){
        const label=document.createElement('label'),select=document.createElement('select');
        label.textContent=L['col_'+key];select.id='col_'+key;
        select.add(new Option('—','-1'));
        header.forEach((v,i)=>select.add(new Option(v.slice(0,100),String(i))));
        const found=names.map(n=>lower.indexOf(n)).find(n=>n>=0);
        if(['title','body'].includes(key))select.required=true;
        select.value=String(found??-1);
        label.append(select);(key==='title'||key==='body'||key==='status'?el('columns'):optional).append(label);
    }
    const status=el('col_status'),label=document.createElement('label'),select=document.createElement('select');
    label.textContent=L.publicValue;select.id='allowedValue';label.append(select);el('columns').append(label);
    status.onchange=()=>{
        label.hidden=status.value==='-1';select.replaceChildren(new Option('—',''));
        const values=new Set(external.rows.map(r=>r[status.value]).filter(Boolean));
        for(const v of [...values].slice(0,100))select.add(new Option(v.slice(0,80),v));
        select.value=[...values].find(visible)||'';
    };
    status.onchange();el('columns').append(optional);
}
const visible=v=>/^(?:published|public|visible|true|yes|y|1|да|опубликован[оа]?|показывать|\+)$/i.test(v);
async function chooseExternal(input,files=[input]){
    const serial=++readSerial,mode=el('format').value;
    show('externalMap',false);chosen=external=null;el('columns').replaceChildren();el('publicFile').checked=false;
    el('filename').textContent=formats[mode];msg.textContent='';
    show('wxrPreview',false);
    const wxr=formats[mode]==='WXR',size=files.reduce((n,f)=>n+(f?.size||0),0);
    if(!input?.size||size>16777216||files.length>100){msg.textContent=wxr?L.wxrLimit:L.externalLimit;return}
    try{
        if(wxr){
            const batch=wxrBatch();
            for(const f of files.sort((a,b)=>a.name<b.name?-1:a.name>b.name?1:0)){
                const buffer=await f.arrayBuffer();
                if(serial!==readSerial)return;
                readWxr(new TextDecoder('utf-8',{fatal:true}).decode(buffer),batch);
            }
            external=normalizeWxr(batch,batch.home);
            el('origin').value=external.home;
            el('wxrPreview').textContent=fmt('wxrPreview',integer(external.posts.length),integer(external.comments.length),integer(external.excluded));
            show('wxrPreview',true);show('externalMap',true);
            chosen={size};el('filename').textContent=(files.length===1?input.name:files.length+' × XML')+' · '+mb(size);
            return;
        }
        const buffer=await input.arrayBuffer();
        if(serial!==readSerial)return;
        const s=new TextDecoder('utf-8',{fatal:true}).decode(buffer).replace(/^\uFEFF/,'');
        external=formats[mode]==='CSV'?parseCsv(s):parseFeed(s);
        if(external.header)mapFields(external.header);
        else if(external.home)el('origin').value=external.home;
        show('externalMap',true);chosen=input;el('filename').textContent=input.name+' · '+integer(external.rows.length);
    }catch(e){msg.textContent=e.message===L.externalLimit?(wxr?L.wxrLimit:L.externalLimit):(wxr||e.message===L.badWxr?L.badWxr:L.badExternal)}
}
function validAddress(x,base){
    if(!x)return '';
    try{
        const u=new URL(x,base);
        return /^https?:$/.test(u.protocol)&&!u.username&&!u.password?u.href:'';
    }catch{return ''}
}
function fileDate(v){
    if(!v)return null;
    // Validate the calendar before parsing offsets. Date.parse can roll February 30 into March.
    let d=v.trim().replace(/^(\d\d)\.(\d\d)\.(\d{4})/,'$3-$2-$1');
    const unix=/^-?(?:\d{10}|\d{13})$/.test(d);
    let n;
    if(unix)n=Number(d)*(d.replace(/^-/,'').length===10?1000:1);
    else{
        const rss=d.match(/^(?:[A-Za-z]{3},\s*)?(\d{1,2})\s+([A-Za-z]{3})\s+(\d{4})(.*)$/);
        if(rss){
            const month=['jan','feb','mar','apr','may','jun','jul','aug','sep','oct','nov','dec'].indexOf(rss[2].toLowerCase())+1;
            d=rss[3]+'-'+String(month).padStart(2,'0')+'-'+rss[1].padStart(2,'0')+rss[4];
        }
        const us=d.match(/^(\d{1,2})\/(\d{1,2})\/(\d{4})(.*)$/);
        if(us)d=us[3]+'-'+us[1].padStart(2,'0')+'-'+us[2].padStart(2,'0')+us[4];
        const parts=d.match(/^(\d{4})-(\d\d)-(\d\d)(?:[ T](\d{1,2}):(\d\d)(?::(\d\d)(\.\d+)?)?(?:\s*(Z|UT|UTC|GMT|[ECMP][SD]T|[+-]\d\d:?\d\d))?)?$/i);
        if(!parts)return '';
        const [,year,month,day,hour='00',minute='00',second='00',fraction='',zone='Z']=parts;
        if(+year<1000||+month<1||+month>12||+day<1||+day>new Date(Date.UTC(+year,+month,0)).getUTCDate())return '';
        if(+hour>23||+minute>59||+second>59)return '';
        const named={UT:'Z',UTC:'Z',GMT:'Z',EST:'-0500',EDT:'-0400',CST:'-0600',CDT:'-0500',MST:'-0700',MDT:'-0600',PST:'-0800',PDT:'-0700'};
        const offset=(named[zone.toUpperCase()]||zone.toUpperCase()).replace(/^([+-]\d\d)(\d\d)$/,'$1:$2');
        n=Date.parse(year+'-'+month+'-'+day+'T'+hour.padStart(2,'0')+':'+minute+':'+second+fraction+offset);
    }
    if(!Number.isFinite(n)||n>Date.now()||n<Date.UTC(1000,0,1))return '';
    return new Date(n).toISOString().slice(0,19).replace('T',' ');
}
async function convertFile(input){
    const mode=el('format').value,home=validAddress(el('origin').value.trim()).replace(/\/+$/,'');
    if(!home||/[?#]/.test(home))throw Error(L.siteUrl);
    if(!el('publicFile').checked)throw Error(L.publicOnly);
    if(!globalThis.crypto?.subtle)throw Error(L.https);
    if(formats[mode]==='WXR')return encodeFile(mode,{...external,home});
    const mapping=[...el('columns').querySelectorAll('select[id^=col_]')].map(e=>[e.id.slice(4),Number(e.value)]);
    const idx=Object.fromEntries(mapping),allowed=el('allowedValue')?.value;
    if(external.header){
        if(idx.title<0||idx.body<0||idx.title===idx.body)throw Error(L.badExternal);
        if(idx.status>=0&&(!allowed||/^(?:draft|hidden|private|disabled|unpublished|false|no|n|0|нет|скрыт[оа]?|черновик)$/i.test(allowed)))throw Error(L.publicValue);
        if(mode==='tilda'&&external.header.some(h=>/^visibility$/i.test(h))&&!/^visibility$/i.test(external.header[idx.status]))throw Error(L.publicValue);
    }
    const categories=new Map(),posts=[],seen=new Set();
    for(const row of external.rows){
        const r=external.header?Object.fromEntries(mapping.map(([k,i])=>[k,row[i]||''])):row;
        if(idx.status>=0&&r.status!==allowed)continue;
        const stamp=fileDate(r.date);
        if(stamp===''||!r.title||!r.body||/^\s*[{[]\s*"/.test(r.body))continue;
        let url=validAddress(r.url,home+'/');
        if(url&&seen.has(url)&&!external.header)continue;
        if(url)seen.add(url);
        const cats=[...new Set((r.category||'').split(/[|;,]/).map(s=>s.trim()).filter(Boolean))].map(name=>{
            if(!categories.has(name))categories.set(name,categories.size+1);
            return categories.get(name);
        });
        const image=validAddress(r.image);
        let body=r.body;
        if(!/<[a-z][^>]*>/i.test(body))body=body.replaceAll('&','&amp;').replaceAll('<','&lt;').replace(/\r?\n/g,'<br>');
        if(image)body+='<p><a href="'+image.replaceAll('&','&amp;').replaceAll('"','&quot;')+'">'+L.photo+'</a></p>';
        posts.push({id:posts.length+1,type:'post',title:r.title,slug:r.slug||'',body,intro:r.description||'',url,
            stamp:stamp||'',modified:stamp||'',author:0,byline:r.author||'',parent:0,cats,tags:[],cover:0,discussion:'closed',sticky:false});
    }
    if(!posts.length)throw Error(L.badExternal);
    const cats=[...categories].map(([title,id])=>({id,title,slug:title,intro:'',parent:0}));
    return encodeFile(mode,{home,posts,cats,excluded:external.rows.length-posts.length});
}
async function encodeFile(mode,{home,excluded,posts,cats,tags=[],comments=[]}){
    const parts=[],utf=new TextEncoder();
    let chain='0'.repeat(64);
    async function add(type,item){
        const line=JSON.stringify([type,item.id,item])+'\n';
        const bytes=utf.encode(chain+line);
        if(bytes.length>16777216)throw Error(L.externalLimit);
        chain=Array.from(new Uint8Array(await crypto.subtle.digest('SHA-256',bytes)),b=>b.toString(16).padStart(2,'0')).join('');
        parts.push(line);
    }
    await add('start',{id:1,format:'SLAED-MIGRATION-1',source:mode==='wixrss'?'wix':mode,home,excluded});
    for(const cat of cats)await add('cat',cat);
    for(const tag of tags)await add('tag',tag);
    for(const post of posts)await add('post',post);
    for(const comment of comments)await add('comment',comment);
    parts.push(JSON.stringify(['end',parts.length,chain])+'\n');
    return new Blob(parts,{type:'application/octet-stream'});
}
