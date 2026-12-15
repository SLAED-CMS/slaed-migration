// Compare tested target scripts with the distributed script, excluding source-only adapters.
const fs=require('node:fs'),path=require('node:path'),crypto=require('node:crypto'),assert=require('node:assert/strict');
process.chdir(path.join(__dirname,'..'));
const hash=data=>crypto.createHash('sha256').update(data).digest('hex');
function target(code){
 return code.toString('utf8').replace(/\r\n/g,'\n').replace(/^\/\/ adapters\/\w+\n[\s\S]*?(?=^\/\/ (?:core|adapters|templates)\/)/gm,'')
   .replace('    // Password hashing is much slower per row than processing a post.\n','');
}
const dist=fs.readFileSync('../dist/migrate.php'),common=hash(target(dist));
const cases={};
for(const name of 'tildab wix wixrss ucoz squarespace wxr wordpress joomla5 joomla6 drupal dle bitrix modx typo3 evo october instant'.split(' ')){
 const code=fs.readFileSync('runtime/target-'+name+'/public/migrate.php');
 assert.equal(hash(target(code)),common,name+' target code differs');
 const report='reports/import-'+name+'.json';
 if(fs.existsSync(report))assert.equal(JSON.parse(fs.readFileSync(report)).tool,hash(code));
 cases[name]=hash(code);
}
const result={tool:hash(dist),exclusions:['adapters/* (export only)','obsolete wizard comment about password hashing','line endings'],target:common,cases};
fs.writeFileSync('reports/build.json',JSON.stringify(result,null,2)+'\n');
console.log(Object.keys(cases).length,'matching target scripts');
