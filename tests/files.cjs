// Optional developer test. No network, packages or CMS installation required.
const fs=require('node:fs');
const vm=require('node:vm');
const assert=require('node:assert/strict');
const {webcrypto,createHash}=require('node:crypto');
const code=fs.readFileSync(require('node:path').join(__dirname,'../templates/files.js'),'utf8');
const fields={format:{value:'tilda'},origin:{value:'https://demo.example.org'},publicFile:{checked:true},
    columns:{querySelectorAll:()=>['title','body','category','status','date','url','author'].map((key,i)=>({id:'col_'+key,value:String(i)}))},
    allowedValue:{value:'Y'}};
const sandbox={crypto:webcrypto,TextEncoder,Blob,URL,el:id=>fields[id],L:new Proxy({},{get:(_,key)=>key})};
vm.createContext(sandbox);
vm.runInContext(code+'\nthis.setExternal=v=>{external=v}',sandbox);
const csv=sandbox.parseCsv;
for(const bad of ['missing','a,b\n"unclosed,x','a,b\n1,2,3','a,a\n1,2','a,b\n"x"junk,2'])assert.throws(()=>csv(bad));
assert.equal(csv('foo,bar\r\n"Привет, мир",1').rows[0][0],'Привет, мир');
assert.equal(sandbox.validAddress('javascript:alert(1)'),'');
assert.equal(sandbox.validAddress('https://user:pass@example.org'),'');
assert.equal(sandbox.fileDate('30.11.2020 10:11'),'2020-11-30 10:11:00');
assert.equal(sandbox.fileDate('2099-12-01'),'');
assert.equal(sandbox.fileDate('invalid'),'');
for(const invalid of ['2024-02-30','1900-02-29','31.04.2025','2023-02-29 12:00','30 Feb 1960 01:00:00 GMT','2024-01-01T24:00:00Z','2025-00-15','2024-02-31T12:23:34+02:00'])assert.equal(sandbox.fileDate(invalid),'',invalid);
for(const [input,expected] of [
    ['1965-09-10','1965-09-10 00:00:00'],['29.02.1964','1964-02-29 00:00:00'],
    ['2000-02-29T01:00:00+02:00','2000-02-28 23:00:00'],
    ['Thu, 01 Jan 1970 00:00:00 +0100','1969-12-31 23:00:00'],
    ['09/10/1965','1965-09-10 00:00:00'],['9466848000000',''],['1609459200','2021-01-01 00:00:00']
])assert.equal(sandbox.fileDate(input),expected,input);
assert.throws(()=>sandbox.parseFeed('<!DOCTYPE rss SYSTEM "x"><rss/>'),/badExternal/);
const data=csv('Title;Text;Category;Visibility;Date;Direct Link;Author Name\r\n'+
    'Открытый;"Строка 1;\nСтрока ""2""";One|Two;Y;2020-01-02;/post;Alice\r\n'+
    'Hidden;secret;Other;N;2020-01-02;/private;Bob\nLater;secret;Other;Y;2099-01-01;/later;Bob');
sandbox.setExternal(data);
(async()=>{
    const make=async()=>await (await sandbox.convertFile()).text();
    const text=await make();
    assert.equal(text,await make(),'The same file and options must be resumable');
    assert(!text.includes('secret'));
    const lines=text.trimEnd().split('\n'),footer=JSON.parse(lines.pop());
    let chain='0'.repeat(64);
    for(const line of lines)chain=createHash('sha256').update(chain+line+'\n').digest('hex');
    assert.deepEqual(footer,['end',4,chain]);
    const records=lines.map(line=>JSON.parse(line)[2]);
    assert.equal(records[0].excluded,2);
    assert.deepEqual(records[3].cats,[1,2]);
    assert.equal(records[3].byline,'Alice');
    assert.equal(records[3].url,'https://demo.example.org/post');
    fields.allowedValue.value='N';await assert.rejects(make,/publicValue/);
    fields.publicFile.checked=false;await assert.rejects(make,/publicOnly/);
    console.log('OK. CSV quoting, shape, visibility, dates, links, consent, deterministic package, integrity and XML declarations.');
})().catch(err=>{console.error(err);process.exitCode=1});
