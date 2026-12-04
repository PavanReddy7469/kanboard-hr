<?php

namespace Kanboard\Plugin\Superbee\Helper;

use Kanboard\Core\Base;
use Kanboard\Core\Security\Role;
use Kanboard\Model\ProjectModel;
use Kanboard\Model\ProjectUserRoleModel;

/**
 * Who is on which project, for the People & Roles listing.
 *
 * The listing knew a person's application role - app-admin, app-manager,
 * app-user - and nothing about the work. That is the role that decides
 * whether somebody may open the admin settings, not the one that decides
 * whether they can touch a task. The answer to "is Sudeep on the ALPHA
 * project, and as what" lived only in project_has_users, one project
 * settings page at a time.
 *
 * Two things to know about the data:
 *
 * project_has_users.role holds a built-in role string ('project-manager',
 * 'project-member', 'project-viewer') OR the literal NAME of a custom role
 * from project_has_roles - so 'Team Lead' and 'Engineer' arrive as
 * themselves. Role::getRoleName() only knows the built-ins and answers
 * t('Unknown') for everything else, which would have shown every Engineer
 * in the company as Unknown. roleLabel() below handles both.
 *
 * And the membership rows carry no permission of their own. A private
 * project between two other people must not be named to a third, so the
 * query is filtered to what the viewer can already see.
 *
 * @package Kanboard\Plugin\Superbee\Helper
 */
class PeopleHelper extends Base
{
    /**
     * Chips past this many collapse into a +N.
     */
    const MAX_SHOWN = 3;

    /**
     * Every listed person's project memberships, in ONE query.
     *
     * Per-row lookups would have been simpler to write and would have cost
     * a query per person on a page that shows everybody.
     *
     * @access public
     * @param  array $userIds
     * @return array  user_id => array of array(id, name, role, is_active)
     */
    public function participation(array $userIds)
    {
        $userIds = array_values(array_unique(array_map('intval', $userIds)));

        if (empty($userIds)) {
            return array();
        }

        $visible = $this->visibleProjectIds();

        /* An empty list is not the same as no restriction: it means this
           viewer shares no project with anybody, and an ->in() on an empty
           array is not a filter either way. */
        if (is_array($visible) && empty($visible)) {
            return array();
        }

        $query = $this->db->table(ProjectUserRoleModel::TABLE)
            ->columns(
                ProjectUserRoleModel::TABLE.'.user_id AS user_id',
                ProjectUserRoleModel::TABLE.'.role AS project_role',
                ProjectModel::TABLE.'.id AS project_id',
                ProjectModel::TABLE.'.name AS project_name',
                ProjectModel::TABLE.'.is_active AS project_is_active'
            )
            ->join(ProjectModel::TABLE, 'id', 'project_id')
            ->in(ProjectUserRoleModel::TABLE.'.user_id', $userIds)
            ->desc(ProjectModel::TABLE.'.is_active')
            ->asc(ProjectModel::TABLE.'.name');

        if (is_array($visible)) {
            $query->in(ProjectModel::TABLE.'.id', $visible);
        }

        $participation = array();

        foreach ($query->findAll() as $row) {
            /* PicoDb's join() is a LEFT JOIN, so a membership row whose
               project no longer exists arrives with nulls rather than not
               arriving. A nameless chip linking to project 0 is worse than
               no chip. */
            if (empty($row['project_id']) || (string) $row['project_name'] === '') {
                continue;
            }

            $participation[(int) $row['user_id']][] = array(
                'id'        => (int) $row['project_id'],
                'name'      => $row['project_name'],
                'role'      => $row['project_role'],
                'is_active' => (int) $row['project_is_active'] === 1,
            );
        }

        return $participation;
    }

    /**
     * The projects this viewer is allowed to see named.
     *
     * null means no restriction - an administrator already sees every
     * project everywhere, so filtering would only cost a query.
     *
     * @access public
     * @return array|null
     */
    public function visibleProjectIds()
    {
        if ($this->userSession->isAdmin()) {
            return null;
        }

        return array_keys($this->projectUserRoleModel->getProjectsByUser($this->userSession->getId()));
    }

    /**
     * What to call a project role on screen.
     *
     * @access public
     * @param  string $role
     * @return string
     */
    public function roleLabel($role)
    {
        $builtin = array(
            Role::PROJECT_MANAGER => t('Project Manager'),
            Role::PROJECT_MEMBER  => t('Project Member'),
            Role::PROJECT_VIEWER  => t('Viewer'),
        );

        if (isset($builtin[$role])) {
            return $builtin[$role];
        }

        /* A custom role is its own label. Trimmed because the name came
           from a text field in project settings. */
        $custom = trim((string) $role);

        return $custom === '' ? t('Unknown') : $custom;
    }

    /**
     * The chip's colours.
     *
     * A tint rather than a dot, because the first version of this coloured
     * a 6px dot indigo for a manager and blue for everybody else, and at
     * that size those are the same colour. The palette is the one the
     * Roles Guide modal on this same page already uses - gold for a
     * manager, blue for a member, grey for a viewer - so the legend and
     * the table agree.
     *
     * A custom role's NAME says nothing about what it may do, so 'Team
     * Lead' and 'Engineer' both take the member tint and the tooltip
     * carries the real name. Reading capability out of the word "lead"
     * would be a colour that lies.
     *
     * @access public
     * @param  string $role
     * @return array
     */
    public function roleStyle($role)
    {
        if ($role === Role::PROJECT_MANAGER) {
            return array('bg' => '#fffbeb', 'border' => '#fde68a', 'text' => '#92400e', 'dot' => '#eab308');
        }

        if ($role === Role::PROJECT_VIEWER) {
            return array('bg' => '#f8fafc', 'border' => '#e2e8f0', 'text' => '#64748b', 'dot' => '#94a3b8');
        }

        return array('bg' => '#eff6ff', 'border' => '#bfdbfe', 'text' => '#1e40af', 'dot' => '#3b82f6');
    }

    /**
     * Whether this viewer is being shown a partial answer.
     *
     * An administrator sees every membership. Everybody else sees only
     * projects they are in themselves - and for somebody who is in none,
     * that is a whole column of "No projects" that reads as a bug rather
     * than as a rule. The listing says so instead of leaving them to guess.
     *
     * Costs no query: it is the same test visibleProjectIds() makes first.
     *
     * @access public
     * @return boolean
     */
    public function participationIsFiltered()
    {
        return ! $this->userSession->isAdmin();
    }

    /**
     * Split a person's projects into the chips to draw and a count.
     *
     * Here rather than in the template so that the boundary - what happens
     * at exactly MAX_SHOWN, and what the +N is supposed to say - can be
     * tested without a browser.
     *
     * @access public
     * @param  array   $projects
     * @param  integer $max
     * @return array
     */
    public function summarise(array $projects, $max = self::MAX_SHOWN)
    {
        $max = max(1, (int) $max);

        $hidden = array_slice($projects, $max);
        $names  = array();

        foreach ($hidden as $project) {
            $names[] = $project['name'].' ('.$this->roleLabel($project['role']).')';
        }

        return array(
            'shown'    => array_slice($projects, 0, $max),
            'hidden'   => count($hidden),
            'overflow' => implode(', ', $names),
        );
    }
}
