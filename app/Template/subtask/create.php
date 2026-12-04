<div class="page-header">
    <h2><?= t('Add a sub-task') ?></h2>
</div>

<?php if (isset($values['subtasks_added']) && $values['subtasks_added'] > 0): ?>
    <p class="alert alert-success">
    <?php if ($values['subtasks_added'] == 1): ?>
        <?= t('Subtask added successfully.') ?>
    <?php else: ?>
        <?= t('%d subtasks added successfully.', $values['subtasks_added']) ?>
    <?php endif ?>
    </p>
<?php endif ?>

<?php /* tm-subform: the widths and the float-clearing live in the
         stylesheet rather than in style attributes here. Every select in
         this application is float:left - a bare `select { float: left }` in
         the Essential plugin's CSS - so a block element after one gets
         squeezed into whatever width is left over. That is why the two date
         fields used to arrive 40px wide in a 43px column beside the
         assignee. */ ?>
<form class="tm-subform" method="post" action="<?= $this->url->href('SubtaskController', 'save', array('task_id' => $task['id'])) ?>" autocomplete="off">
    <?= $this->form->csrf() ?>

    <?= $this->subtask->renderBulkTitleField($values, $errors, array('autofocus')) ?>

    <?= $this->subtask->renderDescriptionField($values, $errors) ?>

    <div class="form-columns">
        <div class="tm-subcol">
            <?= $this->subtask->renderAssigneeField($users_list, $values, $errors) ?>
        </div>
        <div class="tm-subcol"></div>
    </div>

    <div class="form-columns">
        <div class="tm-subcol">
            <?= $this->subtask->renderStartDateField($values, $errors) ?>
        </div>
        <div class="tm-subcol">
            <?= $this->subtask->renderDueDateField($values, $errors) ?>
        </div>
    </div>

    <?= $this->hook->render('template:subtask:form:create', array('values' => $values, 'errors' => $errors)) ?>

    <?= $this->form->checkbox('another_subtask', t('Create another sub-task'), 1, isset($values['another_subtask']) && $values['another_subtask'] == 1) ?>

    <?= $this->modal->submitButtons() ?>
</form>
