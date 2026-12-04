<?php

namespace Kanboard\Plugin\TaskManager\Model;

use Kanboard\Core\Base;

/**
 * Events waiting to go out in somebody's next digest.
 *
 * A row per person per event. DigestNotification writes them as they
 * happen; SendDigestsCommand drains them at 09:15 and 16:15 and deletes
 * what it sent.
 *
 * Deliberately not user_has_unread_notifications: that table is the in-app
 * notification bell, and marking its rows read in order to send an email
 * would clear the bell as a side effect.
 *
 * @package Kanboard\Plugin\TaskManager\Model
 */
class NotificationQueueModel extends Base
{
    const TABLE = 'taskmanager_notification_queue';

    /**
     * Hold an event for this person's next digest.
     *
     * @access public
     * @param  integer $userId
     * @param  string  $eventName
     * @param  array   $eventData
     * @return boolean
     */
    public function push($userId, $eventName, array $eventData)
    {
        return $this->db->table(self::TABLE)->insert(array(
            'user_id'       => (int) $userId,
            'event_name'    => $eventName,
            /* json, not serialize(): this row is read back by a different
               process than the one that wrote it, possibly after a deploy,
               and an unserialize() of a class that has since changed is a
               fatal error in a cron job nobody is watching. */
            'event_data'    => json_encode($eventData),
            'date_creation' => time(),
        ));
    }

    /**
     * Everybody with something waiting.
     *
     * @access public
     * @return array  user ids
     */
    public function getPendingUserIds()
    {
        return array_map('intval', $this->db
            ->table(self::TABLE)
            ->asc('user_id')
            ->findAllByColumn('user_id'));
    }

    /**
     * What is waiting for one person, oldest first.
     *
     * @access public
     * @param  integer $userId
     * @return array   rows with event_data decoded
     */
    public function getPending($userId)
    {
        $rows = $this->db
            ->table(self::TABLE)
            ->eq('user_id', (int) $userId)
            ->asc('date_creation')
            ->asc('id')
            ->findAll();

        foreach ($rows as $index => $row) {
            $decoded = json_decode((string) $row['event_data'], true);
            $rows[$index]['event_data'] = is_array($decoded) ? $decoded : array();
        }

        return $rows;
    }

    /**
     * Drop the rows just sent.
     *
     * By id rather than by user, so an event that arrives while the digest
     * is being rendered is kept for the next one instead of being thrown
     * away unsent.
     *
     * @access public
     * @param  array $ids
     * @return boolean
     */
    public function remove(array $ids)
    {
        $ids = array_values(array_filter(array_map('intval', $ids)));

        if (empty($ids)) {
            return true;
        }

        return $this->db->table(self::TABLE)->in('id', $ids)->remove();
    }

    /**
     * How many are waiting, for the --show output.
     *
     * @access public
     * @return integer
     */
    public function countPending()
    {
        return $this->db->table(self::TABLE)->count();
    }
}
