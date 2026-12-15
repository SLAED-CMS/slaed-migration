// Deterministic near-limit inputs. These are synthetic data, not account exports.
const assert=require('node:assert/strict');
const fs=require('node:fs'),crypto=require('node:crypto'),readline=require('node:readline');
const kinds={tilda:'CSV',wix:'CSV',wixrss:'RSS',ucoz:'RSS',wxr:'WXR',squarespace:'WXR'};
const modes=Object.keys(kinds);
const base=m=>'https://'+m+'.example.org';
const title=(m,i)=>m+' '+(i%100===0?'Лето ':'Journey ')+i;
const cat=i=>'Region '+((i-1)%500+1);
const text=i=>'Travel notes '+i;
const topic=i=>'Topic '+i;
const date=i=>'2024-06-'+String(i%28+1).padStart(2,'0');
const sha=x=>crypto.createHash('sha256').update(x).digest('hex');
const maxBytes=16*1024*1024;
function fixture(m,count=50000,parts=1){
    const type=kinds[m],home=base(m);
    let list=[],cols=0,bytes=0;
    const commentCount=m==='wxr'?10000:0;
    const articles=count-commentCount;
    const pages=type==='WXR'?1000:0;
    const posts=articles-pages;
    const tags=type==='WXR'?2000:0;
    const expected={post:posts,page:pages,cat:500,tag:tags,comment:commentCount};
    const csvSep=m==='tilda'?';':',';
    const prefix=type==='CSV'?'\ufeff'+(m==='tilda'?'Post ID;Title;Category;Text;Date;Visibility;Direct Link;Author Name;Thumb Image;Internal':
        '_id,Name,Category,Body,Created Date,Status,URL,Author,Image,Internal')+'\r\n':
        '<?xml version="1.0" encoding="UTF-8"?><rss version="2.0" xmlns:wp="http://wordpress.org/export/1.2/" xmlns:content="http://purl.org/rss/1.0/modules/content/"><channel><link>'+home+'</link>'+
        (type==='WXR'?'<wp:wxr_version>1.2</wp:wxr_version>':'');
    const suffix=type==='CSV'?'':'</channel></rss>';
    const pieces=[];
    for(let i=1;i<=articles;i++){
        const url='/entry/'+i;
        let line;
        if(type==='CSV'){
            const body='"<p>'+text(i)+'; ""discover"", a lake</p>\n<p>Маршрут '+i+'</p>"';
            const image=i%500===0?'https://static.example.org/cover/'+i+'.jpg':'';
            line=[i,title(m,i),cat(i),body,date(i),m==='wix'?'published':'Y',url,'Editor '+(i%100),image,'private-control-'+i].join(csvSep)+'\r\n';
        }else if(type==='RSS'){
            line='<item><title>'+title(m,i)+'</title><link>'+home+url+'</link><category>'+cat(i)+'</category><description>Summary '+i+'</description><content:encoded><![CDATA[<p>'+text(i)+'</p>]]></content:encoded><pubDate>'+date(i)+'T00:00:00Z</pubDate></item>\n';
        }else{
            const isPage=i>posts;
            const tags=i<=2000?'<category domain="post_tag" nicename="topic-'+i+'">'+topic(i)+'</category>':'';
            const group=isPage?'':'<category>'+cat(i)+'</category>';
            const parent=isPage&&i>posts+1?'<wp:post_parent>'+(posts+1)+'</wp:post_parent>':'';
            let comments='';
            if(i<=commentCount/2){
                for(const id of [i*2-1,i*2]){
                    comments+='<wp:comment><wp:comment_id>'+id+'</wp:comment_id><wp:comment_approved>1</wp:comment_approved><wp:comment_content>Message '+id+'</wp:comment_content>'+(id%2?'':'<wp:comment_parent>'+(id-1)+'</wp:comment_parent>')+'</wp:comment>';
                }
            }
            line='<item><title>'+title(m,i)+'</title><link>'+url+'</link><wp:post_id>'+i+'</wp:post_id><wp:post_type>'+(isPage?'page':'post')+'</wp:post_type><wp:status>publish</wp:status><wp:post_date_gmt>'+date(i)+' 00:00:00</wp:post_date_gmt><content:encoded>'+text(i)+'</content:encoded>'+group+tags+parent+comments+'</item>\n';
        }
        bytes+=Buffer.byteLength(line);
        list.push(line);
    }
    const inputBytes=bytes+parts*Buffer.byteLength(prefix+suffix);
    assert(inputBytes<=maxBytes,m+' exceeds file limit '+inputBytes);
    for(let i=0;i<parts;i++){
        const rows=list.slice(Math.floor(i*articles/parts),Math.floor((i+1)*articles/parts));
        pieces.push(prefix+rows.join('')+suffix);
    }
    return {pieces,expected,inputBytes};
}
async function verify(file,m,expected){
    let chain='0'.repeat(64),count=0,done=false,hash=crypto.createHash('sha256');
    const actual={post:0,page:0,cat:0,tag:0,comment:0},seen=new Set();
    const input=fs.createReadStream(file);
    input.on('data',data=>hash.update(data));
    const stream=readline.createInterface({input,crlfDelay:Infinity});
    for await(const line of stream){
        assert(!done);
        const [type,id,row]=JSON.parse(line);
        if(type==='end'){assert.equal(id,count);assert.equal(row,chain);done=true;continue}
        assert.equal(row.id,id);
        assert(!seen.has(type+':'+id));
        seen.add(type+':'+id);
        assert(!line.includes('private-control-'));
        chain=sha(chain+line+'\n');
        count++;
        if(type==='start'){
            assert.equal(count,1);
            assert.equal(row.home,base(m));assert.equal(row.source,m==='wixrss'?'wix':m);
            assert.equal(row.excluded,0);assert.equal(row.format,'SLAED-MIGRATION-1');
        }else if(type==='post'){
            assert.equal(id,actual.post+actual.page+1);assert.equal(row.title,title(m,id));assert.equal(row.url,base(m)+'/entry/'+id);
            assert.equal(row.stamp,date(id)+' 00:00:00');
            assert.equal(row.type,id<=expected.post?'post':'page');
            if(row.type==='post')assert.deepEqual(row.cats,[(id-1)%500+1]);
            else assert.equal(row.parent,id===expected.post+1?0:expected.post+1);
            assert.deepEqual(row.tags,id<=expected.tag?[id]:[]);
            if(kinds[m]==='CSV'){
                const content='<p>'+text(id)+'; "discover", a lake</p>\n<p>Маршрут '+id+'</p>';
                assert.equal(row.byline,'Editor '+(id%100));
                if(id%500===0)assert.equal(row.body,content+'<p><a href="https://static.example.org/cover/'+id+'.jpg">Images</a></p>');
                else assert.equal(row.body,content);
            }else if(kinds[m]==='RSS')assert.equal(row.body,'<p>'+text(id)+'</p>');
            else assert.equal(row.body,text(id));
            actual[row.type]++;
        }else if(type==='cat'||type==='tag'){
            assert.equal(row.title,type==='cat'?cat(id):topic(id));actual[type]++;
        }else if(type==='comment'){
            assert.equal(row.post,Math.ceil(id/2));assert.equal(row.body,'Message '+id);assert.equal(row.parent,id%2?0:id-1);assert.equal(row.approved,1);actual.comment++;
        }else throw Error('Unexpected '+type);
    }
    assert(done);assert.deepEqual(actual,expected);
    return {actual,bytes:fs.statSync(file).size,sha256:hash.digest('hex'),chain};
}
module.exports={kinds,modes,base,fixture,verify,maxBytes,sha};
