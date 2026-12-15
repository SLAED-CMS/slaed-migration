// Real browser, with failures injected between Chromium and the isolated PHP server.
const {chromium}=require('playwright'),fs=require('fs'),assert=require('node:assert/strict'),crypto=require('crypto'),path=require('path');
process.chdir(path.join(__dirname,'..'));
const name=process.argv[2]||'probe';assert(/^[a-z0-9]{1,16}$/.test(name));
const dir='runtime/target-'+name,read=f=>fs.readFileSync(dir+'/'+f,'utf8').trim();
const url='http://127.0.0.1:'+read('port')+'/migrate.php?wm_lang=en';
const text=require('../../lang/en.json');
const digest=b=>crypto.createHash('sha256').update(b).digest('hex');
const rows=fs.readFileSync('runtime/packages/tilda.slaed','utf8').trim().split('\n').slice(0,1021).map(l=>JSON.parse(l));
rows.splice(1,0,['user',1,{id:1,email:'demo@example.org',login:'migration_test',stamp:'2024-01-01 00:00:00'}]);
let chain='0'.repeat(64),blob='';
for(const row of rows){
 if(row[0]==='post'){row[2].body+='<p>'+'Lorem ipsum '.repeat(1460)+'</p>';row[2].author=1;}
 const line=JSON.stringify(row)+'\n';chain=digest(chain+line);blob+=line;
}
blob+=JSON.stringify(['end',rows.length,chain])+'\n';
const pkg=dir+'/sample.slaed',bad=dir+'/truncated.slaed';
fs.writeFileSync(pkg,blob);fs.writeFileSync(bad,blob.slice(0,-8));
const events=[],mark=s=>{events.push(s);console.log(s)};
async function main(){
 const b=await chromium.launch({headless:true});
 const ctx=await b.newContext({acceptDownloads:true});
 await ctx.addCookies([{name:'PHPSESSID',value:read('session.id'),url}]);
 const p=await ctx.newPage();p.setDefaultTimeout(90000);
 const errors=[];p.on('pageerror',e=>errors.push(e.message));p.on('dialog',d=>d.accept());
 const wait=async title=>p.waitForFunction(t=>document.querySelector('#title')?.textContent===t,title);
 const go=async()=>p.locator('#go').click();
 const file=async f=>p.locator('#file').setInputFiles(f);
 const clear=async()=>{await p.locator('#clear').click();await wait(text.uploadTitle)};
 const open=async()=>{await p.goto(url);await p.locator('#go').waitFor()};
 const restart=async()=>{await wait(text.paused);await open()};
 try{
  await open();await file(bad);await go();await wait(text.paused);await clear();mark('truncation rejected, staging cleared');
  let tooBig=0,uploaded=0,applied=0;
  await p.route('**/migrate.php*',async route=>{
   const req=route.request();
   if(req.method()!=='POST')return route.continue();
   const op=/name="op"\r\n\r\n(\w+)/.exec(req.postDataBuffer()?.subarray(0,300).toString())?.[1];
   if(op==='chunk'){
    if(req.postDataBuffer().length>1100000){tooBig++;return route.fulfill({status:413,body:'test'})}
    if(!uploaded++){const r=await route.fetch();assert.equal(r.status(),200);await r.dispose();return route.abort('failed')}
   }
   if(op==='next'&&!applied){
    const r=await route.fetch();const data=await r.json();
    if(data.phase==='post'&&data.done>1001){applied++;await r.dispose();return route.abort('failed')}
    return route.fulfill({response:r});
   }
   return route.continue();
  });
  await file(pkg);await go();await restart();await wait(text.resumeTitle);assert.equal(tooBig,1);mark('413 reduced chunk, lost response resumed');
  await file(bad);await go();await p.waitForFunction(t=>document.querySelector('#message').textContent===t,text.different);mark('different file rejected');
  await file(pkg);await go();await wait(text.reviewTitle);
  await go();await p.waitForFunction(t=>document.querySelector('#message').textContent===t,text.confirmBackup);mark('backup required');
  const second=await ctx.newPage();await second.goto(url);await second.locator('#backup').waitFor();
  await p.locator('#backup').check();await go();await restart();assert.equal(applied,1);mark('lost transaction response resumed');
  await second.locator('#backup').check();await second.locator('#go').click();
  await second.waitForFunction(t=>document.querySelector('#title').textContent===t,text.paused);await second.close();mark('stale tab apply rejected');
  await go();await wait(text.complete);
  for(const [sel,key] of [['#report button[type=submit]','csv'],['#txt','txt']]){
   const [dl]=await Promise.all([p.waitForEvent('download'),p.locator(sel).click()]);
   const body=fs.readFileSync(await dl.path(),'utf8');assert(body.length>100);assert(!body.includes('demo@example.org'));mark(key+' downloaded');
  }
  await p.locator('#clear').click();await wait(text.done);await open();await file(pkg);await go();await wait(text.duplicate);await clear();mark('repeat import denied after cleanup');
  await ctx.clearCookies();const res=await ctx.request.post(url,{form:{op:'status'}});assert.equal(res.status(),403);mark('expired session rejected');
  assert.deepEqual(errors,[]);
  fs.writeFileSync('reports/browser.json',JSON.stringify({browser:b.version(),bytes:fs.statSync(pkg).size,tool:digest(fs.readFileSync(dir+'/public/migrate.php')),events,errors},null,2));
 }catch(e){console.error((await p.locator('#title').textContent().catch(()=>'')),await p.locator('#message').textContent().catch(()=>''));throw e}
 finally{await b.close()}
}
main().catch(e=>{console.error(e.message.slice(0,350),e.stack.split('\n').slice(-2));process.exitCode=1});
