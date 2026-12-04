<?php

namespace Kanboard\Plugin\TaskManager\Model;

/**
 * Subtasks with a start date, and the same refusal of past dates that tasks
 * and projects get.
 *
 * Core already stores date_due on a subtask and converts it in prepare();
 * date_started arrives with plugin schema 8 and needs the same treatment, so
 * the two behave identically rather than one silently failing to save.
 *
 * @package Kanboard\Plugin\TaskManager\Model
 */
class SubtaskModel extends \Kanboard\Model\SubtaskModel
{
    use NoBackdatingTrait;

    /**
     * The date fields a subtask carries, and how to label them if refused.
     *
     * @return array
     */
    protected function dateFields()
    {
        return array(
            'date_started' => t('Start date'),
            'date_due'     => t('Due date'),
        );
    }

    /**
     * @param  array $values
     * @return boolean|integer
     */
    public function create(array $values)
    {
        $this->backdatingRefusal = '';

        $refused = $this->findBackdatedFields($values, $this->dateFields());

        if (! empty($refused)) {
            $this->refuseBackdating($refused);
            return false;
        }

        return parent::create($values);
    }

    /**
     * @param  array   $values
     * @param  boolean $fire_events
     * @return boolean
     */
    public function update(array $values, $fire_events = true)
    {
        $this->backdatingRefusal = '';

        $values = $this->applyAuthority($values);

        if (! empty($values['id'])) {
            $existing = $this->getById($values['id']);

            if (! empty($existing)) {
                $refused = $this->findBackdatedFields($values, $this->dateFields(), $existing);

                if (! empty($refused)) {
                    return $this->refuseBackdating($refused);
                }
            }
        }

        return parent::update($values, $fire_events);
    }

    /**
     * Strip anything the person asking is not allowed to change.
     *
     * SubtaskController::update() performs no role check whatsoever - it
     * validates the shape of the input and saves it - and core's
     * SubtaskModel does not either. The only gate is the access map, which
     * admits Project Member, which is every custom role. So the assignee
     * restriction that AuthorityHelper and the grid's owner pill both
     * describe was, until this method existed, decorative: anyone who could
     * reach the edit form could hand a subtask to anybody.
     *
     * Enforced here rather than in the controller because the controller is
     * core and cannot be overridden by a plugin, while this model already is.
     * Every route into a subtask update - the form, the status toggle, the
     * grid pills - comes through here.
     *
     * Only user_id is removed, not the whole update: the form does not show
     * that field to someone who may not set it, so a value arriving from such
     * a person is either a stale form or a hand-made POST. Dropping the field
     * and saving the rest is the behaviour that surprises nobody.
     *
     * @param  array $values
     * @return array
     */
    /**
     * Deleting a subtask: Team Lead and above.
     *
     * Core puts SubtaskController at PROJECT_MEMBER, and
     * checkProjectAccess() reads a custom role as PROJECT_MEMBER - so every
     * Engineer on the project could delete any subtask on it, including
     * subtasks of work that was never theirs. The screen offered it too,
     * which is how it went unnoticed: it looked like a feature.
     *
     * That contradicts the rule the rest of this plugin enforces - an
     * Engineer may report progress on their own work and may not remove
     * anybody's. Creating subtasks and setting their status are unchanged;
     * only removal is lifted to management, because it is the one that
     * destroys somebody else's planning and cannot be undone.
     *
     * Here rather than in the controller because the controller is core's.
     * The modal, the API and the bulk tools all reach this method.
     *
     * @param  integer $subtask_id
     * @return boolean
     */
    public function remove($subtask_id)
    {
        /* No session means the CLI, the cron or the installer, which act as
           the system. A browser permission must not be applied to them. */
        if ($this->userSession->isLogged()) {
            $subtask = $this->getById($subtask_id);
            $task    = empty($subtask) ? array() : $this->taskFinderModel->getById($subtask['task_id']);

            /* Fails closed. A permission that could not be checked is not a
               permission that was granted. */
            if (empty($task) || ! $this->helper->authority->isManager($task['project_id'])) {
                return false;
            }
        }

        return parent::remove($subtask_id);
    }

    protected function applyAuthority(array $values)
    {
        /* No session means the CLI: the reminder job and the console commands
           act as the system, not as a person, and must not be second-guessed
           by a permission written for a browser. */
        if (! isset($this->userSession) || ! $this->userSession->isLogged()) {
            return $values;
        }

        if (! array_key_exists('user_id', $values)) {
            return $values;
        }

        $taskId = 0;

        if (! empty($values['task_id'])) {
            $taskId = (int) $values['task_id'];
        } elseif (! empty($values['id'])) {
            $existing = $this->getById($values['id']);
            $taskId   = empty($existing['task_id']) ? 0 : (int) $existing['task_id'];
        }

        /* Cannot work out which project this belongs to, so cannot work out
           whether this person may reassign it. Fail closed: drop the
           privileged field and let the rest of the update through. Granting
           a permission you were unable to check is how these things go
           wrong quietly. */
        if ($taskId === 0) {
            unset($values['user_id']);
            return $values;
        }

        $task = $this->taskFinderModel->getById($taskId);

        if (empty($task) || ! $this->helper->authority->canAssignSubtask($task['project_id'])) {
            unset($values['user_id']);
        }

        return $values;
    }

    /**
     * Core converts date_due here; date_started needs the same, or the form
     * would post a date string into an integer column and lose it.
     *
     * @param  array $values
     */
    protected function prepare(array &$values)
    {
        $this->normaliseStartDate($values);
        parent::prepare($values);
    }

    /**
     * @param  array $values
     */
    protected function prepareCreation(array &$values)
    {
        $this->normaliseStartDate($values);
        parent::prepareCreation($values);
    }

    /**
     * @param  array $values
     */
    protected function normaliseStartDate(array &$values)
    {
        if (! isset($values['date_started'])) {
            return;
        }

        if (! empty($values['date_started']) && ! is_numeric($values['date_started'])) {
            $values['date_started'] = $this->dateParser->getTimestamp($values['date_started']);
        } elseif (empty($values['date_started'])) {
            $values['date_started'] = 0;
        } else {
            $values['date_started'] = (int) $values['date_started'];
        }
    }
}
