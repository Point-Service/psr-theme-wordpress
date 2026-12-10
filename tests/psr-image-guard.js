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
assert.equal(img.s.models.length,0);assert.match(alerts.at(-1),/esclusivamente immagini/);
img.s.add(png);img.trigger('select');assert.equal(img.selected,1);
img.s.models=[pdf];img.trigger('select');assert.equal(img.selected,1);
let prevented=0;
function event(file){return {target:{type:'file',files:[file],closest:()=>true,value:'fake'},preventDefault(){prevented++;},stopImmediatePropagation(){}};}
handlers.change(event({name:'file.pdf',type:'application/pdf'}));assert.equal(prevented,1);
handlers.change(event({name:'file.png',type:'image/png'}));assert.equal(prevented,1);
img.trigger('close');
let docs=new Select({library:{}});docs.trigger('open');docs.s.add(pdf);docs.trigger('select');
assert.equal(docs.selected,1);handlers.change(event({name:'doc.pdf',type:'application/pdf'}));assert.equal(prevented,1);
docs.trigger('close');
let gallery=new Select({library:{type:'image'},multiple:'add'});
jqueryHandlers.cmb_media_modal_init(null,{fieldData:{queryargs:{type:'image'}},frames:{current:gallery,docs},mediaid:'current'});
gallery.trigger('open');gallery.s.add(png);gallery.s.add(pdf);
assert.equal(gallery.s.models.length,1);gallery.trigger('select');assert.equal(gallery.selected,1);
gallery.trigger('close');docs.trigger('open');docs.s.add(pdf);docs.trigger('select');assert.equal(docs.selected,2);
let mixed=new Select({library:{type:['image','video']}});mixed.trigger('open');mixed.s.add(pdf);mixed.trigger('select');assert.equal(mixed.selected,1);
let featured=new Select({state:'featured-image'});featured.trigger('open');featured.s.add(pdf);assert.equal(featured.s.models.length,0);
console.log('PASS: image frame, gallery, featured image, upload rejection, documents and mixed media isolation');
