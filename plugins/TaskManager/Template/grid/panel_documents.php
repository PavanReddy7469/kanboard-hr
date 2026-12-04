<?php
/* Documents & references.
 *
 * Two different things live here, and the tab used to show only one of them.
 *
 *   Files      - uploaded and stored by us.
 *   References - links out to where the material actually lives: a shared
 *                drive, a specification, a repository, a drawing.
 *
 * Neither is completion evidence. That is the Reports tab, where a submission
 * is reviewed and gates the task closing. These are the materials you consult
 * while doing the work, and nobody has to approve them.
 */
?>
<?php if ($can_edit): ?>
    <div class="zp-docactions">
        <a class="zp-docbtn js-modal-medium"
           href="<?= $this->url->href('TaskExternalLinkController', 'find', array('task_id' => $task['id'], 'project_id' => $task['project_id'])) ?>">
            <i class="fa fa-link" aria-hidden="true"></i>
            <span>
                <strong><?= t('Add reference link') ?></strong>
                <em><?= t('Drive, spec, repository, drawing') ?></em>
            </span>
        </a>

        <?php
        /* Our own uploader, not core's modal.
         *
         * Core's js-file-upload component posts correctly - the file really
         * does arrive and really is stored - but then updates the page by
         * calling element.parentNode.replaceChild() on a node it captured
         * earlier. Inside this panel that node has no parent, so it throws
         * "Cannot read properties of null", the progress bar never leaves
         * 0%, and the queue never clears. It looks like a failed upload, so
         * people press the button again, and every one of those retries
         * silently succeeds - which is how a task ends up with the same
         * attachment four times.
         *
         * The component lives in core's compiled app.min.js, which upstream
         * replaces wholesale on upgrade, so it cannot be patched. A file
         * input and our own endpoint are a dozen lines and behave.
         */
        ?>
        <label class="zp-docbtn" for="tm-file-input" style="cursor: pointer;">
            <i class="fa fa-upload" aria-hidden="true"></i>
            <span>
                <strong><?= t('Upload a file') ?></strong>
                <em>
                    <?php /* Say the limit here, rather than letting somebody
                             discover it by waiting out a 90MB upload and
                             getting nothing back. Read from the server at
                             render time, so it cannot drift from what is
                             actually enforced. */ ?>
                    <?= $max_size > 0 ? t('PDF, Word, images - up to %s', $this->text->bytes($max_size)) : t('Stored with this task') ?>
                </em>
            </span>
        </label>

        <input type="file" id="tm-file-input" multiple hidden
               data-tm-attach-url="<?= $this->url->href('DescriptionUploadController', 'upload', array('plugin' => 'TaskManager', 'task_id' => $task['id'], 'csrf_token' => $this->app->getToken()->getReusableCSRFToken())) ?>"
               data-tm-uploading="<?= t('Uploading') ?>"
               data-tm-failed="<?= t('could not be uploaded') ?>">

        <div class="tm-upload-status zp-muted" hidden></div>
    </div>
<?php endif ?>

<?php if (empty($links) && empty($files)): ?>
    <p class="zp-empty"><?= t('No reference material yet. Add a link to where the document lives, or upload the file itself.') ?></p>
<?php endif ?>

<?php if (! empty($links)): ?>
    <div class="zp-docgroup">
        <h4 class="zp-docheading">
            <i class="fa fa-link" aria-hidden="true"></i>
            <?= t('Reference links') ?>
            <span class="zp-doccount"><?= count($links) ?></span>
        </h4>

        <ul class="zp-list">
            <?php foreach ($links as $link): ?>
                <li>
                    <div class="zp-list-head">
                        <a href="<?= $this->text->e($link['url']) ?>" target="_blank" rel="noreferrer noopener">
                            <?= $this->text->e($link['title'] !== '' ? $link['title'] : $link['url']) ?>
                            <i class="fa fa-external-link zp-extico" aria-hidden="true"></i>
                        </a>

                        <?php if ($can_edit): ?>
                            <span class="zp-docrowactions">
                                <?= $this->url->link('<i class="fa fa-pencil" aria-hidden="true"></i>', 'TaskExternalLinkController', 'edit', array('task_id' => $task['id'], 'project_id' => $task['project_id'], 'link_id' => $link['id']), false, 'js-modal-medium', t('Edit')) ?>
                                <?= $this->url->link('<i class="fa fa-times" aria-hidden="true"></i>', 'TaskExternalLinkController', 'confirm', array('task_id' => $task['id'], 'project_id' => $task['project_id'], 'link_id' => $link['id']), false, 'js-modal-confirm', t('Remove')) ?>
                            </span>
                        <?php endif ?>
                    </div>

                    <div class="zp-list-meta">
                        <span class="zp-docurl"><?= $this->text->e($link['url']) ?></span>
                    </div>
                </li>
            <?php endforeach ?>
        </ul>
    </div>
