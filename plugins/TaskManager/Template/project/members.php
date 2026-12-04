<?php
/**
 * The whole members panel, re-rendered after every change.
 *
 * One fragment rather than a page and a list: each action answers with this
 * same template, and the browser swaps it into the open modal. That keeps
 * role names, escaping and the empty states on the server where they
 * already work, and leaves the script with one job - replace this with
 * whatever came back.
 *
 * @var array  $project
 * @var array  $members     id, username, name, role
 * @var array  $candidates  id => name, people not on the project yet
 * @var array  $roles       role => label, built-ins plus this project's own
 * @var string $error
 * @var int    $me
 * @var string $csrf
 */
$url = function ($action, array $params = array()) use ($project, $csrf) {
    return $this->url->href('ProjectMembersController', $action, $params + array(
        'plugin'     => 'TaskManager',
        'project_id' => $project['id'],
        'csrf_token' => $csrf,
    ));
};
?>
<div class="zm" data-zm-panel>
    <div class="page-header">
        <h2><?= t('Members of %s', $this->text->e($project['name'])) ?></h2>
    </div>

    <?php if ($error !== ''): ?>
        <p class="alert alert-error zm-error"><?= $this->text->e($error) ?></p>
    <?php endif ?>

    <table class="table-striped zm-table">
        <thead>
            <tr>
                <th><?= t('Member') ?></th>
                <th><?= t('Role') ?></th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($members as $member): ?>
                <?php $isMe = (int) $member['id'] === $me ?>
                <tr>
                    <td>
                        <strong><?= $this->text->e($member['name'] ?: $member['username']) ?></strong>
                        <?php if ($isMe): ?>
                            <span class="zm-you"><?= t('you') ?></span>
                        <?php endif ?>
                    </td>
                    <td>
                        <?php /* A select that saves on change. The old screen
                                 had the same control; what it did not have was
                                 being one click away from the board. */ ?>
                        <select class="zm-role"
                                data-zm-url="<?= $this->text->e($url('changeRole', array('user_id' => $member['id']))) ?>"
                                aria-label="<?= t('Role') ?>"
                                <?= $isMe ? 'disabled' : '' ?>>
                            <?php foreach ($roles as $value => $label): ?>
                                <option value="<?= $this->text->e($value) ?>" <?= $value === $member['role'] ? 'selected' : '' ?>>
                                    <?= $this->text->e($label) ?>
                                </option>
                            <?php endforeach ?>
                        </select>
                    </td>
                    <td class="zm-rowact">
                        <?php if (! $isMe): ?>
                            <button type="button"
                                    class="zm-remove"
                                    data-zm-url="<?= $this->text->e($url('remove', array('user_id' => $member['id']))) ?>"
                                    data-zm-confirm="<?= t('Remove?') ?>"
                                    title="<?= t('Take this person off the project') ?>">
                                <i class="fa fa-trash-o" aria-hidden="true"></i>
                            </button>
                        <?php endif ?>
                    </td>
                </tr>
            <?php endforeach ?>
        </tbody>
    </table>

    <?php if (empty($candidates)): ?>
        <p class="zm-empty"><?= t('Everybody with an account is already on this project.') ?></p>
    <?php else: ?>
        <form class="zm-add" data-zm-add action="<?= $this->text->e($url('save')) ?>">
            <div class="zm-addrow">
                <label>
                    <span><?= t('Add somebody') ?></span>
                    <?php /* A list of names, not a field you have to type a
                             matching prefix into. With five people a select is
                             simply faster, and it cannot be got wrong. */ ?>
                    <select name="user_id" autofocus>
                        <?php foreach ($candidates as $id => $name): ?>
                            <option value="<?= (int) $id ?>"><?= $this->text->e($name) ?></option>
                        <?php endforeach ?>
                    </select>
                </label>

                <label>
                    <span><?= t('as') ?></span>
                    <select name="role">
                        <?php foreach ($roles as $value => $label): ?>
                            <option value="<?= $this->text->e($value) ?>" <?= $value === 'Engineer' ? 'selected' : '' ?>>
                                <?= $this->text->e($label) ?>
                            </option>
                        <?php endforeach ?>
                    </select>
                </label>

                <button type="submit" class="btn btn-blue"><?= t('Add') ?></button>
            </div>
        </form>
    <?php endif ?>
</div>
