const fs=require('node:fs'),crypto=require('node:crypto'),{execFileSync}=require('node:child_process');
const {auth,req,cms,wp}=require('./login.cjs');
const file=cms+'.partial', dest='../packages/'+cms+'.slaed',timings={},started=Date.now();
if(fs.existsSync(dest))throw Error('Package exists');
const dist=fs.readFileSync((wp?'wp/public':'dle/upload')+'/migrate.php');
const result={cms,script_sha256:crypto.createHash('sha256').update(dist).digest('hex'),started:new Date().toISOString(),memory_limit:'128M',max_execution_time:30};
async function run(){
 const token=await auth();
 let cursor='',stage='start',count=0;
 fs.writeFileSync(file,'',{flag:'wx'});
 for(let i=1;i<20000;i++){
  const t=Date.now();
  const r=await req("migrate.php",{token,op:'export',cursor});
  const data=Buffer.from(await r.arrayBuffer());
  cursor=r.headers.get('x-wm-cursor');
  if(!r.ok||!cursor)throw Error('Invalid response '+r.status+' during '+stage+' bytes '+data.length);
  count=+r.headers.get('x-wm-count');
  if(stage==='start')result.manifest=JSON.parse(data.toString().trim())[2];
  fs.appendFileSync(file,data);
  (timings[stage]??=[]).push(Date.now()-t);
  const next=r.headers.get('x-wm-stage');
  if((i%100===0)||next!==stage||i<5)console.log(i,stage,'records',count,'ms',Date.now()-t,'elapsed',(Date.now()-started)/1000);
  stage=next;
  if(cursor==='done')break;
 }
 if(cursor!=='done')throw Error('Cursor not finished');
 result.elapsedSeconds=(Date.now()-started)/1000;
 result.bytes=fs.statSync(file).size;
 result.timings={};
 for(const [k,t] of Object.entries(timings)){
   t.sort((a,b)=>a-b);
   result.timings[k]={calls:t.length,p95_ms:t[Math.ceil(t.length*.95)-1],max_ms:t.at(-1),sum_ms:t.reduce((a,b)=>a+b,0)};
 }
 fs.writeFileSync(cms+'.run.json',JSON.stringify(result,null,2));
}
(async()=>{
 if(process.argv[3]!=='verify')await run();
 const report=JSON.parse(fs.readFileSync(cms+'.run.json'));
 report.check=JSON.parse(execFileSync('php',['../../../tests/package.php',file],{encoding:'utf8'}));
 console.log(report.check);
 for(const [k,n] of Object.entries({start:1,user:5000,cat:500,tag:2000,post:50000,page:1000,comment:100000,photo:10000})){
  if(report.check.records[k]!==n)throw Error('Unexpected '+k);
 }
 if(report.check.mediaBytes<5*1024**3||report.check.source!==cms)throw Error('Unexpected media or source');
 execFileSync('php',[__dirname+'/audit.php',cms],{stdio:'inherit'});
 const hash=crypto.createHash('sha256');
 for await(const buf of fs.createReadStream(file,{highWaterMark:1048576}))hash.update(buf);
 report.sha256=hash.digest('hex');
 fs.mkdirSync('../../reports',{recursive:true});fs.mkdirSync('../packages',{recursive:true});
 fs.writeFileSync('../../reports/wd-'+cms+'.json',JSON.stringify(report,null,2)+'\n');
 fs.renameSync(file,dest);
})().catch(err=>{console.error(err.message);process.exitCode=1});
