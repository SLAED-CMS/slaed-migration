// Real browser checks against an isolated, empty SLAED target created by site.php.
const fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict');
const {execFileSync}=require('node:child_process'),{pathToFileURL}=require('node:url');
const playwright=require('playwright'),L=require('../../lang/en.json');
process.chdir(path.join(__dirname,'..'));
const [name,engine='chromium',proxy]=process.argv.slice(2);
assert(/^[a-z0-9]{1,16}$/.test(name)&&['chromium','firefox','webkit','msedge'].includes(engine));
const dir='runtime/target-'+name,read=f=>fs.readFileSync(dir+'/'+f,'utf8').trim();
const port=proxy||read('port');
assert(/^189[3-9]\d$/.test(port));
const url=(proxy?'https':'http')+'://127.0.0.1:'+port+'/migrate.php?wm_lang=en';
const ctl=op=>execFileSync('php',['scenarios/site.php',name,op],{encoding:'utf8'}).trim();
const csv=[
    'Title,Text,Date,Visibility,Direct Link',
    'Leap day,Published,2024-02-29,Y,/leap',
    'Bad date,Must skip,2024-02-30,Y,/bad',
    'Old,Archive,1965-09-10,Y,/old',
    'Video,<iframe src="https://video.example.org/"></iframe>,2024-05-01,Y,/video',
    'Private,Hidden,2025-01-03,N,/private',
    'Future,Scheduled,2099-01-01,Y,/future'
].join('\n');
const xml=fs.readFileSync('../tests/squarespace.xml','utf8')
    .replace(/<excerpt:encoded>.*?<\/content:encoded>/s,'<content:encoded><![CDATA[<iframe></iframe>]]></content:encoded>')
    .replace(/<wp:postmeta>.*?<\/wp:postmeta>/s,'');
async function test(){
    assert.equal(ctl('total'),'0');
    const browser=await (engine==='msedge'?playwright.chromium.launch({channel:'msedge'}):playwright[engine].launch());
    try{
        const ctx=await browser.newContext({ignoreHTTPSErrors:!!proxy,acceptDownloads:true});
        const p=await ctx.newPage(),errors=[];
        p.on('pageerror',e=>errors.push(e.message));p.on('dialog',d=>d.accept());
        p.setDefaultTimeout(20000);
        await p.goto(pathToFileURL(path.resolve('../dist/readme.html')).href);
        for(const lang of ['en','de','fr','pl','ru','uk']){
            await p.locator('#languages [lang='+lang+']').click();
            assert.equal(await p.locator('section:visible').getAttribute('lang'),lang);
            for(const width of [320,375,768,1280]){
                await p.setViewportSize({width,height:820});
                assert(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),lang+' '+width);
            }
            if(['chromium','msedge'].includes(engine)){
                const pdf=await p.pdf({format:'A4'});
                assert.equal(pdf.toString('latin1').match(/\/Type \/Page\b/g)?.length,1,lang+' print');
            }
        }
        await ctx.addCookies([{name:'PHPSESSID',value:read('session.id'),url}]);
        const wait=t=>p.waitForFunction(t=>document.querySelector('#title')?.textContent===t,t);
        for(const mode of ['tilda','squarespace']){
            await p.goto(url);await wait(L.uploadTitle);
            await p.selectOption('#format',mode);
            const first=mode==='tilda';
            if(first)await p.fill('#origin','https://source.example.org');
            await p.locator('#file').setInputFiles(first
                ?{name:'archive.csv',mimeType:'text/csv',buffer:Buffer.from(csv)}
                :{name:'archive.xml',mimeType:'text/xml',buffer:Buffer.from(xml)});
            await p.locator('#publicFile').check();await p.locator('#go').click();await wait(L.reviewTitle);
            await p.locator('#backup').check();await p.locator('#go').click();await wait(L.complete);
            assert(await p.locator('#warnings').evaluate(e=>e.open));
            assert((await p.locator('#totals').innerText()).includes(L.heldCount));
            for(const id of ['#report button[type=submit]','#txt']){
                const [file]=await Promise.all([p.waitForEvent('download'),p.locator(id).click()]);
                const text=fs.readFileSync(await file.path(),'utf8');
                if(id==='#txt')assert(text.includes('SLAED draft')&&text.includes(L.heldCount));
                else{
                    assert(!text.includes('/video')&&!text.includes('/blog/public'));
                    if(first)assert(text.includes('/leap')&&text.includes('/old')&&text.trim().split('\n').length===3);
                }
            }
            await p.locator('#clear').click();await wait(L.done);
            assert.equal(ctl('stage'),'0');
            const db=JSON.parse(ctl('validate'));
            assert.equal(db.nodes,first?3:5);assert.equal(db.published,first?2:3);
            assert.equal(db.pending,first?0:2);assert.equal(db.orphans,0);
            assert.equal(ctl('draftcheck'),'1');
        }
        assert.deepEqual(errors,[]);
        console.log(engine,browser.version(),'OK',proxy?'HTTPS':'HTTP','guides, calendar, drafts, comments, reports and cleanup');
    }catch(error){
        for(const ctx of browser.contexts())for(const p of ctx.pages())console.log((await p.locator('body').innerText({timeout:2000}).catch(()=>'')).slice(-450));
        throw error;
    }finally{await browser.close()}
}
test().catch(error=>{console.error(error);process.exitCode=1});
