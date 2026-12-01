const assert=require('node:assert/strict'),fs=require('node:fs'),vm=require('node:vm');
const code=fs.readFileSync(require('node:path').join(__dirname,'../public/static/js/theme-icons.js'),'utf8');
function scenario(slot,width,height,size,largeFirst=false){
    const listeners={},formEvents={},draws=[],encodings=[];
    const input={dataset:{iconUpload:slot},files:[{size,type:'image/png'}],value:'image.png',validationMessage:'',setCustomValidity(message){this.validationMessage=message;},addEventListener(event,fn){listeners[event]=fn;}};
    const preview={src:'saved-image',getAttribute(){return this.src;}};
    const remove={dataset:{hasIcon:'true'},addEventListener(event,fn){listeners['remove-'+event]=fn;}};
    const data={value:''},removal={value:'0'},status={textContent:''};
    const fields={'preview':preview,'remove':remove,'status':status,'data':data,'removal':removal};
    const form={querySelectorAll(){return [input];},querySelector(selector){return fields[selector.match(/data-icon-([^=]+)/)[1]];},addEventListener(event,fn){formEvents[event]=fn;}};
    class Reader{readAsDataURL(){this.result='data:image/png;base64,ORIGINAL';this.onload();}}
    class Image{constructor(){this.naturalWidth=width;this.naturalHeight=height;}set src(value){this.onload();}}
    const context={clearRect(){},drawImage(image,x,y,w,h){draws.push([w,h]);}};
    const canvas={getContext(){return context;},toDataURL(type){encodings.push(type);return 'data:image/png;base64,'+'A'.repeat(largeFirst&&encodings.length===1?400000:40);}};
    vm.runInNewContext(code,{FileReader:Reader,Image,document:{getElementById(){return form;},createElement(tag){assert.equal(tag,'canvas');return canvas;}}});
    listeners.change();return {input,preview,remove,data,removal,status,draws,encodings,listeners,formEvents};
}
let test=scenario('brand_icon',4000,2000,2000000);
assert.deepEqual(test.draws,[[1024,512]]);assert.equal(test.input.validationMessage,'');assert.match(test.status.textContent,/Resized to 1024 × 512/);
assert.equal(test.data.value,test.preview.src);assert.deepEqual(test.encodings,['image/png'],'Transparent output must stay PNG');
test=scenario('favicon',4000,2000,2000000);assert.deepEqual(test.draws,[[256,128]]);
test=scenario('brand_icon',200,100,1000);assert.equal(test.draws.length,0);assert.equal(test.data.value,'data:image/png;base64,ORIGINAL','Small images should remain unchanged');
test=scenario('brand_icon',2000,1000,1000000,true);assert.deepEqual(test.draws,[[1024,512],[819,410]],'Oversized output should be reduced proportionally');
test.listeners['remove-click']();assert.equal(test.data.value,'');assert.equal(test.removal.value,'1');assert.equal(test.preview.src,'static/favicon.svg');
test.formEvents.reset();assert.equal(test.preview.src,'saved-image');assert.equal(test.removal.value,'0');
test=scenario('brand_icon',10000,10000,1000000);assert.match(test.input.validationMessage,/40 million/);assert.equal(test.data.value,'');
test=scenario('brand_icon',100,100,11000000);assert.match(test.input.validationMessage,/10 MB/);assert.equal(test.draws.length,0);
console.log('Theme image resizing passed: proportional logos/favicons, PNG transparency, small-image preservation, output size reduction, removal/reset and source limits.');
