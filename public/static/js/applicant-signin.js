(() => {
    function initRegistration(registration) {
        const isPreview = !registration.matches('form');
        if (isPreview) {
            registration.addEventListener('keydown', event => {
                if (event.key === 'Enter' && event.target.matches('input')) event.preventDefault();
            });
        }
        const international = registration.querySelector('[data-applicant-international]');
        const us = registration.querySelector('[data-applicant-us-state]');
        const internationalFields = registration.querySelectorAll('[data-applicant-international-fields]');
        const state = us.querySelector('select');
        const country = registration.querySelector('#applicant-register-country');
        const postalCode = registration.querySelector('#applicant-register-postal_code');
        function showAddressFields() {
            us.hidden = international.checked;
            state.required = !isPreview && !international.checked;
            internationalFields.forEach(field => { field.hidden = !international.checked; });
            country.required = !isPreview && international.checked;
            postalCode.required = !isPreview && !international.checked;
        }
        international.addEventListener('change', showAddressFields);
        showAddressFields();
        registration.querySelectorAll('[data-applicant-password]').forEach(button => {
            const field = registration.querySelector('#' + button.getAttribute('aria-controls'));
            button.hidden = false;
            button.addEventListener('click', () => {
                const show = field.type === 'password';
                field.type = show ? 'text' : 'password';
                button.setAttribute('aria-label', (show ? 'Hide ' : 'Show ') + button.dataset.applicantPassword);
            });
        });
    }
    document.querySelectorAll('.applicant-registration').forEach(initRegistration);

    const editor = document.getElementById('applicant-editor');
    if (!editor) return;
    const registrationLink = editor.querySelector('[data-applicant-open-registration]');
    const registrationDialog = document.getElementById('applicant-registration-dialog');
    const registrationFrame = registrationDialog.querySelector('iframe');
    const fallbackClose = registrationDialog.querySelector('[data-applicant-close-registration]');
    function closeRegistrationEditor() {
        const closeButton = registrationFrame.contentDocument?.querySelector('[data-applicant-close-registration]');
        if (closeButton && fallbackClose.hidden) closeButton.click();
        else registrationDialog.close();
    }
    registrationLink.addEventListener('click', event => {
        if (typeof registrationDialog.showModal !== 'function' || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        fallbackClose.hidden = false;
        registrationFrame.src = registrationLink.href + '&embed=1';
        registrationDialog.showModal();
    });
    fallbackClose.addEventListener('click', closeRegistrationEditor);
    registrationDialog.addEventListener('cancel', event => {
        event.preventDefault();
        closeRegistrationEditor();
    });
    registrationDialog.addEventListener('close', () => registrationFrame.removeAttribute('src'));
    registrationFrame.addEventListener('load', () => {
        if (!registrationDialog.open) return;
        const builder = registrationFrame.contentDocument;
        const closeButton = builder?.querySelector('[data-applicant-close-registration]');
        if (closeButton) {
            if (document.activeElement === fallbackClose) builder.querySelector('.designer-command-bar h1').focus();
            fallbackClose.hidden = true;
        }
        builder?.addEventListener('form-editor:close', () => registrationDialog.close());
        builder?.addEventListener('form-editor:saved', event => {
            const {schema, registrationPreview} = event.detail;
            if (typeof registrationPreview !== 'string') return;
            const template = document.createElement('template');
            template.innerHTML = registrationPreview.trim();
            const registration = template.content.firstElementChild;
            const previous = editor.querySelector('.applicant-registration');
            registration.hidden = previous.hidden;
            previous.replaceWith(registration);
            editor.querySelector('.applicant-signin-heading[data-applicant-screen="register"]').textContent = schema.name;
            initRegistration(registration);
            window.CrmPostalLookup?.init(registration);
        });
    });

    const saveFeedback = editor.querySelector('[data-applicant-save-feedback]');
    if (saveFeedback.textContent.trim()) saveFeedback.focus();

    const area = editor.querySelector('[data-applicant-area]');
    const inspector = area.closest('.applicant-inspector');
    const stage = editor.querySelector('[data-applicant-stage]');
    const screenPicker = editor.querySelector('[data-applicant-screen-picker]');
    const targets = [...editor.querySelectorAll('[data-applicant-target]')];
    const panels = [...editor.querySelectorAll('[data-applicant-panel]')];
    const monitor = editor.querySelector('.applicant-monitor');
    const settingsTitle = editor.querySelector('[data-applicant-settings-title]');
    const regions = [...monitor.querySelectorAll('[data-applicant-region]')];
    function showPanel(hide = false) {
        inspector.hidden = hide;
        settingsTitle.textContent = area.selectedOptions[0].textContent;
        panels.forEach(panel => { panel.hidden = panel.dataset.applicantPanel !== area.value; });
        regions.forEach(region => {
            region.classList.toggle('is-editing', !hide && region.dataset.applicantRegion === area.value);
        });
    }
    area.addEventListener('change', () => {
        targets.forEach(target => target.classList.remove('is-selected'));
        showPanel();
    });
    function editField(field, target) {
        area.value = field.closest('[data-applicant-panel]').dataset.applicantPanel;
        showPanel();
        targets.forEach(item => item.classList.toggle('is-selected', item === target));
        field.focus({preventScroll: true});
    }
    monitor.addEventListener('click', event => {
        if (event.target.closest('button, a')) return;
        if (stage.dataset.appearance === 'contemporary' && event.target.closest('[data-applicant-banner]')) {
            editField(editor.elements.banner_color);
            return;
        }
        const region = event.target.closest('[data-applicant-region]');
        if (!region) return;
        const key = region.dataset.applicantRegion;
        if (key === 'appearance') {
            editField(editor.elements.background);
            return;
        }
        if (key === 'registration') {
            showPanel(true);
            return;
        }
        const target = {welcome:'heading', form:'login', title:'title'}[key];
        monitor.querySelector('[data-applicant-target="' + target + '"]').click();
    });
    targets.forEach(target => {
        const key = target.dataset.applicantTarget;
        const field = editor.elements.namedItem(key);
        target.addEventListener('click', () => editField(field, target));
        field.addEventListener('input', () => { target.textContent = field.value.trim() || field.defaultValue; });
    });
    editor.addEventListener('invalid', event => {
        const panel = event.target.closest('[data-applicant-panel]');
        if (panel && (panel.hidden || inspector.hidden)) {
            area.value = panel.dataset.applicantPanel;
            showPanel();
        }
        saveFeedback.textContent = 'Check the highlighted fields before saving.';
    }, true);
    const googleEnabled = editor.elements.google_enabled;
    const googlePreview = editor.querySelector('[data-applicant-google-preview]');
    if (googlePreview) googleEnabled.addEventListener('change', () => { googlePreview.hidden = !googleEnabled.checked; });
    const layoutPicker = editor.elements.appearance;
    const bannerSettings = editor.querySelector('[data-applicant-banner-settings]');
    const banner = stage.querySelector('.applicant-welcome-brand');
    const lighting = editor.elements.background_lighting;
    const lightingOutput = editor.querySelector('output[for="applicant-background-lighting"]');
    lighting.addEventListener('input', () => {
        stage.style.setProperty('--applicant-background-lighting', lighting.value);
        stage.toggleAttribute('data-light-photo', Number(lighting.value) >= 65);
        lightingOutput.value = lighting.value + '%';
        updateAutomaticWelcomeColor();
    });
    function luminance(value) {
        const channels = value.slice(1).match(/../g).map(hex => parseInt(hex, 16) / 255);
        const linear = channels.map(channel => channel <= .04045 ? channel / 12.92 : ((channel + .055) / 1.055) ** 2.4);
        return linear[0] * .2126 + linear[1] * .7152 + linear[2] * .0722;
    }
    function applyColor(value, target, property) {
        target.style.setProperty(property + '-color', value);
        target.style.setProperty(property + '-text', luminance(value) > .179 ? '#000000' : '#ffffff');
    }
    function previewColor(input, target, property) {
        input.addEventListener('input', () => applyColor(input.value, target, property));
    }
    editor.querySelectorAll('[data-background-percentage]').forEach(input => {
        const output = input.parentElement.querySelector('output');
        input.addEventListener('input', () => { output.value = input.value + '%'; });
    });
    previewColor(editor.elements.banner_color, banner, '--applicant-banner');
    const bannerOpacity = editor.elements.banner_opacity;
    bannerOpacity.addEventListener('input', () => { banner.style.setProperty('--applicant-banner-opacity', bannerOpacity.value); });
    const bannerLogoAlignment = editor.elements.banner_logo_alignment;
    bannerLogoAlignment.addEventListener('change', () => { banner.dataset.bannerLogoAlignment = bannerLogoAlignment.value; });
    const hideBanner = editor.elements.hide_banner;
    hideBanner.addEventListener('change', () => { stage.toggleAttribute('data-hide-banner', hideBanner.checked); });
    const welcome = stage.querySelector('.applicant-welcome-copy');
    const welcomeMode = editor.elements.welcome_background;
    const welcomeColor = editor.elements.welcome_background_color;
    const removeWelcomeBackground = editor.elements.remove_welcome_background;
    const welcomeTransparency = editor.elements.welcome_background_transparency;
    const welcomeFontColor = editor.elements.welcome_font_color;
    const automaticWelcomeFontColor = editor.elements.automatic_welcome_font_color;
    const welcomeFontProperty = '--applicant-welcome-font-color';
    let restoringSettings = false;
    function updateAutomaticWelcomeColor() {
        if (!automaticWelcomeFontColor.checked) return;
        const rgb = getComputedStyle(welcome).color.match(/^rgb\((\d+), (\d+), (\d+)\)$/);
        if (!rgb) return;
        welcomeFontColor.value = '#' + rgb.slice(1).map(value => Number(value).toString(16).padStart(2, '0')).join('');
    }
    welcomeFontColor.addEventListener('input', () => {
        if (!restoringSettings) automaticWelcomeFontColor.checked = false;
        if (!automaticWelcomeFontColor.checked) welcome.style.setProperty(welcomeFontProperty, welcomeFontColor.value);
    });
    automaticWelcomeFontColor.addEventListener('change', () => {
        if (automaticWelcomeFontColor.checked) {
            welcome.style.removeProperty(welcomeFontProperty);
            updateAutomaticWelcomeColor();
        } else {
            welcome.style.setProperty(welcomeFontProperty, welcomeFontColor.value);
        }
    });
    function showWelcomeBackground() {
        welcome.dataset.welcomeBackground = removeWelcomeBackground.checked ? 'transparent' : welcomeMode.value;
        updateAutomaticWelcomeColor();
    }
    function customizeWelcomeBackground() {
        welcomeMode.value = 'custom';
        removeWelcomeBackground.checked = false;
        showWelcomeBackground();
    }
    removeWelcomeBackground.addEventListener('change', showWelcomeBackground);
    welcomeColor.addEventListener('input', () => {
        applyColor(welcomeColor.value, welcome, '--applicant-welcome');
        if (!restoringSettings) customizeWelcomeBackground();
    });
    welcomeTransparency.addEventListener('input', () => {
        welcome.style.setProperty('--applicant-welcome-transparency', welcomeTransparency.value);
        if (!restoringSettings) customizeWelcomeBackground();
    });
    const credentials = stage.querySelector('.applicant-credentials');
    const formColor = editor.elements.form_background_color;
    const registrationColor = editor.elements.registration_background_color;
    const formTransparency = editor.elements.form_background_transparency;
    const registrationTransparency = editor.elements.registration_background_transparency;
    function updateFormColor() {
        const register = stage.dataset.screen === 'register';
        const input = register ? registrationColor : formColor;
        const transparency = (register ? registrationTransparency : formTransparency).value;
        stage.toggleAttribute('data-form-translucent', Number(transparency) > 0);
        const customBackground = Number(transparency) > 0 || input.value !== input.dataset.defaultColor;
        credentials.toggleAttribute('data-custom-form-background', customBackground);
        const formLight = luminance(input.value) + .05;
        const accentLight = luminance(stage.dataset.registrationAccent) + .05;
        const contrast = Math.max(formLight, accentLight) / Math.min(formLight, accentLight);
        credentials.toggleAttribute('data-contrast-registration-button', register && customBackground && contrast < 3);
        credentials.style.setProperty('--applicant-form-transparency', transparency);
        applyColor(input.value, credentials, '--applicant-form');
    }
    [formColor, registrationColor, formTransparency, registrationTransparency].forEach(input => input.addEventListener('input', updateFormColor));

    const logoSize = editor.elements.logo_size;
    const logoSizeField = logoSize.closest('[data-applicant-logo-size]');
    const logoSizeOutput = logoSizeField.querySelector('output');
    logoSize.addEventListener('input', () => {
        stage.style.setProperty('--applicant-logo-size', logoSize.value);
        logoSizeOutput.value = logoSize.value + '%';
    });
    function updateLayout() {
        stage.dataset.appearance = stage.dataset.screen === 'register' ? 'panorama' : layoutPicker.value;
        const contemporary = stage.dataset.appearance === 'contemporary';
        bannerSettings.hidden = !contemporary;
        logoSizeField.hidden = contemporary;
        updateAutomaticWelcomeColor();
    }
    layoutPicker.addEventListener('change', updateLayout);
    function showScreen() {
        const screen = editor.elements.preview_screen.value;
        stage.dataset.screen = screen;
        updateLayout();
        credentials.dataset.applicantRegion = screen === 'register' ? 'registration' : 'form';
        updateFormColor();
        showPanel(screen === 'register');
        editor.querySelectorAll('[data-applicant-screen]').forEach(part => {
            part.hidden = part.dataset.applicantScreen !== screen;
        });
    }
    screenPicker.addEventListener('change', showScreen);
    showScreen();
    const compact = editor.querySelector('[data-applicant-compact]');
    compact.addEventListener('click', () => {
        const enabled = stage.classList.toggle('is-compact');
        monitor.classList.toggle('is-mobile', enabled);
        compact.setAttribute('aria-pressed', String(enabled));
        compact.textContent = enabled ? 'Desktop preview' : 'Mobile preview';
    });
    const undoButton = editor.querySelector('[data-applicant-undo]');
    const undoHistory = [];
    const settingsFields = Array.from(editor.elements).filter(field => field.name && (
        field === welcomeMode
        || field.matches('select, textarea, input:is([type="text"], [type="color"], [type="range"], [type="checkbox"])')
            && !field.closest('[data-applicant-image-field]')
    ));
    function readSettings() {
        return settingsFields.map(field => {
            if (field === welcomeFontColor && automaticWelcomeFontColor.checked) return '';
            return field.type === 'checkbox' ? field.checked : field.value;
        });
    }
    let settingsValues = readSettings();
    let activeField = null;
    function rememberUndo(restore) {
        undoHistory.push(restore);
        if (undoHistory.length > 40) undoHistory.shift();
        undoButton.disabled = false;
        activeField = null;
    }
    function restoreSettings(values) {
        const changed = settingsFields.filter((field, index) => settingsValues[index] !== values[index]);
        restoringSettings = true;
        settingsFields.forEach((field, index) => {
            const value = values[index];
            if (field.type === 'checkbox') field.checked = value;
            else if (field !== welcomeFontColor || value !== '') field.value = value;
        });
        changed.forEach(field => {
            field.dispatchEvent(new Event('input', {bubbles: true}));
            field.dispatchEvent(new Event('change', {bubbles: true}));
        });
        showWelcomeBackground();
        restoringSettings = false;
    }
    function trackSettings(event) {
        if (restoringSettings || !settingsFields.includes(event.target)) return;
        const next = readSettings();
        if (next.some((value, index) => value !== settingsValues[index])) {
            if (activeField !== event.target) {
                const previous = settingsValues;
                rememberUndo(() => restoreSettings(previous));
            }
            settingsValues = next;
            activeField = event.target;
        }
        if (event.type === 'change') activeField = null;
    }
    editor.addEventListener('input', trackSettings);
    editor.addEventListener('change', trackSettings);
    undoButton.hidden = false;
    undoButton.addEventListener('click', () => {
        undoHistory.pop()();
        settingsValues = readSettings();
        activeField = null;
        if (!undoHistory.length) {
            editor.querySelector('#applicant-save button[type="submit"]').focus();
            undoButton.disabled = true;
        }
        saveFeedback.textContent = 'Last change undone.';
    });

    stage.querySelectorAll('[data-applicant-image]').forEach(preview => {
        const slot = preview.dataset.applicantImage;
        const input = editor.elements.namedItem(slot);
        const remove = editor.elements.namedItem('remove_' + slot);
        const imageField = input.closest('[data-applicant-image-field]');
        const thumbnail = imageField.querySelector('[data-applicant-thumbnail]');
        const placeholder = imageField.querySelector('[data-applicant-placeholder]');
        const removeButton = imageField.querySelector('[data-applicant-remove]');
        const status = imageField.querySelector('[data-applicant-image-status]');
        const savedSource = preview.getAttribute('src');
        const hasSavedImage = remove.dataset.hasSavedImage === '1';
        let temporaryUrl, generation = 0;
        let selectedFile = null;
        function rememberImage() {
            const file = selectedFile;
            const removed = remove.checked;
            rememberUndo(() => {
                selectedFile = file;
                const selection = new DataTransfer();
                if (file) selection.items.add(file);
                input.files = selection.files;
                remove.checked = removed;
                prepareImage();
            });
        }
        function paintImage() {
            if (temporaryUrl) URL.revokeObjectURL(temporaryUrl);
            const image = input.files[0];
            temporaryUrl = image && input.validity.valid ? URL.createObjectURL(image) : null;
            const source = temporaryUrl || (remove?.checked ? preview.dataset.imageFallback : savedSource);
            [preview, thumbnail].forEach(image => {
                if (source) image.src = source;
                else image.removeAttribute('src');
                image.hidden = !source;
            });
            placeholder.hidden = !!source;
            if (slot === 'background') updateAutomaticWelcomeColor();
            removeButton.disabled = !input.files.length && (!hasSavedImage || remove.checked);
        }
        async function prepareImage() {
            const version = ++generation;
            const image = input.files[0];
            input.setCustomValidity('');
            if (!image) {
                status.textContent = '';
                paintImage();
                return;
            }
            input.setCustomValidity('Please wait while the image is prepared.');
            status.textContent = 'Preparing image…';
            paintImage();
            try {
                const prepared = await window.CrmImageUpload.prepare(image, 1024, slot === 'background');
                if (version !== generation) return;
                if (prepared.resized) {
                    const extension = prepared.blob.type === 'image/webp' ? '.webp' : '.png';
                    const upload = new DataTransfer();
                    upload.items.add(new File([prepared.blob], image.name.replace(/\.[^.]+$/, '') + extension, {type: prepared.blob.type}));
                    input.files = upload.files;
                }
                input.setCustomValidity('');
                remove.checked = false;
                status.textContent = (prepared.resized ? 'Resized to ' : 'Ready at ') + prepared.width + ' × ' + prepared.height + ' pixels. Save to apply.';
            } catch (error) {
                if (version !== generation) return;
                input.setCustomValidity(error.message || 'This image could not be prepared.');
                status.textContent = input.validationMessage;
            }
            paintImage();
        }
        input.addEventListener('change', () => {
            rememberImage();
            selectedFile = input.files[0] || null;
            prepareImage();
        });
        removeButton.addEventListener('click', () => {
            rememberImage();
            selectedFile = null;
            ++generation;
            input.value = '';
            input.setCustomValidity('');
            remove.checked = hasSavedImage;
            status.textContent = !hasSavedImage ? 'Image selection cleared.'
                : (preview.dataset.imageFallback ? 'The Theme logo will be used after saving.' : 'Image will be removed when you save.');
            paintImage();
            input.focus({preventScroll: true});
        });
        imageField.querySelector('[data-applicant-remove-fallback]').hidden = true;
        removeButton.hidden = false;
        paintImage();
    });
})();
