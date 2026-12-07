const assert=require('node:assert/strict'),fs=require('node:fs'),vm=require('node:vm');
const source=fs.readFileSync('assets/js/psr-itinerari/theme.js','utf8');
function palette(shared,header,admin){
  const values={},root={style:{setProperty:(k,v)=>values[k]=v}};
  const head={},button={};
  const document={documentElement:root,readyState:'complete',querySelector:s=>s==='.it-header-center-wrapper'&&header?head:s==='body.wp-admin .button-primary'&&admin?button:null};
  const window={getComputedStyle:e=>e===root?{getPropertyValue:()=>shared||''}:{backgroundColor:e===head?header:admin},addEventListener(){}};
  vm.runInNewContext(source,{window,document});
  assert.equal(window.psrItinAccent(),values['--pit-theme-accent']);
  return values;
}
function channels(c){return c.match(/\d+/g).map(Number);}
function contrast(c){const v=channels(c).map(x=>{x/=255;return x<=.04045?x/12.92:((x+.055)/1.055)**2.4;});return 1.05/(.2126*v[0]+.7152*v[1]+.0722*v[2]+.05);}
for(const c of ['#07539b','#006650','#91355a','#f7c452','#ffffff','#000000','rgb(245, 180, 90)']){
  const p=palette(c);
  assert(contrast(p['--pit-theme-accent'])>=4.7-1e-10,c+' insufficient contrast');
  assert.equal(p['--pit-theme-brand'].slice(0,4),'rgb(');
  assert(p['--pit-theme-soft']&&p['--pit-theme-ink']);
}
assert.equal(palette('rgb(7, 83, 155)')['--pit-theme-accent'],'rgb(7, 83, 155)');
assert.equal(palette('', 'rgb(29, 100, 70)')['--pit-theme-brand'],'rgb(29, 100, 70)');
assert.equal(palette('', '', 'rgb(34, 113, 177)')['--pit-theme-brand'],'rgb(34, 113, 177)');
assert.equal(palette('rgba(0, 0, 0, 0)')['--pit-theme-brand'],'rgb(36, 92, 159)');
console.log('PSR itinerary theme palette smoke passed');
