<?php
/**
 * The twice-a-day digest.
 *
 * One block per task, the changes under it, newest last so it reads as a
 * sequence rather than a reverse-chronological feed. Inline styles only -
 * every webmail strips <style> from the head.
 *
 * @var array   $user
 * @var array   $events  as MailerModel::groupDigestEvents() returns
 * @var integer $count
 */
ob_start();
?>

<p style="margin: 0 0 4px; font-size: 16px; font-weight: 700; color: #0f172a;">
    <?= $count === 1 ? t('One thing changed') : t('%d things changed', $count) ?>
</p>

<p style="margin: 0 0 20px; font-size: 13px; color: #64748b;">
    <?= t('Since your last digest. Assignments and comments are sent to you as they happen.') ?>
</p>

<?php foreach ($events as $group): ?>
    <div style="border: 1px solid #e2e8f0; border-radius: 10px; margin-bottom: 12px; overflow: hidden;">

        <div style="background: #f8fafc; padding: 10px 14px; border-bottom: 1px solid #e2e8f0;">
            <?php if ($group['task_id'] > 0): ?>
                <a href="<?= $this->url->href('TaskViewController', 'show', array('task_id' => $group['task_id']), false, '', true) ?>"
                   style="color: #4338ca; text-decoration: none; font-weight: 700; font-size: 14px;">
                    <?php if ($group['reference'] !== ''): ?><?= $this->text->e($group['reference']) ?> &middot; <?php endif ?><?= $this->text->e($group['title']) ?>
                </a>
            <?php else: ?>
                <span style="font-weight: 700; font-size: 14px; color: #334155;"><?= $this->text->e($group['title']) ?></span>
            <?php endif ?>
        </div>

        <table cellpadding="0" cellspacing="0" border="0" width="100%" style="border-collapse: collapse;">
            <?php foreach ($group['changes'] as $change): ?>
                <tr>
                    <td style="padding: 8px 14px; border-bottom: 1px solid #f1f5f9; font-size: 13px; color: #1e293b;">
                        <?= $this->text->e($change['label']) ?>
                        <?php if ($change['who'] !== ''): ?>
                            <span style="color: #64748b;"><?= t('by %s', $this->text->e($change['who'])) ?></span>
                        <?php endif ?>
                    </td>
                    <td style="padding: 8px 14px; border-bottom: 1px solid #f1f5f9; font-size: 12px; color: #94a3b8; text-align: right; white-space: nowrap;">
                        <?= $this->dt->datetime($change['when']) ?>
                    </td>
                </tr>
            <?php endforeach ?>
        </table>

    </div>
<?php endforeach ?>

<?php
$content = ob_get_clean();

echo $this->render('TaskManager:notification/_shell', array(
    'content' => $content,
    'reason'  => t('You are receiving this because you chose the twice-a-day digest in your notification settings.'),
));
