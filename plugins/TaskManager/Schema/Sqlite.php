<?php

namespace Kanboard\Plugin\TaskManager\Schema;

use PDO;

const VERSION = 18;

/**
 * Put every project on the SUPERBEE P1-P10 scale.
 *
 * Kanboard's stock defaults (start 0, end 3, default 0) render a P0-P3
 * dropdown and create every task at P0.
 */
function version_1(PDO $pdo)
{
    $pdo->exec('UPDATE projects SET priority_start = 1 WHERE priority_start < 1');
    $pdo->exec('UPDATE projects SET priority_end = 10 WHERE priority_end < 10');
    $pdo->exec('UPDATE projects SET priority_default = 5 WHERE priority_default < priority_start OR priority_default > priority_end');
    $pdo->exec('UPDATE tasks SET priority = 5 WHERE priority < 1');
}

/**
 * Milestones and task lists: the two levels above Task in the hierarchy.
 *
 * Project > Milestone > Task list > Task > Subtask
 */
function version_2(PDO $pdo)
{
    $pdo->exec("
        CREATE TABLE taskmanager_milestones (
            id            INTEGER PRIMARY KEY,
            project_id    INTEGER NOT NULL,
            title         TEXT NOT NULL,
            description   TEXT,
            date_start    INTEGER DEFAULT 0,
            date_due      INTEGER DEFAULT 0,
            date_reached  INTEGER DEFAULT 0,
            owner_id      INTEGER DEFAULT 0,
            position      INTEGER DEFAULT 1,
            is_active     INTEGER DEFAULT 1,
            FOREIGN KEY(project_id) REFERENCES projects(id) ON DELETE CASCADE
        )
    ");

    $pdo->exec('CREATE INDEX taskmanager_milestones_project_idx ON taskmanager_milestones(project_id)');

    $pdo->exec("
        CREATE TABLE taskmanager_task_lists (
            id            INTEGER PRIMARY KEY,
            project_id    INTEGER NOT NULL,
            milestone_id  INTEGER DEFAULT 0,
            title         TEXT NOT NULL,
            position      INTEGER DEFAULT 1,
            FOREIGN KEY(project_id) REFERENCES projects(id) ON DELETE CASCADE
        )
    ");

    $pdo->exec('CREATE INDEX taskmanager_task_lists_project_idx ON taskmanager_task_lists(project_id)');

    $pdo->exec('ALTER TABLE tasks ADD COLUMN milestone_id INTEGER DEFAULT 0');
    $pdo->exec('ALTER TABLE tasks ADD COLUMN task_list_id INTEGER DEFAULT 0');
    $pdo->exec('ALTER TABLE subtasks ADD COLUMN date_due INTEGER DEFAULT 0');
}

/**
 * Typed task dependencies: FS / SS / FF / SF with a lag in days.
 *
 * Kanboard's own task_has_links stays where it is — it handles soft relations
 * ("relates to", "duplicates") well. Scheduling semantics need their own
 * table because a link row cannot carry a type or a lag.
 */
function version_3(PDO $pdo)
{
    $pdo->exec("
        CREATE TABLE taskmanager_dependencies (
            id               INTEGER PRIMARY KEY,
            project_id       INTEGER NOT NULL,
            task_id          INTEGER NOT NULL,
            depends_on_id    INTEGER NOT NULL,
            dependency_type  TEXT NOT NULL DEFAULT 'FS',
            lag_days         INTEGER DEFAULT 0,
            date_creation    INTEGER DEFAULT 0,
            FOREIGN KEY(project_id) REFERENCES projects(id) ON DELETE CASCADE,
            FOREIGN KEY(task_id) REFERENCES tasks(id) ON DELETE CASCADE,
            FOREIGN KEY(depends_on_id) REFERENCES tasks(id) ON DELETE CASCADE,
            UNIQUE(task_id, depends_on_id)
        )
    ");

    $pdo->exec('CREATE INDEX taskmanager_dependencies_task_idx ON taskmanager_dependencies(task_id)');
    $pdo->exec('CREATE INDEX taskmanager_dependencies_pred_idx ON taskmanager_dependencies(depends_on_id)');
}

/**
 * Timesheets: task-level time entries wrapped in a weekly approval envelope.
 *
 * Kanboard's subtask_time_tracking stays where it is; it records timer runs
 * against subtasks and has no notion of billable hours or approval.
 */
function version_4(PDO $pdo)
{
    $pdo->exec("
        CREATE TABLE taskmanager_timesheets (
            id            INTEGER PRIMARY KEY,
            user_id       INTEGER NOT NULL,
            project_id    INTEGER NOT NULL,
            week_start    INTEGER NOT NULL,
            state         TEXT NOT NULL DEFAULT 'draft',
            approver_id   INTEGER DEFAULT 0,
            decided_at    INTEGER DEFAULT 0,
            note          TEXT,
            FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE,
            FOREIGN KEY(project_id) REFERENCES projects(id) ON DELETE CASCADE,
            UNIQUE(user_id, project_id, week_start)
        )
    ");

    $pdo->exec("
        CREATE TABLE taskmanager_time_entries (
            id            INTEGER PRIMARY KEY,
            user_id       INTEGER NOT NULL,
            task_id       INTEGER NOT NULL,
            project_id    INTEGER NOT NULL,
            timesheet_id  INTEGER DEFAULT 0,
            work_date     INTEGER NOT NULL,
            hours         REAL NOT NULL DEFAULT 0,
            is_billable   INTEGER DEFAULT 1,
            note          TEXT,
            date_creation INTEGER DEFAULT 0,
            FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE,
            FOREIGN KEY(task_id) REFERENCES tasks(id) ON DELETE CASCADE,
            FOREIGN KEY(project_id) REFERENCES projects(id) ON DELETE CASCADE
        )
    ");

    $pdo->exec('CREATE INDEX taskmanager_time_entries_week_idx ON taskmanager_time_entries(user_id, project_id, work_date)');
    $pdo->exec('CREATE INDEX taskmanager_time_entries_task_idx ON taskmanager_time_entries(task_id)');
}

/**
 * Seed the SUPERBEE project roles onto every existing project.
 *
 * Manager and Team Lead are unrestricted; Engineer loses task creation,
 * deletion and reassignment of other people's tasks. Kanboard's restrictions
 * are negative, so "no rows" means "no limits".
 *
 * Nobody is reassigned. Existing members keep the role they have today, so
 * permissions do not change until someone is deliberately moved onto one of
 * these roles under Project settings > Permissions.
 */
function version_5(PDO $pdo)
{
    $blueprint = array(
        'Manager'   => array(),
        'Team Lead' => array(),
        'Engineer'  => array('task_creation', 'task_remove', 'task_update_assigned'),
    );

    $projects = $pdo->query('SELECT id FROM projects')->fetchAll(PDO::FETCH_COLUMN, 0);

    $findRole   = $pdo->prepare('SELECT role_id FROM project_has_roles WHERE project_id = ? AND role = ?');
    $insertRole = $pdo->prepare('INSERT INTO project_has_roles (project_id, role) VALUES (?, ?)');
    $insertRule = $pdo->prepare('INSERT INTO project_role_has_restrictions (project_id, role_id, rule) VALUES (?, ?, ?)');

    foreach ($projects as $projectId) {
        foreach ($blueprint as $role => $rules) {
            $findRole->execute(array($projectId, $role));

            if ($findRole->fetchColumn() !== false) {
                continue;
            }

            $insertRole->execute(array($projectId, $role));

            // Read the id back rather than lastInsertId(), which needs an
            // explicit sequence name on Postgres.
            $findRole->execute(array($projectId, $role));
            $roleId = (int) $findRole->fetchColumn();

            foreach ($rules as $rule) {
                $insertRule->execute(array($projectId, $roleId, $rule));
            }
        }
    }
}


/**
 * Deliverables: the link an assignee submits as proof a task is finished, and
 * the approval an admin or project manager gives it.
 *
 * The work itself lives in Google Drive, a repo, a live URL - anywhere. This
 * table records the pointer and the decision, not the document, so nothing is
 * uploaded to or stored on the Kanboard host.
 *
 * A task can carry several submissions over time (rejected, resubmitted); the
 * gate in TaskStatusModel asks only whether at least one is approved.
 */
function version_6(PDO $pdo)
{
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS taskmanager_deliverables (
            id             INTEGER PRIMARY KEY,
            task_id        INTEGER NOT NULL,
            project_id     INTEGER NOT NULL,
            user_id        INTEGER NOT NULL,
            title          TEXT,
            url            TEXT NOT NULL,
            note           TEXT,
            status         TEXT NOT NULL DEFAULT 'pending',
            reviewer_id    INTEGER DEFAULT 0,
            review_note    TEXT,
            date_submitted INTEGER DEFAULT 0,
            date_reviewed  INTEGER DEFAULT 0,
            FOREIGN KEY(task_id) REFERENCES tasks(id) ON DELETE CASCADE,
            FOREIGN KEY(project_id) REFERENCES projects(id) ON DELETE CASCADE,
            FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
        )
    ");

    $pdo->exec('CREATE INDEX IF NOT EXISTS taskmanager_deliverables_task_idx ON taskmanager_deliverables(task_id)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS taskmanager_deliverables_project_idx ON taskmanager_deliverables(project_id, status)');
}

function version_7(PDO $pdo)
{
    // Employee ID, shown alongside the name as "NAME (EMP ID)" wherever a
    // person is picked or displayed. Nullable and unconstrained: existing
    // accounts predate it, and not every account is an employee.
    $pdo->exec("ALTER TABLE users ADD COLUMN employee_id TEXT DEFAULT NULL");
    $pdo->exec("CREATE INDEX IF NOT EXISTS users_employee_idx ON users(employee_id)");
}

function version_8(PDO $pdo)
{
    // Subtasks already carry a due date; they gain a start date so the pair
    // reads the same way it does on a task. Both are plain timestamps, 0 when
    // unset, matching how date_due is already stored.
    $pdo->exec("ALTER TABLE subtasks ADD COLUMN date_started INTEGER DEFAULT 0");
}

function version_9(PDO $pdo)
{
    /* Airframe type: MC (MultiCopter), FW (FixedWing), HI (HybridAircraft).
       It is what the project code is built from - MC01, MC02, FW01 - so it is
       stored rather than parsed back out of the code, which would break the
       moment someone typed a code by hand. Existing projects keep their random
       four-character codes and an empty type; nothing is rewritten, because a
       code already printed on a document or pasted into a link has to keep
       meaning the same project. */
    $pdo->exec("ALTER TABLE projects ADD COLUMN project_type TEXT DEFAULT ''");
    $pdo->exec("CREATE INDEX projects_type_idx ON projects(project_type)");
}

function version_10(PDO $pdo)
{
    /* Set when an account is created, or when an administrator resets
       somebody's password; cleared the moment that person sets one of their
       own. Everyone issued the onboarding default shares it until they change
       it, and nothing in Kanboard made them - this is what makes them.

       Existing accounts default to 0: they already chose their passwords, and
       locking the current users out of their own instance to prove a point
       would be a poor trade. */
    $pdo->exec("ALTER TABLE users ADD COLUMN must_change_password INTEGER NOT NULL DEFAULT 0");
}

function version_11(PDO $pdo)
{
    /* See the MySQL schema for why this exists. 0 means the submission is a
       link rather than a file, which is every row that already exists. */
    $pdo->exec("ALTER TABLE taskmanager_deliverables ADD COLUMN file_id INTEGER NOT NULL DEFAULT 0");
}

function version_12(PDO $pdo)
{
    /* Engineers could still reassign work.
     *
     * The role's restrictions are written when a project first creates the
     * role, and seed() deliberately leaves an existing role alone - somebody
     * may have adjusted it on purpose. So a rule added to the blueprint
     * later never reached the projects that already had the role, and every
     * project created before today has an Engineer without this one.
     *
     * UNIQUE(role_id, rule) means a project that somehow already has it is
     * skipped rather than duplicated, and NOT EXISTS keeps that from being
     * an error. Nothing is removed: a restriction taken off a project by
     * hand stays off.
     */
    $pdo->exec("
        INSERT INTO project_role_has_restrictions (project_id, role_id, rule)
        SELECT r.project_id, r.role_id, 'task_change_assignee'
        FROM project_has_roles r
        WHERE r.role = 'Engineer'
        AND NOT EXISTS (
            SELECT 1 FROM project_role_has_restrictions x
            WHERE x.role_id = r.role_id AND x.rule = 'task_change_assignee'
        )
    ");
}


function version_13(PDO $pdo)
{
    /* Bookkeeping for the daily reminder run.
     *
     * Cron gets run twice. Somebody re-runs it by hand after a failure, a
     * second crontab entry nobody remembers about fires, the clock goes
     * back an hour and 01:30 happens twice. Without a record of what has
     * already gone out, each of those sends every person a duplicate, and
     * duplicates are how a notification address gets filtered to trash.
     *
     * sent_on is the calendar day as 'Y-m-d' rather than a timestamp: the
     * question being asked is "today?", and a timestamp would make that a
     * range comparison for no benefit. task_id doubles as a project id for
     * the project_end kind - the pair (kind, id) is what is unique, and a
     * second column that is null for three of the four kinds would be
     * worse.
     *
     * The UNIQUE index is the real guard. The code checks before sending,
     * but two runs started in the same second would both pass that check,
     * and only the index stops the second one writing.
     */
    $pdo->exec("
        CREATE TABLE taskmanager_reminders_sent (
            id INTEGER PRIMARY KEY,
            task_id INTEGER NOT NULL,
            user_id INTEGER NOT NULL,
            kind TEXT NOT NULL,
            sent_on TEXT NOT NULL,
            date_creation INTEGER NOT NULL DEFAULT 0,
            UNIQUE(task_id, user_id, kind, sent_on)
        )
    ");

    $pdo->exec("CREATE INDEX taskmanager_reminders_sent_on_idx ON taskmanager_reminders_sent(sent_on)");

    /* Everyone who already has an account is opted in.
     *
     * Kanboard defaults users.notifications_enabled to 0, so configuring
     * SMTP on its own changes nothing: every mail is composed, addressed
     * and then dropped, with no error to explain why nobody received it.
     *
     * The second statement is the half that is easy to miss.
     * UserNotificationModel asks getSelectedTypes(), which reads
     * user_has_notification_types and filters it against the registered
     * classes. A user with the switch on but no row there has no selected
     * type, so the delivery loop runs zero times and the mail is silently
     * dropped exactly as before. Both are required.
     *
     * Nobody is opted out by this - only 0 is touched - and the profile
     * checkbox keeps working, so anyone who wants it off can turn it off.
     */
    $pdo->exec("UPDATE users SET notifications_enabled = 1 WHERE notifications_enabled = 0");

    $pdo->exec("
        INSERT INTO user_has_notification_types (user_id, notification_type)
        SELECT u.id, 'email' FROM users u
        WHERE NOT EXISTS (
            SELECT 1 FROM user_has_notification_types t
            WHERE t.user_id = u.id AND t.notification_type = 'email'
        )
    ");
}


function version_14(PDO $pdo)
{
    /* Retire the custom "Manager" project role.
     *
     * Manager and Team Lead were seeded with identical guardrails - neither
     * had any - so they were one role under two names, and the permissions
     * screen offered a choice that changed nothing. Team Lead is the name the
     * rest of the plugin already speaks: "Only a Team Lead or above can
     * manage milestones", and so on.
     *
     * Nobody loses access. Anyone holding Manager is moved to Team Lead
     * first - creating that role for the project if it is somehow missing -
     * and only then is the Manager row removed. The role is deleted after its
     * people have somewhere to be, never before.
     *
     * loadSchema() runs on EVERY request, so a throw here is not a failed
     * migration, it is the portal down for everyone. On an install that never
     * had a Manager role every loop below simply finds nothing.
     */

    /* Every project that mentions Manager anywhere: the role itself, a person
       holding it, or a group holding it. A membership with no matching role
       row should not happen, but if one does it would otherwise be left
       pointing at a role that no longer exists. */
    $projectIds = array();

    foreach (array(
        'SELECT project_id FROM project_has_roles WHERE role = ?',
        'SELECT project_id FROM project_has_users WHERE role = ?',
        'SELECT project_id FROM project_has_groups WHERE role = ?',
    ) as $sql) {
        $rq = $pdo->prepare($sql);
        $rq->execute(array('Manager'));

        foreach ($rq->fetchAll(PDO::FETCH_COLUMN) as $projectId) {
            $projectIds[(int) $projectId] = true;
        }
    }

    foreach (array_keys($projectIds) as $projectId) {
        /* Team Lead has to exist before anyone can be moved into it. */
        $rq = $pdo->prepare('SELECT COUNT(*) FROM project_has_roles WHERE project_id = ? AND role = ?');
        $rq->execute(array($projectId, 'Team Lead'));

        if ((int) $rq->fetchColumn() === 0) {
            $rq = $pdo->prepare('INSERT INTO project_has_roles (project_id, role) VALUES (?, ?)');
            $rq->execute(array($projectId, 'Team Lead'));
        }

        $rq = $pdo->prepare('UPDATE project_has_users SET role = ? WHERE project_id = ? AND role = ?');
        $rq->execute(array('Team Lead', $projectId, 'Manager'));

        $rq = $pdo->prepare('UPDATE project_has_groups SET role = ? WHERE project_id = ? AND role = ?');
        $rq->execute(array('Team Lead', $projectId, 'Manager'));

        /* project_role_has_restrictions is ON DELETE CASCADE from
           project_has_roles, but SQLite only honours that with the
           foreign_keys pragma on and Kanboard does not set it. Delete the
           rows explicitly so no dialect leaves orphans behind. */
        $rq = $pdo->prepare(
            'DELETE FROM project_role_has_restrictions WHERE project_id = ? AND role_id IN '.
            '(SELECT role_id FROM project_has_roles WHERE project_id = ? AND role = ?)'
        );
        $rq->execute(array($projectId, $projectId, 'Manager'));

        $rq = $pdo->prepare('DELETE FROM project_has_roles WHERE project_id = ? AND role = ?');
        $rq->execute(array($projectId, 'Manager'));
    }
}


function version_15(PDO $pdo)
{
    /* Date format: d/m/Y.

       Kanboard seeds application_date_format as 'm/d/Y'. On that setting the
       due date 5 December 2026 is written 12/05/2026, which every person in
       this company reads as 12 May. The calendar beside the field says
       December, so the screen contradicts itself, and the cost of getting it
       wrong is a task that is quietly due seven months early or late.

       This is a stored setting rather than a constant, so it cannot be fixed
       in config.php - the row has to be rewritten. It is still an ordinary
       setting afterwards: anyone can change it under Settings > Application
       settings, and this migration runs once and never reconsiders.

       Only the format changes. Dates are stored as timestamps, so nothing is
       reinterpreted and no value moves.

       The option column is a reserved word in MySQL and has to be
       quoted; the three dialect files differ by exactly that quoting, and
       by nothing else. */

    $rq = $pdo->prepare('UPDATE settings SET value = ? WHERE "option" = ?');
    $rq->execute(array('d/m/Y', 'application_date_format'));

    /* An install whose settings row is missing would otherwise fall back to
       DateParser::DATE_FORMAT, which is m/d/Y again. */
    if ($rq->rowCount() === 0) {
        $check = $pdo->prepare('SELECT COUNT(*) FROM settings WHERE "option" = ?');
        $check->execute(array('application_date_format'));

        if ((int) $check->fetchColumn() === 0) {
            $insert = $pdo->prepare('INSERT INTO settings (value, "option") VALUES (?, ?)');
            $insert->execute(array('d/m/Y', 'application_date_format'));
        }
    }
}


function version_16(PDO $pdo)
{
    /* One-off: give the tasks that were here before PMO-004 their place in
       the queue.

       From that change onwards every new task joins the end of the queue on
       creation, and closeGaps() keeps the queue running 1..N as work is
       finished. Neither of those reaches backwards: closeGaps() deliberately
       leaves a priority of 0 alone, because inventing a position for a task
       nobody ranked is not its job. So without this, a board built before
       today would sit there with no numbers at all and only new tasks would
       have any.

       WHAT IT TOUCHES. Only tasks that actually hold a queue position: open,
       and not parked in the column the project uses for finished work. A
       closed task has left the queue by definition - that is the whole rule,
       "when P1 is closed the next one becomes P1" - so its old priority is
       history and is left exactly as it is.

       THE ORDER. Whatever ranking already exists is kept: tasks carrying a
       priority come first, in that order, and the unnumbered ones follow in
       id order, which is the order they were created and the order their
       PMO-xxx codes read in. Nobody's deliberate ranking is thrown away.

       Afterwards the numbers run 1..N with no gaps and no repeats, which is
       the state closeGaps() maintains from then on. Running this twice
       changes nothing the second time.

       The three dialect files are identical here. version_15 differed only
       because `option` is reserved in MySQL; nothing in this one needs
       quoting. */

    $doneNames = array('closed', 'done', 'complete', 'completed', 'finished');

    $projects = $pdo->query('SELECT id FROM projects')->fetchAll(PDO::FETCH_COLUMN);

    foreach ($projects as $projectId) {
        $projectId = (int) $projectId;

        /* The project's "finished" column, matched by name - the same rule
           PriorityModel::getClosedColumnId() uses, so the migration and the
           runtime agree about who is in the queue. */
        $doneColumnId = 0;
        $columns = $pdo->prepare('SELECT id, title FROM columns WHERE project_id = ?');
        $columns->execute(array($projectId));

        foreach ($columns->fetchAll(PDO::FETCH_ASSOC) as $column) {
            if (in_array(strtolower(trim((string) $column['title'])), $doneNames, true)) {
                $doneColumnId = (int) $column['id'];
                break;
            }
        }

        $sql    = 'SELECT id, priority FROM tasks WHERE project_id = ? AND is_active = 1';
        $params = array($projectId);

        if ($doneColumnId > 0) {
            $sql .= ' AND column_id != ?';
            $params[] = $doneColumnId;
        }

        $rq = $pdo->prepare($sql);
        $rq->execute($params);
        $tasks = $rq->fetchAll(PDO::FETCH_ASSOC);

        if (empty($tasks)) {
            continue;
        }

        /* Ranked tasks first, in their existing order; unranked behind them
           by id. A priority of 0 sorts last rather than first - it means
           "no position", not "position zero". */
        usort($tasks, function ($a, $b) {
            $left  = (int) $a['priority'] > 0 ? (int) $a['priority'] : PHP_INT_MAX;
            $right = (int) $b['priority'] > 0 ? (int) $b['priority'] : PHP_INT_MAX;

            if ($left !== $right) {
                return $left < $right ? -1 : 1;
            }

            return (int) $a['id'] < (int) $b['id'] ? -1 : 1;
        });

        $update = $pdo->prepare('UPDATE tasks SET priority = ? WHERE id = ?');
        $rank   = 1;

        foreach ($tasks as $task) {
            if ((int) $task['priority'] !== $rank) {
                $update->execute(array($rank, (int) $task['id']));
            }

            $rank++;
        }

        /* The picker offers priority_start..priority_end, so a queue longer
           than the project's scale would store numbers it could not show. */
        $widen = $pdo->prepare('UPDATE projects SET priority_end = ? WHERE id = ? AND priority_end < ?');
        $widen->execute(array($rank - 1, $projectId, $rank - 1));
    }
}


function version_17(PDO $pdo)
{
    /* Subtasks get a description.
     *
     * The creation form asked for a title, an assignee and two dates and
     * nothing else, because there was nowhere to put anything else: core's
     * subtasks table has no description column. A subtask could be named
     * and scheduled but never explained, so what it actually required went
     * into the title or into somebody's head.
     *
     * TEXT and nullable. MySQL will not take a DEFAULT on a TEXT column
     * before 8.0.13, so the column arrives NULL on existing rows and every
     * reader treats NULL and '' alike - there is no difference between a
     * subtask written before today and one somebody left blank.
     *
     * The three dialect files are identical here; nothing needs quoting.
     */

    $pdo->exec('ALTER TABLE subtasks ADD COLUMN description TEXT');
}


function version_18(PDO $pdo)
{
    /* The queue behind the twice-a-day digest.
     *
     * Kanboard mails one notification per event. Four column changes in a
     * minute is four emails, which is how a sender teaches people to ignore
     * it - and then the one that mattered is ignored too.
     *
     * A row per person per event, drained at 09:15 and 16:15 and deleted.
     * Not user_has_unread_notifications: that table is the in-app bell, and
     * marking its rows read to send a digest would clear the bell as a side
     * effect.
     *
     * event_data is the serialised event payload, the same array the mail
     * templates already take. It is written by the notifier and read only
     * by the job that sends the digest.
     *
     * The three dialect files differ only in the integer and text types.
     */

    $pdo->exec('CREATE TABLE taskmanager_notification_queue (
        id INTEGER PRIMARY KEY,
        user_id INTEGER NOT NULL,
        event_name TEXT NOT NULL,
        event_data TEXT,
        date_creation INTEGER NOT NULL DEFAULT 0,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    )');

    $pdo->exec('CREATE INDEX taskmanager_queue_user_idx ON taskmanager_notification_queue(user_id)');
}
