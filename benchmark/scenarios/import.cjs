// Real browser API over loopback. Resumes using the server-side job state.
const fs=require('node:fs'),path=require('node:path'),crypto=require('node:crypto'),assert=require('node:assert/strict');
const {execFileSync}=require('node:child_process');
const [name,alias=name,scenario='normal']=process.argv.slice(2);
if(!/^[a-z0-9]{1,16}$/.test(name)||!/^[a-z0-9]{1,16}$/.test(alias))throw Error('case name');
process.chdir(path.join(__dirname,'..'));
const dir='runtime/target-'+name,read=f=>fs.readFileSync(dir+'/'+f,'utf8').trim();
const url='http://127.0.0.1:'+Number(read('port'))+'/migrate.php?wm_lang=en';
const headers={Cookie:'PHPSESSID='+read('session.id')};
const source='runtime/packages/'+alias+'.slaed',size=fs.statSync(source).size,fd=fs.openSync(source,'r');
const events=[],log=(...a)=>console.log(new Date().toISOString(),...a);
const hash=async file=>{const h=crypto.createHash('sha256');for await(const data of fs.createReadStream(file,{highWaterMark:1048576}))h.update(data);return h.digest('hex')};
function block(start,len){let data=Buffer.alloc(Math.min(len,size-start));assert.equal(fs.readSync(fd,data,0,data.length,start),data.length);return data}
const fingerprint=crypto.createHash('sha256').update(block(0,65536)).update(block(Math.max(0,size-65536),65536)).digest('hex');
let token,state={},lastLog=0,phase,unchanged=0;
async function request(op,fields={},expect=false){
 const form=new FormData();
 for(let [k,v] of Object.entries({op,token,wm_lang:'en',job:state.key||'',...fields}))form.set(k,v);
 const res=await fetch(url,{headers,method:'POST',body:form,signal:AbortSignal.timeout(60000)});
 const body=await res.text();
 if(expect){assert(!res.ok,'expected rejection for '+op);return}
 if(!res.ok)throw Error([op,res.status,body.slice(0,180)].join(' '));
 state=JSON.parse(body);
}
const ctl=op=>execFileSync('php',['scenarios/site.php',name,op],{encoding:'utf8'}).trim();
const progress=()=>[state.phase,state.pos,state.done].join('/');
async function main(){
 const r=await fetch(url,{headers});
 const html=await r.text();
 const match=html.match(/const source=false,token="([^"]+)"/);
 if(!match)throw Error('login '+r.status+' '+html.replace(/<style[\s\S]+?<\/style>/gm,'').replace(/<[^>]*>/g,'').trim().slice(0,200));
 token=match[1];
 await request('status');
 if(state.phase==='idle')await request('begin',{bytes:size,fingerprint});
 assert.equal(state.size,size);assert.equal(state.fingerprint,fingerprint);
 const faults=scenario==='faults';
 let lost=false,commit=false,rollback=false;
 let begin=Date.now();
 if(state.phase!=='upload'||state.pos){
  const prior=fs.existsSync(dir+'/run.log')?read('run.log'):'';
  for(const [,iso,step] of prior.matchAll(/^(\S+Z) (\w+\/\d+\/\d*)\s*$/gm)){
   const instant=Date.parse(iso);
   if(Number.isFinite(instant)){begin=Math.min(begin,instant);events.push([instant,step])}
  }
 }
 while(state.phase!=='done'){
   const before=progress(),p=state.phase;
   if(p!==phase||Date.now()-lastLog>15000){lastLog=Date.now();phase=p;log(before);events.push([Date.now(),before]);}
   try{
    if(p==='upload'){
      const offset=state.pos;
      await request('chunk',{offset,part:new Blob([block(offset,Math.min(state.chunkSize,2097152))])});
      if(!lost&&faults){
        lost=true;const expected=progress();state={};await request('status');assert.equal(progress(),expected);
        await request('chunk',{offset,part:new Blob(['stale'])},true);log('lost upload response recovered; stale offset rejected');
      }
    }else if(p==='ready'){
      assert.equal(ctl('visible'),'0');
      if(faults){
        await request('apply',{},true);
        await request('apply',{confirm:'backup',job:'bad'},true);
        log('missing backup confirmation and wrong job denied');
      }
      await request('apply',{confirm:'backup'});
    }else if(p==='duplicate')throw Error('duplicate');
    else if(faults&&p==='post'&&!rollback){
      rollback=true;ctl('failon');const prior=ctl('total');
      try{await request('next',{},true)}finally{ctl('failoff')}
      await request('status');assert.equal(progress(),before);assert.equal(ctl('total'),prior);log('rollback verified');continue;
    }else{
      if(p==='publish')assert.equal(ctl('visible'),'0');
      await request('next');
      if(faults&&!commit&&p==='post'){
        commit=true;const expected=progress();state={};await request('status');assert.equal(progress(),expected);log('lost commit response recovered');
      }
    }
   }catch(e){
     if(!['TypeError','TimeoutError'].includes(e.name))throw e;
     await request('status');log('network recovery',before,progress());
   }
   unchanged=before===progress()?unchanged+1:0;
   if(unchanged>2)throw Error('stalled '+before);
 }
 log('done',JSON.stringify(state.stats));
 const payload=dir+'/storage/backup/wp-'+state.key+'.part';
 const digest=await hash(source);assert.equal(await hash(payload),digest);
 const db=JSON.parse(ctl('validate'));log('audit',JSON.stringify(db));
 const stats=state.stats;
 assert.equal(db.published,(stats.post||0)+(stats.page||0));
 assert.equal(db.users,stats.created||0);
 assert.equal(db.comments,(stats.comment||0)+(stats.pending||0));
 assert.equal(db.orphans,0);assert.equal(db.failedFiles,0);assert.equal(db.wrongLinks,0);
 assert.equal(db.pages,stats.page||0);assert.equal(db.pending,stats.pending||0);
 assert.equal(db.categories,(stats.cat||0)+(stats.tag||0)+(stats.tag?1:0));
 assert.equal(db.locked,db.users);
 assert.equal(db.uniqueFiles,stats.pictures||0);
 if(stats.photo){assert.equal(stats.pictures,10000);assert.equal(stats.imageSkip,0);}
 assert.equal(db.node_assets,stats.covers||0);
 let urlMap;
 if(alias==='covers'){
  assert.equal(db.bodyImages,5000);assert.equal(db.node_assets,5000);
  assert.equal(db.published,10000);assert.equal(stats.held||0,0);
 }
 if(['joomla6','wordpress','wxr','covers'].includes(alias)){
  const form=new FormData();
  for(const [k,v] of Object.entries({op:'report',token,wm_lang:'en',job:state.key}))form.set(k,v);
  const csv=await fetch(url,{headers,method:'POST',body:form,signal:AbortSignal.timeout(60000)});
  assert.equal(csv.status,200);assert(csv.headers.get('content-type').includes('text/csv'));
  const bytes=Buffer.from(await csv.arrayBuffer()),lines=bytes.toString('utf8').trim().split('\n');
  assert.equal(lines.length,1+db.nodes+(stats.cat||0)+(stats.tag||0));
  assert(lines.slice(1).every(row=>/^(cat|tag|page|post);[0-9]+;/.test(row)&&!row.includes('@')));
  urlMap={rows:lines.length-1,bytes:bytes.length,sha256:crypto.createHash('sha256').update(bytes).digest('hex')};
 }
 const report={name,alias,scenario,urlMap,source:state.cms,tool:await hash(dir+'/public/migrate.php'),size,sha256:digest,
    started:begin,elapsedMs:Date.now()-begin,stats,db,events};
 fs.writeFileSync(dir+'/verified.json',JSON.stringify(report));
 await request('clear');assert.equal(state.phase,'idle');assert(!fs.existsSync(payload));assert.equal(ctl('stage'),'0');
 const rows=read('metrics.tsv').split('\n').map(l=>l.split('\t').map(Number)),values=rows.map(r=>r[0]).sort((a,b)=>a-b);
 report.metrics={requests:rows.length,p95ms:values[Math.floor(values.length*.95)],maxMs:values.at(-1),phpBytes:Math.max(...rows.map(r=>r[1])),cleanup:true};
 fs.writeFileSync('reports/import-'+name+'.json',JSON.stringify(report,null,2));log('verified',JSON.stringify(report.metrics));
}
main().catch(e=>{console.error(e.message.slice(0,360),e.stack?.split('\n').slice(0,4));process.exitCode=1});
