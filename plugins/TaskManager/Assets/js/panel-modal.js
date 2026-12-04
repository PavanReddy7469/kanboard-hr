/* SUPERBEE — saving from the task drawer without reloading the page.
 *
 * PMO-021, "saving of comments is slow". The slowness is not the save; it
 * is what happens afterwards.
 *
 * Kanboard's modal forms already post by AJAX - KB.http.postForm - and on
 * success the controller answers with a redirect to
 * TaskViewController::show. Every AJAX response in the application goes
 * through one parseResponse(), which sees X-Ajax-Redirect and calls
 * window.location.reload(). So posting a two-word comment reloads the
 * grid, every row in it, the whole shell, and then rebuilds the drawer
 * from scratch. The request takes a moment; the rebuild is the wait.
 *
 * The transport is substituted rather than the behaviour patched. core's
 * submitForm() does:
 *
 *     KB.http.postForm(url, form).success(function (response) {
 *         KB.trigger('modal.stop');
 *         if (response) { replace(response); } else { destroy(); }
 *     })
 *
 * so handing it the empty string closes the modal through core's own
 * destroy(), and handing it HTML re-renders the form through core's own
 * replace() - which is how Kanboard reports a validation error. Nothing
 * about the modal is reimplemented here. Only the reload is dropped, and
 * the drawer is re-fetched in its place.
 *
 * WHICH SAVES. Only the three whose result lives entirely inside the
 * drawer: comments, reference links and dependencies. A subtask or a task
 * edit also changes the row behind the drawer - the grid draws subtask
 * rows, a subtask count, the title, the dates - and refreshing only the
 * panel would leave that row showing something the database no longer
 * says. Those keep reloading until there is a way to repaint one row,
 * which is a worse bug than the one being fixed here.
 */
(function () {
    'use strict';

    /* A controller whose output is only ever inside the drawer. */
    var PANEL_ONLY = ['CommentController', 'TaskExternalLinkController', 'DependencyController'];

    /* Where a redirect would have sent us. All three of these mean "the
       task you already have open", so there is nowhere to go. */
    var STAYS_HERE = ['TaskViewController', 'TaskGridController', 'TaskPanelController'];

    function drawerOpen() {
        return document.body.classList.contains('zp-open');
    }

    function listed(url, names) {
        for (var i = 0; i < names.length; i++) {
            if (String(url).indexOf(names[i]) > -1) {
                return true;
            }
        }

        return false;
    }

    function handled(url) {
        return drawerOpen() && listed(url, PANEL_ONLY);
    }

    function refresh() {
        if (typeof window.tmRefreshTaskPanel === 'function') {
            window.tmRefreshTaskPanel();
        } else {
            window.location.reload();
        }
    }

    function read(response) {
        return response.text().then(function (body) {
            return { redirect: response.headers.get('X-Ajax-Redirect'), body: body, ok: response.ok };
        });
    }

    function send(url, options) {
        options = options || {};
        options.credentials = 'same-origin';
        options.headers = options.headers || {};
        options.headers['X-Requested-With'] = 'XMLHttpRequest';

        return window.fetch(url, options).then(read);
    }

    /* ----------------------------------------------------------------
       Forms: the comment box, the reference-link form, the dependency
       form. core calls KB.http.postForm and acts on what it gets back,
       so that is the single thing replaced.
       ---------------------------------------------------------------- */
    function install() {
        if (! window.KB || ! window.KB.http || typeof window.KB.http.postForm !== 'function') {
            return false;
        }

        if (window.KB.http.postForm.tmWrapped) {
            return true;
        }

        var original = window.KB.http.postForm;

        window.KB.http.postForm = function (url, formElement) {
            if (! handled(url)) {
                return original.apply(this, arguments);
            }

            var onSuccess = function () {};
            var onError = function () {};

            /* core chains .success(...).error(...) after this returns, in
               the same tick, so the callbacks are always registered before
               the fetch settles. */
            var chain = {
                success: function (callback) { onSuccess = callback; return chain; },
                error: function (callback) { onError = callback; return chain; },
                authError: function () { return chain; },
                netError: function () { return chain; }
            };

            send(url, { method: 'POST', body: new FormData(formElement) })
                .then(function (answer) {
                    if (! answer.redirect) {
                        /* No redirect means the form came back. Kanboard
                           reports validation errors by re-rendering it,
                           and "create another sub-task" by sending a fresh
                           one, so core's replace() handles both. */
                        onSuccess(answer.body);
                        return;
                    }

                    if (answer.redirect !== 'self' && ! listed(answer.redirect, STAYS_HERE)) {
                        window.location = answer.redirect;
                        return;
                    }

                    /* Saved. The empty string is what makes core destroy
                       the modal; then the drawer reloads its own contents. */
                    onSuccess('');
                    refresh();
                })
                .catch(function () {
                    onError({});
                });

            return chain;
        };

        window.KB.http.postForm.tmWrapped = true;
        return true;
    }

    /* KB is defined in core's bundle, which loads before this one, but the
       components register on DOMContentLoaded; install as soon as it is
       there rather than assuming an order. */
    if (! install()) {
        document.addEventListener('DOMContentLoaded', install);
    }

    /* ----------------------------------------------------------------
       The Yes button of a confirm dialog - removing a comment, a
       reference link, a dependency.
       ---------------------------------------------------------------- */

    /* confirm-buttons keeps its URL in the data-params of the container it
       renders into, so it can be read without reaching into the component. */
    function confirmUrl(button) {
        var container = button.closest ? button.closest('.js-confirm-buttons, [class*="js-confirm-buttons"]') : null;

        if (! container) {
            var box = document.getElementById('modal-box');
            container = box ? box.querySelector('[data-params]') : null;
        }

        if (! container || ! container.getAttribute('data-params')) {
            return '';
        }

        try {
            return JSON.parse(container.getAttribute('data-params')).url || '';
        } catch (e) {
            return '';
        }
    }

    function closeModal() {
        if (window.KB && window.KB.modal && typeof window.KB.modal.close === 'function') {
            window.KB.modal.close();
            return;
        }

        var overlay = document.getElementById('modal-overlay');

        if (overlay && overlay.parentNode) {
            overlay.parentNode.removeChild(overlay);
        }
    }

    document.addEventListener('click', function (e) {
        var button = e.target && e.target.closest ? e.target.closest('#modal-confirm-button') : null;

        if (! button) {
            return;
        }

        var url = confirmUrl(button);

        if (! handled(url)) {
            return;
        }

        /* Capture phase, so this runs before the handler the component
           bound to the button itself; stopping propagation here means that
           handler - and its KB.http.get - never runs. */
        e.preventDefault();
        e.stopPropagation();

        button.disabled = true;

        send(url, { method: 'GET' })
            .then(function (answer) {
                if (answer.redirect && answer.redirect !== 'self' && ! listed(answer.redirect, STAYS_HERE)) {
                    window.location = answer.redirect;
                    return;
                }

                closeModal();
                refresh();
            })
            .catch(function () {
                /* Whatever went wrong, the old behaviour is still correct:
                   reload and show the truth. */
                window.location.reload();
            });
    }, true);
}());
