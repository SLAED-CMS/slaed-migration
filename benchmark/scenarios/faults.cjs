// Real SQL lock, bad package, hash conflicts, disk preflight (declared size only).
const {spawn,execFileSync}=require('node:child_process'),path=require('node:path');
const assert=require('node:assert/strict'),fs=require('node:fs'),crypto=require('node:crypto');
const L=require('../../lang/en.json');
process.chdir(path.join(__dirname,'..'));
const name=process.argv[2]||'probe';assert(/^[a-z0-9]{1,16}$/.test(name));
const dir='runtime/target-'+name,read=f=>fs.readFileSync(dir+'/'+f,'utf8').trim();
const url='http://127.0.0.1:'+read('port')+'/migrate.php?wm_lang=en';
const headers={Cookie:'PHPSESSID='+read('session.id')},digest=b=>crypto.createHash('sha256').update(b).digest('hex');
const ctl=op=>execFileSync('php',['scenarios/site.php',name,op],{encoding:'utf8'}).trim();
const events=[],mark=s=>{events.push(s);console.log(s)};
let token,state={};
async function send(op,extra={},expected){
 const body=new FormData();
 for(const [k,v] of Object.entries({op,token,wm_lang:'en',job:state.key||'',...extra}))body.append(k,v);
 const res=await fetch(url,{method:'POST',headers,body});const s=await res.text();
 if(expected){assert.equal(res.status,422);assert(s.includes(expected),s.slice(0,200));return}
 assert(res.ok,s.slice(0,160));state=JSON.parse(s);
}
async function run(){
 token=(await (await fetch(url,{headers})).text()).match(/const source=false,token="([^"]+)"/)[1];
 await send('status');assert.equal(state.phase,'idle');const prior=ctl('total');
 const hold=spawn('php',['scenarios/site.php',name,'hold']);
 const end=new Promise(r=>hold.once('exit',r));
 await new Promise((resolve,reject)=>{hold.stdout.once('data',resolve);hold.once('exit',()=>reject(Error('hold')));});
 await send('begin',{bytes:10,fingerprint:digest('x')},L.busy);await end;
 assert.equal(ctl('stage'),'0');mark('another connection holds GET_LOCK, begin rejected');
 await send('begin',{bytes:9e14,fingerprint:digest('x')},L.lowSpace);
 assert.equal(ctl('stage'),'0');mark('declared size exceeds free space, no allocation');
 const start=['start',1,{id:1,format:'SLAED-MIGRATION-1',home:'https://demo.example',source:'modx',excluded:0}];
 const photo=b=>['photo',2,{id:2,size:b.length,url:'https://demo.example/1.jpg',hash:digest(b)}];
 const line=x=>JSON.stringify(x)+'\n';
 const jpg=fs.readFileSync('runtime/media/00001.jpg');
 const parts=[
  [[line(start),line(photo(jpg)),Buffer.alloc(jpg.length)],L.broken.replace('{0}',2)],
  [[line(start),line(photo(jpg)),jpg,line(photo('other')),'other'],L.broken.replace('{0}',2)],
  [[line(start),line(['end',1,'0'.repeat(64)])],L.hash],
  [['a'.repeat(16777217)+'\n'],L.line]
 ];
 for(const [blocks,message] of parts){
  const payload=new Blob(blocks);
  await send('begin',{bytes:payload.size,fingerprint:digest('sample')});
  while(state.phase==='upload')await send('chunk',{offset:state.pos,part:payload.slice(state.pos,state.pos+state.chunkSize)});
  await send('next',{},message);await send('status');assert.equal(state.pos,0);assert.equal(state.phase,'scan');
  await send('clear');assert.equal(ctl('stage'),'0');assert.equal(ctl('total'),prior);mark('rejected '+message);
 }
 fs.writeFileSync('reports/faults.json',JSON.stringify({events,tool:digest(fs.readFileSync(dir+'/public/migrate.php'))},null,2));
}
run().catch(e=>{console.error(e.message.slice(0,200),e.stack.split('\n').slice(-2));process.exitCode=1});
