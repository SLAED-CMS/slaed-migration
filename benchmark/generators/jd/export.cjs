// Real login with Playwright, then HTTP cursor protocol, streamed to an unserved local file.
const fs=require('node:fs'),path=require('node:path'),crypto=require('node:crypto'),http=require('node:http'),assert=require('node:assert/strict');
const {chromium}=require('playwright');
const [site,mode='smoke']=process.argv.slice(2);
const port={joomla5:18911,joomla6:18912,drupal:18913}[site];assert(port);assert(['smoke','full','repeat'].includes(mode));
const base='http://127.0.0.1:'+port,uri=base+'/migrate.php?wm_lang=en';
const run=path.resolve(__dirname,'../../runtime/jd'); process.chdir(run);
const config=JSON.parse(fs.readFileSync('site.json','utf8')),real=site==='drupal'?'drupal-11.3.0':site;
const full=mode!=='smoke',file=site+'-'+mode+'.part',report='../../reports/jd-'+site+'-'+mode+'.json';
if(mode==='full'&&fs.existsSync('../packages/'+site+'.slaed'))throw Error('Existing package');
const digest=buf=>crypto.createHash('sha256').update(buf).digest('hex');
const build=digest(fs.readFileSync(real+'/migrate.php'));
const login=async()=>{
 const b=await chromium.launch();
 try{
 const c=await b.newContext({locale:'en-GB'}),p=await c.newPage();p.setDefaultTimeout(60000);
 await p.route('**/*',r=>r.request().url().startsWith(base+'/')?r.continue():r.abort());
 if(site==='drupal'){
   const r=await c.request.post(base+'/index.php/user/login?_format=json',{data:{name:'admin',pass:config.pw}});
   assert.equal(r.status(),200,'Drupal login '+r.status());
 }else{
   await p.goto(base+'/administrator/index.php',{waitUntil:'domcontentloaded'});
   await p.fill('input[name=username]','labadmin');await p.fill('input[name=passwd]',config.pw);
   await p.locator('form#form-login button[type=submit],button#btn-login-submit,button.login-button').first().click();
 }
 const r=await c.request.get(uri);
 assert.equal(r.status(),200,'Wizard HTTP '+r.status());
 const token=(await r.text()).match(/const source=true,token="([^"]+)"/)?.[1];
 assert(token,'Token missing');
 const cookies=(await c.cookies(uri)).map(c=>c.name+'='+c.value).join('; ');
 return {token,cookies};
 }finally{await b.close()}
};
function request(creds,cursor){
 return new Promise((ok,fail)=>{
 const form=new URLSearchParams({op:'export',token:creds.token,cursor,wm_lang:'en'}).toString();
 const req=http.request(uri,{method:'POST',headers:{Cookie:creds.cookies,'Content-Type':'application/x-www-form-urlencoded','Content-Length':Buffer.byteLength(form)}},res=>{
 const chunks=[];res.on('error',fail);res.on('data',d=>chunks.push(d));res.on('end',()=>{
 const data=Buffer.concat(chunks);
 if(res.statusCode!==200||!res.headers['x-wm-cursor'])return fail(Error('HTTP '+res.statusCode+' '+(res.headers['content-type']?.startsWith('text/plain')?data.toString('utf8',0,120):'')));
 ok({cursor:res.headers['x-wm-cursor'],stage:res.headers['x-wm-stage'],count:+res.headers['x-wm-count'],data});
 });
 });req.on('error',fail);req.setTimeout(65000,()=>req.destroy(Error('timeout')));req.end(form);
 });
}
(async()=>{
 const perf=port+'.perf',offset=fs.existsSync(perf)?fs.statSync(perf).size:0;
 const creds=await login();
 console.log(site,'authenticated',build);
 let cursor='',bytes=0,start=Date.now(),stage='start',durations=[],count=0;
 const out=fs.openSync(file,'w'),hash=crypto.createHash('sha256');
 try{
 while(cursor!=='done'){
 const t=Date.now(),r=await request(creds,cursor);
 assert(r.cursor!==cursor&&r.count>=count);
 durations.push(Date.now()-t);
 if(stage!==r.stage||durations.length%100===0)console.log(site,durations.length,r.stage,r.count,Math.round((Date.now()-start)/1000)+'s');
 count=r.count;cursor=r.cursor;stage=r.stage;
 hash.update(r.data);bytes+=r.data.length;
 for(let pos=0;pos<r.data.length;)pos+=fs.writeSync(out,r.data,pos,r.data.length-pos);
 }
 fs.fsyncSync(out);
 }finally{fs.closeSync(out)}
 const seconds=(Date.now()-start)/1000;
 const stats=fs.readFileSync(perf).subarray(offset).toString().trim().split('\n').map(l=>l.split(',').map(Number));
 assert.equal(stats.length,durations.length);
 assert(stats.every(row=>row[2]===200));
 durations.sort((a,b)=>a-b);
 const info={site,mode,build,transport:'Authenticated HTTP using session from Playwright',memoryLimitMiB:128,requestLimitSeconds:30,
 bytes,sha256:hash.digest('hex'),count,seconds,requests:durations.length,p95ms:durations[Math.ceil(durations.length*0.95)-1],maxMs:Math.max(...durations),
 peakBytes:Math.max(...stats.map(row=>row[1])),maxPhpMs:Math.max(...stats.map(row=>row[0]))};
 fs.writeFileSync(report,JSON.stringify(info,null,2)+'\n');console.log(info);
 require('node:child_process').execFileSync('php',[path.join(__dirname,'verify.php'),site,mode],{stdio:'inherit'});
})().catch(err=>{console.error(err.message.slice(0,320));process.exitCode=1});
