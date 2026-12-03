<?php

namespace Kanboard\Plugin\TaskManager\Helper;

/**
 * Core's file helper, with one change: files that browsers treat as MARKUP
 * are never served inline.
 *
 * Kanboard has never restricted what may be attached to a task, and core's
 * FileHelper::getBrowserViewType() answers 'image/svg+xml' for a .svg.
 * FileViewerController::browser() takes that answer and sends the file with
 * that content type, inline, from this portal's own origin.
 *
 * An SVG is XML, and XML can carry <script>. So anyone able to attach a file
 * to a task - every project member - could upload an SVG that runs JavaScript
 * on inventory.superbeeaeronautics.com with the session of whoever opened it.
 * Same-origin, so it can read the page, call the API as that person, and post
 * anywhere they can post. That is stored cross-site scripting, and it needed
 * no special privilege beyond attaching a file.
 *
 * FileModel::isImage() only recognises jpeg, jpg, png and gif, so an SVG does
 * not take the is_image path that would have rendered it through an <img> tag
 * as image/jpeg and made it inert. It goes straight to the inline route.
 *
 * The fix is to answer application/octet-stream for anything a browser would
 * parse as markup. Returning null instead would be worse: the browser route
 * would then send an empty Content-Type and let the browser sniff, and
 * sniffing an SVG gets us back exactly where we started.
 *
 * Uploading these files still works. They download rather than open in a tab,
 * which for a .svg or a .html attachment is the honest behaviour anyway.
 *
 * @package Kanboard\Plugin\TaskManager\Helper
 */
class FileHelper extends \Kanboard\Helper\FileHelper
{
    /**
     * Extensions a browser will parse as a document rather than draw as a
     * picture. SVG is the one that matters in practice; the rest are here
     * because the same reasoning applies and the list costs nothing.
     *
     * svgz is a gzipped SVG and is rendered exactly like one.
     */
    const MARKUP_EXTENSIONS = array(
        'svg', 'svgz', 'xml', 'xhtml', 'html', 'htm', 'xht', 'mhtml', 'xsl', 'xslt',
    );

    /**
     * Pure and static, so the rule can be tested without a container.
     *
     * @param  string $filename
     * @return boolean
     */
    public static function rendersAsMarkup($filename)
    {
        $filename = (string) $filename;

        if (strpos($filename, '.') === false) {
            return false;
        }

        $extension = strtolower(trim(substr($filename, strrpos($filename, '.') + 1)));

        return in_array($extension, self::MARKUP_EXTENSIONS, true);
    }

    /**
     * Images a browser will actually draw from the inline image route.
     *
     * Deliberately NOT FileModel::isImage(): that list decides thumbnails and
     * the is_image flag, and it is also the list core's getImageMimeType()
     * understands. Anything outside it is served as image/jpeg whatever it
     * really is, so a .webp sent down that route arrives mislabelled and the
     * browser draws nothing. WebP is in this list only because the override
     * below teaches the route to describe it correctly.
     *
     * SVG is absent on purpose and must stay absent: it is markup, and the
     * whole point of this class is that it never renders inline.
     *
     * @param  string $filename
     * @return boolean
     */
    public static function isInlineImage($filename)
    {
        $filename = (string) $filename;

        if (strpos($filename, '.') === false) {
            return false;
        }

        $extension = strtolower(trim(substr($filename, strrpos($filename, '.') + 1)));

        return in_array($extension, array('jpg', 'jpeg', 'png', 'gif', 'webp'), true);
    }

    /**
     * Core answers image/jpeg for anything it does not recognise, which makes
     * a WebP an unreadable JPEG. Name it properly; fall back to core for the
     * rest so nothing else changes.
     *
     * @param  string $filename
     * @return string
     */
    public function getImageMimeType($filename)
    {
        $extension = strtolower((string) pathinfo($filename, PATHINFO_EXTENSION));

        if ($extension === 'webp') {
            return 'image/webp';
        }

        return parent::getImageMimeType($filename);
    }

    /**
     * @param  string $filename
     * @return string|null
     */
    public function getBrowserViewType($filename)
    {
        if (self::rendersAsMarkup($filename)) {
            return 'application/octet-stream';
        }

        return parent::getBrowserViewType($filename);
    }
}
