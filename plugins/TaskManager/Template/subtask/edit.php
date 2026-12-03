<?php
/**
 * Core's subtask edit form, with one difference: the assignee is shown only
 * to somebody who may actually reassign.
 *
 * Everyone can open a subtask from the task list now, so this form is reached
 * by people who may read it and change their own work, and by people who run
 * the project. Those are not the same set of fields. Handing your own subtask
 * to a colleague is a scheduling decision, and scheduling belongs to a lead -
 * the grid's owner pill has always said so.
 *
 * Hiding the field is the courtesy, not the control. SubtaskModel::update()
 * drops user_id from anyone who may not set it, so a hand-made POST gets the
 * same answer as the form.
 *
 * @var array $task
 * @var array $subtask
 * @var array $values
 * @var array $errors
 * @var array $users_list
 * @var array $status_list
 */
$canAssign = $this->authority->canAssignSubtask($task['project_id']);
?>
<div class="page-header">
    <h2><?= t('Edit a sub-task') ?></h2>
</div>

<form method="post" action="<?= $this->url->href('SubtaskController', 'update', array('task_id' => $task['id'], 'subtask_id' => $subtask['id'])) ?>" autocomplete="off">
    <?= $this->form->csrf() ?>

    <?= $this->subtask->renderTitleField($values, $errors, array('autofocus')) ?>

    <div class="form-columns" style="display: flex; gap: 16px; margin-top: 12px; margin-bottom: 6px;">
        <div style="flex: 1;">
            <?= $this->subtask->renderStatusField($status_list, $values, $errors) ?>
        </div>
        <?php if ($canAssign): ?>
            <div style="flex: 1;">
                <?= $this->subtask->renderAssigneeField($users_list, $values, $errors) ?>
            </div>
        <?php else: ?>
            <div style="flex: 1;">
                <?php /* Shown, not editable: who holds the work is worth
                         knowing even when you may not change it, and an empty
                         column beside Status reads like something failed. */ ?>
                <?= $this->form->label(t('Assignee'), 'assignee_readonly') ?>
                <p class="tm-muted">
                    <?php $assignee = isset($users_list[$values['user_id']]) ? $users_list[$values['user_id']] : '' ?>
                    <?= $assignee !== '' ? $this->text->e($assignee) : t('Unassigned') ?>
                </p>
            </div>
        <?php endif ?>
    </div>

    <div class="form-columns" style="display: flex; gap: 16px; margin-top: 10px; margin-bottom: 12px;">
        <div style="flex: 1;">
            <?= $this->subtask->renderStartDateField($values, $errors) ?>
        </div>
        <div style="flex: 1;">
            <?= $this->subtask->renderDueDateField($values, $errors) ?>
        </div>
    </div>

    <?= $this->hook->render('template:subtask:form:edit', array('values' => $values, 'errors' => $errors)) ?>

    <?= $this->modal->submitButtons() ?>
</form>
