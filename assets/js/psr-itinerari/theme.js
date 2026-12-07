(function(){
'use strict';
const root=document.documentElement;
if(!root||!window.getComputedStyle)return;
const fallback=[36,92,159];
function parseColor(value){
    const s=String(value||'').trim();
    const hex=s.match(/^#([0-9a-f]{3}|[0-9a-f]{6})$/i);
    if(hex){const h=hex[1].length===3?hex[1].split('').map(v=>v+v).join(''):hex[1];return [0,2,4].map(i=>parseInt(h.slice(i,i+2),16));}
    const m=s.match(/^rgba?\(\s*(\d+(?:\.\d+)?)\s*[, ]\s*(\d+(?:\.\d+)?)\s*[, ]\s*(\d+(?:\.\d+)?)(?:\s*[,/]\s*(\d+(?:\.\d+)?))?\s*\)$/i);
    if(!m||(m[4]!==undefined&&Number(m[4])<0.99))return null;
    const c=m.slice(1,4).map(Number);
    return c.every(v=>Number.isFinite(v)&&v>=0&&v<=255)?c:null;
}
function rgb(c){return 'rgb('+c.map(Math.round).join(', ')+')';}
function mix(a,b,t){return a.map((v,i)=>Math.round(v+(b[i]-v)*t));}
function luminance(c){const v=c.map(x=>{x=x/255;return x<=0.04045?x/12.92:Math.pow((x+0.055)/1.055,2.4);});return 0.2126*v[0]+0.7152*v[1]+0.0722*v[2];}
function safe(c){let a=c.map(Math.round);for(let i=0;i<32&&(1.05/(luminance(a)+0.05))<4.7;i++)a=mix(a,[0,0,0],0.07);return a;}
function resolve(){
    // Same public header color already exposed by PSR's global theme.
    const shared=parseColor(window.getComputedStyle(root).getPropertyValue('--psr-institution-color'));
    if(shared)return shared;
    for(const selector of ['.it-header-center-wrapper','.it-header-navbar-wrapper','.it-header-slim-wrapper']){
        const el=document.querySelector(selector);
        if(el){const c=parseColor(window.getComputedStyle(el).backgroundColor);if(c)return c;}
    }
    // Admin wizard: reuse WordPress's own selected administration scheme.
    const button=document.querySelector('body.wp-admin .button-primary');
    if(button){const c=parseColor(window.getComputedStyle(button).backgroundColor);if(c)return c;}
    return fallback;
}
function sync(){
    const brand=resolve(),accent=safe(brand),white=[255,255,255];
    const colors={brand:rgb(brand),accent:rgb(accent),ink:rgb(mix(brand,[18,33,46],0.70)),
        muted:rgb(mix(brand,[51,65,81],0.85)),soft:rgb(mix(brand,white,0.94)),tint:rgb(mix(brand,white,0.86)),
        border:rgb(mix(brand,white,0.81)),line:rgb(mix(brand,white,0.62)),shadow:'rgba('+brand.map(Math.round).join(', ')+', 0.12)'};
    Object.keys(colors).forEach(k=>root.style.setProperty('--pit-theme-'+k,colors[k]));
    return colors.accent;
}
// Resolve at use time for SVG layers, even if the global theme loaded later.
window.psrItinAccent=function(){return sync();};
sync();
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',sync,{once:true});
window.addEventListener('load',sync,{once:true});
})();