<?php endif ?>

<?php if (! empty($files)): ?>
    <div class="zp-docgroup">
        <h4 class="zp-docheading">
            <i class="fa fa-paperclip" aria-hidden="true"></i>
            <?= t('Uploaded files') ?>
            <span class="zp-doccount"><?= count($files) ?></span>
        </h4>

        <ul class="zp-list">
            <?php foreach ($files as $file): ?>
                <li>
                    <div class="zp-list-head">
                        <?php $fileAction = $this->filePreview->action($file['name'], $file['is_image']); ?>
                        <a class="<?= $this->filePreview->isModal($fileAction) ? 'js-modal-large' : '' ?>"
                           href="<?= $this->url->href('FileViewerController', $fileAction, array('file_id' => $file['id'], 'task_id' => $task['id'])) ?>"
                           <?= $this->filePreview->isNewTab($fileAction) ? 'target="_blank" rel="noopener noreferrer"' : '' ?>>
                            <?= $this->text->e($file['name']) ?>
                        </a>
                        <span><?= $this->dt->date($file['date']) ?></span>
                        <?php
                        /* Copy the markdown for a file that is ALREADY
                           attached, so it can go into a description without
                           uploading it a second time. The clipboard rather
                           than a direct insert, because the description
                           editor is not open at the same time as this panel -
                           there is nowhere to insert into from here. */
                        $inline = \Kanboard\Plugin\TaskManager\Helper\FileHelper::isInlineImage($file['name']);
                        $fileUrl = $this->url->to(
                            'FileViewerController',
                            $inline ? 'image' : 'download',
                            array('file_id' => $file['id'], 'task_id' => $task['id']),
                            '',
                            true
                        );
                        ?>
                        <?php /* Always the download route, whatever the file is.
                                 The filename above it links to whichever view
                                 can actually show the thing - a preview for an
                                 image, a tab for a PDF, a download for the
                                 rest - which is right, but it means there was
                                 no reliable way to just GET THE FILE. This is
                                 that way, and it is the same for every row. */ ?>
                        <a class="zp-action-link"
                           href="<?= $this->url->href('FileViewerController', 'download', array('file_id' => $file['id'], 'task_id' => $task['id'])) ?>"
                           title="<?= t('Download this file') ?>">
                            <i class="fa fa-download" aria-hidden="true"></i>
                        </a>
                        <button type="button"
                                class="zp-action-link tm-copy-markdown"
                                data-tm-markdown="<?= $this->text->e(($inline ? '!' : '').'['.\Kanboard\Plugin\TaskManager\Controller\DescriptionUploadController::linkLabel($file['name']).']('.$fileUrl.')') ?>"
                                data-tm-copied="<?= t('Copied') ?>"
                                title="<?= t('Copy markdown to paste into a description') ?>">
                            <i class="fa fa-clipboard" aria-hidden="true"></i>
                        </button>
                        <?php if ($can_edit): ?>
                            <?php /* A reference link two sections up has always had
                                     a remove control; an uploaded file never did, so
                                     anything attached by mistake could only be taken
                                     off through core's own task page.

                                     It asks here rather than in core's confirm modal
                                     because that modal's Yes ends in a redirect to
                                     the task page - which closes this panel and
                                     scrolls to the top, so removing five files meant
                                     finding your way back to Documents five times.
                                     The question is the same, asked in the row. */ ?>
                            <button type="button"
                                    class="zp-action-link zp-action-danger tm-file-remove"
                                    data-tm-remove-url="<?= $this->url->href('DescriptionUploadController', 'remove', array('plugin' => 'TaskManager', 'task_id' => $task['id'], 'project_id' => $task['project_id'], 'file_id' => $file['id'], 'csrf_token' => $this->app->getToken()->getReusableCSRFToken())) ?>"
                                    data-tm-confirm="<?= t('Remove?') ?>"
                                    data-tm-failed="<?= t('could not be removed') ?>"
                                    data-tm-name="<?= $this->text->e($file['name']) ?>"
                                    title="<?= t('Remove this file') ?>">
                                <i class="fa fa-trash-o" aria-hidden="true"></i>
                            </button>
                        <?php endif ?>
                    </div>
                </li>
            <?php endforeach ?>
        </ul>
    </div>
<?php endif ?>
