/* SUPERBEE — the project members panel (PMO-003).
 *
 * The panel is one server-rendered fragment and every action answers with
 * it again, so this file has one job: send the request and put back
 * whatever came back. Roles, names, escaping and the empty states all stay
 * in the template, where they already work.
 *
 * It does not go through core's modal plumbing. core submits a modal form
 * from the Save button its submit-buttons component builds, and this panel
 * has three different actions and no single Save - a select that saves on
 * change, a remove button per row, and an add form.
 */
(function () {
    'use strict';

    var ARM_TIMEOUT = 4000;

    var armed = null;
    var armedTimer = null;

    function panel() {
        return document.querySelector('[data-zm-panel]');
    }

    function replace(html) {
        var current = panel();

        if (! current || ! current.parentNode) {
            return;
        }

        var holder = document.createElement('div');
        holder.innerHTML = html;

        var fresh = holder.querySelector('[data-zm-panel]');

        if (fresh) {
            current.parentNode.replaceChild(fresh, current);
        }
    }

    function send(url) {
        var current = panel();

        if (current) {
            current.classList.add('is-busy');
        }

        return window.fetch(url, {
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin'
        })
            .then(function (r) {
                if (! r.ok) {
                    throw new Error('members');
                }
                return r.text();
            })
            .then(replace)
            .catch(function () {
                /* The panel is showing a membership that may no longer be
                   true, and this panel decides who can see a project. It
                   does not get to guess. */
                window.location.reload();
            });
    }

    function disarm() {
        if (armedTimer) {
            window.clearTimeout(armedTimer);
            armedTimer = null;
        }

        if (! armed) {
            return;
        }

        armed.classList.remove('is-confirming');

        if (typeof armed.zmIcon === 'string') {
            armed.innerHTML = armed.zmIcon;
        }

        armed = null;
    }

    function arm(button) {
        disarm();

        armed = button;

        if (typeof button.zmIcon !== 'string') {
            button.zmIcon = button.innerHTML;
        }

        button.classList.add('is-confirming');
        button.textContent = button.getAttribute('data-zm-confirm') || 'Remove?';
        armedTimer = window.setTimeout(disarm, ARM_TIMEOUT);
    }

    /* Taking somebody off a project is not undoable from here - it drops
       their role, and putting them back is a fresh decision about what they
       should be. So it asks, in the row, the same way an attachment does. */
    document.addEventListener('click', function (e) {
        var button = e.target && e.target.closest ? e.target.closest('.zm-remove') : null;

        if (! button) {
            disarm();
            return;
        }

        e.preventDefault();

        if (button !== armed) {
            arm(button);
            return;
        }

        var url = button.getAttribute('data-zm-url');
        disarm();

        if (url) {
            send(url);
        }
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            disarm();
        }
    });

    document.addEventListener('change', function (e) {
        var select = e.target && e.target.closest ? e.target.closest('.zm-role') : null;

        if (! select) {
            return;
        }

        var url = select.getAttribute('data-zm-url');

        if (url) {
            send(url + '&role=' + encodeURIComponent(select.value));
        }
    });

    document.addEventListener('submit', function (e) {
        var form = e.target && e.target.closest ? e.target.closest('[data-zm-add]') : null;

        if (! form) {
            return;
        }

        e.preventDefault();
        e.stopPropagation();

        var user = form.querySelector('[name="user_id"]');
        var role = form.querySelector('[name="role"]');

        send(form.getAttribute('action')
            + '&user_id=' + encodeURIComponent(user ? user.value : '')
            + '&role=' + encodeURIComponent(role ? role.value : ''));
    }, true);

    /* Straight after creating a project there is nobody on it but you, so
       that is the moment the panel is worth opening by itself. */
    function openIfAsked() {
        try {
            if (new URLSearchParams(window.location.search).get('members') !== '1') {
                return;
            }
        } catch (err) {
            return;
        }

        var trigger = document.querySelector('[data-zm-open]');

        if (trigger) {
            trigger.click();
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', openIfAsked);
    } else {
        window.setTimeout(openIfAsked, 120);
    }
}());
