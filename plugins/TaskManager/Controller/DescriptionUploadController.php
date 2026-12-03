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
