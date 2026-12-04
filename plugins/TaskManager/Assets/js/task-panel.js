/* SUPERBEE — the Zoho-style task drawer.
 *
 * Clicking a task in the grid slides its detail in from the right instead of
 * navigating away, so the list keeps its place, filter and scroll position.
 * The panel is a fragment fetched from TaskPanelController; every edit action
 * inside it is one of Kanboard's own modals, so nothing here writes a task.
 */
(function () {
    'use strict';

    var panel = null;
    var backdrop = null;

    /* Which tab of which task was last open.
     *
     * Every edit inside this drawer is one of Kanboard's own modals, and
     * every one of those ends in a redirect: core sends you to
     * TaskViewController::show, which this installation redirects on to the
     * grid. So saving a comment, adding a subtask, removing a reference
     * link or deleting an attachment all reload the whole page, and the
     * drawer reopens from scratch - on its first tab, scrolled to the top.
     * Clearing five attachments meant finding Documents again five times.
     *
     * Until those actions stop reloading the page (they are the slowness in
     * PMO-021 as well), the least we can do is come back to where you were.
     * sessionStorage, not localStorage: this is where you are in a sitting,
     * not a preference, and it should not follow you to tomorrow.
     */
    var STORE = 'tm-panel-tab-';

    /* What the drawer is currently showing, so it can be re-fetched. */
    var lastUrl = '';

    function paramOf(url, name) {
        var match = new RegExp('[?&]' + name + '=([^&#]+)').exec(url || '');
        return match ? decodeURIComponent(match[1]) : '';
    }

    function remember(url) {
        var taskId = paramOf(url, 'task_id');
        var tab = paramOf(url, 'tab');

        if (! taskId || ! tab) {
            return;
        }

        try {
            window.sessionStorage.setItem(STORE + taskId, tab);
        } catch (e) {
            /* Private windows and blocked site data throw here. Losing the
               tab is a smaller problem than losing the drawer. */
        }
    }

    function recall(taskId) {
        try {
            return window.sessionStorage.getItem(STORE + taskId) || '';
        } catch (e) {
            return '';
        }
    }

    function build() {
        if (panel) {
            return;
        }

        backdrop = document.createElement('div');
        backdrop.className = 'zp-backdrop';
        backdrop.addEventListener('click', close);

        panel = document.createElement('aside');
        panel.className = 'zp-panel';
        panel.setAttribute('role', 'dialog');
        panel.setAttribute('aria-label', 'Task details');

        document.body.appendChild(backdrop);
        document.body.appendChild(panel);
    }

    function open(url, restoring) {
        remember(url);
        lastUrl = url;
        build();
        panel.innerHTML = '<div class="zp-loading">&hellip;</div>';
        document.body.classList.add('zp-open');

        fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
            .then(function (r) {
                if (! r.ok) {
                    throw new Error('panel');
                }
                return r.text();
            })
            .then(function (html) {
                panel.innerHTML = html;
                bindPanel();

                /* Coming back after a reload: put the tab strip at the top
                   of the scroll area, so the tab that was reopened is the
                   thing you are looking at rather than something further
                   down the page. A tab you clicked yourself is already in
                   view and must not jump. */
                if (restoring) {
                    var body = panel.querySelector('.zp-body');
                    var tabs = panel.querySelector('.zp-tabs');

                    if (body && tabs) {
                        body.scrollTop = tabs.offsetTop - body.offsetTop;
                    }
                }
            })
            .catch(function () {
                /* Fall back to the modern task grid */
                close();
                window.location = url.replace('TaskPanelController', 'TaskGridController');
            });
    }

    function close() {
        document.body.classList.remove('zp-open');
    }

    function bindPanel() {
        var closer = panel.querySelector('.zp-close');

        if (closer) {
            closer.addEventListener('click', function (e) {
                e.preventDefault();
                close();
            });
        }

        /* Tabs reload just the panel, keeping the drawer open. */
        var tabs = panel.querySelectorAll('.zp-tab');

        for (var i = 0; i < tabs.length; i++) {
            tabs[i].addEventListener('click', function (e) {
                e.preventDefault();
                open(this.getAttribute('data-zp-url'));
            });
        }
    }

    /* Grid rows: intercept the task link. Modifier-clicks and middle-clicks
       keep their normal "open in a new tab" behaviour. */
    function onClick(e) {
        if (e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) {
            return;
        }

        var link = e.target.closest ? e.target.closest('a[data-zp-open]') : null;

        if (! link) {
            return;
        }

        e.preventDefault();
        open(link.getAttribute('data-zp-open'));
    }

    /* Capture phase: Kanboard binds its own delegated click handlers on
       document, and a bubbling listener here never saw the event. */
    document.addEventListener('click', onClick, true);

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && document.body.classList.contains('zp-open')) {
            close();
        }
    });

    /* Reload the drawer's contents in place, keeping the tab you are on.
     *
     * panel-modal.js calls this after a save that used to reload the whole
     * page. Exposed rather than exported because the two files are
     * concatenated into one bundle but are otherwise strangers.
     */
    window.tmRefreshTaskPanel = function () {
        if (lastUrl && document.body.classList.contains('zp-open')) {
            open(lastUrl, true);
        }
    };

    /* Auto-open task drawer when task_id and project_id are in the URL */
    function checkAutoOpen() {
        try {
            var params = new URLSearchParams(window.location.search);
            var autoTaskId = params.get('task_id');
            var autoProjectId = params.get('project_id');
            var controller = params.get('controller');

            if (autoTaskId && autoProjectId && (!controller || controller === 'TaskGridController')) {
                var drawerUrl = '?controller=TaskPanelController&action=show&plugin=TaskManager&task_id=' + encodeURIComponent(autoTaskId) + '&project_id=' + encodeURIComponent(autoProjectId);
                var lastTab = recall(autoTaskId);

                if (lastTab) {
                    drawerUrl += '&tab=' + encodeURIComponent(lastTab);
                }

                open(drawerUrl, lastTab !== '');
            }
        } catch (err) {}
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', checkAutoOpen);
    } else {
        setTimeout(checkAutoOpen, 150);
    }
}());
