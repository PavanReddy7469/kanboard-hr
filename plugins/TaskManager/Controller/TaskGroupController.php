<?php

namespace Kanboard\Plugin\TaskManager\Controller;

use Kanboard\Controller\BaseController;
use Kanboard\Core\Controller\AccessForbiddenException;

/**
 * Task list CRUD.
 *
 * Called TaskGroup, not TaskList: Kanboard core already has a
 * TaskListController (the "List" view). The namespaces do not actually
 * collide, but two controllers with one name in the logs and the URL bar
 * would be a standing trap.
 *
 * @package Kanboard\Plugin\TaskManager\Controller
 */
class TaskGroupController extends BaseController
{
    /**
     * Each list is a group header with its tasks underneath, and the tasks
     * in no list get a group of their own at the end.
     *
     * The counts used to come from two COUNT(*) queries per list and the
     * tasks themselves were never shown, which made the page a directory of
     * names rather than somewhere work could be seen. One pass over the
     * project's tasks now does both, so a list's header can never disagree
     * with the rows under it.
     */
    public function index()
    {
        /* Task Lists is no longer a page. Its content is the Tasks tab
           grouped by list, so this route sends people there rather than
           404ing a link somebody bookmarked or a redirect left behind in the
           create/edit/remove flows. */
        $project = $this->getProject();

        $this->response->redirect($this->helper->url->to('TaskGridController', 'show', array(
            'plugin'     => 'TaskManager',
            'project_id' => $project['id'],
            'group_by'   => 'task_list',
        )), true);
    }



    public function create(array $values = array(), array $errors = array())
    {
        $project = $this->getProjectForLead();

        $this->response->html($this->template->render('TaskManager:task_list/create', array(
            'project'    => $project,
            'values'     => $values + array('project_id' => $project['id'], 'milestone_id' => $this->request->getIntegerParam('milestone_id')),
            'errors'     => $errors,
            'milestones' => $this->milestoneModel->getList($project['id']),
        )));
    }

    public function save()
    {
        $project = $this->getProjectForLead();
        $values  = $this->request->getValues();
        $values['project_id'] = $project['id'];

        list($valid, $errors) = $this->validate($values);

        if ($valid && $this->taskListModel->create($values) !== false) {
            $this->flash->success(t('Task list created successfully.'));
            $this->response->redirect($this->helper->url->to('TaskGridController', 'show', array('plugin' => 'TaskManager', 'project_id' => $project['id'], 'group_by' => 'task_list')), true);
            return;
        }

        $this->create($values, $errors);
    }

    public function edit(array $values = array(), array $errors = array())
    {
        $project  = $this->getProjectForLead();
        $taskList = $this->getTaskList($project);

        $this->response->html($this->template->render('TaskManager:task_list/edit', array(
            'project'    => $project,
            'values'     => empty($values) ? $taskList : $values,
            'errors'     => $errors,
            'milestones' => $this->milestoneModel->getList($project['id']),
        )));
    }

    public function update()
    {
        $project  = $this->getProjectForLead();
        $taskList = $this->getTaskList($project);
        $values   = $this->request->getValues();
        $values['id'] = $taskList['id'];
        $values['project_id'] = $project['id'];

        list($valid, $errors) = $this->validate($values);

        if ($valid && $this->taskListModel->update($values)) {
            $this->flash->success(t('Task list updated successfully.'));
            $this->response->redirect($this->helper->url->to('TaskGridController', 'show', array('plugin' => 'TaskManager', 'project_id' => $project['id'], 'group_by' => 'task_list')), true);
            return;
        }

        $this->edit($values, $errors);
    }

    public function confirm()
    {
        $project  = $this->getProjectForLead();
        $taskList = $this->getTaskList($project);

        $this->response->html($this->template->render('TaskManager:task_list/remove', array(
            'project'   => $project,
            'task_list' => $taskList,
        )));
    }

