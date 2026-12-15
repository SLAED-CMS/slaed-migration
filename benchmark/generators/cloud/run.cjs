// Run from the project root using Node and a Playwright Chromium installation.
'use strict';
const fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict');
const {chromium}=require('playwright');
const {kinds,modes,base,fixture,verify,maxBytes,sha}=require('./fixture.cjs');
const root=path.resolve(__dirname,'../../..');
const dir=path.join(root,'benchmark/runtime/cloud'),output=path.join(root,'benchmark/runtime/packages');
const reports=path.join(root,'benchmark/reports');
const code=['wxr.js','files.js'].map(name=>fs.readFileSync(path.join(root,'templates',name),'utf8'));
const sourceOnly=process.argv[2]==='--source';
const dist=sourceOnly?null:fs.readFileSync(path.join(root,'dist/migrate.php'),'utf8');
if(!sourceOnly)for(const part of code)assert(dist.includes(part),'Rebuild the distribution before testing');
const strings=JSON.parse(fs.readFileSync(path.join(root,'lang/en.json'),'utf8'));
const pageHtml='<!doctype html><html lang="en"><body>'+
    '<select id="format">'+modes.map(m=>'<option>'+m+'</option>').join('')+'</select>'+
    '<input type="file" id="file"><input id="origin"><input type="checkbox" id="publicFile">'+
    ['columns','externalFields','externalMap','where','fileHint','lead','filename','wxrPreview','message'].map(id=>'<div id="'+id+'"></div>').join('')+
    '</body></html>';
const dom='const el=id=>document.getElementById(id),L='+JSON.stringify(strings)+',file=el("file"),msg=el("message");'+
    'const fmt=(key,...args)=>L[key].replace(/\\{(\\d+)\\}/g,(_,n)=>args[n]),integer=n=>n.toLocaleString("en"),mb=n=>n+" B",show=(id,v)=>el(id).hidden=!v;'+
    'let chosen=null,state={phase:"idle"};';
const now=()=>performance.now();
const round=n=>Math.round(n*10)/10;
const session={started:new Date().toISOString(),build:sourceOnly?null:sha(dist),source:sha(code.join('\n')),runtime:process.version,modes:{}};
async function setup(browser){
    const c=await browser.newContext({acceptDownloads:true});
    const p=await c.newPage();p.setDefaultTimeout(180000);
    const errors=[];
    p.on('pageerror',err=>errors.push(err.message));
    await p.route('**/*',r=>{errors.push('Network attempt');return r.abort()});
    const url='https://cloud.example.org/';
    await p.route(url,r=>r.fulfill({contentType:'text/html',body:pageHtml}));await p.goto(url);
    await p.addScriptTag({content:dom});
    for(const text of code)await p.addScriptTag({content:text});
    return {p,c,errors};
}
async function run(browser,m){
    const parts=m==='wxr'?100:1;
    const filename=path.join(output,m+'.slaed');
    const pending=path.join(dir,m+'.part');
    const temp=[];
    const {p,c,errors}=await setup(browser);
    const cdp=await c.newCDPSession(p);
    let sample,heap=0,combined=0,active=false;
    const measure=async()=>{
        if(active)return;active=true;
        try{
            const r=await cdp.send('Runtime.getHeapUsage');
            heap=Math.max(heap,r.usedSize);
            combined=Math.max(combined,r.usedSize+(r.embedderHeapUsedSize||0)+(r.backingStorageSize||0));
        }catch(e){if(!p.isClosed())throw e}
        finally{active=false}
    };
    try{
        const {pieces,expected,inputBytes}=fixture(m,50000,parts);
        const stats={parts,inputBytes,expected};
        for(let i=0;i<parts;i++){
            const name=path.join(dir,m+'-'+String(i).padStart(3,'0')+(kinds[m]==='CSV'?'.csv':'.xml'));
            fs.writeFileSync(name,pieces[i],{flag:'wx'});temp.push(name);
        }
        await p.selectOption('#format',m);
        await p.evaluate(()=>changeFormat());
        await p.setInputFiles('#file',temp);
        await p.fill('#origin',base(m));
        await measure();sample=setInterval(measure,125);
        const parse=await p.evaluate(async()=>{
            const st=performance.now();
            await chooseExternal(file.files[0],[...file.files]);
            return {ms:performance.now()-st,err:msg.textContent,ready:!!chosen};
        });
        assert(!parse.err&&parse.ready,parse.err);
        await measure();stats.parseMs=round(parse.ms);
        await p.check('#publicFile');
        const ready=await p.evaluate(async()=>{
            const st=performance.now(),blob=await convertFile(chosen);
            window.pkg=blob;
            return {size:blob.size,ms:performance.now()-st};
        });
        await measure();clearInterval(sample);stats.encodeMs=round(ready.ms);
        stats.sampledPeakJsHeapBytes=heap;stats.sampledPeakHeapPlusEmbedderAndBackingBytes=combined;
        const downloadPromise=p.waitForEvent('download');
        await p.evaluate(()=>{const a=document.createElement('a');a.href=URL.createObjectURL(window.pkg);a.download='export.slaed';a.click()});
        const download=await downloadPromise;
        await download.saveAs(pending);await download.delete();
        assert.equal(fs.statSync(pending).size,ready.size);assert.deepEqual(errors,[]);
        const st=now();Object.assign(stats,await verify(pending,m,expected));stats.verifyMs=round(now()-st);
        if(fs.existsSync(filename)){
            assert.equal(sha(fs.readFileSync(filename)),stats.sha256,'Existing package differs');
            fs.unlinkSync(pending);
        }else fs.renameSync(pending,filename);
        stats.passed=true;
        console.log(m,JSON.stringify(stats));
        return stats;
    }finally{
        clearInterval(sample);await c.close();
        for(const f of temp)if(fs.existsSync(f))fs.unlinkSync(f);
        if(fs.existsSync(pending))fs.unlinkSync(pending);
    }
}
async function main(){
    const args=process.argv.slice(sourceOnly?3:2);
    for(const name of args)assert(modes.includes(name)||name==='boundary');
    for(const f of [dir,output,reports])fs.mkdirSync(f,{recursive:true});
    const browser=await chromium.launch();
    session.browser=browser.version();
    try{
        for(const m of (args.length?args:[...modes,'boundary'])){
            console.log(new Date().toISOString(),'starting',m);
            try{
                session.modes[m]=m==='boundary'?await require('./boundary.cjs')(browser,setup):await run(browser,m);
            }catch(e){console.error(m,e.message.slice(0,250));session.modes[m]={passed:false,error:e.message.slice(0,250)};process.exitCode=1}
            const report={...session,finished:new Date().toISOString(),modes:{[m]:session.modes[m]}};
            fs.writeFileSync(path.join(reports,'cloud-'+m+'.json'),JSON.stringify(report,null,2)+'\n');
        }
    }finally{await browser.close()}
}
main().catch(e=>{console.error(e.message.slice(0,250));process.exitCode=1});
