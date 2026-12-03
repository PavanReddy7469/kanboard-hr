<?php

namespace Kanboard\Plugin\TaskManager\Helper;

/**
 * Enhanced TaskHelper for SUPERBEE:
 * 1. Labels the priority dropdown P1..P10 instead of 1..10.
 * 2. Suppresses unneeded time tracking fields (Original estimate, Time spent, Complexity).
 *
 * @package Kanboard\Plugin\TaskManager\Helper
 */
class TaskHelper extends \Kanboard\Helper\TaskHelper
{
    public function renderPriorityField(array $project, array $values)
    {
        /* A rank of nothing has to be selectable. Closing a task clears its
           priority to 0, and without this option the dropdown would fall back
           to showing P1 - so simply opening that task and saving would put it
           back in a queue it has already left. */
        $options = array(0 => '—');

        foreach (range($project['priority_start'], $project['priority_end']) as $priority) {
            $options[$priority] = 'P'.$priority;
        }

        $values += array('priority' => $project['priority_default']);

        $html = $this->helper->form->label(t('Priority'), 'priority');
        $html .= $this->helper->form->select('priority', $options, $values, array(), array('tabindex="9"'));

        return $html;
    }

    /**
     * Due Date and Start Date as dates, with no time of day.
     *
     * Core renders these with form->datetime(), which hangs Hour, Minute,
     * Now and Done off the calendar. Nothing in this application reads the
     * time: overdue is date_due < strtotime('today'), the reminder job
     * classifies by calendar day, and DateBoundFilter floors a range to
     * midnight precisely because - as its own comment says - date_due holds
     * a time of day that nobody sets deliberately.
     *
     * Every template in this plugin already prints these with dt->date(),
     * and the milestone forms already collect them with form->date(). The
     * task form was the last place still asking for something the rest of
     * the system throws away.
     *
     * Core agrees in its own way: board/task_footer.php checks
     * date('Hi', $task['date_due']) === '0000' and drops the time when it is
     * midnight.
     *
     * @param  array $values
     * @param  array $errors
     * @param  array $attributes
     * @return string
     */
    public function renderDueDateField(array $values, array $errors = array(), array $attributes = array())
    {
        $attributes = array_merge(array('tabindex="10"'), $attributes);
        return $this->helper->form->date(t('Due Date'), 'date_due', $values, $errors, $attributes);
    }

    /**
     * @param  array $values
     * @param  array $errors
     * @param  array $attributes
     * @return string
     */
    public function renderStartDateField(array $values, array $errors = array(), array $attributes = array())
    {
        $attributes = array_merge(array('tabindex="11"'), $attributes);
        return $this->helper->form->date(t('Start Date'), 'date_started', $values, $errors, $attributes);
    }

    public function renderTimeEstimatedField(array $values, array $errors = array(), array $attributes = array())
    {
        return '';
    }

    public function renderTimeSpentField(array $values, array $errors = array(), array $attributes = array())
    {
        return '';
    }

    public function renderScoreField(array $values, array $errors = array(), array $attributes = array())
    {
        return '';
    }
}
