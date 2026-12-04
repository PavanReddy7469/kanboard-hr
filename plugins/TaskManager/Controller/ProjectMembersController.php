<?php

namespace Kanboard\Plugin\TaskManager\Controller;

use Kanboard\Controller\BaseController;
use Kanboard\Core\Controller\AccessForbiddenException;
use Kanboard\Core\Security\Role;

/**
 * Who is on a project, as one panel instead of four steps.
 *
 * PMO-003. Adding somebody meant: the gear menu, Configure this project,
 * Permissions, then type a name into a field that only matches once you
 * have typed enough of it. Three of those four steps were navigation, and
 * the screen you landed on was a settings page with fourteen other things
 * on it.
 *
 * This is the same data through one control in the project toolbar.
 * Nothing is reimplemented: the writes go through core's own
 * projectUserRoleModel, which is what the Permissions page uses.
 *
 * Every action answers with the panel re-rendered, so the browser swaps one
 * fragment and the panel stays open. That is why there is no JSON here: the
 * list has roles to translate, names to escape and a "nobody else to add"
 * state, and all of that already exists in a template.
 *
 * WHO. isManager() - an administrator, a Project Manager, or a Team Lead.
 * Core puts member management at PROJECT_MANAGER, and a custom role is read
 * as PROJECT_MEMBER by checkProjectAccess(), so a Team Lead could not add
 * anybody to the project they run. A Team Lead already creates and deletes
 * task lists, re-files tasks and signs off timesheets; adding a person to
 * the project is the same kind of act.
 *
 * @package Kanboard\Plugin\TaskManager\Controller
 */
class ProjectMembersController extends BaseController
{
    /**
     * The panel.
     */
    public function show()
    {
        $project = $this->getProjectForManager();

        $this->response->html($this->renderPanel($project));
    }

    /**
     * Put somebody on the project.
     */
    public function save()
    {
        $project = $this->getProjectForManager();
        $this->checkReusableGETCSRFParam();

        $userId = $this->request->getIntegerParam('user_id');
        $role   = $this->request->getStringParam('role');

        $error = '';

        if ($userId <= 0) {
            $error = t('Choose somebody to add.');
        } elseif (! $this->isAssignableRole($project, $role)) {
            /* The role arrives in a URL. Without this, any string could be
               written into project_has_users.role - and isAllowed() reads
               anything it does not recognise as a custom role with no
               restrictions, which is full management rights. */
            $error = t('That role does not exist on this project.');
        } elseif (! array_key_exists($userId, $this->userModel->getActiveUsersList())) {
            $error = t('That person is not an active user.');
        } elseif ($this->projectUserRoleModel->getUserRole($project['id'], $userId) !== '') {
            $error = t('That person is already on this project.');
        } elseif (! $this->projectUserRoleModel->addUser($project['id'], $userId, $role)) {
            $error = t('Unable to add this person to the project.');
        }

        $this->response->html($this->renderPanel($project, $error));
    }

    /**
     * Take somebody off it.
     */
    public function remove()
    {
        $project = $this->getProjectForManager();
        $this->checkReusableGETCSRFParam();

        $userId = $this->request->getIntegerParam('user_id');
        $error  = '';

        if ($userId === (int) $this->userSession->getId()) {
            /* Removing yourself from a project you manage is how you lock
               yourself out of it, and the only way back is somebody else
               with rights you have just given up. Core's own user list
               refuses the same thing for the same reason. */
            $error = t('You cannot remove yourself from a project.');
        } elseif (! $this->projectUserRoleModel->removeUser($project['id'], $userId)) {
            $error = t('Unable to remove this person.');
        }

        $this->response->html($this->renderPanel($project, $error));
    }

    /**
     * Change what somebody is on the project.
     */
    public function changeRole()
    {
        $project = $this->getProjectForManager();
        $this->checkReusableGETCSRFParam();

        $userId = $this->request->getIntegerParam('user_id');
        $role   = $this->request->getStringParam('role');
        $error  = '';

        if (! $this->isAssignableRole($project, $role)) {
            $error = t('That role does not exist on this project.');
        } elseif ($userId === (int) $this->userSession->getId() && ! $this->userSession->isAdmin()) {
            /* Same reasoning as remove(): demoting yourself out of
               management ends the session's ability to undo it. An
               administrator is never locked out, so they may. */
            $error = t('You cannot change your own role on a project.');
        } elseif (! $this->projectUserRoleModel->changeUserRole($project['id'], $userId, $role)) {
            $error = t('Unable to change this role.');
        }

        $this->response->html($this->renderPanel($project, $error));
    }

    /**
     * @param  array  $project
     * @param  string $error
     * @return string
     */
    protected function renderPanel(array $project, $error = '')
    {
        $members = $this->projectUserRoleModel->getUsers($project['id']);
        $taken   = array();

        foreach ($members as $member) {
            $taken[(int) $member['id']] = true;
        }

        /* Only people who are not on it yet. Offering somebody who is
           already a member is an option whose only outcome is an error. */
        $candidates = array();

        foreach ($this->userModel->getActiveUsersList() as $id => $name) {
            if (! isset($taken[(int) $id])) {
                $candidates[$id] = $name;
            }
        }

        return $this->template->render('TaskManager:project/members', array(
            'project'    => $project,
            'members'    => $members,
            'candidates' => $candidates,
            'roles'      => $this->projectRoleModel->getList($project['id']),
            'error'      => $error,
            'me'         => (int) $this->userSession->getId(),
            'csrf'       => $this->token->getReusableCSRFToken(),
        ));
    }

    /**
     * The roles this project actually has: the three built-ins plus whatever
     * custom roles it defines.
     *
     * @param  array  $project
     * @param  string $role
     * @return boolean
     */
    protected function isAssignableRole(array $project, $role)
    {
        return array_key_exists($role, $this->projectRoleModel->getList($project['id']));
    }

    /**
     * @return array
     * @throws AccessForbiddenException
     */
    protected function getProjectForManager()
    {
        $project = $this->getProject();

        if (! $this->helper->authority->isManager($project['id'])) {
            throw new AccessForbiddenException(t('Only a Team Lead or above can manage who is on a project.'));
        }

        return $project;
    }
}
