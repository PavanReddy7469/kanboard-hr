/* Paste or drag a file onto a task description and it uploads, attaches to
   the task, and leaves markdown at the cursor.

   Written against the plain <textarea name="description"> rather than core's
   editor component. The component is compiled into app.min.js, which is
   upstream's file and gets replaced on every Kanboard upgrade, so anything
   written into it would be lost. A listener on the textarea underneath
   survives that and needs no cooperation from the component.

   Nothing happens unless upload_config.php rendered its element, which it
   only does for a task that already exists. On the creation form a paste
   behaves exactly as it always did. */

(function () {
    'use strict';

    function config() {
        return document.querySelector('.tm-upload-config');
    }

    function describe(el, name, fallback) {
        var t = el.getAttribute(name);
        return t === null || t === '' ? fallback : t;
    }

    /* Insert at the caret, replacing any selection, and leave the caret after
       what was inserted so a second paste does not land inside the first. */
    function insertAtCursor(textarea, text) {
        var start = textarea.selectionStart;
        var end = textarea.selectionEnd;

        if (typeof start !== 'number' || typeof end !== 'number') {
            textarea.value += text;
            return;
        }

        var before = textarea.value.slice(0, start);
        var after = textarea.value.slice(end);

        /* Markdown needs an image on its own line to render as a block; if
           we are mid-sentence, start a new one. */
        var lead = (before === '' || /\n$/.test(before)) ? '' : '\n';
        var tail = (after === '' || /^\n/.test(after)) ? '' : '\n';
        var payload = lead + text + tail;

        textarea.value = before + payload + after;

        var caret = start + payload.length;
        textarea.setSelectionRange(caret, caret);
        textarea.focus();

        /* The editor component mirrors the textarea for its preview pane and
           will not notice a value set from script without this. */
        textarea.dispatchEvent(new Event('input', { bubbles: true }));
    }

    function placeholderFor(name) {
        return '![uploading ' + name + '](…)';
    }

    /* The placeholder is swapped for the real markdown when the upload
       answers, so the person sees something immediately and the caret is not
       held hostage by the network. */
    function replaceOnce(textarea, needle, replacement) {
        var at = textarea.value.indexOf(needle);

        if (at === -1) {
            insertAtCursor(textarea, replacement);
            return;
        }

        textarea.value = textarea.value.slice(0, at) + replacement
                       + textarea.value.slice(at + needle.length);
        textarea.dispatchEvent(new Event('input', { bubbles: true }));
    }

    function upload(textarea, file, cfg) {
        var url = cfg.getAttribute('data-tm-upload-url');
        var placeholder = placeholderFor(file.name);

        insertAtCursor(textarea, placeholder);

        var body = new FormData();
        body.append('file', file);

        fetch(url, { method: 'POST', body: body, credentials: 'same-origin' })
            .then(function (r) {
                return r.json().then(function (data) {
                    return { ok: r.ok, data: data };
                });
            })
            .then(function (res) {
                if (res.ok && res.data && res.data.markdown) {
                    replaceOnce(textarea, placeholder, res.data.markdown);
                } else {
                    var why = (res.data && res.data.message)
                        ? res.data.message
                        : describe(cfg, 'data-tm-upload-failed', 'Upload failed');
                    replaceOnce(textarea, placeholder, '*' + why + ': ' + file.name + '*');
                }
            })
            .catch(function () {
                replaceOnce(textarea, placeholder,
                    '*' + describe(cfg, 'data-tm-upload-failed', 'Upload failed') + ': ' + file.name + '*');
            });
    }

    function filesFromPaste(e) {
        var out = [];
        var items = e.clipboardData && e.clipboardData.items;

        if (!items) { return out; }

        for (var i = 0; i < items.length; i++) {
            if (items[i].kind === 'file') {
                var f = items[i].getAsFile();
                if (f) { out.push(f); }
            }
        }

        return out;
    }

    function isDescription(el) {
        return el && el.tagName === 'TEXTAREA' && el.name === 'description';
    }

    document.addEventListener('paste', function (e) {
        if (!isDescription(e.target)) { return; }

        var cfg = config();
        if (!cfg) { return; }

        var files = filesFromPaste(e);
        if (files.length === 0) { return; }   // ordinary text paste

        e.preventDefault();

        for (var i = 0; i < files.length; i++) {
            upload(e.target, files[i], cfg);
        }
    }, true);

    document.addEventListener('dragover', function (e) {
        if (!isDescription(e.target)) { return; }
        e.preventDefault();
        e.target.classList.add('tm-drop-target');
    }, true);

    document.addEventListener('dragleave', function (e) {
        if (!isDescription(e.target)) { return; }
        e.target.classList.remove('tm-drop-target');
    }, true);

    document.addEventListener('drop', function (e) {
        if (!isDescription(e.target)) { return; }

        e.target.classList.remove('tm-drop-target');

        var cfg = config();
        if (!cfg) { return; }

        var files = e.dataTransfer && e.dataTransfer.files;
        if (!files || files.length === 0) { return; }

        e.preventDefault();

        for (var i = 0; i < files.length; i++) {
            upload(e.target, files[i], cfg);
        }
    }, true);
}());

