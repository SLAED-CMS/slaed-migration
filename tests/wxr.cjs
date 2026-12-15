// Optional developer regression suite. Requires Node and Playwright with Chromium.
const {chromium}=require('playwright');
const fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict');
const sample=fs.readFileSync(path.join(__dirname,'squarespace.xml'),'utf8');
(async()=>{
    const browser=await chromium.launch();
    try{
        const page=await browser.newPage();
        const outgoing=[];
        await page.route('**/*',r=>{outgoing.push(r.request().url());return r.abort()});
        await page.route('https://wxr.example.org/',r=>r.fulfill({contentType:'text/html',body:'<!doctype html><title>WXR test</title>'}));
        await page.goto('https://wxr.example.org/');
        await page.addScriptTag({content:"const L={badWxr:'Invalid WXR',badExternal:'Invalid XML'};"});
        for(const name of ['wxr','files'])await page.addScriptTag({path:path.join(__dirname,'../templates',name+'.js')});
        const data=await page.evaluate(async xml=>{
            const parse=(...parts)=>{
                const b=wxrBatch();
                for(const part of parts)readWxr(part,b);
                return normalizeWxr(b,b.home);
            };
            const split=xml.indexOf('<item><title>About');
            const left=xml.slice(0,split)+'</channel></rss>',right=xml.slice(0,xml.indexOf('<wp:author>'))+xml.slice(split);
            const pkg=async v=>(await encodeFile('squarespace',v)).text();
            const one=parse(xml),text=await pkg(one);
            const malformed=[
                ()=>parseFeed(xml),()=>parse('<rss><channel/></rss>'),
                ()=>parse(xml.replace('<rss','<!DOCTYPE rss><rss')),
                ()=>parse(xml.replace('>1.2<','>2.0<')),()=>parse(xml,xml),
                ()=>parse(xml,xml.replace('demo.squarespace.com','other.example.org')),
                ()=>parse(xml.replace('>parent</wp:category_parent>','>story</wp:category_parent>')),
                ()=>parse(xml.replace('<wp:status>publish','<wp:status>private</wp:status><wp:status>publish'))
            ];
            return {one,text,partsMatch:text===await pkg(parse(left,right)),reject:malformed.map(f=>{try{f();return false}catch{return true}}),
                zero:parse(xml.replace('>1</wp:post_id>','>0</wp:post_id>')).posts[1].id,
                alternatePrefix:parse(xml.replaceAll('wp:','x:').replace('xmlns:wp=','xmlns:x=')).posts.length,
                historical:parse(xml.replace('2020-05-04','1964-02-29')).posts[0].stamp,
                invalidDate:parse(xml.replace('2020-05-04','1965-02-29')).posts.length,
                legacy:parse(xml.replaceAll('1.2','1.1')).posts.length,
                rss:parseFeed('<rss><channel><item><title>T</title><description>Summary</description></item></channel></rss>').rows.length};
        },sample);
        assert.equal(data.one.posts.length,2);
        assert.equal(data.one.comments.length,2);
        assert.equal(data.one.comments[0].parent,7);
        assert.equal(data.one.excluded,5);
        assert.equal(data.one.posts[0].url,'https://demo.squarespace.com/blog/public');
        assert.equal(data.one.posts[0].byline,'Jane');
        assert.equal(data.one.posts[0].intro,'Summary');
        assert(data.one.posts[0].body.includes('images.example.org/cover.jpg'));
        assert.equal(data.one.cats.find(x=>x.slug==='story').parent,7);
        assert.equal(data.one.tags.length,1);
        assert(!/NEVER_EXPORT|@example\.org/.test(data.text));
        assert(data.partsMatch);
        assert(data.reject.every(Boolean));
        assert.equal(data.rss,1);assert(data.zero>0);
        assert.equal(data.alternatePrefix,2);
        assert.equal(data.legacy,2);
        assert.equal(data.historical,'1964-02-29 10:11:12');
        assert.equal(data.invalidDate,1);
        assert.deepEqual(outgoing,[]);
        console.log('OK. WXR namespaces, split export, author privacy, public records, categories, links, comments, RSS isolation, malformed XML.');
    }finally{await browser.close()}
})().catch(err=>{console.error(err);process.exitCode=1});
