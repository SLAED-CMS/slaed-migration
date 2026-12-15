// Release ONLY completed, independently verified targets and their synthetic test packages.
// No directory traversal, no recursive removal, no handling of original user sites.
const fs=require('node:fs'),path=require('node:path'),{execFileSync}=require('node:child_process'),assert=require('node:assert/strict');
process.chdir(path.join(__dirname,'..'));
const get=file=>JSON.parse(fs.readFileSync(file,'utf8'));
const names=process.argv.slice(2);
if(!names.length)throw Error('Provide verified test names');
const allowed=new Set('covers tilda tildab wix wixrss ucoz squarespace wxr wordpress joomla5 joomla6 drupal dle bitrix modx typo3 evo october instant'.split(' '));
const check=file=>{
 const absolute=path.resolve(file);
 assert(absolute.startsWith(path.resolve('runtime')+path.sep));
 assert.equal(fs.realpathSync.native(absolute),absolute);assert(fs.lstatSync(absolute).isFile());
};
for(const name of names){
 assert(allowed.has(name));
 const dir='runtime/target-'+name,report='reports/import-'+name+'.json';
 const r=get(report),v=get(dir+'/verified.json');
 assert(r.name===name&&r.metrics.cleanup&&r.sha256===v.sha256&&r.db.failedFiles===0&&r.db.orphans===0);
 assert(r.alias===(name==='tildab'?'tilda':name));
 const cli=op=>execFileSync('php',['scenarios/site.php',name,op],{encoding:'utf8'}).trim();
 const before=fs.statSync(report).mtimeMs;
 const checked=file=>{check(file);const s=fs.statSync(file);assert(s.mtimeMs<=before);return s.size};
 const files=[];
 let bytes=0;
 for(const mod of ['news','content']){
  const folder=dir+'/uploads/node/'+mod;
  for(const entry of fs.readdirSync(folder)){
   assert(/^(?:cms|wp)-[a-f0-9]{64}\.jpe?g$/.test(entry));
   const file=folder+'/'+entry;bytes+=checked(file);files.push(file);
  }
 }
 assert.equal(files.length,r.db.files);assert.equal(bytes,r.db.bytes);
 if(name!=='tilda'){
  const pkg='runtime/packages/'+r.alias+'.slaed';assert.equal(checked(pkg),r.size);files.push(pkg);
 }
 check(dir+'/db.id');check(dir+'/session.id');
 assert.equal(cli('stage'),'0');assert.equal(cli('total'),String(r.db.published));
 cli('drop');
 for(const f of files)fs.unlinkSync(f);
 console.log('Released',name,files.length);
}