/* The other half: a file already attached to the task. The panel lists them
   with a button carrying the markdown that points at it, because the
   description editor is never open at the same time as the panel and there
   is nowhere to insert into. Clipboard, then paste. */
(function () {
    'use strict';

    document.addEventListener('click', function (e) {
        var btn = e.target.closest ? e.target.closest('.tm-copy-markdown') : null;

        if (!btn) { return; }

        e.preventDefault();

        var text = btn.getAttribute('data-tm-markdown') || '';
        var done = btn.getAttribute('data-tm-copied') || 'Copied';

        function flash() {
            var icon = btn.querySelector('i');
            if (icon) { icon.className = 'fa fa-check'; }
            btn.setAttribute('title', done);
            setTimeout(function () {
                if (icon) { icon.className = 'fa fa-clipboard'; }
            }, 1500);
        }

        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(text).then(flash, function () { fallback(text, flash); });
        } else {
            fallback(text, flash);
        }
    });

    /* execCommand is deprecated but it is the only thing that works without
       a secure context or clipboard permission, and an internal portal is
       exactly where those are missing. */
    function fallback(text, done) {
        var ta = document.createElement('textarea');
        ta.value = text;
        ta.setAttribute('readonly', '');
        ta.style.position = 'fixed';
        ta.style.left = '-9999px';
        document.body.appendChild(ta);
        ta.select();

        try { document.execCommand('copy'); done(); }
        catch (err) { /* nothing sensible left to try */ }

        document.body.removeChild(ta);
    }
}());

/* Attaching files from the panel's Documents tab.
   
   Core's own uploader posts fine but then throws updating the page (see the
   comment in panel_documents.php), leaving the bar at 0% and the queue on
   screen. This does the same job through the endpoint the description paste
   already uses, one file at a time, and reloads the panel when it is done so
   the new rows actually appear. */
(function () {
    'use strict';

    function statusLine() {
        return document.querySelector('.tm-upload-status');
    }

    function say(text) {
        var el = statusLine();
        if (!el) { return; }
        el.textContent = text;
        el.hidden = text === '';
    }

    /* Sequential, not parallel: four large files at once on an office
       connection is how an upload times out, and the count reads honestly
       when they go one after another. */
    function uploadAll(files, url, labels, done) {
        var i = 0;
        var failures = [];

        function next() {
            if (i >= files.length) { done(failures); return; }

            var file = files[i];
            say(labels.uploading + ' ' + (i + 1) + '/' + files.length + ': ' + file.name);

            var body = new FormData();
            body.append('file', file);

            fetch(url, { method: 'POST', body: body, credentials: 'same-origin' })
                .then(function (r) { return r.ok ? r.json() : Promise.reject(r); })
                .then(function () { i++; next(); })
                .catch(function () { failures.push(file.name); i++; next(); });
        }

        next();
    }

    /* Reload the panel by clicking its own Documents tab.
    
       Deliberately NOT by fetching the fragment and setting innerHTML here:
       task-panel.js binds the close button and the tab handlers after every
       load, and a panel this file swapped in would have none of them - the
       tabs would go dead and only a page reload would bring them back. Its
       own click handler re-fetches and re-binds, which is exactly what is
       wanted, so the honest move is to ask it rather than imitate it. */
    function refreshPanel() {
        var tab = [].slice.call(document.querySelectorAll('.zp-panel .zp-tab'))
            .filter(function (t) { return /document/i.test(t.textContent || ''); })[0];

        if (tab) { tab.click(); } else { window.location.reload(); }
    }

    document.addEventListener('change', function (e) {
        var input = e.target;

        if (!input || input.id !== 'tm-file-input' || !input.files || input.files.length === 0) {
            return;
        }

        var url = input.getAttribute('data-tm-attach-url');
        var labels = {
            uploading: input.getAttribute('data-tm-uploading') || 'Uploading',
            failed: input.getAttribute('data-tm-failed') || 'could not be uploaded'
        };

        var files = Array.prototype.slice.call(input.files);

        /* Clear it, or choosing the same file twice in a row fires no change
           event and looks like nothing happened. */
        input.value = '';

        uploadAll(files, url, labels, function (failures) {
            if (failures.length > 0) {
                say(failures.join(', ') + ' ' + labels.failed);
                return;
            }

            say('');
            refreshPanel();
        });
    });
}());
