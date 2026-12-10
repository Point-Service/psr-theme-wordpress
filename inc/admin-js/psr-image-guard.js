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
    function modelImage(model) {
        if (!model || typeof model.get !== 'function') { return false; }
        var mime = model.get('mime');
        return model.get('type') === 'image' && (!mime || mime.indexOf('image/') === 0);
    }
    function fileImage(file) {
        if (!file) { return false; }
        if (file.type && file.type !== 'application/octet-stream') { return file.type.indexOf('image/') === 0; }
        return /\.(jpe?g|jpe|png|gif|webp|avif|svg|bmp|ico|tiff?|heic|heif)$/i.test(file.name || '');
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
                    var bad = selection.models.filter(function (m) { return !modelImage(m); });
                    if (bad.length) {
                        warn(bad[0].toJSON());
                        return this; // Never run the original select callbacks.
                    }
                }
            }
            return trigger.apply(this, arguments);
        };
        function watchSelection() {
            if (!frameImage(frame)) { return; }
            var state = frame.state && frame.state();
            var selection = state && state.get('selection');
            if (!selection || !selection.on || selection.psrImageGuard) { return; }
            selection.psrImageGuard = true;
            selection.on('add', function (model) {
                if (active !== frame || !frameImage(frame) || modelImage(model)) { return; }
                // Do not change any field until a valid selection is confirmed.
                selection.remove(model);
                warn(model.toJSON());
            });
        }
        frame.on('open', function () { active = frame; watchSelection(); });
        frame.on('activate', watchSelection);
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
            if (!fileImage(files[i])) {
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
