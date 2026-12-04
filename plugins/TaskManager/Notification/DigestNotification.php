<?php

namespace Kanboard\Plugin\TaskManager\Notification;

use Kanboard\Core\Base;
use Kanboard\Core\Notification\NotificationInterface;
use Kanboard\Model\CommentModel;
use Kanboard\Model\TaskModel;

/**
 * "Email digest" - a delivery method that holds events for the next send.
 *
 * Kanboard mails one notification per event, so four column changes inside
 * a minute is four emails. That is how a sender teaches people to ignore
 * it, and then the one that mattered is ignored too.
 *
 * Chosen per person, in their own notification settings, beside Email and
 * Web. Nobody's delivery changes until they pick it.
 *
 * WHAT STILL ARRIVES AT ONCE. Two kinds of event are not "for your
 * information" - they are "you need to do something":
 *
 *   being handed a task - waiting seven hours to learn that work is yours
 *                         is how it sits untouched for a day;
 *   a comment or a mention - a reply that arrives next morning is not a
 *                         conversation.
 *
 * An assignment counts only when the task ends up assigned to the person
 * being notified. Somebody else's task changing hands is news about the
 * project, not a job for you, and it batches with the rest.
 *
 * @package Kanboard\Plugin\TaskManager\Notification
 */
class DigestNotification extends Base implements NotificationInterface
{
    const TYPE = 'email_digest';

    /**
     * Events that never wait, whoever they are about.
     *
     * @return array
     */
    public static function conversationEvents()
    {
        return array(
            CommentModel::EVENT_CREATE,
            CommentModel::EVENT_UPDATE,
            CommentModel::EVENT_USER_MENTION,
            TaskModel::EVENT_USER_MENTION,
        );
    }

    /**
     * Whether this event, for this person, goes out now.
     *
     * @access public
     * @param  array  $user
     * @param  string $eventName
     * @param  array  $eventData
     * @return boolean
     */
    public function isImmediate(array $user, $eventName, array $eventData)
    {
        if (in_array($eventName, self::conversationEvents(), true)) {
            return true;
        }

        if ($eventName !== TaskModel::EVENT_ASSIGNEE_CHANGE) {
            return false;
        }

        /* Only when the work has landed on THIS person. A task moving
           between two other people is news about the project. */
        $ownerId = isset($eventData['task']['owner_id']) ? (int) $eventData['task']['owner_id'] : 0;

        return $ownerId > 0 && $ownerId === (int) $user['id'];
    }

    /**
     * @access public
     * @param  array  $user
     * @param  string $eventName
     * @param  array  $eventData
     */
    public function notifyUser(array $user, $eventName, array $eventData)
    {
        if (empty($user['email'])) {
            return;
        }

        if ($this->isImmediate($user, $eventName, $eventData)) {
            /* Straight through our own mail notifier, so an urgent one
               looks exactly like every other email from the portal.

               Built here rather than pulled from the container: notification
               classes are not in Kanboard's class list, so there is no
               'mailNotification' key to resolve. */
            $mailer = new MailNotification($this->container);

            $this->emailClient->send(
                $user['email'],
                $user['name'] ?: $user['username'],
                $mailer->getMailSubject($eventName, $eventData),
                $mailer->getMailContent($eventName, $eventData)
            );

            return;
        }

        $this->notificationQueueModel->push($user['id'], $eventName, $eventData);
    }

    /**
     * Project notifications are webhooks and activity streams, not email;
     * there is nothing here to batch. Required by the interface.
     *
     * @access public
     * @param  array  $project
     * @param  string $eventName
     * @param  array  $eventData
     */
    public function notifyProject(array $project, $eventName, array $eventData)
    {
    }
}
