'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const path=require('node:path');
const handlers={}, jqueryHandlers={}, alerts=[];
function jquery(){return {on:(name,fn)=>{jqueryHandlers[name]=fn;}};}
const document={
    addEventListener:(name,fn)=>{handlers[name]=fn;},
    querySelector:()=>({getClientRects:()=>[1]})
};
function model(type,filename) { return {get:k=>({type,mime:type==='image'?'image/png':'application/pdf'})[k],toJSON:()=>({type,filename})}; }
function selection(){
    return {models:[],listeners:{},on(name,fn){this.listeners[name]=fn;},
        add(m){this.models.push(m);if(this.listeners.add)this.listeners.add(m);},
        remove(m){this.models=this.models.filter(item=>item!==m);}};
}
function Select(options){this.options=options||{};this.handlers={};this.s=selection();this.selected=0;this.initialize();}
Select.prototype.initialize=function(){};
Select.prototype.state=function(){return {id:this.options.state||'library',get:k=>k==='selection'?this.s:null};};
Select.prototype.on=function(name,fn){(this.handlers[name]||=[]).push(fn);return this;};
Select.prototype.trigger=function(name){if(name==='select')this.selected++;for(const fn of this.handlers[name]||[])fn();return this;};
const window={jQuery:jquery,wp:{media:{view:{MediaFrame:{Select}}}},alert:s=>alerts.push(s)};
vm.runInNewContext(fs.readFileSync(path.join(__dirname,'../inc/admin-js/psr-image-guard.js'),'utf8'),{window,document});
let img=new Select({library:{type:'image'}});
let pdf=model('application','file.pdf'),png=model('image','file.png');
img.trigger('open');img.s.add(pdf);
assert.equal(alerts.length,0); // preselection is not a user confirmation
img.trigger('select');assert.equal(img.selected,0);assert.match(alerts.at(-1),/esclusivamente immagini/);
img.s.models=[png];img.trigger('select');assert.equal(img.selected,1);
const incomplete={get:()=>undefined,toJSON:()=>({id:42})};
const before=alerts.length;
img.s.models=[incomplete];img.trigger('select');assert.equal(img.selected,2);assert.equal(alerts.length,before);
const loading={get:k=>k==='uploading'?true:undefined,toJSON:()=>({id:43})};
img.s.models=[loading];img.trigger('select');assert.equal(img.selected,3);assert.equal(alerts.length,before);
const modern={get:k=>k==='mime'?'image/heic':undefined,toJSON:()=>({filename:'photo.heic'})};
img.s.models=[modern];img.trigger('select');assert.equal(img.selected,4);
img.s.models=[pdf];img.trigger('select');assert.equal(img.selected,4);
let prevented=0;
function event(file){return {target:{type:'file',files:[file],closest:()=>true,value:'fake'},preventDefault(){prevented++;},stopImmediatePropagation(){}};}
handlers.change(event({name:'file.pdf',type:'application/pdf'}));assert.equal(prevented,1);
handlers.change(event({name:'file.png',type:'image/png'}));assert.equal(prevented,1);
for(const [name,type] of [['image.heic','image/heic'],['image.avif','image/avif'],['image.psd','application/vnd.adobe.photoshop'],['image.jxl','image/jxl'],['unknown.raw','application/octet-stream'],['unknown.tga','']]){
    handlers.change(event({name,type}));assert.equal(prevented,1);
}
img.trigger('close');
let docs=new Select({library:{}});docs.trigger('open');docs.s.add(pdf);docs.trigger('select');
assert.equal(docs.selected,1);handlers.change(event({name:'doc.pdf',type:'application/pdf'}));assert.equal(prevented,1);
docs.trigger('close');
let gallery=new Select({library:{type:'image'},multiple:'add'});
jqueryHandlers.cmb_media_modal_init(null,{fieldData:{queryargs:{type:'image'}},frames:{current:gallery,docs},mediaid:'current'});
gallery.trigger('open');gallery.s.add(png);gallery.s.add(pdf);
assert.equal(gallery.s.models.length,2);gallery.trigger('select');assert.equal(gallery.selected,0);gallery.s.models=[png];gallery.trigger('select');assert.equal(gallery.selected,1);
gallery.trigger('close');docs.trigger('open');docs.s.add(pdf);docs.trigger('select');assert.equal(docs.selected,2);
let mixed=new Select({library:{type:['image','video']}});mixed.trigger('open');mixed.s.add(pdf);mixed.trigger('select');assert.equal(mixed.selected,1);
let featured=new Select({state:'featured-image'});featured.trigger('open');featured.s.add(pdf);featured.trigger('select');assert.equal(featured.selected,0);
console.log('PASS: image frame, gallery, featured image, upload rejection, documents and mixed media isolation');
