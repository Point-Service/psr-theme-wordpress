/* PSR: only restrict image-specific media frames, not the global uploader. */
(function ($, wp) {
    'use strict';
    if (!wp || !wp.media) { return; }
    var active = null;
    function imagesOnly(types) {
        var list = Array.isArray(types) ? types : [types];
        return list.length > 0 && list.every(function (t) {
            return typeof t === 'string' && (t === 'image' || t.indexOf('image/') === 0);
        });
    }
    function warn(file) {
        var name = file && (file.name || file.filename || file.mime || file.type);
        window.alert('File non compatibile' + (name ? ': ' + name : '') +
            '. In questo campo sono ammesse esclusivamente immagini. PDF, Word e altri documenti vanno inseriti nella sezione Allegati.');
    }
    // Three states: image, definitely not an image, or metadata not yet available.
    // CMB2 preselects existing attachments before their asynchronous fetch completes.
    // Unknown files are left to WordPress's native upload validation; never reject
    // them on the basis of missing metadata or a fixed extension whitelist.
    function mimeStatus(value) {
        if (typeof value !== 'string') { return null; }
        var mime = value.toLowerCase().split(';')[0].trim();
        if (!mime || mime === 'application/octet-stream' || mime === 'binary/octet-stream' ||
            mime === 'application/x-unknown' || mime === 'unknown/unknown') { return null; }
        if (mime.indexOf('image/') === 0) { return true; }
        // Some browsers identify Photoshop images using an application MIME.
        if (/^application\/(?:vnd\.adobe\.photoshop|x-photoshop|photoshop|psd|x-psd)$/.test(mime)) { return null; }
        return mime.indexOf('/') !== -1 ? false : null;
    }
    function modelStatus(model) {
        if (!model || typeof model.get !== 'function') { return null; }
        if (model.get('uploading')) { return null; }
        var mime = mimeStatus(model.get('mime'));
        if (mime !== null) { return mime; }
        var type = model.get('type');
        if (type === 'image') { return true; }
        // Only use definite non-image types; placeholders have no type yet.
        if (/^(?:audio|video|text|application|document|pdf)$/.test(type || '') &&
            (model.get('filename') || model.get('url'))) { return false; }
        return null;
    }
    function fileStatus(file) {
        return file ? mimeStatus(file.type) : null;
    }
    function frameImage(frame) {
        var state = frame.state && frame.state();
        var options = frame.options || {};
        var stateId = state && (state.id || (state.get && state.get('id')));
        return frame.psrImageOnly === true || stateId === 'featured-image' ||
            imagesOnly(options.library && options.library.type);
    }
    function guard(frame, force) {
        if (!frame) { return; }
        if (force) { frame.psrImageOnly = true; }
        if (frame.psrImageGuard) { return; }
        frame.psrImageGuard = true;
        var trigger = frame.trigger;
        frame.trigger = function (event) {
            if (event === 'select' && frameImage(this)) {
                var state = this.state && this.state();
                var selection = state && state.get('selection');
                if (selection && selection.models) {
                    var bad = selection.models.filter(function (m) { return modelStatus(m) === false; });
                    if (bad.length) {
                        warn(bad[0].toJSON());
                        return this; // Never run the original select callbacks.
                    }
                }
            }
            return trigger.apply(this, arguments);
        };
        // Do not validate on selection.add: CMB2 also uses it to preselect an
        // existing attachment and WordPress uses it for in-progress uploads.
        frame.on('open', function () { active = frame; });
        frame.on('close', function () { if (active === frame) { active = null; } });
        frame.on('detach', function () { if (active === frame) { active = null; } });
    }
    // Native featured images, customizer/media controls and custom media frames.
    var Select = wp.media.view && wp.media.view.MediaFrame && wp.media.view.MediaFrame.Select;
    if (Select && Select.prototype && typeof Select.prototype.initialize === 'function') {
        var initialize = Select.prototype.initialize;
        Select.prototype.initialize = function () {
            var result = initialize.apply(this, arguments);
            guard(this, false);
            return result;
        };
    }
    // CMB2 supplies the field-specific query, including galleries and repeaters.
    $(document).on('cmb_media_modal_init', function (event, media) {
        var type = media && media.fieldData && media.fieldData.queryargs && media.fieldData.queryargs.type;
        if (!imagesOnly(type)) { return; }
        // CMB2 supplies the exact current frame ID; never mark other media frames.
        var frame = media.frames && media.frames[media.mediaid];
        if (frame) { guard(frame, true); }
    });
    function visibleImageFrame() {
        return active && frameImage(active) && document.querySelector('.media-modal') &&
            document.querySelector('.media-modal').getClientRects().length;
    }
    // Capture before the WordPress/Plupload handlers receive the invalid file.
    function rejectFiles(event, files) {
        if (!files || !files.length) { return false; }
        for (var i = 0; i < files.length; i++) {
            if (fileStatus(files[i]) === false) {
                event.preventDefault();
                event.stopImmediatePropagation();
                warn(files[i]);
                return true;
            }
        }
        return false;
    }
    document.addEventListener('change', function (event) {
        var input = event.target;
        if (visibleImageFrame() && input && input.type === 'file' && input.files &&
            (input.closest('.media-modal') || input.closest('.moxie-shim') || input.closest('.plupload'))) {
            if (rejectFiles(event, input.files)) { input.value = ''; }
        }
    }, true);
    document.addEventListener('drop', function (event) {
        if (visibleImageFrame() && event.target.closest && event.target.closest('.media-modal')) {
            rejectFiles(event, event.dataTransfer && event.dataTransfer.files);
        }
    }, true);
})(window.jQuery, window.wp);
