// Compare the target to the planned fixture counts, independently of the wizard.
const fs=require('node:fs'),path=require('node:path'),crypto=require('node:crypto'),assert=require('node:assert/strict');
process.chdir(path.join(__dirname,'..','reports'));
const read=name=>JSON.parse(fs.readFileSync(name+'.json','utf8')),hash=file=>crypto.createHash('sha256').update(fs.readFileSync(file)).digest('hex');
const media=read('media'),build=hash('../../dist/migrate.php');
const browser=read('browser'),boundaries=read('cloud-boundary'),proof=read('build'),faults=read('faults'),existing=read('existing');
for(const tool of [boundaries.build,browser.tool,faults.tool,existing.tool,proof.tool])assert.equal(tool,build,'Rerun checks on distributed build');
assert.equal(browser.events.length,10);assert.equal(browser.errors.length,0);
assert.equal(boundaries.modes.boundary.checks.length,28);assert(boundaries.modes.boundary.passed);
assert.equal(faults.events.length,6);assert.deepEqual(existing.conflicts,[100,100,200]);
assert.equal(read('recovery').checks.length,5);
const cloud=['tilda','wix','wixrss','ucoz','wxr','squarespace'];
const targets={
 wordpress:['WordPress 7.2','wd-wordpress',50000,1000,5000,500,2000,100000,5000,50000],
 joomla5:['Joomla 5.4.9','jd-joomla5-full',50000,0,5000,501,2000],
 joomla6:['Joomla 6.2.2','jd-joomla6-full',50000,0,5000,501,2000],
 drupal:['Drupal 11.3.0','jd-drupal-full',50000,1000,5000,500,2000,100000,10000,50000],
 dle:['DLE 21 Demo','wd-dle',50000,1000,5000,500,2000,100000,5000,50000],
 bitrix:['1C-Bitrix Start 26.150.0','bi-bitrix',51000,0,5000,500],
 modx:['MODX Revolution 3.2.4-pl','me-modx',0,51000,5000,0],
 typo3:['TYPO3 13.4.42','to-typo3',0,51000,5000,0],
 evo:['Evolution CMS 3.5.12¹','me-evo',0,51000,5000,0],
 october:['RainLab Blog 2.0.2²','to-october',50000,0,0,500],
 instant:['InstantCMS 2.18.3','bi-instant',50000,1000,5000,500]
};
for(const [i,id] of cloud.entries()){
 const m=read('cloud-'+id).modes[id],c=m.expected;
 assert(m.passed);
 targets[id]=[['Tilda CSV','Wix CSV','Wix RSS','uCoz RSS','WordPress WXR','Squarespace WXR'][i],'cloud-'+id,c.post,c.page,0,c.cat,c.tag,c.comment,0,id==='wxr'?5000:0];
}
const rows=[],missing=[];
for(const [id,[label,src,post,page,user,cat,tag=0,comment=0,pending=0,replies]] of Object.entries(targets)){
 const ext=cloud.includes(id),imp='import-'+(id==='tilda'?'tildab':id);
 if(!fs.existsSync(imp+'.json')||!fs.existsSync(src+'.json')){missing.push(id);continue}
 const r=read(imp),e=ext?read(src).modes[id]:read(src),d=r.db,s=r.stats,m=r.metrics;
 function eq(key,a,b){assert.equal(a,b,id+' '+key+' '+a+' != '+b)}
 eq('alias',r.alias,id);
 eq('tested target',r.tool,proof.cases[r.name]);
 if(['joomla6','wordpress','wxr'].includes(id))eq('URL pairs',r.urlMap.rows,post+page+cat+tag);
 if(!ext)eq('media bytes',d.bytes,media.bytes);
 if(['joomla5','joomla6','bitrix'].includes(id))eq('covers',d.node_assets,10000);
 eq('size',r.size,e.bytes??e.package_bytes??r.size);
 if(e.sha256)eq('digest',r.sha256,e.sha256);
 for(const [k,v] of Object.entries({post,page,user,cat,tag,created:user,comment:comment-pending,pending,photo:ext?0:10000,pictures:ext?0:10000,profileSkip:0,imageSkip:0,errors:r.scenario==='faults'?1:0}))eq(k,s[k]??0,v);
 for(const [k,v] of Object.entries({nodes:post+page,published:post+page,pages:page,categories:cat+tag+Number(tag>0),users:user,locked:user,comments:comment,pending,routes:post+page+user+cat+tag+Number(tag>0),orphans:0,failedFiles:0,wrongLinks:0,uniqueFiles:ext?0:media.files}))eq('DB '+k,d[k],v);
 if(replies!==undefined)eq('replies',d.replies,replies);
 if(!ext)eq('set',d.setSHA256,media.setSHA256);
 if(['modx','evo'].includes(id)){eq('page parents',d.parentLinks,50000);eq('in-text links',d.inlineLinks,500)}
 eq('empty documents',d.empty,0);
 eq('cleanup',m.cleanup,true);assert(m.phpBytes<=128*1024**2&&m.maxMs<30000,id+' exceeded limits');
 const exSeconds=ext?(e.parseMs+e.encodeMs)/1000:e.elapsed_s??e.seconds??e.duration_server_log_sec??e.duration_including_checks_sec??e.elapsedSeconds;
 rows.push({id,label,source:src+'.json',target:imp+'.json',post,page,user,cat,tag,comment,pending,replies:d.replies,media:d.uniqueFiles,bytes:r.size,empty:d.empty,warnings:s.warnings??0,exportSeconds:exSeconds,importSeconds:r.elapsedMs/1000,requests:m.requests,peakMiB:m.phpBytes/1048576,p95ms:m.p95ms,maxMs:m.maxMs,sha256:r.sha256});
}
if(missing.length){console.log('Verified:',rows.map(x=>x.id).join(', '),'Waiting:',missing.join(', '));process.exitCode=2}
else{
 const totals={};for(const k of ['post','page','user','cat','tag','comment','pending','replies','media','bytes','requests','warnings','empty'])totals[k]=rows.reduce((n,r)=>n+r[k],0);
 const version=fs.readFileSync('../../dist/migrate.php','utf8').match(/SLAED Migration Tool v([0-9A-Za-z.-]+) /)[1];
 const summary={version,fileLimits:28,browserChecks:10,faultChecks:6,recoveryChecks:5,release:hash('../../dist/slaed-migration.zip'),build,totals,rows};
 fs.writeFileSync('summary.json',JSON.stringify(summary,null,2)+'\n');
 const fmt=n=>n.toLocaleString('en-US',{maximumFractionDigits:2}),link=(n,f)=>'['+n+']('+f+')';
 const report=['# Migration results for '+version,'',
 '| Source and export report | Posts | Pages | Profiles | Comments | JPEGs | Import (min) | Peak PHP (MiB) | P95 (ms) | Max (ms) |',
 '|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|',
 ...rows.map(r=>'| '+[link(r.label,r.source),fmt(r.post),fmt(r.page),fmt(r.user),fmt(r.comment),fmt(r.media),link(fmt(r.importSeconds/60),r.target),fmt(r.peakMiB),fmt(r.p95ms),fmt(r.maxMs)].join(' | ')+' |'),'',
 '¹ The Evolution CMS archive is labeled 3.5.12. Its installer reports 3.5.11.','',
 '² The October CMS test used tables based on RainLab Blog migrations and simulated installation markers. It did not run the licensed core.','',
 'Select a source to see its export checks or an import time to see the SLAED report. Import times run from upload through independent verification, including file hashing. P95 and maximum values measure individual PHP requests. Concurrent runs shared the same machine.','',
 'The runs covered '+fmt(totals.post+totals.page)+' posts and pages, '+fmt(totals.user)+' profiles, '+fmt(totals.comment)+' comments and '+fmt(totals.media)+' image copies. Each server scenario used the same 10,000 unique JPEGs. Totals exclude diagnostic runs and repeats.','',
 '[Findings](NOTES.md) · [Method and limitations](../README.md) · [Machine-readable results](summary.json)',''];
 fs.writeFileSync('RESULTS.md',report.join('\n'));console.log(totals);
}