    public function remove()
    {
        $project  = $this->getProjectForLead();
        $taskList = $this->getTaskList($project);
        $this->checkCSRFParam();

        if ($this->taskListModel->remove($taskList['id'])) {
            $this->flash->success(t('Task list removed. Its tasks were kept and are now unassigned.'));
        } else {
            $this->flash->failure(t('Unable to remove this task list.'));
        }

        $this->response->redirect($this->helper->url->to('TaskGridController', 'show', array('plugin' => 'TaskManager', 'project_id' => $project['id'], 'group_by' => 'task_list')));
    }

    /**
     * Re-file a task into another list, from a drag on the grid.
     *
     * Only the LIST changes. The grid has no per-list ordering of its own -
     * rows come back sorted by whichever column heading was clicked, through
     * GridModel::sortRows() - so there is no position for a drop to save,
     * and the front end refuses a drag that stays inside one list rather
     * than animating a move that the next page load would undo.
     *
     * The write goes through taskModificationModel rather than touching the
     * column, so TaskGroupingTrait::resolveGrouping() runs: a list belongs
     * to a milestone, the overview looks a task up at
     * [milestone_id][task_list_id], and a task filed under a list whose
     * milestone it does not share is looked for somewhere nothing renders.
     * Dropping a task into a list under a different milestone therefore
     * moves its milestone too, which is the same rule TaskListModel::update()
     * applies when a whole list is moved.
     *
     * Team Lead and above, via getProjectForLead(): re-filing work is
     * planning, and an Engineer cannot create or delete a list either. The
     * check is here and not in the model because task_list_id is not one of
     * the fields stripFieldsBeyondAuthority() guards - the edit form and the
     * API write it too, under their own rules.
     */
    public function move()
    {
        $project = $this->getProjectForLead();
        $this->checkReusableGETCSRFParam();

        $task = $this->taskFinderModel->getById($this->request->getIntegerParam('task_id'));

        if (empty($task) || (int) $task['project_id'] !== (int) $project['id']) {
            throw new AccessForbiddenException(t('Task not found in this project.'));
        }

        $listId = $this->request->getIntegerParam('task_list_id');
        $label  = t('Not in any list');

        /* 0 is a real destination - the unfiled group at the foot of the
           grid - not a missing one. Any other id has to be a list in THIS
           project: it arrives in a URL, and the groups drawn on the page are
           not the only thing that can send one. */
        if ($listId > 0) {
            $list = $this->taskListModel->getById($listId);

            if (empty($list) || (int) $list['project_id'] !== (int) $project['id']) {
                throw new AccessForbiddenException(t('Task list not found in this project.'));
            }

            $label = $list['title'];
        }

        if ((int) $task['task_list_id'] !== $listId) {
            $saved = $this->taskModificationModel->update(array(
                'id'           => $task['id'],
                'task_list_id' => $listId,
            ));

            if (! $saved) {
                $this->response->status(400);
                return;
            }
        }

        $this->response->json(array(
            'ok'           => true,
            'task_list_id' => $listId,
            'label'        => $label,
        ));
    }

    /**
     * @return array
     * @throws AccessForbiddenException
     */
    protected function getProjectForLead()
    {
        $project = $this->getProject();

        if (! $this->helper->taskTree->canManageTasks($project['id'])) {
            throw new AccessForbiddenException(t('Only a Team Lead or above can manage task lists.'));
        }

        return $project;
    }

    /**
     * @param  array $project
     * @return array
     * @throws AccessForbiddenException
     */
    protected function getTaskList(array $project)
    {
        $taskList = $this->taskListModel->getById($this->request->getIntegerParam('task_list_id'));

        if (empty($taskList) || $taskList['project_id'] != $project['id']) {
            throw new AccessForbiddenException(t('Task list not found in this project.'));
        }

        return $taskList;
    }

    /**
     * @param  array $values
     * @return array
     */
    protected function validate(array $values)
    {
        $errors = array();

        if (empty($values['title'])) {
            $errors['title'] = array(t('This field is required'));
        }

        return array(empty($errors), $errors);
    }
}
