/* Isolated JS test: fake DOM and fake camera, no hardware or permissions required. */
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const source=fs.readFileSync('assets/js/psr-camera.js','utf8');
function env(){
  class E {
    constructor(tag){this.tag=tag;this.children=[];this.handlers={};this.open=false;this.isConnected=true;this.videoWidth=640;this.videoHeight=480;this.readyState=3;}
    addEventListener(n,f){(this.handlers[n]??=[]).push(f);}
    removeEventListener(n,f){this.handlers[n]=(this.handlers[n]||[]).filter(v=>v!==f);}
    fire(n){(this.handlers[n]||[]).slice().forEach(f=>f({preventDefault(){}}));}
    appendChild(e){this.children.push(e);}
    setAttribute(){}
    showModal(){this.open=true;}
    close(){this.open=false;this.fire('close');}
    remove(){this.isConnected=false;}
    focus(){}
    play(){return Promise.resolve();}
    getContext(){return {drawImage(){}};}
    toBlob(f){f({type:'image/jpeg',size:20});}
  }
  const doc=new E('document');doc.body=new E('body');doc.visibilityState='visible';doc.createElement=t=>new E(t);
  const win=new E('window');win.isSecureContext=true;
  const requests=[];const nav={mediaDevices:{getUserMedia(o){assert.equal(o.audio,false);assert.equal(o.video.facingMode.ideal,'environment');return new Promise((ok,no)=>requests.push({ok,no}));}}};
  vm.runInNewContext(source,{window:win,document:doc,navigator:nav,setTimeout,clearTimeout,Error,Math});
  return {win,doc,requests};
}
const tick=()=>new Promise(r=>setImmediate(r));
function stream(){const track={stopped:false,stop(){this.stopped=true;},addEventListener(){}};return {track,getTracks:()=>[track],getVideoTracks:()=>[track]};}
(async()=>{
  const {win,doc,requests}=env();
  const promise=win.psrCapturePhoto(),dialog=doc.body.children[0],status=dialog.children[1],controls=dialog.children[3];
  doc.visibilityState='hidden';doc.fire('visibilitychange');
  const first=stream();requests[0].ok(first);doc.visibilityState='visible';doc.fire('visibilitychange');await tick();
  assert.equal(dialog.open,true);assert.equal(controls.children[0].disabled,false);
  controls.children[0].fire('click');
  assert.equal((await promise).type,'image/jpeg');assert.equal(first.track.stopped,true);assert.equal(dialog.open,false);
  const denied=win.psrCapturePhoto(),d2=doc.body.children[1],c2=d2.children[3];
  requests[1].no({name:'NotAllowedError'});await tick();
  assert.equal(d2.open,true);assert.match(d2.children[1].textContent,/negato/);assert.equal(c2.children[1].hidden,false);
  c2.children[1].fire('click');const next=stream();requests[2].ok(next);await tick();
  assert.equal(c2.children[0].disabled,false);c2.children[2].fire('click');assert.equal(await denied,null);assert.equal(next.track.stopped,true);
  const cancelled=win.psrCapturePhoto(),d3=doc.body.children[2];d3.children[3].children[2].fire('click');
  const late=stream();requests[3].ok(late);await tick();assert.equal(await cancelled,null);assert.equal(late.track.stopped,true);
  let nativeCalls=0;
  const fallback=win.psrCapturePhoto(()=>{nativeCalls++;}),d4=doc.body.children[3],c4=d4.children[3];
  assert.equal(c4.children[3].hidden,true);
  requests[4].no({name:'NotAllowedError'});await tick();
  assert.equal(c4.children[3].hidden,false);assert.equal(nativeCalls,0);
  c4.children[3].fire('click');
  assert.equal(await fallback,null);assert.equal(nativeCalls,1);assert.equal(d4.open,false);
  // Check that both real forms invoke the camera module, not merely the file picker.
  for(const name of ['segnalazione','assistenza']){
    const form=fs.readFileSync('assets/js/'+name+'.js','utf8');
    assert.match(form,/window\.psrCapturePhoto\(function/);
    assert.match(form,/if \(blob\) pickPhotos/);
    assert.match(form,/if \(nativeSelected\) return/);
  }
  console.log('PASS: camera permission, retry, capture, cancellation and explicit native fallback');
})().catch(e=>{console.error(e);process.exit(1);});
