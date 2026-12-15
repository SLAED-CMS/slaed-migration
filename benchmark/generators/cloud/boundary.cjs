// Test the exact advertised limits with the same code paths as the wizard.
// Checks are local in Chromium. This file never opens a real remote site.
const assert=require('node:assert/strict');
const {modes}=require('./fixture.cjs');
module.exports=async function boundaries(browser,setup){
    const checks=[];
    async function test(m,which,expected){
        const {p,c,errors}=await setup(browser);
        try{
            const r=await p.evaluate(async ({m,which})=>{
                el('format').value=m;changeFormat();
                const type=formats[m],cap=16777216;
                const wx='<rss xmlns:wp="http://wordpress.org/export/1.2/"><channel><link>https://demo.example.org</link><wp:wxr_version>1.2</wp:wxr_version>';
                const single='<wp:post_type>post</wp:post_type><wp:status>publish</wp:status><title>Test</title>';
                const files=[];
                const push=(s,i=0)=>files.push(new File([s],String(i).padStart(3,'0')+'.txt'));
                if(which.startsWith('split')){
                    let id=0;
                    for(let i=1;i<=2;i++){
                        let data=wx+'<item>'+single+'<wp:post_id>'+i+'</wp:post_id>';
                        if(which.startsWith('splitComments')){
                            const count=24999+(which.endsWith('+')&&i===2?1:0);
                            for(let j=0;j<count;j++){
                                data+='<wp:comment><wp:comment_id>'+(++id)+'</wp:comment_id><wp:comment_approved>1</wp:comment_approved><wp:comment_content>Text</wp:comment_content></wp:comment>';
                            }
                        }
                        data+='</item></channel></rss>';
                        if(which.startsWith('splitBytes'))data=data.padEnd(cap/2+(which.endsWith('+')&&i===2?1:0));
                        push(data,i);
                    }
                }else if(which.startsWith('bytes')){
                    const bytes=cap+(which==='bytes+'?1:0);
                    let data;
                    if(type==='CSV'){
                        const header='Title,Text\n',prefix='A record,';
                        const chunk=prefix+'x'.repeat(4096)+'\n';
                        data=header+chunk.repeat(Math.floor((bytes-header.length-prefix.length)/chunk.length))+prefix;
                        data+='x'.repeat(bytes-data.length);
                    }else{
                        const pre=type==='RSS'?'<rss><channel>':wx;
                        const post='<item><title>X</title><description>Y</description></item></channel></rss>';
                        const body=type==='RSS'?post:'<item>'+single+'<wp:post_id>1</wp:post_id></item></channel></rss>';
                        data=pre+' '.repeat(bytes-pre.length-body.length)+body;
                    }
                    push(data);
                }else if(which==='rows+'){
                    if(type==='CSV')push('Title,Text\n'+'Public,Body\n'.repeat(50001));
                    else if(type==='RSS')push('<rss><channel>'+'<item><title>Story</title><description>Text</description></item>'.repeat(50001)+'</channel></rss>');
                    else{
                        const item='<item>'+single+'<wp:post_id>1</wp:post_id></item>';
                        const attachment='<item><wp:post_type>attachment</wp:post_type></item>';
                        push(wx+item+attachment.repeat(50000)+'</channel></rss>');
                    }
                }else if(which.startsWith('columns')||which.startsWith('cells')){
                    const cols=which.startsWith('columns')?256+(which==='columns+'?1:0):50;
                    const rows=which.startsWith('columns')?1:29999+(which==='cells+'?1:0);
                    push('Title,Body,'+Array.from({length:cols-2},(_,i)=>'Col'+i).join(',')+'\n'+('Material,Text'+','.repeat(cols-2)+'\n').repeat(rows));
                }else if(which.startsWith('files')){
                    const count=which==='files+'?101:100;
                    for(let i=1;i<=count;i++)push(wx+'<item>'+single+'<wp:post_id>'+i+'</wp:post_id></item></channel></rss>',i);
                }
                el('origin').value='https://demo.example.org';
                const start=performance.now();
                await chooseExternal(files[0],files);
                const ready=!!chosen&&!el('externalMap').hidden;
                if(ready&&which==='splitComments'&&external.comments.length!==49998)throw Error('Missing WXR comments');
                if(ready&&['bytes','splitBytes','splitComments'].includes(which)){
                    el('publicFile').checked=true;
                    await convertFile(chosen);
                }
                return {ready,why:['externalLimit','wxrLimit','badExternal','badWxr'].find(k=>msg.textContent===L[k])||'',ms:Math.round(performance.now()-start),bytes:files.reduce((s,f)=>s+f.size,0)};
            },{m,which});
            assert.deepEqual(errors,[]);
            assert.equal(r.ready,expected,m+' '+which+' '+r.why);
            if(!expected)assert.equal(r.why,['wxr','squarespace'].includes(m)?'wxrLimit':'externalLimit',m+' '+which+' diagnostic');
            checks.push({m,which,expected,...r});
            console.log('boundary',m,which,r.ready,r.why,r.ms);
        }finally{await c.close()}
    }
    for(const mode of modes){
        for(const [which,pass] of [['rows+',false],['bytes',true],['bytes+',false]])await test(mode,which,pass);
    }
    for(const which of ['columns','columns+','cells','cells+'])await test('tilda',which,!which.endsWith('+'));
    await test('wxr','files',true);
    await test('squarespace','files+',false);
    for(const which of ['splitBytes','splitBytes+','splitComments','splitComments+'])await test('wxr',which,!which.endsWith('+'));
    return {passed:true,checks};
};
