// Two unrelated sites into one database. Exercise reserved login / email / slug conflicts.
const fs=require('node:fs'),path=require('node:path'),crypto=require('node:crypto'),assert=require('node:assert/strict');
const {execFileSync}=require('node:child_process');
process.chdir(path.join(__dirname,'..'));
const name=process.argv[2]||'existing';assert(/^[a-z0-9]{1,16}$/.test(name));
const dir='runtime/target-'+name,read=f=>fs.readFileSync(dir+'/'+f,'utf8').trim();
const url='http://127.0.0.1:'+read('port')+'/migrate.php?wm_lang=en';
const headers={Cookie:'PHPSESSID='+read('session.id')},digest=b=>crypto.createHash('sha256').update(b).digest('hex');
const ctl=op=>execFileSync('php',['scenarios/site.php',name,op],{encoding:'utf8'}).trim();
let state={},token;
async function send(op,extra={}){
 const body=new FormData();
 for(const [k,v] of Object.entries({op,token,wm_lang:'en',job:state.key||'',...extra}))body.append(k,v);
 const res=await fetch(url,{method:'POST',headers,body});const s=await res.text();
 assert(res.ok,s.slice(0,160));state=JSON.parse(s);
}
function payload(run){
 let data='',chain='0'.repeat(64),n=0;
 const home='https://source'+run+'.example.org',stamp='2024-01-02 12:00:00';
 function row(kind,id,obj){
  const line=JSON.stringify([kind,id,{id,...obj}])+'\n';
  data+=line;chain=digest(chain+line);n++;
 }
 row('start',1,{format:'SLAED-MIGRATION-1',source:'modx',home,excluded:0});
 for(let i=1;i<=200;i++){
  const email='person'+i+'@'+(i%2?'same.example.org':'site'+run+'.example.org');
  row('user',i,{login:'editor'+i,email,stamp});
 }
 for(let i=1;i<=200;i++)row('post',i,{title:'Article '+i+' site '+run,slug:'article-'+i,type:'page',body:'<p>Site '+run+'</p>',url:home+'/article-'+i,intro:'',author:i,stamp,modified:stamp,discussion:'closed',sticky:false,parent:0,cover:0,cats:[],tags:[]});
 return data+JSON.stringify(['end',n,chain])+'\n';
}
async function main(){
 token=(await (await fetch(url,{headers})).text()).match(/const source=false,token="([^"]+)"/)[1];
 await send('status');assert.equal(state.phase,'idle');assert.equal(ctl('total'),'0');
 const report={tool:digest(fs.readFileSync(dir+'/public/migrate.php')),runs:[]};
 for(let i=1;i<=2;i++){
  const data=payload(i),sample=Buffer.from(data);
  await send('begin',{bytes:sample.length,fingerprint:digest(Buffer.concat([sample.subarray(0,65536),sample.subarray(-65536)]))});
  await send('chunk',{offset:0,part:new Blob([data])});
  while(state.phase==='scan')await send('next');
  assert.equal(state.phase,'ready');assert.equal(+ctl('visible'),200*(i-1));
  await send('apply',{confirm:'backup'});
  while(state.phase!=='done')await send('next');
  const db=JSON.parse(ctl('validate'));
  assert.equal(db.users,i===1?200:300);assert.equal(db.published,i*200);assert.equal(db.orphans+db.wrongLinks,0);
  assert.equal(db.withoutAuthor,i===1?0:100);assert.equal(db.locked,db.users);
  assert.equal(state.stats.profileSkip,i===1?0:100);
  report.runs.push({db,stats:state.stats});await send('clear');
  const first=ctl('original');
  if(i===1)report.baseline=first;else assert.equal(first,report.baseline);
 }
 report.conflicts=JSON.parse(ctl('conflicts'));assert.deepEqual(report.conflicts,[100,100,200]);
 fs.writeFileSync('reports/existing.json',JSON.stringify(report,null,2));console.log('OK');
}
main().catch(e=>{console.error(e.message.slice(0,240),e.stack.split('\n').slice(-2));process.exitCode=1});
