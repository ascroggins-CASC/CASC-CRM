(function () {
    'use strict';
    var form=document.getElementById('theme-settings-form');
    if(!form) return;
    function fitImage(image,original,slot,fileSize) {
        var width=image.naturalWidth,height=image.naturalHeight;
        if(!width || !height || width*height>40000000) throw new Error('Choose an image with no more than 40 million pixels.');
        var limit=slot==='favicon'?256:1024,scale=Math.min(1,limit/Math.max(width,height));
        var outputWidth=Math.max(1,Math.round(width*scale)),outputHeight=Math.max(1,Math.round(height*scale));
        if(scale===1 && fileSize<=262144) return {url:original,width:width,height:height,resized:false};
        var canvas=document.createElement('canvas'),context=canvas.getContext('2d'),url;
        if(!context) throw new Error('This browser could not resize the image.');
        for(var attempt=0;attempt<16;attempt++) {
            canvas.width=outputWidth;canvas.height=outputHeight;
            context.imageSmoothingEnabled=true;context.imageSmoothingQuality='high';
            context.clearRect(0,0,outputWidth,outputHeight);
            context.drawImage(image,0,0,outputWidth,outputHeight);
            url=canvas.toDataURL('image/png');
            if(url.startsWith('data:image/png;base64,') && Math.ceil((url.length-url.indexOf(',')-1)*3/4)<=262144) {
                return {url:url,width:outputWidth,height:outputHeight,resized:outputWidth!==width || outputHeight!==height};
            }
            scale*=0.8;outputWidth=Math.max(1,Math.round(width*scale));outputHeight=Math.max(1,Math.round(height*scale));
        }
        throw new Error('This image could not be reduced enough. Please choose a simpler image.');
    }
    form.querySelectorAll('[data-icon-upload]').forEach(function(input) {
        var slot=input.dataset.iconUpload,preview=form.querySelector('[data-icon-preview="'+slot+'"]'),remove=form.querySelector('[data-icon-remove="'+slot+'"]'),status=form.querySelector('[data-icon-status="'+slot+'"]'),data=form.querySelector('[data-icon-data="'+slot+'"]');
        var removal=form.querySelector('[data-icon-removal="'+slot+'"]');
        var original=preview.getAttribute('src'),selected='',generation=0,hasOriginal=remove.dataset.hasIcon==='true';
        function render() { preview.src=removal.value==='1' ? 'static/favicon.svg' : (selected || original); remove.disabled=!input.files.length && (removal.value==='1' || (!selected && !hasOriginal)); }
        input.addEventListener('change',function() {
            var file=input.files[0],version=++generation;
            selected='';data.value='';input.setCustomValidity('');
            if(!file){render();return;}
            if(file.size>10485760 || !['image/png','image/jpeg','image/webp'].includes(file.type)) {
                input.setCustomValidity('Choose a PNG, JPG or WebP image up to 10 MB.');status.textContent=input.validationMessage;render();return;
            }
            var reader=new FileReader();
            input.setCustomValidity('The image is still loading. Please wait a moment before saving.');
            reader.onload=function(){
                if(version!==generation)return;
                var image=new Image();
                image.onload=function(){
                    if(version!==generation)return;
                    try {
                        var fitted=fitImage(image,reader.result,slot,file.size);
                        input.setCustomValidity('');selected=fitted.url;data.value=selected;removal.value='0';render();
                        status.textContent=(fitted.resized?'Resized to ':'Ready at ')+fitted.width+' × '+fitted.height+' pixels. Save the theme to apply it.';
                    } catch(error) {input.setCustomValidity(error.message || 'This image could not be resized.');status.textContent=input.validationMessage;render();}
                };
                image.onerror=function(){if(version!==generation)return;input.setCustomValidity('This image could not be read.');status.textContent=input.validationMessage;render();};
                image.src=reader.result;
            };
            reader.onerror=function(){if(version!==generation)return;input.setCustomValidity('This image could not be read.');status.textContent=input.validationMessage;};
            reader.readAsDataURL(file);
        });
        remove.addEventListener('click',function(){
            ++generation;input.value='';input.setCustomValidity('');selected='';data.value='';removal.value='1';
            render();status.textContent='Icon removed. Save the theme to apply this change.';
        });
        form.addEventListener('reset',function(){++generation;selected='';data.value='';removal.value='0';input.setCustomValidity('');preview.src=original;remove.disabled=!hasOriginal;status.textContent='Changes apply when you save the theme.';});
    });
})();
