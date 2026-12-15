const fs=require('node:fs'),path=require('node:path');
process.chdir(path.join(__dirname,'../../runtime/wd'));
const cfg=JSON.parse(fs.readFileSync('wd.json'));
if(!/^wd[a-f0-9]{10}$/.test(cfg.id))throw Error('Requires dedicated lab');
const cms=process.argv[2];
if(!['wordpress','dle'].includes(cms))throw Error('CMS');
const wp=cms==='wordpress',root='http://127.0.0.1:'+(wp?18920:18921);
const cookies={};
async function req(page,form){
 const result=await fetch(root+'/'+page,{method:form?'POST':'GET',body:form?new URLSearchParams(form):undefined,redirect:'manual',headers:{Referer:root+'/',Cookie:Object.entries(cookies).map(([k,v])=>k+'='+v).join('; ')}});
 for(const it of result.headers.getSetCookie()){const [k,v]=it.split(';')[0].split('=');cookies[k]=v}
 return result;
}
async function auth(){
 const noAuth=await req('migrate.php');await noAuth.arrayBuffer();
 if(noAuth.status===200)throw Error('anonymous access');
 if(wp){
 await (await req('wp-login.php')).arrayBuffer();
 await (await req('wp-login.php',{log:'labadmin',pwd:cfg.pw,'wp-submit':'Log In',testcookie:1})).arrayBuffer();
 }else await (await req('index.php',{login_name:'labadmin',login_password:cfg.pw,login:'submit'})).arrayBuffer();
 const page=await req('migrate.php');
 const html=await page.text();
 const token=html.match(/,token="([^"]+)";/);
 if(!token)throw Error('Auth error. Status '+page.status+' bytes '+html.length);
 console.log(cms,'ok login');
 return token[1];
}
module.exports={auth,req,cms,wp};
if(require.main===module)auth().catch(e=>{console.error(e.message);process.exitCode=1});
