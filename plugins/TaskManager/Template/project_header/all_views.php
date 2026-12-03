<?php
/* Replaces app/Template/project_header/views.php via setTemplateOverride.
   Project Tabs:
   1. Tasks (Default Landing)
   2. Reports (Deliverables verification)
   3. Calendar & Gantt (via hooks)
   4. Overflow: Board, Task Tree, Analytics, Workflow Rules.

   Task Lists was a tab of its own until PMO-018. It is now a grouping of the
   Tasks tab - same headers, but with the task columns beside them - so the
   two views no longer disagree about what a project contains.
*/
$pid    = $project['id'];
$search = isset($filters['search']) ? $filters['search'] : '';
?>
<ul class="views zg-tabs">

    <?= $this->hook->render('template:project-header:view-switcher-before-project-overview', array('project' => $project, 'filters' => $filters)) ?>

    <?php
    /* Tasks and Board are the SAME controller in two modes, so the active
       state cannot be decided by controller name alone - ask which mode the
       grid is actually in, or both tabs light up at once and the strip stops
       telling you where you are. */
    $onGrid    = $this->gridHeader->isTaskGrid();
    $onBoard   = $onGrid && $this->gridHeader->getMode() === 'kanban';
    $onTasks   = ($onGrid && ! $onBoard) || $this->app->checkMenuSelection('ProjectOverviewController');
    ?>

    <li class="<?= $onTasks ? 'active' : '' ?>">
        <a href="<?= $this->url->href('TaskGridController', 'show', array('plugin' => 'TaskManager', 'project_id' => $pid)) ?>">
            <i class="fa fa-fw fa-check-square-o" aria-hidden="true"></i><?= t('Tasks') ?>
        </a>
    </li>

    <li class="<?= $this->app->checkMenuSelection('DeliverableController') ? 'active' : '' ?>">
        <a href="<?= $this->url->href('DeliverableController', 'index', array('plugin' => 'TaskManager', 'project_id' => $pid)) ?>">
            <i class="fa fa-fw fa-check-circle-o" aria-hidden="true"></i><?= t('Reports') ?>
        </a>
    </li>

    <?php /* Calendar and Gantt come from their own plugins through this hook. */ ?>
    <?= $this->hook->render('template:project-header:view-switcher', array('project' => $project, 'filters' => $filters)) ?>

    <?php /* Promoted out of the overflow: these are daily views, and a daily
             view behind a "..." is a view nobody uses. PMO-027. */ ?>
    <li class="<?= $onBoard ? 'active' : '' ?>">
        <a href="<?= $this->url->href('TaskGridController', 'show', array('plugin' => 'TaskManager', 'project_id' => $pid, 'mode' => 'kanban')) ?>">
            <i class="fa fa-fw fa-columns" aria-hidden="true"></i><?= t('Board') ?>
        </a>
    </li>

    <li class="<?= $this->app->checkMenuSelection('ProjectDashboardController') ? 'active' : '' ?>">
        <a href="<?= $this->url->href('ProjectDashboardController', 'show', array('plugin' => 'TaskManager', 'project_id' => $pid)) ?>">
            <i class="fa fa-fw fa-tachometer" aria-hidden="true"></i><?= t('Dashboard') ?>
        </a>
    </li>

    <li class="zg-tab-more">
        <div class="dropdown">
            <a href="#" class="dropdown-menu dropdown-menu-link-icon" aria-label="<?= t('More views') ?>"><strong><i class="fa fa-ellipsis-h" aria-hidden="true"></i></strong></a>
            <ul>
                <?php /* Board and Dashboard are tabs now, above. They are not
                         repeated here: the same destination in two places makes
                         the overflow look like it holds more than it does. */ ?>
                <li><?= $this->url->link(t('Task Tree'), 'TaskManagerController', 'show', array('plugin' => 'TaskManager', 'project_id' => $pid)) ?></li>
                <li><?= $this->url->link(t('Analytics'), 'AnalyticController', 'taskDistribution', array('project_id' => $pid)) ?></li>
                <?php if ($this->user->hasProjectAccess('ActionController', 'index', $pid)): ?>
                    <li><?= $this->url->link(t('Workflow Rules'), 'ActionController', 'index', array('project_id' => $pid)) ?></li>
                <?php endif ?>
            </ul>
        </div>
    </li>

    <?php /* Pushed to the right-hand end of the strip. Only on the task
             grid: this header is shared with Gantt, Calendar and
             Reports, where the display picker points at a table that is not
             there and the Filter button has no panel to open. */ ?>
    <?php if ($this->gridHeader->isTaskGrid()): ?>
        <?= $this->render('TaskManager:project_header/grid_actions', array(
            'project' => $project,
            'filters' => $filters,
        )) ?>
    <?php endif ?>
</ul>
