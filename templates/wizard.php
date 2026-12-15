<?php
namespace SlaedMove;

# Installer design and embedded SLAED logo
# MIT License
# 
# Copyright (c) 2005-2026 Eduard Laas
# 
# Permission is hereby granted, free of charge, to any person obtaining a copy
# of this software and associated documentation files (the "Software"), to deal
# in the Software without restriction, including without limitation the rights
# to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
# copies of the Software, and to permit persons to whom the Software is
# furnished to do so, subject to the following conditions:
# 
# The above copyright notice and this permission notice shall be included in all
# copies or substantial portions of the Software.
# 
# THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
# IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
# FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
# AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
# LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
# OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
# SOFTWARE.

# Render the same self-contained installer card before and after the transfer
function screen(bool $source, string $token, string $problem = ''): void {
    $nonce = bin2hex(random_bytes(16));
    $policy = "default-src 'none'; script-src 'nonce-$nonce'; style-src 'nonce-$nonce'; img-src data:; connect-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'";
    header('Content-Security-Policy: '.$policy);
    header('Content-Type: text/html; charset=UTF-8');
    header('X-Robots-Tag: noindex, nofollow');
    $step = $problem!=='' ? tr('migration') : ($source ? tr('export') : tr('import'));
    $diag = $problem === '' ? diagnostics($source) : null;
    $flags = languageFlags();
    ?>
<!doctype html>
<html lang="<?= language() ?>"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $step ?> · SLAED CMS</title>
<style nonce="<?= $nonce ?>">
:root{
    color-scheme:light dark;--top:#8fc5d9;--mid:#d9eef6;--end:#f7fbfd;--paper:#fff;--ink:#111827;--muted:#596575;--rule:#e8ebee;
    --brand:#0877b1;--title:#1c6e9e;--shadow:#005a822e;--green:#268637;--warning:#80540c;--hint:#fff8e6;--error:#ad2a2a;--btn:#1c6e9e;--stripe:#0877b1
}
@media(prefers-color-scheme:dark){
    :root{--top:#2b5f7d;--mid:#16323f;--end:#151d2b;--paper:#111827;--ink:#e5e7eb;--muted:#b3becc;--rule:#334154;--brand:#57bce8;
        --title:#75c6ee;--shadow:#0009;--green:#6ada7d;--warning:#ffd089;--hint:#382d1a;--error:#ff9898;--btn:#144d6f;--stripe:#06537c}
}
*{box-sizing:border-box}
body{margin:0;min-height:100vh;min-height:100dvh;padding:16px;display:grid;place-items:center;color:var(--ink);
    background:linear-gradient(var(--top),var(--mid) 52%,var(--end)) fixed;font:14px/1.48 Tahoma,Arial,Verdana,sans-serif}
article{width:min(480px,100%);min-width:0;background:var(--paper);border-radius:8px;box-shadow:0 6px 18px var(--shadow);overflow:hidden;position:relative}
article::before,header::after{position:absolute;height:1px;left:5px;right:5px;content:""}
article::before{background:linear-gradient(90deg,transparent 16%,var(--brand),transparent 84%)}
header{height:104px;display:grid;place-items:center;position:relative}
header img{display:block;width:256px;max-width:75%;height:auto}
header::after{bottom:0;background:linear-gradient(90deg,transparent,#8ab7d8aa 28%,var(--title) 48% 52%,#8ab7d8aa 72%,transparent)}
main{padding:16px 24px 24px;overflow-wrap:anywhere}
#languages{display:flex;justify-content:center;gap:3px;padding:10px 16px 0}
#languages a{color:var(--muted);font-size:12px;line-height:18px;flex:1;min-width:0;text-align:center;padding:5px 0 4px;border-radius:4px;text-decoration:none}
#languages img{display:block;width:21px;height:14px;object-fit:cover;margin:0 auto 3px;border-radius:2px;box-shadow:0 0 0 1px #8297ad55}
#languages a:hover,#languages a[aria-current]{background:var(--mid);color:var(--title)}
#languages a[aria-current]{font-weight:bold;box-shadow:inset 0 -2px var(--brand)}
#languages[inert]{opacity:.64;pointer-events:none}
@media(max-width:465px){#languages{padding:9px 10px 0}#languages a span{display:none}#languages a::after{content:attr(data-code);font-size:12px}}
#road{display:flex;gap:4px;margin:-7px 0 10px}
#road li{flex:1;font-size:0;position:relative;overflow:visible;height:22px;border-radius:5px;background:none}
#road li::before{content:"";position:absolute;inset:9px 0;background:var(--rule);border-radius:4px}
#road li.past::before{background:var(--top)}
#road li[aria-current]::before{background:linear-gradient(90deg,var(--brand),var(--top),var(--brand)) 0 0/200% 100%}
#road li:is(:hover,:focus-visible)::after{content:attr(aria-label);position:absolute;bottom:20px;left:50%;transform:translateX(-50%);background:var(--ink);color:var(--paper);font:12px/1.35 Tahoma,Arial,sans-serif;padding:6px 9px;border-radius:4px;width:max-content;max-width:145px;text-align:center;z-index:2}
#road li:first-child::after{left:0;transform:none}
#road li:last-child::after{left:auto;right:0;transform:none}
#checks{border:1px solid var(--rule);padding:9px 12px;border-radius:5px;font-size:13px}
#checks summary{width:100%;font-weight:normal}
#checks summary b{float:right;color:var(--green)}
#checks.attention summary b,#checks .bad,#spaceNote{color:var(--warning)}
#checks ul{padding:0;list-style:none}
#checks li,#timing div{display:flex;justify-content:space-between;align-items:baseline;gap:10px}
#checks li{border-top:1px solid var(--rule);padding-top:5px;margin-top:5px}
#checks li span{min-width:0}
#checks li b{font-weight:normal;color:var(--green);text-align:right}
#checks li.bad b{color:var(--warning)}
#checks small{font-size:12px;display:block;margin-top:10px}
#timing{background:var(--end);padding:8px 12px;border-radius:5px;margin-top:12px;font-size:13px;color:var(--muted)}
#timing b{font-variant-numeric:tabular-nums;color:var(--ink);white-space:nowrap}
#supportCopy{margin:-5px 0 14px;font-size:13px}
#totals dd:first-of-type{color:var(--green)}
#totals dd.warn{color:var(--warning)}
#totals dd.error{color:var(--error)}
#review details dl{margin:10px 0;font-size:13px}
#report{display:flex;gap:7px;flex-wrap:wrap;width:100%}
#report button{flex:1 1 152px;padding-left:7px;padding-right:7px;font-size:13px}
@media(max-width:500px){#report button{flex:1 1 100%}}

footer{padding:9px 8px;line-height:16px;color:#fff;text-align:center;font-size:13px;
    background:repeating-linear-gradient(135deg,#ffffff0b 0 2px,transparent 2px 7px),linear-gradient(var(--btn),var(--stripe))}
footer a{color:inherit;text-decoration:none}
footer a:hover{text-decoration:underline}
ol{margin:0;padding:0;list-style:none}

.head,.meter,.actions,.file,.site{display:flex;align-items:center;justify-content:space-between;gap:10px}
.head{align-items:baseline;margin-bottom:8px}
h1{font-size:20px;line-height:1.25;color:var(--title);margin:0}
#step{font-size:13px;white-space:nowrap;color:var(--muted)}
p,details,label,output,.site,.file,.notice,dl{margin:0 0 16px}
p,details,.site{color:var(--muted)}
summary{color:var(--title);font-weight:bold;cursor:pointer;width:fit-content}
details p{margin:8px 0 0}
a,summary,button,input{touch-action:manipulation}
:focus-visible,.file:focus-within{outline:2px solid var(--brand);outline-offset:3px}
code,.plain{padding:1px 4px;border-radius:4px;background:var(--end);font:inherit;font-weight:bold;color:var(--title)}
.site{padding:9px 12px;border:1px solid var(--rule);background:var(--end);border-radius:5px;flex-wrap:wrap;gap:2px 8px}
.site b{color:var(--ink);font-weight:normal}
.site .pair{display:flex;gap:12px;width:100%;justify-content:space-between}
.site .pair b{text-align:right;min-width:0}
.tips{counter-reset:item;display:grid;gap:12px;margin:0 0 18px}
.tips li{counter-increment:item;display:grid;grid-template-columns:24px 1fr;gap:10px;align-items:start}
.tips li::before{content:counter(item);color:var(--title);font-weight:bold;background:var(--mid);border-radius:50%;text-align:center;line-height:24px}
.tips li span{align-self:center}
.tips a{color:var(--title)}
label{display:flex;align-items:flex-start;gap:8px;cursor:pointer}
input[type=checkbox]{width:16px;height:16px;margin:2px 0 0;accent-color:var(--brand);flex:none}
.file{padding:12px;position:relative;border-radius:6px;border:1px dashed var(--brand);background:var(--end);align-items:center;justify-content:flex-start}
.file input{position:absolute;inset:0;width:100%;height:100%;cursor:pointer;opacity:0}
.file.drag,.file:hover{background:var(--mid)}
.file b{color:var(--title);flex:none}
.file span{color:var(--muted);font-size:13px}
#run{margin:18px 0 6px}
progress{display:block;width:100%;border:0;height:10px;border-radius:4px;overflow:hidden;background:var(--rule);accent-color:var(--brand);appearance:none}
progress::-webkit-progress-bar{background:var(--rule)}
progress::-webkit-progress-value{background:linear-gradient(#0782c2,#00adee);transition:width .2s}
progress::-moz-progress-bar{background:linear-gradient(#0782c2,#00adee)}
progress:indeterminate{appearance:auto}
.meter{margin-top:7px;color:var(--muted);font-size:13px}
.meter b{font-variant-numeric:tabular-nums;color:var(--title)}
dl{display:grid;grid-template-columns:1fr auto 1fr auto;gap:7px 10px;background:var(--end);border:1px solid var(--rule);padding:12px;border-radius:5px}
dd{margin:0;color:var(--title);font-weight:bold;font-variant-numeric:tabular-nums;text-align:right}
dt:nth-of-type(even){padding-left:12px;border-left:1px solid var(--rule)}
.notice{padding:10px 12px;border-radius:4px;background:var(--hint);color:var(--warning);font-size:13px}
.notice summary{color:inherit}
ul{padding-left:18px;margin:8px 0 2px}
ul li+li{margin-top:5px}
output{display:block;color:var(--error)}
output:empty,dl:empty,[hidden],.actions:not(:has(> :not([hidden]))){display:none!important}
.actions{justify-content:center;flex-wrap:wrap;row-gap:12px}
.actions:has(#clear:not([hidden])):has(#go:not([hidden])){justify-content:space-between}
button{color:#fff;font:inherit;line-height:18px;min-height:32px;padding:6px 14px;cursor:pointer;border:1px solid #096394;
    background:linear-gradient(#1c78aa,#086ea4);border-radius:4px;box-shadow:inset 0 1px #ffffff42,0 2px 4px #0003;display:inline-flex;align-items:center;gap:6px;justify-content:center}
button:hover{filter:brightness(1.09)}
button:disabled{opacity:.64;cursor:wait}
button svg{width:16px;height:16px;fill:none;stroke:currentColor;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round}
button.secondary{color:var(--title);border-color:var(--rule);box-shadow:0 1px 3px var(--shadow);background:var(--end)}
#seal{display:block;width:60px;margin:0 auto 12px;fill:none;stroke:var(--green);stroke-width:3;stroke-linecap:round;stroke-linejoin:round}
#seal:not([hidden])+.head{justify-content:center}
#seal:not([hidden])+.head+#lead{text-align:center}
@media(max-width:500px){
    body{padding:12px}main{padding:14px 16px 20px}header{height:88px}header img{width:212px}
    dl{grid-template-columns:1fr auto}dt:nth-of-type(even){border:0;padding-left:0}footer{font-size:12px}h1{font-size:18px}
    .file{flex-wrap:wrap;gap:4px 10px}button{min-height:40px;padding:8px 12px}
    .actions>*{flex:1 1 auto}.actions button{width:100%}.actions #clear{order:2}
}
#versions{grid-template-columns:1fr 2fr}#versions dt{padding:0;border:0}#versions dd{text-align:right;font-size:12px}#totals dd:last-child{white-space:nowrap}
@media(prefers-reduced-motion:no-preference){
    #road li[aria-current]::before{animation:flow 1.8s linear infinite}
    #seal:not([hidden]) path{stroke-dasharray:100;animation:draw .45s ease-out}
    @keyframes flow{to{background-position:-200% 0}}
    @keyframes draw{from{stroke-dashoffset:100}to{stroke-dashoffset:0}}
}
select,input[type=url],input[type=text]{box-sizing:border-box;border:1px solid var(--rule);border-radius:4px;padding:8px;width:100%;min-width:0;background:var(--end);color:var(--ink);font:inherit}
#external label,#externalMap label{display:block;margin-bottom:10px}
#externalMap input[type=checkbox]{vertical-align:middle}
#external{margin:0 0 15px}
#columns details{margin-top:12px}#columns summary{margin-bottom:10px}
#scopeList{max-height:180px;overflow:auto}
#scopeList label{margin-bottom:7px}
</style></head>
<body><article>
<header><img alt="SLAED CMS" width="256" height="78" src="data:image/svg+xml;base64,PD94bWwgdmVyc2lvbj0iMS4wIiBlbmNvZGluZz0iVVRGLTgiPz4NCjwhRE9DVFlQRSBzdmcgUFVCTElDICItLy9XM0MvL0RURCBTVkcgMS4xLy9FTiIgImh0dHA6Ly93d3cudzMub3JnL0dyYXBoaWNzL1NWRy8xLjEvRFREL3N2ZzExLmR0ZCI+DQo8IS0tIENyZWF0b3I6IENvcmVsRFJBVyAoVGVzdHZlcnNpb24pIC0tPg0KPHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHhtbDpzcGFjZT0icHJlc2VydmUiIHdpZHRoPSI5My45ODE0bW0iIGhlaWdodD0iMjguNzIzbW0iIHZlcnNpb249IjEuMSIgc3R5bGU9InNoYXBlLXJlbmRlcmluZzpnZW9tZXRyaWNQcmVjaXNpb247IHRleHQtcmVuZGVyaW5nOmdlb21ldHJpY1ByZWNpc2lvbjsgaW1hZ2UtcmVuZGVyaW5nOm9wdGltaXplUXVhbGl0eTsgZmlsbC1ydWxlOmV2ZW5vZGQ7IGNsaXAtcnVsZTpldmVub2RkIg0Kdmlld0JveD0iMCAwIDg4MzIuNSAyNjk5LjQzIg0KIHhtbG5zOnhsaW5rPSJodHRwOi8vd3d3LnczLm9yZy8xOTk5L3hsaW5rIg0KIHhtbG5zOnhvZG09Imh0dHA6Ly93d3cuY29yZWwuY29tL2NvcmVsZHJhdy9vZG0vMjAwMyI+DQogPGRlZnM+DQogIDxzdHlsZSB0eXBlPSJ0ZXh0L2NzcyI+DQogICA8IVtDREFUQVsNCiAgICAuZmlsMTIge2ZpbGw6IzE2NDM3NH0NCiAgICAuZmlsNiB7ZmlsbDojMTc3M0U1fQ0KICAgIC5maWwxOCB7ZmlsbDojMUQzMTUzfQ0KICAgIC5maWwxMSB7ZmlsbDp3aGl0ZXNtb2tlfQ0KICAgIC5maWw4IHtmaWxsOndoaXRlfQ0KICAgIC5maWwwIHtmaWxsOmJsYWNrO2ZpbGwtb3BhY2l0eTowLjAxOTYwOH0NCiAgICAuZmlsMSB7ZmlsbDpibGFjaztmaWxsLW9wYWNpdHk6MC4wMzkyMTZ9DQogICAgLmZpbDIge2ZpbGw6YmxhY2s7ZmlsbC1vcGFjaXR5OjAuMDU0OTAyfQ0KICAgIC5maWwzIHtmaWxsOmJsYWNrO2ZpbGwtb3BhY2l0eTowLjA3NDUxMH0NCiAgICAuZmlsNCB7ZmlsbDpibGFjaztmaWxsLW9wYWNpdHk6MC4wOTAxOTZ9DQogICAgLmZpbDUge2ZpbGw6YmxhY2s7ZmlsbC1vcGFjaXR5OjAuMTA5ODA0fQ0KICAgIC5maWwxMyB7ZmlsbDp1cmwoI2lkNCl9DQogICAgLmZpbDE3IHtmaWxsOnVybCgjaWQ1KX0NCiAgICAuZmlsMTUge2ZpbGw6dXJsKCNpZDYpfQ0KICAgIC5maWwxNiB7ZmlsbDp1cmwoI2lkNyl9DQogICAgLmZpbDE0IHtmaWxsOnVybCgjaWQ4KX0NCiAgICAuZmlsMTAge2ZpbGw6dXJsKCNpZDkpfQ0KICAgIC5maWw5IHtmaWxsOnVybCgjaWQxMCl9DQogICAgLmZpbDcge2ZpbGw6dXJsKCNpZDExKX0NCiAgIF1dPg0KICA8L3N0eWxlPg0KICAgIDxtYXNrIGlkPSJpZDAiPg0KICA8bGluZWFyR3JhZGllbnQgaWQ9ImlkMSIgZ3JhZGllbnRVbml0cz0idXNlclNwYWNlT25Vc2UiIHgxPSI0NjI5LjgyIiB5MT0iMTYwNS40OSIgeDI9IjQ2MjkuODIiIHkyPSIzMTkuNzkiPg0KICAgPHN0b3Agb2Zmc2V0PSIwIiBzdHlsZT0ic3RvcC1vcGFjaXR5OjE7IHN0b3AtY29sb3I6d2hpdGUiLz4NCiAgIDxzdG9wIG9mZnNldD0iMSIgc3R5bGU9InN0b3Atb3BhY2l0eTowOyBzdG9wLWNvbG9yOndoaXRlIi8+DQogIDwvbGluZWFyR3JhZGllbnQ+DQogICAgIDxyZWN0IHN0eWxlPSJmaWxsOnVybCgjaWQxKSIgeD0iMzgzMS4zOCIgeT0iODM1LjAyIiB3aWR0aD0iMTEwNS45NCIgaGVpZ2h0PSI5NjQuMzgiLz4NCiAgICA8L21hc2s+DQogICAgPG1hc2sgaWQ9ImlkMiI+DQogIDxsaW5lYXJHcmFkaWVudCBpZD0iaWQzIiBncmFkaWVudFVuaXRzPSJ1c2VyU3BhY2VPblVzZSIgeDE9IjM3MzAuMzUiIHkxPSIxNDUyLjM5IiB4Mj0iNDIzOC41MyIgeTI9IjIyMzkuODEiPg0KICAgPHN0b3Agb2Zmc2V0PSIwIiBzdHlsZT0ic3RvcC1vcGFjaXR5OjE7IHN0b3AtY29sb3I6d2hpdGUiLz4NCiAgIDxzdG9wIG9mZnNldD0iMSIgc3R5bGU9InN0b3Atb3BhY2l0eTowOyBzdG9wLWNvbG9yOndoaXRlIi8+DQogIDwvbGluZWFyR3JhZGllbnQ+DQogICAgIDxyZWN0IHN0eWxlPSJmaWxsOnVybCgjaWQzKSIgeD0iMzk1MC4wNCIgeT0iMjAyNC45NiIgd2lkdGg9Ijg2OC41OSIgaGVpZ2h0PSI2NTUuMDQiLz4NCiAgICA8L21hc2s+DQogIDxsaW5lYXJHcmFkaWVudCBpZD0iaWQ0IiBncmFkaWVudFVuaXRzPSJ1c2VyU3BhY2VPblVzZSIgeDE9IjEwOTYuODYiIHkxPSIxNjQzLjg5IiB4Mj0iMTA5Ni44NyIgeTI9IjE2NDMuODkiPg0KICAgPHN0b3Agb2Zmc2V0PSIwIiBzdHlsZT0ic3RvcC1vcGFjaXR5OjE7IHN0b3AtY29sb3I6IzEzNDA3MCIvPg0KICAgPHN0b3Agb2Zmc2V0PSIxIiBzdHlsZT0ic3RvcC1vcGFjaXR5OjE7IHN0b3AtY29sb3I6IzNBNjA4OCIvPg0KICA8L2xpbmVhckdyYWRpZW50Pg0KICA8bGluZWFyR3JhZGllbnQgaWQ9ImlkNSIgZ3JhZGllbnRVbml0cz0idXNlclNwYWNlT25Vc2UiIHhsaW5rOmhyZWY9IiNpZDQiIHgxPSI4MDQyLjI2IiB5MT0iMjI0MC4wNiIgeDI9IjgwNDIuMjYiIHkyPSIzODAuNTUiPg0KICA8L2xpbmVhckdyYWRpZW50Pg0KICA8bGluZWFyR3JhZGllbnQgaWQ9ImlkNiIgZ3JhZGllbnRVbml0cz0idXNlclNwYWNlT25Vc2UiIHhsaW5rOmhyZWY9IiNpZDQiIHgxPSIyNTI2LjExIiB5MT0iMjM5Ny42NSIgeDI9IjI1MjYuMTEiIHkyPSIyMDEuODkiPg0KICA8L2xpbmVhckdyYWRpZW50Pg0KICA8bGluZWFyR3JhZGllbnQgaWQ9ImlkNyIgZ3JhZGllbnRVbml0cz0idXNlclNwYWNlT25Vc2UiIHhsaW5rOmhyZWY9IiNpZDQiIHgxPSI4NTIuNTYiIHkxPSIyMzk3LjYyIiB4Mj0iODUyLjU2IiB5Mj0iMjAxLjg3Ij4NCiAgPC9saW5lYXJHcmFkaWVudD4NCiAgPGxpbmVhckdyYWRpZW50IGlkPSJpZDgiIGdyYWRpZW50VW5pdHM9InVzZXJTcGFjZU9uVXNlIiB4bGluazpocmVmPSIjaWQ0IiB4MT0iNjQzMS4wMyIgeTE9IjIzOTcuNjUiIHgyPSI2NDMxLjAzIiB5Mj0iMjAxLjg5Ij4NCiAgPC9saW5lYXJHcmFkaWVudD4NCiAgPGxpbmVhckdyYWRpZW50IGlkPSJpZDkiIGdyYWRpZW50VW5pdHM9InVzZXJTcGFjZU9uVXNlIiB4bGluazpocmVmPSIjaWQ0IiB4MT0iNDQ2Mi41MSIgeTE9IjI3ODUuNzgiIHgyPSI0NDYyLjUxIiB5Mj0iMTU4Mi42Ij4NCiAgPC9saW5lYXJHcmFkaWVudD4NCiAgPHJhZGlhbEdyYWRpZW50IGlkPSJpZDEwIiBncmFkaWVudFVuaXRzPSJ1c2VyU3BhY2VPblVzZSIgZ3JhZGllbnRUcmFuc2Zvcm09Im1hdHJpeCgtOC4yODY2NkUtMDAxIDIuMTE1MzggLTIuMTE1MzZFKzAwMCAtOC4yODY3M0UtMDAxIDk3MzggLTU0OTgpIiBjeD0iMzc2NS4wMiIgY3k9IjEzNDguOTUiIHI9IjM5MC44NSIgZng9IjM3NjUuMDIiIGZ5PSIxMzQ4Ljk1Ij4NCiAgIDxzdG9wIG9mZnNldD0iMCIgc3R5bGU9InN0b3Atb3BhY2l0eToxOyBzdG9wLWNvbG9yOiNCM0VDRkYiLz4NCiAgIDxzdG9wIG9mZnNldD0iMC40MzEzNzMiIHN0eWxlPSJzdG9wLW9wYWNpdHk6MTsgc3RvcC1jb2xvcjojNzlDOEZCIi8+DQogICA8c3RvcCBvZmZzZXQ9IjEiIHN0eWxlPSJzdG9wLW9wYWNpdHk6MTsgc3RvcC1jb2xvcjojM0Y4NkU5Ii8+DQogIDwvcmFkaWFsR3JhZGllbnQ+DQogIDxyYWRpYWxHcmFkaWVudCBpZD0iaWQxMSIgZ3JhZGllbnRVbml0cz0idXNlclNwYWNlT25Vc2UiIGdyYWRpZW50VHJhbnNmb3JtPSJtYXRyaXgoLTEuNTc0MjdFKzAwMCAxLjA4NTAzIC0xLjA4NTAzRSswMDAgLTEuNTc0MjZFKzAwMCAxMjcyMiAtMzcwNSkiIGN4PSI0NzExLjQ4IiBjeT0iNTQ2LjcyIiByPSI5MjcuMTEiIGZ4PSI0NzExLjQ4IiBmeT0iNTQ2LjcyIj4NCiAgIDxzdG9wIG9mZnNldD0iMCIgc3R5bGU9InN0b3Atb3BhY2l0eToxOyBzdG9wLWNvbG9yOiNCM0VDRkYiLz4NCiAgIDxzdG9wIG9mZnNldD0iMC4zMjk0MTIiIHN0eWxlPSJzdG9wLW9wYWNpdHk6MTsgc3RvcC1jb2xvcjojNzlDOEZCIi8+DQogICA8c3RvcCBvZmZzZXQ9IjEiIHN0eWxlPSJzdG9wLW9wYWNpdHk6MTsgc3RvcC1jb2xvcjojM0Y4NkU5Ii8+DQogIDwvcmFkaWFsR3JhZGllbnQ+DQogPC9kZWZzPg0KIDxnIGlkPSJMYXllcl94MDAyMF8xIj4NCiAgPG1ldGFkYXRhIGlkPSJDb3JlbENvcnBJRF8wQ29yZWwtTGF5ZXIiLz4NCiAgPGcgaWQ9Il8yOTY1MzQxNzYiPg0KICAgPHBhdGggY2xhc3M9ImZpbDAiIGQ9Ik00Mzg0LjMzIDEyNjguMTNjLTI4Ny4wOSwtMi44MiAtNTUzLjMxLDUzMy40MSAtNzQxLjk3LDEwMTQuNiAtMzYuNjYsOTMuNDYgLTUyLjQ0LDczLjA3IC0xMzguMywzOS44N2wtMC4wMSAwYy01OS42OCwtMjMuMDUgLTEyMi4zNiwtNDguMDEgLTEyOC4yOSwtNTMuOTUgLTEwLjI1LC0xMC4yOSAtMTQuODQsLTIyLjY4IC0xMy41MiwtMzYuNTggNDAuMjMsLTQyNS41OCA0OTUuNTMsLTE5NDAuOTIgMTAyMi4wOSwtMTkzNS43NCA1MjYuNTYsLTUuMTggOTgxLjg2LDE1MTAuMTYgMTAyMi4xLDE5MzUuNzQgMS4zMiwxMy45IC0zLjI4LDI2LjI5IC0xMy41MywzNi41OCAtNS45Myw1Ljk0IC02OC42MSwzMC45IC0xMjguMjgsNTMuOTVsLTAuMDEgMGMtODUuODcsMzMuMiAtMTAxLjY0LDUzLjU5IC0xMzguMywtMzkuODcgLTE4OC42NywtNDgxLjE5IC00NTQuODgsLTEwMTcuNDIgLTc0MS45OCwtMTAxNC42eiIvPg0KICAgPGc+DQogICAgPHBhdGggY2xhc3M9ImZpbDEiIGQ9Ik0zNTA0LjA2IDIzMjIuMTNjLTU5LjY4LC0yMy40NCAtMTIyLjM2LC00OC44IC0xMjguMjksLTU0Ljg1IC0xMC4yNSwtMTAuNDYgLTE0Ljg0LC0yMy4wNCAtMTMuNTIsLTM3LjE4IDQwLjIzLC00MzIuNjcgNDk1LjUzLC0xOTczLjI1IDEwMjIuMDksLTE5NjcuOTkgMCwzMjkuMzMgMCw2NTguNjYgMCw5ODcuOTggLTI4Ny4wOSwtMi44NiAtNTUzLjMsNTQyLjI5IC03NDEuOTcsMTAzMS41MSAtMzYuNjYsOTUuMDIgLTUyLjQ0LDc0LjI3IC0xMzguMyw0MC41MnptMTc2MC41NiAwYzU5LjY4LC0yMy40NCAxMjIuMzYsLTQ4LjggMTI4LjI5LC01NC44NSAxMC4yNSwtMTAuNDYgMTQuODQsLTIzLjA0IDEzLjUyLC0zNy4xOCAtNDAuMjMsLTQzMi42NyAtNDk1LjUzLC0xOTczLjI1IC0xMDIyLjA5LC0xOTY3Ljk5IDAsMzI5LjMzIDAsNjU4LjY2IDAsOTg3Ljk4IDI4Ny4wOSwtMi44NiA1NTMuMyw1NDIuMjkgNzQxLjk3LDEwMzEuNTEgMzYuNjYsOTUuMDIgNTIuNDQsNzQuMjcgMTM4LjMsNDAuNTJ6Ii8+DQogICAgPHBhdGggY2xhc3M9ImZpbDIiIGQ9Ik0zNTA0LjA2IDIzMjEuNjdjLTU5LjY4LC0yMy44MiAtMTIyLjM2LC00OS42MSAtMTI4LjI5LC01NS43NCAtMTAuMjUsLTEwLjY1IC0xNC44NCwtMjMuNDQgLTEzLjUyLC0zNy44IDQwLjIzLC00MzkuNzcgNDk1LjUzLC0yMDA1LjU4IDEwMjIuMDksLTIwMDAuMjMgMCwzMzQuNzIgMCw2NjkuNDUgMCwxMDA0LjE3IC0yODcuMDksLTIuOSAtNTUzLjMsNTUxLjE4IC03NDEuOTcsMTA0OC40MSAtMzYuNjYsOTYuNTcgLTUyLjQ0LDc1LjUgLTEzOC4zLDQxLjE5em0xNzYwLjU2IDBjNTkuNjgsLTIzLjgyIDEyMi4zNiwtNDkuNjEgMTI4LjI5LC01NS43NCAxMC4yNSwtMTAuNjUgMTQuODQsLTIzLjQ0IDEzLjUyLC0zNy44IC00MC4yMywtNDM5Ljc3IC00OTUuNTMsLTIwMDUuNTggLTEwMjIuMDksLTIwMDAuMjMgMCwzMzQuNzIgMCw2NjkuNDUgMCwxMDA0LjE3IDI4Ny4wOSwtMi45IDU1My4zLDU1MS4xOCA3NDEuOTcsMTA0OC40MSAzNi42Niw5Ni41NyA1Mi40NCw3NS41IDEzOC4zLDQxLjE5eiIvPg0KICAgIDxwYXRoIGNsYXNzPSJmaWwzIiBkPSJNMzUwNC4wNiAyMzIxLjJjLTU5LjY4LC0yNC4yIC0xMjIuMzYsLTUwLjQgLTEyOC4yOSwtNTYuNjMgLTEwLjI1LC0xMC44MiAtMTQuODQsLTIzLjgxIC0xMy41MiwtMzguNCA0MC4yMywtNDQ2Ljg1IDQ5NS41MywtMjAzNy45MiAxMDIyLjA5LC0yMDMyLjQ4IDAsMzQwLjEyIDAsNjgwLjI0IDAsMTAyMC4zNSAtMjg3LjA5LC0yLjk1IC01NTMuMyw1NjAuMDcgLTc0MS45NywxMDY1LjMxIC0zNi42Niw5OC4xNCAtNTIuNDQsNzYuNzMgLTEzOC4zLDQxLjg2em0xNzYwLjU2IDBjNTkuNjgsLTI0LjIgMTIyLjM2LC01MC40IDEyOC4yOSwtNTYuNjMgMTAuMjUsLTEwLjgyIDE0Ljg0LC0yMy44MSAxMy41MiwtMzguNCAtNDAuMjMsLTQ0Ni44NSAtNDk1LjUzLC0yMDM3LjkyIC0xMDIyLjA5LC0yMDMyLjQ4IDAsMzQwLjEyIDAsNjgwLjI0IDAsMTAyMC4zNSAyODcuMDksLTIuOTUgNTUzLjMsNTYwLjA3IDc0MS45NywxMDY1LjMxIDM2LjY2LDk4LjE0IDUyLjQ0LDc2LjczIDEzOC4zLDQxLjg2eiIvPg0KICAgIDxwYXRoIGNsYXNzPSJmaWw0IiBkPSJNMzUwNC4wNiAyMzIwLjc0Yy01OS42OCwtMjQuNTkgLTEyMi4zNiwtNTEuMjEgLTEyOC4yOSwtNTcuNTQgLTEwLjI1LC0xMC45OSAtMTQuODQsLTI0LjE5IC0xMy41MiwtMzkuMDIgNDAuMjMsLTQ1My45NCA0OTUuNTMsLTIwNzAuMjQgMTAyMi4wOSwtMjA2NC43MSAwLDM0NS41MSAwLDY5MS4wMyAwLDEwMzYuNTQgLTI4Ny4wOSwtMyAtNTUzLjMsNTY4Ljk1IC03NDEuOTcsMTA4Mi4yMSAtMzYuNjYsOTkuNyAtNTIuNDQsNzcuOTQgLTEzOC4zLDQyLjUzem0xNzYwLjU2IDBjNTkuNjgsLTI0LjU5IDEyMi4zNiwtNTEuMjEgMTI4LjI5LC01Ny41NCAxMC4yNSwtMTAuOTkgMTQuODQsLTI0LjE5IDEzLjUyLC0zOS4wMiAtNDAuMjMsLTQ1My45NCAtNDk1LjUzLC0yMDcwLjI0IC0xMDIyLjA5LC0yMDY0LjcxIDAsMzQ1LjUxIDAsNjkxLjAzIDAsMTAzNi41NCAyODcuMDksLTMgNTUzLjMsNTY4Ljk1IDc0MS45NywxMDgyLjIxIDM2LjY2LDk5LjcgNTIuNDQsNzcuOTQgMTM4LjMsNDIuNTN6Ii8+DQogICA8L2c+DQogICA8cGF0aCBjbGFzcz0iZmlsNSIgZD0iTTQzODQuMzMgMTE3Ny45OGMtMjg3LjA5LC0zLjA0IC01NTMuMzEsNTc3Ljg0IC03NDEuOTcsMTA5OS4xMSAtMzYuNjYsMTAxLjI1IC01Mi40NCw3OS4xNSAtMTM4LjMsNDMuMThsLTAuMDEgMC4wMWMtNTkuNjgsLTI0Ljk3IC0xMjIuMzYsLTUyLjAxIC0xMjguMjksLTU4LjQ0IC0xMC4yNSwtMTEuMTYgLTE0Ljg0LC0yNC41NyAtMTMuNTIsLTM5LjYyIDQwLjIzLC00NjEuMDMgNDk1LjUzLC0yMTAyLjU4IDEwMjIuMDksLTIwOTYuOTcgNTI2LjU2LC01LjYxIDk4MS44NiwxNjM1Ljk0IDEwMjIuMSwyMDk2Ljk3IDEuMzIsMTUuMDUgLTMuMjgsMjguNDYgLTEzLjUzLDM5LjYyIC01LjkzLDYuNDMgLTY4LjYxLDMzLjQ3IC0xMjguMjgsNTguNDRsLTAuMDEgLTAuMDFjLTg1Ljg3LDM1Ljk3IC0xMDEuNjQsNTguMDcgLTEzOC4zLC00My4xOCAtMTg4LjY3LC01MjEuMjcgLTQ1NC44OCwtMTEwMi4xNSAtNzQxLjk4LC0xMDk5LjExeiIvPg0KICAgPHBhdGggY2xhc3M9ImZpbDYiIGQ9Ik00Mzg0LjMzIDExNzcuOTdjLTI4My40OSwtMy4wNCAtNTQ2LjM2LDU3Ny44NCAtNzMyLjY2LDEwOTkuMTIgLTM2LjIxLDEwMS4yNSAtNTEuNzgsNzkuMTUgLTEzNi41Nyw0My4xOGwtMC4wMSAwLjAxYy01OC45MywtMjQuOTcgLTEyMC44MiwtNTIuMDEgLTEyNi42OCwtNTguNDQgLTEwLjEyLC0xMS4xNiAtMTQuNjUsLTI0LjU3IC0xMy4zNSwtMzkuNjIgMzkuNzQsLTQ2MS4wNCA0ODkuMywtMjEwMi41OSAxMDA5LjI3LC0yMDk2Ljk5IDUxOS45NywtNS42IDk2OS41NCwxNjM1Ljk1IDEwMDkuMjgsMjA5Ni45OSAxLjMsMTUuMDUgLTMuMjQsMjguNDYgLTEzLjM2LDM5LjYyIC01Ljg2LDYuNDMgLTY3Ljc1LDMzLjQ3IC0xMjYuNjgsNTguNDRsLTAuMDEgLTAuMDFjLTg0Ljc5LDM1Ljk3IC0xMDAuMzYsNTguMDcgLTEzNi41NiwtNDMuMTggLTE4Ni4zMSwtNTIxLjI4IC00NDkuMTgsLTExMDIuMTYgLTczMi42NywtMTA5OS4xMnoiLz4NCiAgIDxwYXRoIGNsYXNzPSJmaWw3IiBkPSJNNDM4NC4zMyAxMTI0LjU4Yy0yODcuMDksLTMuMjUgLTU1My4zMSw2MTcuMjYgLTc0MS45NywxMTc0LjEgLTM2LjY2LDEwOC4xNSAtNTIuNDQsODQuNTYgLTEzOC4zLDQ2LjEzbC0wLjAxIDBjLTU5LjY4LC0yNi42NyAtMTIyLjM2LC01NS41NSAtMTI4LjI5LC02Mi40MiAtMTAuMjUsLTExLjkxIC0xNC44NCwtMjYuMjQgLTEzLjUyLC00Mi4zMiA0MC4yMywtNDkyLjQ4IDQ5NS41MywtMjI0Ni4wMyAxMDIyLjA5LC0yMjQwLjA1IDUyNi41NiwtNS45OCA5ODEuODYsMTc0Ny41NyAxMDIyLjEsMjI0MC4wNSAxLjMyLDE2LjA4IC0zLjI4LDMwLjQxIC0xMy41Myw0Mi4zMiAtNS45Myw2Ljg3IC02OC42MSwzNS43NSAtMTI4LjI4LDYyLjQybC0wLjAxIDBjLTg1Ljg3LDM4LjQzIC0xMDEuNjQsNjIuMDIgLTEzOC4zLC00Ni4xMyAtMTg4LjY3LC01NTYuODQgLTQ1NC44OCwtMTE3Ny4zNSAtNzQxLjk4LC0xMTc0LjF6Ii8+DQogICA8cGF0aCBjbGFzcz0iZmlsOCIgc3R5bGU9Im1hc2s6dXJsKCNpZDApIiBkPSJNNDM4NC4zMyAxMDc3LjAyYy0yMDEuMDUsLTIuNDMgLTM5MS44NCwzMjIuNTggLTU1Mi45NSw3MjIuMzEgNzUuODUsLTMzOS4zNiAyOTkuODUsLTk2Ni44MiA1NTIuOTUsLTk2NC4zMWwwLjAxIDAuMDFjMjUzLjEyLC0yLjUyIDQ3Ny4xNiw2MjUuMDMgNTUyLjk5LDk2NC4zNyAtMTYxLjEyLC0zOTkuNzUgLTM1MS45NCwtNzI0LjgxIC01NTIuOTksLTcyMi4zOHoiLz4NCiAgIDxwYXRoIGNsYXNzPSJmaWw5IiBkPSJNNDM4NC4zMyAxMTI0LjU3Yy0yMDEuMDUsLTIuMjcgLTM5MS44NCwzMDEuMzUgLTU1Mi45NSw2NzQuNzcgNzUuODUsLTMxNy4wMSAyOTkuODUsLTkwMy4xOCA1NTIuOTUsLTkwMC44M2wwLjAxIDBjMjUzLjEyLC0yLjM1IDQ3Ny4xNiw1ODMuOSA1NTIuOTksOTAwLjlsMCAtMC4wMWMtMTYxLjEyLC0zNzMuNDQgLTM1MS45NCwtNjc3LjEgLTU1Mi45OSwtNjc0LjgzeiIvPg0KICAgPHBhdGggY2xhc3M9ImZpbDEwIiBkPSJNNDM4NC4zMyAyMTYyLjU2Yy0xNTAuMTMsLTEuNCAtMjg5LjMzLDI2NC41OSAtMzg3Ljk4LDUwMy4yNiAtMTkuMTcsNDYuMzYgLTI3LjQyLDM2LjI1IC03Mi4zMiwxOS43N2wwIDAuMDFjLTMxLjIxLC0xMS40MyAtNjMuOTgsLTIzLjgxIC02Ny4wOCwtMjYuNzYgLTUuMzcsLTUuMSAtNy43NiwtMTEuMjQgLTcuMDgsLTE4LjE0IDIxLjA0LC0yMTEuMSAyNTkuMTIsLTk2Mi43NSA1MzQuNDYsLTk2MC4xNyAyNzUuMzQsLTIuNTggNTEzLjQyLDc0OS4wNyA1MzQuNDYsOTYwLjE3IDAuNjgsNi45IC0xLjcxLDEzLjA0IC03LjA4LDE4LjE0IC0zLjEsMi45NSAtMzUuODcsMTUuMzMgLTY3LjA4LDI2Ljc2bDAgLTAuMDFjLTQ0LjksMTYuNDggLTUzLjE1LDI2LjU5IC03Mi4zMiwtMTkuNzcgLTk4LjY1LC0yMzguNjcgLTIzNy44NSwtNTA0LjY2IC0zODcuOTgsLTUwMy4yNnoiLz4NCiAgIDxwYXRoIGNsYXNzPSJmaWwxMSIgc3R5bGU9Im1hc2s6dXJsKCNpZDIpIiBkPSJNNDM4NC4zMyAyMTI1Ljk3Yy0xMzIuODQsLTEgLTI1NS4xNywxNjguMTMgLTMzNy40MSwzMzYuOCAtMzEuMDMsNzYuMTQgLTU2LjM2LDE1Mi4yIC03NC40LDIxNy4yMyAtMTAuNywtMy4zMSAtMTkuMTUsLTYuMDYgLTIyLjQ4LC03LjU0IDE0Ljk2LC03Ni44NiA0OS4xOSwtMTkzLjY4IDk2Ljg4LC0zMTAuNjkgODIuMjQsLTE2OC42NiAyMDQuNTcsLTMzNy43OSAzMzcuNDEsLTMzNi44bDAuMDIgMGMxMzIuODQsLTAuOTkgMjU1LjE3LDE2OC4xNCAzMzcuNDEsMzM2LjggNDcuNjksMTE3LjAxIDgxLjkyLDIzMy44MyA5Ni44OCwzMTAuNjkgLTMuMzMsMS40OCAtMTEuNzgsNC4yMyAtMjIuNDgsNy41NCAtMTguMDQsLTY1LjAzIC00My4zNywtMTQxLjA5IC03NC40LC0yMTcuMjMgLTgyLjI0LC0xNjguNjcgLTIwNC41NywtMzM3LjggLTMzNy40MSwtMzM2Ljh6Ii8+DQogICA8cGF0aCBjbGFzcz0iZmlsMTIiIGQ9Ik00Mzg0LjMyIDE3MjIuODJjLTI3NS4zNCwtMi40NiAtNTEzLjQxLDcxNy45OCAtNTM0LjQ1LDkyMC4zMmwtMC4wOCAxLjA0IDAgMC4wMWMtMC4wNiwtMS4xNCAtMC4wNCwtMi4yOSAwLjA4LC0zLjQ4IDIxLjA0LC0yMTEuMSAyNTkuMTIsLTk2Mi43NSA1MzQuNDUsLTk2MC4xN2wwLjAzIDBjMjc1LjMzLC0yLjU4IDUxMy40MSw3NDkuMDcgNTM0LjQ1LDk2MC4xNyAwLjEyLDEuMTkgMC4xNCwyLjM0IDAuMDgsMy40OGwwIC0wLjAxIC0wLjA4IC0xLjA0Yy0yMS4wNCwtMjAyLjM0IC0yNTkuMTEsLTkyMi43OCAtNTM0LjQ1LC05MjAuMzJ6Ii8+DQogIDwvZz4NCiAgPHBvbHlnb24gY2xhc3M9ImZpbDEzIiBwb2ludHM9IjEwOTYuOTQsMTY0My44IDEwOTYuOCwxNjQzLjkzICIvPg0KICA8cGF0aCBjbGFzcz0iZmlsMTQiIGQ9Ik01OTUwLjQgMTEyNC4zNWwxMDQ5LjIxIDBjMzYuNTgsMCA2Ni40OSwyOS45MSA2Ni40OSw2Ni40OWwwIDIzOC45MWMwLDM2LjU5IC0yOS45MSw2Ni41IC02Ni40OSw2Ni41bC0xMDQ5LjIxIDAgMCAyNTAuMjkgMC4wMiAyOC42MyAtMC4wMiAwYzAsNTEuMTQgNDEuODMsOTIuOTggOTIuOTgsOTIuOTggMzE4Ljc0LDAgNjM3LjQ5LDAgOTU2LjIzLDAgMzYuNTcsMCA2Ni40OSwyOS45MyA2Ni40OSw2Ni41bDAgMjM4LjkxYzAsMzYuNTcgLTI5LjkxLDY2LjQ5IC02Ni40OSw2Ni40OSAtMzQ5LjczLDAgLTY5OS40OCwwIC0xMDQ5LjIxLDAgLTIwNC41NSwwIC0zNzEuOSwtMTY3LjM0IC0zNzEuOSwtMzcxLjlsMCAtNjYuNDkgMCAtNTUuMTEgMCAtODcyLjUgMCAtNTUuMTEgMCAtNjYuNDljMCwtMjA0LjU1IDE2Ny4zNSwtMzcxLjkgMzcxLjksLTM3MS45IDM0OS43MywwIDY5OS40OCwwIDEwNDkuMjEsMCAzNi41OCwwIDY2LjQ5LDI5LjkzIDY2LjQ5LDY2LjVsMCAyMzguOTFjMCwzNi41NyAtMjkuOTIsNjYuNDkgLTY2LjQ5LDY2LjQ5IC0zMTguNzUsMCAtNjM3LjQ5LDAgLTk1Ni4yMywwIC01MS4xNCwwIC05Mi45OCw0MS44MyAtOTIuOTgsOTIuOThsMC4wMiAwIC0wLjAyIDI4LjYzIDAgMjUwLjN6Ii8+DQogIDxwYXRoIGNsYXNzPSJmaWwxNSIgZD0iTTIwNDUuNDUgNDQ3LjA0bDAgMTI5OS41IDAuMDMgMjguNjMgLTAuMDMgMGMwLDUxLjE0IDQxLjgzLDkyLjk4IDkyLjk4LDkyLjk4IDMxOC43NSwwIDYzNy40OSwwIDk1Ni4yMywwIDM2LjU3LDAgNjYuNDksMjkuOTMgNjYuNDksNjYuNWwwIDIzOC45MWMwLDM2LjU3IC0yOS45MSw2Ni40OSAtNjYuNDksNjYuNDkgLTM0OS43MywwIC02OTkuNDgsMCAtMTA0OS4yMSwwIC0yMDQuNTUsMCAtMzcxLjksLTE2Ny4zNCAtMzcxLjksLTM3MS45bDAgLTY2LjQ5IDAgLTU1LjExIDAgLTEyOTkuNWMwLC0zNi41OCAyOS45MiwtNjYuNSA2Ni41LC02Ni41bDIzOC45MSAwYzM2LjU4LDAgNjYuNDksMjkuOTIgNjYuNDksNjYuNXoiLz4NCiAgPHBhdGggY2xhc3M9ImZpbDE2IiBkPSJNNTU3Ljg1IDM4MC41NWwxODUuOTUgMCA2NzcuMyAwYzM2LjU4LDAgNjYuNDksMjkuOTEgNjYuNDksNjYuNDhsMCAyMzguOTJjMCwzNi41NyAtMjkuOTEsNjYuNDkgLTY2LjQ5LDY2LjQ5bC02NzcuMyAwIC0xODUuOTUgMCAtOTIuOTkgMGMtNTEuMTQsMCAtOTIuOTgsNDEuODMgLTkyLjk4LDkyLjk4bDAuMDMgMGMwLDg5LjA2IC0xOC44MiwxMTYuNzkgNzMuNzEsMTUyLjIybDkxLjUyIDM1LjAzIDczNC41MyAyODcuNzdjMTU1LjEzLDc3LjA3IDIxNS45MiwxNjUuODQgMjE1LjkyLDQwOC4yNWwwIDEzOS40N2MwLDIwNC41NSAtMTY3LjM0LDM3MS44OSAtMzcxLjg5LDM3MS44OWwtMTg1Ljk2IDAgLTE4NS45NCAwIC02NzcuMzEgMGMtMzYuNTgsMCAtNjYuNDksLTI5LjkxIC02Ni40OSwtNjYuNDhsMCAtMjM4LjkyYzAsLTM2LjU3IDI5LjkxLC02Ni40OSA2Ni40OSwtNjYuNDlsNjc3LjMxIDAgMTg1Ljk0IDAgOTIuOTkgMGM1MS4xNCwwIDkyLjk4LC00MS44MyA5Mi45OCwtOTIuOTdsLTAuMDMgMGMwLC04OS4wNyAxOC44MiwtMTE2LjggLTczLjcxLC0xNTIuMjNsLTkxLjUyIC0zNS4wMyAtNzM0LjUyIC0yODcuNzdjLTE1NS4xNCwtNzcuMDcgLTIxNS45MywtMTY1Ljg0IC0yMTUuOTMsLTQwOC4yNWwwIC0xMzkuNDdjMCwtMjA0LjU0IDE2Ny4zNCwtMzcxLjg5IDM3MS44OSwtMzcxLjg5bDE4NS45NiAweiIvPg0KICA8cGF0aCBjbGFzcz0iZmlsMTciIGQ9Ik04NzI2LjM1IDE5NjYuNWMtNDMuNDEsMTU3LjIxIC0xODguMDcsMjczLjU0IC0zNTguNiwyNzMuNTRsLTgxMC4yOSAwIC01LjE1IDAgLTIzMy43NyAwYy0zNi41NywwIC02Ni41LC0yOS45NCAtNjYuNSwtNjYuNDlsMCAtMTcyNi41MmMwLC0zNi41NSAyOS45MywtNjYuNDkgNjYuNSwtNjYuNDlsMjMzLjc3IDAgNS4xNSAwIDgxMC4yOSAwYzE3MC41MywwIDMxNS4xOSwxMTYuMzMgMzU4LjYsMjczLjU0IDE0MS41Myw0MDkuMzkgMTQxLjUzLDkwMy4wMyAwLDEzMTIuNDJ6bS0xMTAyLjQgLTE2NS4wNWMwLDUzLjA0IDE1LjU0LDY2Ljc1IDY5LjU5LDY2Ljc1bDQ1MC45OCAwLjA3YzE1My41NSwwLjAyIDIzNS45Nyw2LjY5IDI4MC4yOCwtMjA0Ljc4IDQ3LjcsLTIyNy42MyA0Ny43LC00NzguNzcgMCwtNzA2LjQgLTQ0LjMxLC0yMTEuNDYgLTEyNi43MywtMjA0Ljc5IC0yODAuMjgsLTIwNC43OGwtNDUwLjk4IDAuMDdjLTU0LjA2LDAgLTY5LjU5LDEzLjcxIC02OS41OSw2Ni43NWwwIDk4Mi4zMnoiLz4NCiAgPHBhdGggY2xhc3M9ImZpbDE4IiBkPSJNNTk1MC40IDExMjQuMzVsMTA0OS4yIDBjMzYuNTgsMCA2Ni40OSwyOS45MSA2Ni40OSw2Ni40OWwwIDQwLjRjMCwtMzYuNTkgLTI5LjkxLC02Ni40OSAtNjYuNDksLTY2LjQ5bC0xMDQ5LjIgMCAwIC00MC40em0wIDYyMi4ybDAuMDEgMjguNjIgLTAuMDEgMCAwIDExLjc4IDAuMDEgMjguNjMgLTAuMDEgMGMwLDUxLjE0IDQxLjgzLDkyLjk5IDkyLjk4LDkyLjk5IDMxOC43NSwwIDYzNy40OSwwIDk1Ni4yMiwwIDM2LjU3LDAgNjYuNDksMjkuOTIgNjYuNDksNjYuNDhsMCAtNDAuMzljMCwtMzYuNTcgLTI5LjkyLC02Ni40OCAtNjYuNDksLTY2LjQ4IC0zMTguNzQsMCAtNjM3LjQ4LDAgLTk1Ni4yMiwwIC01MS4xNCwwIC05Mi45OCwtNDEuODQgLTkyLjk4LC05Mi45OWwwIC0yOC42MnptLTM3MS45IC05NTMuN2wwIC00MC40YzAsLTIwNC41NiAxNjcuMzUsLTM3MS45IDM3MS45LC0zNzEuOSAzNDkuNzIsMCA2OTkuNDcsMCAxMDQ5LjIsMCAzNi41OCwwIDY2LjQ5LDI5LjkxIDY2LjQ5LDY2LjQ4bDAgNDAuMzljMCwtMzYuNTYgLTI5LjkxLC02Ni40OCAtNjYuNDksLTY2LjQ4IC0zNDkuNzMsMCAtNjk5LjQ4LDAgLTEwNDkuMiwwIC0yMDQuNTUsMCAtMzcxLjksMTY3LjM1IC0zNzEuOSwzNzEuOTF6Ii8+DQogIDxwYXRoIGNsYXNzPSJmaWwxOCIgZD0iTTIwNDUuNDYgNDQ3LjAzbDAgNDAuMzljMCwtMzYuNTcgLTI5LjkyLC02Ni40OCAtNjYuNDksLTY2LjQ4bC0yMzguOTIgMGMtMzYuNiwwIC02Ni40OSwyOS45MSAtNjYuNDksNjYuNDhsMCAtNDAuMzljMCwtMzYuNTggMjkuOSwtNjYuNDggNjYuNDksLTY2LjQ4bDIzOC45MiAwYzM2LjU3LDAgNjYuNDksMjkuOSA2Ni40OSw2Ni40OHptMCAxMjk5LjUybDAuMDIgMjguNjIgLTAuMDIgMCAwIDExLjc4IDAuMDIgMjguNjMgLTAuMDIgMGMwLDUxLjE0IDQxLjgzLDkyLjk5IDkyLjk1LDkyLjk5IDMxOC43NiwwIDYzNy40OSwwIDk1Ni4yNSwwIDM2LjU2LDAgNjYuNDksMjkuOTIgNjYuNDksNjYuNDhsMCAtNDAuMzljMCwtMzYuNTcgLTI5LjkzLC02Ni40OCAtNjYuNDksLTY2LjQ4IC0zMTguNzYsMCAtNjM3LjQ5LDAgLTk1Ni4yNSwwIC01MS4xMiwwIC05Mi45NSwtNDEuODQgLTkyLjk1LC05Mi45OWwwIC0yOC42MnoiLz4NCiAgPHBhdGggY2xhc3M9ImZpbDE4IiBkPSJNNTU3Ljg1IDM4MC41NWwxODUuOTQgMCA2NzcuMyAwYzM2LjU5LDAgNjYuNDksMjkuOTEgNjYuNDksNjYuNDhsMCA0MC4zOWMwLC0zNi41NiAtMjkuOSwtNjYuNDggLTY2LjQ5LC02Ni40OGwtNjc3LjMgMCAtMTg1Ljk0IDAgLTE4NS45NiAwYy0yMDQuNTYsMCAtMzcxLjg5LDE2Ny4zNSAtMzcxLjg5LDM3MS45MWwwIC00MC40YzAsLTIwNC41NiAxNjcuMzMsLTM3MS45IDM3MS44OSwtMzcxLjlsMTg1Ljk2IDB6bS0xODYuODcgNTQ0LjM1YzIuOTUsMzIuMDUgMTcuNzEsNTAuOTUgNzQuNjUsNzIuNzVsOTEuNTEgMzUuMDIgNzM0LjUzIDI4Ny43N2MxNTUuMTMsNzcuMDggMjE1Ljk0LDE2NS44NCAyMTUuOTQsNDA4LjI1bDAgNDAuMzljMCwtMjQyLjQgLTYwLjgyLC0zMzEuMTYgLTIxNS45NCwtNDA4LjI1bC03MzQuNTMgLTI4Ny43NyAtOTEuNTEgLTM1LjAyYy03Ny40LC0yOS42NCAtNzYuOSwtNTMuODkgLTc0LjY1LC0xMTMuMTR6bS0zNzAuOTcgMTA1MC4xNGwwIC00MC4zOWMwLC0zNi41NyAyOS45MiwtNjYuNDggNjYuNDksLTY2LjQ4bDY3Ny4zIDAgMTg1Ljk0IDAgOTIuOTkgMGM1MS4xNSwwIDkyLjk4LC00MS44NCA5Mi45OCwtOTIuOThsLTAuMDIgMGMwLC0xNC41OCAwLjUxLC0yNy41MSAwLjk0LC0zOS4xIDEuODMsMjAuMDQgLTAuOTQsNDUuMjMgLTAuOTQsNzkuNDlsMC4wMiAwYzAsNTEuMTQgLTQxLjgyLDkyLjk4IC05Mi45OCw5Mi45OGwtOTIuOTkgMCAtMTg1Ljk0IDAgLTY3Ny4zIDBjLTM2LjU3LDAgLTY2LjQ5LDI5LjkyIC02Ni40OSw2Ni40OHoiLz4NCiAgPHBhdGggY2xhc3M9ImZpbDE4IiBkPSJNNzI1Mi4wNiA0ODcuNDNsMCAtNDAuMzljMCwtMzYuNTUgMjkuOTIsLTY2LjQ5IDY2LjQ5LC02Ni40OWwyMzMuNzcgMCA1LjE1IDAgODEwLjI5IDBjMTcwLjUzLDAgMzE1LjE5LDExNi4zMiAzNTguNTksMjczLjU0IDcyLjc4LDIxMC41MiAxMDguMTMsNDQzLjI5IDEwNi4wNiw2NzUuNDQgLTIuMTQsLTIxOC42OCAtMzcuNSwtNDM2Ljc1IC0xMDYuMDYsLTYzNS4wNCAtNDMuMzksLTE1Ny4yMyAtMTg4LjA2LC0yNzMuNTUgLTM1OC41OSwtMjczLjU1bC04MTAuMjkgMCAtNS4xNSAwIC0yMzMuNzcgMGMtMzYuNTcsMCAtNjYuNDksMjkuOTQgLTY2LjQ5LDY2LjQ5em0zNzEuODkgMTMxNC4wM2MwLDUzLjA0IDE1LjU0LDY2Ljc1IDY5LjU5LDY2Ljc1bDQ1MC45OCAwLjA3YzE1My41NSwwLjAxIDIzNS45OCw2LjY3IDI4MC4yOCwtMjA0Ljc4IDIyLjUxLC0xMDcuNDIgMzQuMzksLTIyMC4wNyAzNS42NiwtMzMzLjAxIDEuNDEsMTI2LjQxIC0xMC40NywyNTMuMiAtMzUuNjYsMzczLjQxIC00NC4zLDIxMS40NiAtMTI2LjczLDIwNC43OSAtMjgwLjI4LDIwNC43OGwtNDUwLjk4IC0wLjA3Yy01NC4wNSwwIC02OS41OSwtMTMuNyAtNjkuNTksLTY2Ljc1bDAgLTQwLjM5eiIvPg0KIDwvZz4NCjwvc3ZnPg0K"></header>
<nav id="languages" aria-label="<?= tr('language') ?>">
<?php foreach (languages() as $code => $name) { ?>
<a lang="<?= $code ?>" href="?cms=<?= sourceId() ?>&amp;wm_lang=<?= $code ?>" title="<?= $name ?>" aria-label="<?= $name ?>" data-code="<?= strtoupper($code) ?>"<?= $code === language() ? ' aria-current="true"' : '' ?>><img src="<?= $flags[$code] ?>" alt=""><span><?= $name ?></span></a>
<?php } ?>
</nav>
<main>
<?php if ($problem !== '') { ?>
<h1><?= tr('migration') ?></h1>
<?php if (!empty($GLOBALS['chooseCms'])) { foreach ($GLOBALS['chooseCms'] as $key=>$name) { ?><p><a class="plain" href="?cms=<?= $key ?>&amp;wm_lang=<?= language() ?>"><?= $name ?></a></p><?php } } ?>
<p id="message"><?= htmlspecialchars($problem, ENT_QUOTES, 'UTF-8') ?></p>
<?php if (!empty($GLOBALS['proofFile'])) { ?>
<p><code id="proofFile"><?= $GLOBALS['proofFile'] ?></code></p>
<?php } ?>
<button id="supportCopy" type="button" class="secondary" hidden><?= tr('copy') ?></button>
<script nonce="<?= $nonce ?>">
(()=>{
    const message=document.getElementById('message'),copy=document.getElementById('supportCopy');
    const sync=()=>{copy.hidden=!message.textContent;copy.textContent=<?= json_encode(tr(!empty($GLOBALS['proofFile'])?'copyFilename':'copy')) ?>};
    new MutationObserver(sync).observe(message,{childList:true,subtree:true,characterData:true});
    sync();
    copy.onclick=async()=>{
        const value=document.getElementById('proofFile')?.textContent||message.textContent;
        try{
            await navigator.clipboard.writeText(value);
        }catch{
            const range=document.createRange(),selection=getSelection();
            range.selectNodeContents(document.getElementById('proofFile')||message);selection.removeAllRanges();selection.addRange(range);
            if(!document.execCommand?.('copy')){copy.textContent=<?= json_encode(tr('manualCopy')) ?>;return}
            selection.removeAllRanges();
        }
        if(document.getElementById('proofFile')||message.textContent===value)copy.textContent=<?= json_encode(tr('copied')) ?>;
    };
})();
</script>
<div class="actions"><a href="" class="plain"><?= tr('refresh') ?></a></div>
<?php } else { ?>
<ol id="road" aria-label="<?= tr('steps') ?>">
<li><?= tr('export') ?></li><li><?= tr('send') ?></li><li><?= tr('review') ?></li><li><?= tr('apply') ?></li><li><?= tr('done') ?></li>
</ol>
<svg id="seal" hidden aria-hidden="true" viewBox="0 0 52 52"><circle cx="26" cy="26" r="24"/><path d="M15 27l7 7 15-16" pathLength="100"/></svg>
<div class="head"><h1 id="title"><?= $step ?></h1><span id="step"></span></div>
<noscript><p><?= tr('noscript') ?></p></noscript>
<p id="lead" aria-live="polite"></p>
<div class="site" id="sites" hidden>
<div class="pair" id="fromLine" hidden><span><?= tr('from') ?></span><b id="from"></b></div>
<div class="pair"><span><?= $source ? tr('from') : tr('to') ?></span><b id="host"></b></div>
</div>
<details id="checks" class="<?= $diag['attention'] ? 'attention' : '' ?>"<?= $diag['attention'] ? ' open' : '' ?>>
<summary><?= tr('checks') ?><b><?= $diag['attention'] ? '⚠ '.tr('problem') : '✓ '.tr('ok') ?></b></summary>
<ul>
<?php foreach ($diag['rows'] as [$label,$ok]) { ?>
<li class="<?= $ok ? '' : 'bad' ?>"><span><?= htmlspecialchars($label,ENT_QUOTES,'UTF-8') ?></span><b><?= $ok ? '✓ '.tr('ok') : '⚠ '.tr('problem') ?></b></li>
<?php } if (!$source) { ?>
<li><span><?= tr('available') ?> · storage/backup</span><strong id="diskFree"><?= diskLabel($diag['free']) ?></strong></li>
<li id="mediaSize" hidden><span><?= tr('mediaSpace') ?></span><strong></strong></li>
<li id="mediaFree" hidden><span><?= tr('available') ?> · uploads</span><strong></strong></li>
<?php } ?>
</ul>
<?php if ($source) { ?><p><?= tr('noFiles') ?></p><?php } ?>
<?php if ($diag['note']) { ?><p><?= htmlspecialchars($diag['note'],ENT_QUOTES,'UTF-8') ?></p><?php } ?>
<small>SLAED Migration Tool v<?= toolVersion() ?></small>
</details>
<p id="spaceNote" hidden></p>
<?php if ($source) { ?>
<div id="export" hidden>
<p class="notice"><?= htmlspecialchars(tr(sourceId().'Scope'),ENT_QUOTES,'UTF-8') ?></p>
<details><summary><?= tr('inside') ?></summary>
<?php if (!in_array(sourceId(),HOSTED,true)) { ?><p><?= tr('included') ?></p><?php } ?>
<p><?= tr('excludedInfo') ?></p></details>
<?php if (in_array(sourceId(),HOSTED,true)) { ?>
<?php if ($GLOBALS['sourceInfo']['choices']) { ?>
<p><?= tr('scopes') ?></p><div id="scopeList">
<?php foreach ($GLOBALS['sourceInfo']['choices'] as $k=>$label) { ?>
<label><input type="checkbox" name="scope" value="<?= htmlspecialchars((string)$k,ENT_QUOTES,'UTF-8') ?>"><span><?= htmlspecialchars($k.' · '.$label,ENT_QUOTES,'UTF-8') ?></span></label>
<?php } ?></div><?php } ?>
<?php if (in_array(sourceId(),['bitrix','modx','typo3','instant','evo'],true)) { ?>
<label><input type="checkbox" id="profiles"><span><?= tr('profilesOpt') ?></span></label>
<?php } ?>
<label><input type="checkbox" id="publicOnly"><span><?= tr('publicOnly') ?></span></label>
<?php } ?>
<label id="disk" hidden><input type="checkbox" id="stream"><span><?= tr('stream') ?></span></label>
</div>
<div id="handoff" hidden>
<?php if (in_array(sourceId(),HOSTED,true)) { ?><p class="notice"><?= tr('removeProof') ?></p><?php } ?>
<ol class="tips">
<li><span><?= instruction('place') ?></span></li>
<li><span><?= instruction('sign') ?></span></li>
<li><span><?= instruction('pick') ?></span></li>
</ol>
</div>
<?php } else { ?>
<div id="choose" hidden>
<div id="external">
<label><?= tr('from') ?><select id="format">
<option value="package">.slaed / .wp2sl</option>
<option value="wxr">WordPress.com / WordPress.org · XML (WXR)</option>
<option value="squarespace">Squarespace · XML</option>
<option value="tilda">Tilda · CSV</option>
<option value="wix">Wix CMS · CSV</option><option value="wixrss">Wix Blog · RSS</option><option value="ucoz">uCoz · RSS</option>
</select></label>
<div id="externalFields" hidden><p class="notice" id="fileHint"></p>
<label><?= tr('siteUrl') ?><input type="url" id="origin" placeholder="https://example.org"></label>
</div></div>
<label class="file" id="drop"><b><?= tr('choose') ?></b><span id="filename"><?= tr('drag') ?></span>
<input id="file" type="file" accept=".slaed,.wp2sl" aria-label="<?= tr('fileLabel') ?>"></label>
<div id="externalMap" hidden>
<p id="wxrPreview" hidden></p><div id="columns"></div>
<label><input id="publicFile" type="checkbox"> <?= tr('publicOnly') ?></label>
</div>
<details id="where"><summary><?= tr('where') ?></summary>
<p><?= instruction('getFile') ?></p></details>
</div>
<div id="review" hidden>
<dl id="totals" hidden></dl>
<dl id="counts"></dl>
<details id="more" hidden><summary><?= tr('details') ?></summary>
<dl id="breakdown"></dl><p><?= tr('totalsHelp') ?></p><dl id="versions"></dl></details>
<details class="notice" id="warnings" hidden><summary id="warningTitle"></summary><ul id="alerts"></ul></details>
<details id="restore"><summary><?= tr('howBackup') ?></summary>
<p><?= tr('backupInfo') ?></p></details>
<details id="accounts"><summary><?= tr('howLogin') ?></summary>
<p><?= tr('passwords') ?></p>
<p><?= tr('email') ?></p></details>
<label id="consent"><input id="backup" type="checkbox"><span><?= tr('consent') ?></span></label>
</div>
<div id="finish" hidden>
<ol class="tips">
<li><span><a href="<?= htmlspecialchars(HOME_PATH, ENT_QUOTES) ?>" target="_blank" rel="noopener"><?= tr('visit') ?></a> <?= tr('inspect') ?></span></li>
<li><span><?= tr('saveBoth') ?></span></li>
<li><span><?= tr('cleanupInfo') ?></span></li>
</ol>
</div>
<?php } ?>
<div id="run" hidden><progress id="progress" max="100" aria-label="<?= tr('progress') ?>"></progress>
<div class="meter" role="status"><span id="task"></span><b id="percent"></b></div>
<div id="timing" hidden>
<div><span id="measure"></span><b id="quantity"></b></div>
<div><span><?= tr('elapsed') ?></span><b id="elapsed"></b></div>
<div><span><?= tr('eta') ?></span><b id="eta"></b></div>
</div></div>
<output id="message" role="alert"></output>
<button id="supportCopy" type="button" class="secondary" hidden><?= tr('copy') ?></button>
<script nonce="<?= $nonce ?>">
(()=>{
    const message=document.getElementById('message'),copy=document.getElementById('supportCopy');
    const sync=()=>{copy.hidden=!message.textContent;copy.textContent=<?= json_encode(tr('copy')) ?>};
    new MutationObserver(sync).observe(message,{childList:true,subtree:true,characterData:true});
    sync();
    copy.onclick=async()=>{
        const value=message.textContent;
        try{
            await navigator.clipboard.writeText(value);
        }catch{
            const range=document.createRange(),selection=getSelection();
            range.selectNodeContents(message);selection.removeAllRanges();selection.addRange(range);
            if(!document.execCommand?.('copy')){copy.textContent=<?= json_encode(tr('manualCopy')) ?>;return}
            selection.removeAllRanges();
        }
        if(message.textContent===value)copy.textContent=<?= json_encode(tr('copied')) ?>;
    };
})();
</script>
<div class="actions">
<form method="post" id="report" hidden>
<input type="hidden" name="wm_lang" value="<?= language() ?>">
<input type="hidden" name="op" value="report"><input type="hidden" name="token" value="<?= htmlspecialchars($token, ENT_QUOTES) ?>">
<input type="hidden" name="job" id="reportjob"><button type="submit" class="secondary"><?= tr('csv') ?></button>
<button type="button" class="secondary" id="txt"><?= tr('txt') ?></button>
</form>
<button id="clear" class="secondary" hidden><?= tr('other') ?></button>
<button id="go" hidden><svg viewBox="0 0 20 20" aria-hidden="true"><path id="icon" d="M2 10h16m-6-6 6 6-6 6"/></svg><span id="goText"></span></button>
</div>
<?php } ?>
</main>
<footer><a href="https://slaed.net" target="_blank" rel="noopener noreferrer">SLAED CMS</a> © 2005-<?= date('Y') ?> Eduard Laas. Released under the MIT License.</footer>
</article>
<?php if ($problem === '') { ?>
<script nonce="<?= $nonce ?>">
'use strict';
const source=<?= $source ? 'true' : 'false' ?>,token=<?= json_encode($token, JSON_HEX_TAG) ?>;
const L=<?= json_encode(browserTexts(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>;
const technical=<?= json_encode(['tool'=>toolVersion(),'php'=>PHP_VERSION,'version'=>$diag['version'],'ready'=>$diag['ready'],
    'attention'=>$diag['attention'],'note'=>$diag['note']], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>;
const fmt=(key,...args)=>L[key].replace(/\{(\d+)\}/g,(_,n)=>args[n]);
const site=<?= json_encode($source ? '' : HOME_PATH,JSON_HEX_TAG | JSON_HEX_AMP) ?>;
const el=id=>document.getElementById(id),go=el('go'),clear=el('clear'),msg=el('message'),bar=el('progress'),file=el('file');
let state={},busy=false,chosen=null;
const captions={start:L.start,user:L.user,cat:L.cat,tag:L.tag,post:L.post,page:L.page,comment:L.comment,pending:L.pending,
photo:L.photo,excluded:L.excluded,parents:L.parents,replies:L.replies,body:L.body,
created:L.created,covers:L.covers,publish:L.publish,finalize:L.finalize,scan:L.scan,upload:L.upload};
const mb=n=>n<1048576?Math.ceil(n/1024)+' '+L.kB:(n/1048576).toLocaleString(document.documentElement.lang,{minimumFractionDigits:1,maximumFractionDigits:1})+' '+L.mB;
const show=(id,visible)=>el(id)?.toggleAttribute('hidden',!visible);
const icons={next:'M2 10h16m-6-6 6 6-6 6',down:'M10 2v11m-5-5 5 5 5-5M3 13v4h14v-4',up:'M10 13V2M5 7l5-5 5 5M3 13v4h14v-4'};
el('host').textContent=location.host+(location.pathname.replace(/\/[^/]*$/,'')||'');
const locale=document.documentElement.lang;
const integer=n=>Number(n).toLocaleString(locale);
const bytes=n=>n==null?L.unknown:n>=1073741824?(n/1073741824).toLocaleString(locale,{maximumFractionDigits:2})+' '+L.byteGB:mb(n);
const duration=n=>{
    if(n==null||!Number.isFinite(n))return L.unknown;
    const s=Math.max(0,Math.floor(n));
    return [Math.floor(s/3600),Math.floor(s/60)%60,s%60].map(v=>String(v).padStart(2,'0')).join(':');
};
function warnClose(e){e.preventDefault();e.returnValue=''}
let clock=null;
function stopTiming(){
    if(clock)clearInterval(clock.id);
    clock=null;
    window.removeEventListener('beforeunload',warnClose);
    show('timing',false);
}
function tick(){
    if(!clock)return;
    const t=(performance.now()-clock.start)/1000;
    el('elapsed').textContent=duration(t+clock.elapsed);
    // Avoid projecting early setup or the manifest scan over the whole site.
    const setup=clock.phase==='import'&&['ready','user','cat','parents','tag'].includes(state.phase);
    const early=clock.phase==='scan'&&clock.at<clock.max*0.05;
    if(setup||early){
        clock.base=clock.at;
        clock.sample=performance.now();
    }
    const delta=clock.at-clock.base;
    const sample=(performance.now()-(clock.sample||clock.start))/1000;
    const left=clock.max-clock.at;
    el('eta').textContent=delta>0&&clock.max>0&&sample>=0.5&&(clock.phase!=='import'||delta>=Math.min(500,clock.max*0.02))
        ?duration(Math.ceil(sample*Math.max(0,left)/delta)):L.calculating;
}
function timing(phase,at,max,elapsed=0){
    if(!busy)return;
    if(!clock||phase!==clock.phase){
        stopTiming();
        window.addEventListener('beforeunload',warnClose);
        clock={phase,start:performance.now(),at,base:at,max,elapsed,id:setInterval(tick,500)};
    }
    clock.at=at;clock.max=max;
    const isFile=phase==='scan'||phase==='upload';
    const pretty=isFile?bytes:integer;
    el('measure').textContent=isFile?captions[phase]:phase==='export'?L.records:L.operations;
    el('quantity').textContent=max?fmt('of',pretty(at),pretty(max)):pretty(at);
    show('timing',true);
    tick();
}
function spaceInfo(){
    const review=state.phase==='ready';
    const note=el('spaceNote');
    const space=state.free;
    const disks=state.mediaFree||[];
    el('diskFree').textContent=bytes(space);
    let hint=space==null?L.diskNote:'';
    show('mediaSize',review);show('mediaFree',review);
    if(review){
        el('mediaSize').lastElementChild.textContent=bytes(state.mediaBytes||0);
        const available=disks.length===2&&disks.every(Number.isFinite)?Math.min(...disks):null;
        el('mediaFree').lastElementChild.textContent=bytes(available);
        if(available==null)hint=L.diskNote;
        else if(available<=(state.mediaBytes||0))hint=L.estimate;
    }else if(chosen&&space!=null&&space<=chosen.size-(state.pos||0))hint=L.lowSpace;
    note.textContent=hint;
    show('spaceNote',!!hint);
    el('checks').classList.toggle('attention',technical.attention||!!hint);
    el('checks').querySelector('summary b').textContent=(technical.attention||hint)?'⚠ '+L.problem:'✓ '+L.ok;
}
function reportData(){
    const s=state.stats||{};
    const totals=[[L.moved,s.moved],[L.omitted,s.omitted],[L.errors,s.errors],[L.warningCount,s.warnings||0],[L.duration,duration(state.seconds)]];
    const breakdown=[[L.excluded,s.excluded||0],[L.profileSkip,s.profileSkip],[L.imageSkip,s.imageSkip],[L.photo,s.pictures],[L.cat,s.cat||0],[L.tag,s.tag||0]];
    if(s.held)totals.splice(1,0,[L.heldCount,s.held]);
    const origin=(state.label||'CMS')+(state.version?' '+state.version:'')+(state.php?' · PHP '+state.php:'');
    const system=[[L.from,origin],[L.to,technical.version+' · PHP '+technical.php],['Migration Tool','v'+technical.tool]];
    return {totals,breakdown,system};
}
function rows(id,list){
    const area=el(id);
    area.replaceChildren();
    for(const [label,value] of list){
        const dt=document.createElement('dt'),dd=document.createElement('dd');
        dt.textContent=label;dd.textContent=value??L.unknown;
        if(value>0&&label===L.errors)dd.className='error';
        if(value>0&&[L.omitted,L.warningCount,L.heldCount].includes(label))dd.className='warn';
        area.append(dt,dd);
    }
}
function reportText(){
    const {totals,breakdown,system}=reportData();
    const pairs=data=>data.map(([label,value])=>label+' — '+(value??L.unknown));
    const details=Array.from(el('counts').querySelectorAll('dt'),dt=>[dt.textContent,dt.nextElementSibling.textContent]);
    const lines=[(state.label||'CMS')+' → SLAED CMS',L.complete,'',L.from+' — '+state.home,L.to+' — '+el('host').textContent,
        L.finishTime+' — '+(state.finished?new Date(state.finished*1000).toISOString():L.unknown),'',
        ...pairs(totals),'',...pairs(details),...pairs(breakdown),L.totalsHelp,'',L.system,...pairs(system)];
    if(el('alerts').childElementCount)lines.push('',L.notes,...Array.from(el('alerts').children,item=>'• '+item.textContent));
    return lines.map(line=>line.replace(/[\u0000-\u001f]/g,' ')).join('\r\n')+'\r\n';
}
function saveReport(){
    if(state.phase!=='done')return;
    const link=document.createElement('a');
    link.href=URL.createObjectURL(new Blob(['\ufeff',reportText()],{type:'text/plain;charset=utf-8'}));
    link.download='migration-slaed-'+locale+'.txt';
    document.body.append(link);link.click();link.remove();
    setTimeout(()=>URL.revokeObjectURL(link.href),30000);
}
function step(number,title,lead,fields=[]){
    el('title').textContent=title;
    el('lead').textContent=lead;
    el('step').textContent=fmt('step',number);
    for(const [i,li] of [...el('road').children].entries()){
        li.tabIndex=0;li.setAttribute('aria-label',li.textContent);li.classList.toggle('past',i+1<number);
        if(i+1===number)li.setAttribute('aria-current','step');else li.removeAttribute('aria-current');
    }
    for(const id of ['sites','fromLine','export','handoff','choose','review','finish','report','run','seal','go','clear'])show(id,fields.includes(id));
    show('step',!fields.includes('seal'));
    show('checks',fields.includes('export')||fields.includes('choose')||number===3&&fields.includes('review'));
    show('spaceNote',false);
    go.className='';clear.className='secondary';
}
function action(text,fn,icon='next'){
    el('goText').textContent=text;el('icon').setAttribute('d',icons[icon]);go.hidden=false;go.onclick=()=>run(fn);
}
function meter(label,n,hint=''){
    show('run',true);
    if(n===null)bar.removeAttribute('value');else bar.value=n;
    el('task').textContent=label;el('percent').textContent=hint||(n===null?'':n+' %');
}
async function request(op,fields={}){
    const data=new FormData();
    if(source&&el('publicOnly')){
        data.append('scope',[...document.querySelectorAll('input[name=scope]:checked')].map(e=>e.value).join(','));
        data.append('profiles',el('profiles')?.checked?'1':'0');
    }
    for(const [k,v] of Object.entries({op,token,wm_lang:document.documentElement.lang,job:state.key||'',...fields}))data.append(k,v);
    const res=await fetch(location.pathname+location.search,{method:'POST',body:data,credentials:'same-origin',cache:'no-store',redirect:'error'});
    const type=res.headers.get('content-type')||'';
    if(!res.ok){
        if(res.status===403)throw new Error(L.auth);
        if(res.status===413)throw Object.assign(new Error(L.tooBig),{status:413});
        if(type.startsWith('text/plain'))throw new Error((await res.text()).slice(0,320));
        throw new Error(fmt('http',res.status));
    }
    if(source&&res.headers.get('X-WM-Cursor'))return res;
    if(!type.includes('application/json'))throw new Error(L.checkLogin);
    state=await res.json();
    return state;
}
async function run(fn){
    if(busy)return;
    busy=true;el('languages').inert=true;go.disabled=clear.disabled=true;msg.textContent='';
    try{await fn()}catch(e){
        if(e.name==='AbortError'&&source){startExport();return}
        show('run',false);
        if(source)startExport();
        else{
            el('title').textContent=L.paused;
            const verifying=state.phase==='scan';
            el('lead').textContent=verifying?L.replaceFile:L.resumeHelp;
            // Keep the staging area removable until the first import transaction.
            if(verifying||state.phase==='upload'){
                clear.textContent=L.other;
                show('clear',true);
            }
        }
        msg.textContent=e.name==='TypeError'?L.network:e.message;
        action(source?L.again:L.status,source?download:()=>location.reload());
    }finally{stopTiming();busy=false;el('languages').inert=false;go.disabled=clear.disabled=false}
}
function startExport(){
    step(1,L.export,L.intro,['sites','export']);
    show('disk',!!window.showSaveFilePicker);
    if(!technical.ready){msg.textContent=technical.note||L.problem;action(L.refresh,()=>location.reload());return}
    action(L.download,download,'down');
}
// Limit in-memory buffering and release the temporary file after the browser has saved it.
async function spool(){
    if(!navigator.storage?.getDirectory||!globalThis.crypto?.getRandomValues)return null;
    const root=await navigator.storage.getDirectory();
    const dir=await root.getDirectoryHandle('slaed-wp-export',{create:true});
    const stamp=Date.now();
    const key=stamp+'-'+Array.from(crypto.getRandomValues(new Uint32Array(4))).join('-')+'.part';
    if(dir.keys)for await(const file of dir.keys()){
        if(/^\d{13}(-\d+){4}\.part$/.test(file)&&stamp-Number(file.split('-')[0])>86400000)
            await dir.removeEntry(file).catch(()=>{});
    }
    const handle=await dir.getFileHandle(key,{create:true});
    const remove=()=>dir.removeEntry(key).catch(()=>{});
    if(!handle.createWritable){await remove();return null}
    return {handle,remove};
}
async function download(){
    if(el('scopeList')&&!document.querySelector('input[name=scope]:checked')){msg.textContent=L.scopes;return}
    if(el('publicOnly')&&!el('publicOnly').checked){msg.textContent=L.publicOnly;return}
    let name='<?= $source ? sourceId() : 'site' ?>-'+new Date().toISOString().slice(0,10)+'.slaed';
    let cursor='',size=0,writer=null,temp=null,media=false;
    const parts=[];
    if(el('stream').checked&&window.showSaveFilePicker){
        const handle=await showSaveFilePicker({suggestedName:name});
        name=handle.name;
        writer=await handle.createWritable();
    }
    step(1,L.collect,L.waitFile,['run']);
    timing('export',0,0);
    meter(L.start,null);
    try{
        while(cursor!=='done'){
            const res=await request('export',{cursor});
            cursor=res.headers.get('X-WM-Cursor');
            const part=await res.arrayBuffer();
            size+=part.byteLength;
            if(!writer&&size>33554432&&temp===null){
                try{
                    temp=await spool()||false;
                    if(temp){
                        writer=await temp.handle.createWritable();
                        for(const chunk of parts)await writer.write(chunk);
                        parts.length=0;
                    }
                }catch{throw new Error(L.localSpace)}
            }
            if(writer){
                try{await writer.write(part)}catch{throw new Error(L.localSpace)}
            }else{
                if(size>536870912)throw new Error(L.localSpace);
                parts.push(part);
            }
            if(!media&&res.headers.get('X-WM-Stage')==='photo'){
                media=true;
                clock.base=Number(res.headers.get('X-WM-Count'))-1;
                clock.sample=performance.now();
            }
            const total=Number(res.headers.get('X-WM-Total')),count=Math.max(0,Number(res.headers.get('X-WM-Count'))-1);
            const percent=total?Math.min(cursor==='done'?100:99,Math.floor(count*100/total)):null;
            timing('export',count,total);
            meter(captions[res.headers.get('X-WM-Stage')]||L.ending,percent,bytes(size)+(percent===null?'':' · '+percent+' %'));
        }
        if(writer){
            try{await writer.close()}catch{throw new Error(L.localSpace)}
        }
        if(!writer||temp){
            const link=document.createElement('a');
            const content=temp?await temp.handle.getFile():new Blob(parts,{type:'application/octet-stream'});
            if(content.size!==size)throw new Error(L.localSpace);
            link.href=URL.createObjectURL(content);
            link.download=name;document.body.append(link);link.click();link.remove();
            const release=()=>{URL.revokeObjectURL(link.href);if(temp)temp.remove()};
            setTimeout(release,120000);
            window.addEventListener('pagehide',release,{once:true});
        }
    }catch(e){
        if(writer)await writer.abort().catch(()=>{});
        if(temp)await temp.remove();
        throw e;
    }
    step(2,L.handoff,fmt('saved',name,mb(size)),['handoff']);
    go.className='secondary';action(L.redownload,download,'down');
}
function summary(p){
    const stats=state.stats||{},done=p==='done';
    const list=done?['post','page','created','covers','comment','pending']:['post','page','user','photo','cat','tag','comment','pending'];
    el('counts').replaceChildren();el('alerts').replaceChildren();
    for(const key of list){
        const dt=document.createElement('dt'),dd=document.createElement('dd');
        dt.textContent=captions[key];dd.textContent=key==='comment'?(stats.comment||0)+(stats.pending||0):stats[key]||0;el('counts').append(dt,dd);
    }
    show('totals',done);show('more',done);
    if(done){
        const {totals,breakdown,system}=reportData();
        rows('totals',totals);rows('breakdown',breakdown);
        rows('versions',system);
    }else spaceInfo();
    const notes=[...(state.warnings||[])];
    if(stats.held)notes.unshift(fmt('heldNotice',stats.held));
    if(stats.excluded)notes.unshift(fmt('skipped',stats.excluded));
    if(stats.warnings>state.warnings?.length)notes.push(fmt('first',state.warnings.length,stats.warnings));
    if(state.flags?.rename)notes.unshift(L.taken);
    for(const note of notes){const li=document.createElement('li');li.textContent=note;el('alerts').append(li)}
    show('warnings',notes.length>0);
    el('warnings').open=done?!!stats.held:!!state.flags?.skipUser;
    el('warningTitle').textContent=L.changes;
    if(done)el('warningTitle').textContent=L.notes;
    for(const id of ['restore','accounts','consent'])show(id,p==='ready');
}
function render(){
    const p=state.phase;
    el('reportjob').value=state.key||'';
    el('from').textContent=(state.label?state.label+' '+(state.version||'')+' · ':'')+(state.home||'');
    clear.textContent=L.other;
    if(p==='idle'||p==='upload'){
        const resumed=p==='upload';
        step(2,resumed?L.resumeTitle:L.uploadTitle,
            resumed?fmt('same',mb(state.pos),mb(state.size)):
            L.uploadInfo,['sites','choose']);
        show('clear',resumed);
        spaceInfo();
        action(resumed?L.resumeUpload:L.check,upload,'up');
    }else if(p==='ready'){
        step(3,L.reviewTitle,L.reviewInfo,['sites','fromLine','review','clear']);
        summary(p);
        action(L.begin,async()=>{
            if(!el('backup').checked){msg.textContent=L.confirmBackup;el('backup').focus();return}
            timing('import',0,0);
            await request('apply',{confirm:'backup'});await advance();
        });
    }else if(p==='duplicate'){
        step(3,L.duplicate,L.duplicateInfo,['sites','fromLine','clear']);
        clear.textContent=L.clear;
    }else if(p==='done'){
        step(5,L.complete,fmt('added',el('host').textContent)+(state.stats?.created?' '+L.reset:''),['seal','review','finish','report','clear']);
        summary(p);clear.className='';clear.textContent=L.clear;
    }else{
        const check=p==='scan';
        const n=Math.min(99,Math.floor(100*(check?state.pos/state.size:state.done/Math.max(1,state.total))));
        step(check?3:4,check?L.scan:L.import,
            busy?L.wait:L.resumeInfo,['run']);
        meter(captions[p]||L.start,n);
        timing(check?'scan':'import',check?state.pos:state.done,check?state.size:state.total,check?0:state.seconds||0);
        if(!busy){
            show('clear',check);
            action(L.resume,advance);
        }
    }
}
async function advance(){
    while(!['done','ready','duplicate'].includes(state.phase)){
        render();await request('next');
    }
    render();
}
async function upload(){
    if(!chosen||!chosen.size){msg.textContent=el('format').value==='package'?L.select:file.multiple?L.badWxr:L.badExternal;file.focus();return}
    let input=chosen;
    if(el('format').value!=='package'){
        el('choose').inert=true;
        try{input=await convertFile(chosen)}
        catch(e){msg.textContent=e.message;return}
        finally{el('choose').inert=false}
    }
    timing('upload',state.pos||0,input.size);
    if(!globalThis.crypto?.subtle)throw new Error(L.https);
    // The footer covers the entire package and the SHA-256 hashes of its media.
    const sample=await new Blob([input.slice(0,65536),input.slice(-65536)]).arrayBuffer();
    const digest=await crypto.subtle.digest('SHA-256',sample);
    const fingerprint=Array.from(new Uint8Array(digest),n=>n.toString(16).padStart(2,'0')).join('');
    if(state.phase==='idle')await request('begin',{bytes:input.size,fingerprint});
    if(state.size!==input.size||state.fingerprint!==fingerprint){msg.textContent=L.different;return}
    step(2,L.upload,L.uploadWait,['run']);
    let chunk=Math.min(state.chunkSize||262144,input.size>=8388608?2097152:262144);
    while(state.phase==='upload'){
        timing('upload',state.pos,input.size);
        meter(L.upload,Math.floor(state.pos/state.size*100));
        try{
            await request('chunk',{offset:state.pos,part:input.slice(state.pos,state.pos+chunk)});
        }catch(e){
            if(e.status!==413||chunk<=65536)throw e;
            chunk=Math.floor(chunk/2);
        }
    }
    await advance();
}
/* FILE_IMPORT */
async function choose(list){
    const input=list[0];
    if(formats[el('format').value]==='WXR')return chooseExternal(input,[...list]);
    if(el('format').value!=='package')return chooseExternal(input);
    const valid=input&&input.size>0&&/\.(?:slaed|wp2sl)$/i.test(input.name);
    chosen=valid?input:null;
    el('filename').textContent=valid?input.name+' · '+mb(input.size):L.drag;
    msg.textContent=valid?'':L.wrong;
    if(state.phase==='upload'||state.phase==='idle')spaceInfo();
}
el('txt').onclick=saveReport;
if(source)startExport();
else{
    el('format').onchange=changeFormat;
    file.onchange=()=>choose(file.files);
    const drop=el('drop');
    drop.ondragover=e=>{e.preventDefault();drop.classList.add('drag')};
    drop.ondragleave=()=>drop.classList.remove('drag');
    drop.ondrop=e=>{e.preventDefault();drop.classList.remove('drag');choose(e.dataTransfer.files)};
    el('backup').onchange=()=>{msg.textContent=''};
    clear.onclick=()=>run(async()=>{
        const done=state.phase==='done';
        if(!confirm(done?L.deleteAsk:
            L.confirmCancel))return;
        await request('clear');file.value='';chosen=null;el('backup').checked=false;el('filename').textContent=L.drag;
        if(done){
            step(5,L.done,L.clean,['seal']);
            action(L.open,()=>location.assign(site));
        }else {el('format').value='package';changeFormat();render()}
    });
    step(2,L.import,L.loading);
    run(async()=>{await request('status')}).then(()=>{if(state.phase)render()});
}
</script>
<?php } ?>
</body></html>
<?php
}
