<?php

namespace Kanboard\Controller;

use Kanboard\Core\Controller\AccessForbiddenException;

/**
 * Project Creation Controller
 *
 * @package  Kanboard\Controller
 * @author   Frederic Guillot
 */
class ProjectCreationController extends BaseController
{
    /**
     * Display a form to create a new project
     *
     * @access public
     * @param array $values
     * @param array $errors
     */
    public function create(array $values = array(), array $errors = array())
    {
        $is_private = isset($values['is_private']) && $values['is_private'] == 1;
        $projects_list = array(0 => t('Do not duplicate anything')) + $this->projectUserRoleModel->getActiveProjectsByUser($this->userSession->getId());

        $this->response->html($this->helper->layout->app('project_creation/create', array(
            'values' => $values,
            'errors' => $errors,
            'is_private' => $is_private,
            'projects_list' => $projects_list,
            'users_list' => array(0 => t('Unassigned')) + $this->userModel->getActiveUsersList(),
            'title' => $is_private ? t('New personal project') : t('New project'),
        )));
    }

    /**
     * Display a form to create a private project
     *
     * @access public
     * @param array $values
     * @param array $errors
     */
    public function createPrivate(array $values = array(), array $errors = array())
    {
        $values['is_private'] = 1;
        $this->create($values, $errors);
    }

    /**
     * Validate and save a new project
     *
     * @access public
     */
    public function save()
    {
        $values = $this->request->getValues();
        list($valid, $errors) = $this->projectValidator->validateCreation($values);

        if ($valid) {
            $project_id = $this->createOrDuplicate($values);

            if ($project_id > 0) {
                $this->flash->success(t('Your project has been created successfully.'));
                /* Land on the project WITH the members panel open, rather
                   than on an empty board (PMO-003). A project with nobody on
                   it is the one state where adding people is certainly the
                   next thing you want, and it used to be three steps away
                   behind the gear menu. The panel is opened by
                   project-members.js, which looks for members=1. */
                return $this->response->redirect($this->helper->url->to('TaskGridController', 'show', array(
                    'plugin'     => 'TaskManager',
                    'project_id' => $project_id,
                    'members'    => 1,
                )));
            }

            $this->flash->failure(t('Unable to create your project.'));
        }

        return $this->create($values, $errors);
    }

    /**
     * Create or duplicate a project
     *
     * @access private
     * @param  array  $values
     * @return boolean|integer
     */
    private function createOrDuplicate(array $values)
    {
        if (empty($values['src_project_id'])) {
            return $this->createNewProject($values);
        }

        return $this->duplicateNewProject($values);
    }

    /**
     * Save a new project
     *
     * @access private
     * @param  array  $values
     * @return boolean|integer
     */
    private function createNewProject(array $values)
    {
        /* Description, the dates and the owner are on the creation form but were
           not in this list, so they were collected and thrown away - a project
           created with an end date came out with none. task_limit was read
           without a guard and the form does not send it, which raised an
           undefined-key warning on every creation. */
        $project = array(
            'name' => $values['name'],
            'is_private' => $values['is_private'],
            'identifier' => $values['identifier'],
            // Airframe type (MC/FW/HI). The project code is generated from
            // it, so it has to survive this whitelist to reach the model.
            'project_type' => array_key_exists('project_type', $values) ? $values['project_type'] : '',
            'description' => array_key_exists('description', $values) ? $values['description'] : '',
            'start_date' => array_key_exists('start_date', $values) ? $values['start_date'] : '',
            'end_date' => array_key_exists('end_date', $values) ? $values['end_date'] : '',
            'per_swimlane_task_limits' => array_key_exists('per_swimlane_task_limits', $values) ? $values['per_swimlane_task_limits'] : 0,
            'task_limit' => array_key_exists('task_limit', $values) ? $values['task_limit'] : 0,
        );

        // Honoured by TaskManager's ProjectModel after creation; core's create()
        // always stamps owner_id with the creating user.
        if (! empty($values['owner_id'])) {
            $project['owner_id'] = (int) $values['owner_id'];
        }

        return $this->projectModel->create($project, $this->userSession->getId(), true);
    }

    /**
     * Create from another project
     *
     * @access private
     * @param  array  $values
     * @return boolean|integer
     */
    private function duplicateNewProject(array $values)
    {
        $selection = array();

        if (! $this->projectPermissionModel->isUserAllowed($values['src_project_id'], $this->userSession->getId())) {
            throw new AccessForbiddenException();
        }

        foreach ($this->projectDuplicationModel->getOptionalSelection() as $item) {
            if (isset($values[$item]) && $values[$item] == 1) {
                $selection[] = $item;
            }
        }

        return $this->projectDuplicationModel->duplicate(
            $values['src_project_id'],
            $selection,
            $this->userSession->getId(),
            $values['name'],
            $values['is_private'] == 1,
            $values['identifier']
        );
    }
}
