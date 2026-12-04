(() => {
    'use strict';

    const maxUploadBytes = 10 * 1024 * 1024;
    const maxStoredBytes = 256 * 1024;
    const types = ['image/png', 'image/jpeg', 'image/webp'];

    function dataUrl(blob) {
        return new Promise((resolve, reject) => {
            const reader = new FileReader();
            reader.onload = () => resolve(reader.result);
            reader.onerror = () => reject(new Error('This image could not be read.'));
            reader.readAsDataURL(blob);
        });
    }

    async function prepare(file, limit, photo = false) {
        if (file.size > maxUploadBytes || !types.includes(file.type)) {
            throw new Error('Choose a PNG, JPG or WebP image up to 10 MB.');
        }
        const image = new Image();
        const source = URL.createObjectURL(file);
        try {
            image.src = source;
            await image.decode().catch(() => { throw new Error('This image could not be read.'); });
            const width = image.naturalWidth, height = image.naturalHeight;
            if (!width || !height || width * height > 40000000) {
                throw new Error('Choose an image with no more than 40 million pixels.');
            }
            if (Math.max(width, height) <= limit && file.size <= maxStoredBytes) {
                return {blob: file, width, height, resized: false};
            }
            const canvas = document.createElement('canvas');
            const context = canvas.getContext('2d');
            if (!context) throw new Error('This browser could not resize the image.');
            let scale = Math.min(1, limit / Math.max(width, height));
            for (let attempt = 0; attempt < 16; attempt += 1) {
                canvas.width = Math.max(1, Math.round(width * scale));
                canvas.height = Math.max(1, Math.round(height * scale));
                context.imageSmoothingQuality = 'high';
                context.drawImage(image, 0, 0, canvas.width, canvas.height);
                const blob = await new Promise(resolve => canvas.toBlob(resolve, photo ? 'image/webp' : 'image/png', .84));
                if (blob && blob.size <= maxStoredBytes) {
                    return {blob, width: canvas.width, height: canvas.height, resized: true};
                }
                scale *= .8;
            }
            throw new Error('This image could not be reduced enough. Choose a simpler image.');
        } finally {
            URL.revokeObjectURL(source);
        }
    }

    window.CrmImageUpload = {prepare, dataUrl};
})();
