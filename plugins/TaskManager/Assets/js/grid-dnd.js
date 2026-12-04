/* SUPERBEE — dragging a task from one list into another on the grid.
 *
 * jQuery UI sortable, which is what core already uses for the board, the
 * subtask table and the column editor. Not SortableJS: it is not bundled.
 *
 * Four things here are less obvious than they look.
 *
 * A task's subtask rows are SIBLINGS of its row, not children of it - the
 * grid is one table so the columns line up - so moving the task row alone
 * leaves its subtasks behind under the old list, still pointing at a parent
 * that is no longer above them. They are collected when the drag starts and
 * carried across with it.
 *
 * The group header's "12 tasks, 5 of 12 done" counts the WHOLE list, while
 * the rows on screen are one page of it. Recounting the visible rows after a
 * move would quietly replace a list's total with a page's total, so the
 * numbers are adjusted by one instead.
 *
 * A group's tbody also holds its header row, its empty-state row and its
 * "Add Task" row. Those are not sortable items, but a drop can still land
 * after them, so the row is re-seated above the Add row once the drag ends.
 *
 * And a drag that stays inside one list is refused. The grid has no
 * per-list ordering - rows arrive sorted by whichever column heading was
 * clicked - so there is no position to save, and animating the move would
 * be promising something the next page load takes away.
 */
(function () {
    'use strict';

    var $ = window.jQuery;

    /* Rendered server-side with two numbers that cannot occur, so the
       translated sentence keeps its own word order. */
    var CLOSED_SENTINEL = '987654321';
    var TOTAL_SENTINEL  = '123456789';

    function subtaskRowsOf(row) {
        var id = row.attr('data-zg-task');
        return id ? row.closest('table').find('tr[data-zg-subtree-of="' + id + '"]') : $();
    }

    /* Put a row, and whatever hangs off it, at the foot of a group's tasks -
       above the Add Task row, never below it. */
    function seat(row, subs, tbody) {
        var anchor = tbody.children('tr.zg-addrow-inline').first();

        if (anchor.length) {
            anchor.before(row);
        } else {
            tbody.append(row);
        }

        if (subs && subs.length) {
            row.after(subs);
        }
    }

    function retally(tbody, deltaTotal, deltaClosed) {
        var total  = Math.max(0, parseInt(tbody.attr('data-zg-total'), 10) + deltaTotal);
        var closed = Math.max(0, parseInt(tbody.attr('data-zg-closed'), 10) + deltaClosed);

        /* Can't close more than there are. Belt and braces: the two deltas
           always move together, but a count that outran its total would be
           printed as a percentage over 100. */
        closed = Math.min(closed, total);

        tbody.attr('data-zg-total', total);
        tbody.attr('data-zg-closed', closed);

        var percent = total > 0 ? Math.round((closed / total) * 100) : 0;
        var header  = tbody.children('tr.zg-grouprow-list').first();

        header.find('.zg-groupcount').first().text(total);
        header.find('.zg-groupdone').first().text(
            (tbody.attr('data-zg-donelabel') || '')
                .replace(CLOSED_SENTINEL, closed)
                .replace(TOTAL_SENTINEL, total)
        );
        header.find('.zg-meter-fill').first().css('width', percent + '%');
        header.find('.zg-progress em').first().text(percent + '%');

        /* "No tasks in this list yet" is rendered only for a group that was
           empty when the page was drawn, so it is hidden rather than
           created - a group that empties out simply shows nothing, which is
           the same thing the server would send. */
        tbody.children('tr.zg-groupempty').prop('hidden', total > 0);
    }

    function onStart(event, ui) {
        var row = ui.item;

        row.data('zgOrigin', row.parent()[0]);
        row.data('zgSubs', subtaskRowsOf(row).detach());
    }

    function onStop(event, ui) {
        var row    = ui.item;
        var subs   = row.data('zgSubs') || $();
        var origin = $(row.data('zgOrigin'));
        var dest   = row.parent();
        var url    = row.attr('data-zg-move-url');

        row.removeData('zgOrigin').removeData('zgSubs');

        /* Dropped somewhere that is not a list, or on a row the server never
           gave a move URL to. Put everything back exactly as it was. */
        if (! dest.is('tbody.zg-dnd') || ! url) {
            $(this).sortable('cancel');
            seat(row, subs, origin);
            return;
        }

        if (dest[0] === origin[0]) {
            $(this).sortable('cancel');
            seat(row, subs, origin);
            return;
        }

        var listId = dest.attr('data-zg-list');
        var closed = row.hasClass('is-closed') ? 1 : 0;

        seat(row, subs, dest);
        retally(origin, -1, -closed);
        retally(dest, 1, closed);
        row.addClass('is-moving');

        window.fetch(url + '&task_list_id=' + encodeURIComponent(listId), {
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin'
        })
            .then(function (r) {
                if (! r.ok) {
                    throw new Error('move');
                }
                return r.json();
            })
            .then(function (data) {
                if (! data || ! data.ok) {
                    throw new Error('move');
                }

                row.removeClass('is-moving').addClass('is-moved');
                window.setTimeout(function () { row.removeClass('is-moved'); }, 900);
            })
            .catch(function () {
                /* Nothing was saved, so nothing on screen may claim it was.
                   The row goes back to the list it came from and both sets
                   of counts are undone. */
                seat(row, subs, origin);
                retally(dest, -1, -closed);
                retally(origin, 1, closed);
                row.removeClass('is-moving').addClass('is-move-failed');
                window.setTimeout(function () { row.removeClass('is-move-failed'); }, 2000);
            });
    }

    function init() {
        if (! $ || ! $.fn || ! $.fn.sortable) {
            return;
        }

        var groups = $('tbody.zg-dnd');

        /* One list is not somewhere to drag to. */
        if (groups.length < 2) {
            return;
        }

        groups.sortable({
            items: '> tr.zg-taskrow',
            handle: 'td.zg-col-code',

            /* jQuery UI's default already excludes the controls; links are
               added because every row's title is one, and the status and
               owner pills sit inside the row too. */
            cancel: 'input,textarea,button,select,option,a,.zs',

            connectWith: 'tbody.zg-dnd',
            forcePlaceholderSize: true,
            placeholder: 'zg-dropmark',
            tolerance: 'pointer',
            cursor: 'grabbing',

            /* A <tr> torn out of a table loses its column widths and the
               drag helper collapses to the width of its text. Core does the
               same thing for the subtask and column tables. */
            helper: function (e, ui) {
                ui.children().each(function () {
                    $(this).width($(this).width());
                });
                return ui;
            },

            start: onStart,
            stop: onStop
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
}());
