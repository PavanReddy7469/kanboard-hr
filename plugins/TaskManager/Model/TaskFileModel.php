<?php

namespace Kanboard\Plugin\TaskManager\Model;

/**
 * Core's task file model, with uploadFile() returning the id it created.
 *
 * FileModel::uploadFile() calls create(), which returns the new file id, and
 * then throws it away. That is fine for the attachment screen, which only
 * ever redirects back to the task - but inserting a file into a description
 * needs its URL, and the URL needs the id. Without this the only way to find
 * out what was just uploaded is to re-query the table and take the newest
 * row, which is a guess that two simultaneous uploads get wrong.
 *
 * The body is core's, unchanged apart from the return.
 *
 * @package Kanboard\Plugin\TaskManager\Model
 */
class TaskFileModel extends \Kanboard\Model\TaskFileModel
{
    /**
     * @param  integer $id    task id
     * @param  array   $file  one entry of $_FILES
     * @return integer|boolean  the new file id, or false
     * @throws \Exception
     */
    public function uploadFile($id, array $file)
    {
        if ($file['error'] == UPLOAD_ERR_OK && $file['size'] > 0) {
            $destination_filename = $this->generatePath($id, $file['name']);

            if ($this->isImage($file['name'])) {
                $this->generateThumbnailFromFile($file['tmp_name'], $destination_filename);
            }

            $this->objectStorage->moveUploadedFile($file['tmp_name'], $destination_filename);

            return $this->create($id, $file['name'], $destination_filename, $file['size']);
        }

        throw new \Exception('File not uploaded: '.var_export($file['error'], true));
    }
}
