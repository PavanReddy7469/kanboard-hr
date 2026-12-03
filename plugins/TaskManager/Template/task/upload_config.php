

<?php
/**
 * Tells description-upload.js where to post, and for which task.
 *
 * Rendered into both the creation and the modification form through
 * template:task:form:first-column, but it emits nothing unless the task
 * already exists: a task being created has no id, so there is nothing to
 * attach a file to until it has been saved once. With no element present the
 * script stays out of the way entirely and a paste behaves as it always did.
 *
 * @var array $values
 */
$taskId = isset($values['id']) ? (int) $values['id'] : 0;

if ($taskId > 0):
?>
<div class="tm-upload-config"
     hidden
     data-tm-upload-url="<?= $this->url->href('DescriptionUploadController', 'upload', array('plugin' => 'TaskManager', 'task_id' => $taskId, 'csrf_token' => $this->app->getToken()->getReusableCSRFToken())) ?>"
     data-tm-upload-busy="<?= t('Uploading %s...') ?>"
     data-tm-upload-failed="<?= t('Upload failed') ?>"></div>
<?php endif ?>
