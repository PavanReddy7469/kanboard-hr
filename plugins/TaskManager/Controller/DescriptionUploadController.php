<?php

namespace Kanboard\Plugin\TaskManager\Controller;

use Kanboard\Controller\BaseController;
use Kanboard\Plugin\TaskManager\Helper\FileHelper;

/**
 * Upload one file and answer with the markdown that points at it.
 *
 * This exists because core's TaskFileController::save() answers an AJAX
 * upload with {"message":"OK"} and nothing else. No id, so no URL, so
 * nothing a description can link to. It also takes a whole $_FILES array of
 * uploads at once, where a paste is always exactly one thing.
 *
 * Attaching is unchanged in every other way: the file lands in the task's
 * attachments exactly as if it had been added on the Documents tab, and it
 * can be removed there.
 *
 * @package Kanboard\Plugin\TaskManager\Controller
 */
class DescriptionUploadController extends BaseController
{
    /**
     * Text that is safe to put between the brackets of a markdown link.
     *
     * A filename is user input and ends up inside [...] - a ] in it would
     * close the label early and leave the rest of the name loose in the
     * document, which at best looks broken. Pure and static so the escaping
     * can be tested on its own.
     *
     * @param  string $name
     * @return string
     */
    public static function linkLabel($name)
    {
        $name = str_replace(array("\r", "\n", "\t"), ' ', (string) $name);
        $name = str_replace(array('[', ']'), array('(', ')'), $name);
        $name = trim(preg_replace('/\s+/', ' ', $name));

        if ($name === '') {
            $name = t('attachment');
        }

        return mb_substr($name, 0, 120);
    }

    /**
     * @access public
     */
    /**
     * Take a file off a task without leaving the panel you are looking at.
     *
     * Core's route is TaskFileController::confirm -> ::remove, and remove()
     * ends in a redirect to TaskViewController::show. From the grid's side
     * panel that is not a small annoyance: it throws you out of the panel,
     * onto a different page, at the top - so clearing five stray
     * attachments meant finding the task, opening it, scrolling to
     * Documents and confirming, five times over.
     *
     * The confirmation has not been dropped; it moved into the row. The
     * button asks once, in place, and the row disappears when the server
     * says it is gone.
     *
     * @access public
     */
    public function remove()
    {
        $task = $this->getTask();
        $this->checkReusableGETCSRFParam();

        /* The same permission core puts on TaskFileController::remove, read
           through the access map rather than restated. This endpoint is a
           second door onto the same room, not a wider one. */
        if (! $this->helper->user->hasProjectAccess('TaskFileController', 'remove', $task['project_id'])) {
            $this->response->json(array('message' => t('You are not allowed to remove files from this task.')), 403);
            return;
        }

        $file = $this->taskFileModel->getById($this->request->getIntegerParam('file_id'));

        /* A file id arrives in a URL and names a row in a table shared by
           every task in the installation, so it has to be checked against
           the task that was opened. Core's own remove() reads
           $file['task_id'] without first checking that $file is anything,
           which on PHP 8 is a warning followed by a comparison against
           null. */
        if (empty($file) || (int) $file['task_id'] !== (int) $task['id']) {
            $this->response->json(array('message' => t('That file is not attached to this task.')), 404);
            return;
        }

        if (! $this->taskFileModel->remove($file['id'])) {
            $this->response->json(array('message' => t('Unable to remove this file.')), 500);
            return;
        }

        $this->response->json(array(
            'ok'      => true,
            'file_id' => (int) $file['id'],
        ));
    }

    public function upload()
    {
        $task = $this->getTask();
        /* The GET variant: our token travels in the URL, not the body. The
           POST-body variant reads getRawValue() and would never find it,
           which throws AccessForbiddenException before this method runs -
           an HTML 403 page where the uploader expects JSON. Same pattern as
           StatusChangeController and ProjectInlineController. */
        $this->checkReusableGETCSRFParam();

        /* The same permission that governs the Documents tab. This endpoint
           is a second door onto the same room, not a wider one. */
        if (! $this->helper->user->hasProjectAccess('TaskFileController', 'save', $task['project_id'])) {
            $this->response->json(array('message' => t('You are not allowed to attach files to this task.')), 403);
            return;
        }

        $file = $this->request->getFileInfo('file');

        if (empty($file) || empty($file['name']) || ! isset($file['error'])
            || $file['error'] != UPLOAD_ERR_OK || empty($file['size'])) {
            $this->response->json(array('message' => t('No file was received.')), 400);
            return;
        }

        try {
            $fileId = $this->taskFileModel->uploadFile($task['id'], $file);
        } catch (\Exception $e) {
            $this->logger->error('Description upload failed: '.$e->getMessage());
            $fileId = false;
        }

        if (empty($fileId)) {
            $this->response->json(array('message' => t('Unable to upload this file.')), 500);
            return;
        }

        /* An image the browser will actually draw gets picture markdown and
           the inline route. Everything else - a PDF, a zip, an SVG - gets an
           ordinary link to the download route, because a browser cannot draw
           it and, for the markup types, must not try. */
        $inline = FileHelper::isInlineImage($file['name']);

        $url = $this->helper->url->to(
            'FileViewerController',
            $inline ? 'image' : 'download',
            array('file_id' => $fileId, 'task_id' => $task['id']),
            '',
            true
        );

        $this->response->json(array(
            'file_id'  => (int) $fileId,
            'name'     => $file['name'],
            'inline'   => $inline,
            'markdown' => ($inline ? '!' : '').'['.self::linkLabel($file['name']).']('.$url.')',
        ));
    }
}
