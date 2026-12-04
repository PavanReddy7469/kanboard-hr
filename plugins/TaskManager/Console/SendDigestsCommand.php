<?php

namespace Kanboard\Plugin\TaskManager\Console;

use Kanboard\Console\BaseCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * The twice-a-day notification digest.
 *
 *     ./cli taskmanager:digests
 *     ./cli taskmanager:digests --dry-run --show
 *
 * Run at 09:15 and 16:15. The two windows tile the day: the morning send
 * carries everything since 16:15 yesterday, the afternoon send everything
 * since 09:15 today. Nothing is sent twice and nothing is dropped, because
 * the queue itself is the window - whatever is in it goes out, and what
 * goes out is deleted.
 *
 * WEEKENDS. Nothing is sent on Saturday or Sunday; the queue simply keeps
 * filling and Monday's 09:15 run carries it. That is why this job decides
 * rather than the crontab: a crontab entry that skips weekends would also
 * skip Monday if the server's idea of the day drifted, and the rule is
 * easier to read here than in five cron fields.
 *
 * --dry-run sends nothing and deletes nothing, and prints what would have
 * gone. The first question anybody asks about a job that mails the team is
 * "what is it going to send?", and the only honest answer is to let them
 * look first.
 *
 * @package Kanboard\Plugin\TaskManager\Console
 */
class SendDigestsCommand extends BaseCommand
{
    protected function configure()
    {
        $this
            ->setName('taskmanager:digests')
            ->setDescription('Send the batched notification digest to everybody who has one waiting')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Show what would be sent without sending or deleting anything')
            ->addOption('show', null, InputOption::VALUE_NONE, 'Print a line per recipient')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Send even at the weekend')
        ;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $dryRun = (bool) $input->getOption('dry-run');
        $show   = (bool) $input->getOption('show');
        $force  = (bool) $input->getOption('force');

        if ($this->isWeekend() && ! $force) {
            $output->writeln('<comment>Weekend: holding everything for Monday 09:15.</comment>');
            return 0;
        }

        $userIds = $this->notificationQueueModel->getPendingUserIds();

        if (empty($userIds)) {
            if ($show) {
                $output->writeln('Nothing waiting.');
            }

            return 0;
        }

        $sent = 0;

        foreach ($userIds as $userId) {
            $user = $this->userModel->getById($userId);

            /* A person removed, disabled or left without an address since
               the events were queued. Their rows are dropped rather than
               kept forever: nobody is going to read them. */
            if (empty($user) || empty($user['email']) || empty($user['is_active'])) {
                if (! $dryRun) {
                    $this->notificationQueueModel->remove(array_column(
                        $this->notificationQueueModel->getPending($userId),
                        'id'
                    ));
                }

                continue;
            }

            $pending = $this->notificationQueueModel->getPending($userId);

            if (empty($pending)) {
                continue;
            }

            if ($show || $dryRun) {
                $output->writeln(sprintf(
                    '%-28s %3d %s',
                    $user['email'],
                    count($pending),
                    count($pending) === 1 ? 'change' : 'changes'
                ));
            }

            if ($dryRun) {
                continue;
            }

            $html = $this->template->render('TaskManager:notification/digest', array(
                'user'   => $user,
                'events' => $this->mailerModel->groupDigestEvents($pending),
                'count'  => count($pending),
            ));

            $this->emailClient->send(
                $user['email'],
                $user['name'] ?: $user['username'],
                $this->subjectFor(count($pending)),
                $html
            );

            /* Delete by the ids that were actually rendered. Anything that
               arrived while this was being built stays queued for the next
               run rather than going out unsent. */
            $this->notificationQueueModel->remove(array_column($pending, 'id'));
            $sent++;
        }

        if ($show || $dryRun) {
            $output->writeln(sprintf(
                '%s %d %s.',
                $dryRun ? 'Would send' : 'Sent',
                $dryRun ? count($userIds) : $sent,
                ($dryRun ? count($userIds) : $sent) === 1 ? 'digest' : 'digests'
            ));
        }

        return 0;
    }

    /**
     * @access protected
     * @param  integer $count
     * @return string
     */
    protected function subjectFor($count)
    {
        return $count === 1
            ? t('[%s] 1 update', $this->configModel->get('application_title', 'SUPERBEE PMO'))
            : t('[%s] %d updates', $this->configModel->get('application_title', 'SUPERBEE PMO'), $count);
    }

    /**
     * @access protected
     * @return boolean
     */
    protected function isWeekend()
    {
        $day = (int) date('N');

        return $day === 6 || $day === 7;
    }
}
