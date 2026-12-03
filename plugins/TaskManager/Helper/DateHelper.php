<?php

namespace Kanboard\Plugin\TaskManager\Helper;

/**
 * Core's date helper, with one change: a midnight time is not printed.
 *
 * The task form now collects a date and no time, so every due date and start
 * date lands on 00:00. Core's screens - the task detail page, the activity
 * log, the task emails - call dt->datetime() on those fields, which would
 * print "05/12/2026 00:00" on every one of them. The zero is noise: it is not
 * a time anybody chose, it is the absence of one.
 *
 * This is core's own reasoning, not a new idea. board/task_footer.php does
 * the same test inline:
 *
 *     if (date('Hi', $task['date_due']) === '0000') { ... date() ... }
 *     else                                          { ... datetime() ... }
 *
 * The test is deliberately exact. A real timestamp - when a comment was
 * written, when a task was created - keeps its time, because it will not be
 * midnight to the second. A field that happens to land exactly on 00:00:00
 * and genuinely meant it is indistinguishable from one that never had a
 * time, and in this application there is no such field.
 *
 * @package Kanboard\Plugin\TaskManager\Helper
 */
class DateHelper extends \Kanboard\Helper\DateHelper
{
    /**
     * True when this timestamp carries no time of day.
     *
     * Static and free of the container so it can be tested on its own.
     *
     * @param  mixed $value
     * @return boolean
     */
    public static function isMidnight($value)
    {
        if (empty($value) || ! ctype_digit((string) $value)) {
            return false;
        }

        return date('His', (int) $value) === '000000';
    }

    /**
     * @param  mixed $value
     * @return string
     */
    public function datetime($value)
    {
        if (self::isMidnight($value)) {
            return $this->date($value);
        }

        return parent::datetime($value);
    }
}
