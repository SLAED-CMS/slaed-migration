// Use only with a locally accepted DLE 21 demo agreement.
const fs=require('node:fs'),path=require('node:path');
process.chdir(path.join(__dirname,'../../runtime/wd'));
const cfg=JSON.parse(fs.readFileSync('wd.json'));
if(!/^wd[a-f0-9]{10}$/.test(cfg.id)||process.argv[2]!=='--demo-agreement-already-accepted')throw Error('Requires dedicated lab and accepted demo agreement');
let cookies={};
const origin='http://127.0.0.1:18921',base=origin+'/install.php';
async function req(path='',form){
 const r=await fetch(base+path,{method:form?'POST':'GET',body:form?new URLSearchParams(form):undefined,headers:{'X-Requested-With':'XMLHttpRequest','Referer':base,Cookie:Object.entries(cookies).map(([k,v])=>k+'='+v).join('; ')}});
 for(const it of r.headers.getSetCookie()){const [k,v]=it.split(';')[0].split('=');cookies[k]=v}
 let body=await r.text();
 if(!r.ok)throw Error('HTTP '+r.status);
 console.log(path,body.length,[...body.matchAll(/<input.+?name="([^"]+)"/g)].map(m=>m[1]).join(','));
 return body;
}
(async()=>{
 fs.mkdirSync('dle/upload/engine/cache/system',{recursive:true});
 const first=await req();
 const lang=first.match(/<option[^>]*value="(Russian)"/i)?.[1]||'Russian';
 const terms=await req('',{action:'eula',selected_language:lang});if(!terms.includes('id="eula"'))throw Error('No agreement');
 await req('?eula=on');
 let body=await req('?action=checkdb',{action:'checkdb',dbhost:cfg.host,dbuser:cfg.id,dbpasswd:cfg.pw,dbname:cfg.id+'_dle',dbprefix:'dle'});
 let response=JSON.parse(body);
 if(response.status!=='ok')throw Error('Database check returned '+Object.keys(response).join(','));
 body=await req('?action=userconfig');if(!body.includes('reg_username'))throw Error('User screen missing');
 body=await req('?action=doinstall',{reg_username:'labadmin',reg_password1:cfg.pw,reg_password2:cfg.pw,reg_email:'admin@example.org'});
 if(!body.includes('docreatedb'))throw Error('DLE install page missing');
 for(const k of ['installtemplate','docreatedb']){
 let offset=0;
 for(let i=0;i<1000;i++){
 const res=JSON.parse(await req('?action='+k,{offset}));
 if(res.status!=='ok')throw Error('Install failed at '+k);
 if(+res.offset>=+res.total)break;
 if(+res.offset<=offset)throw Error('No progress');
 offset=+res.offset;
 }
 }
 if(JSON.parse(await req('?action=dosaveconfig',{action:'dosaveconfig'})).status!=='ok')throw Error('Save failed');
 fs.renameSync('dle/upload/install.php','dle-setup.php');
 console.log('DLE installed');
})().catch(err=>{console.error(err.message.slice(0,100));process.exitCode=1});
