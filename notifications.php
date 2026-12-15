<?php
require __DIR__ . '/includes/bootstrap.php';
$user = require_login();
$uid = (int)$user['user_id'];

if (is_post()) {
    verify_csrf();
    if (input('action') === 'read_all') {
        q('UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0', [$uid]);
        flash('success', 'All notifications were marked as read.');
    }
    $back = (string)($_SERVER['HTTP_REFERER'] ?? '');
    redirect(str_contains($back, (string)($_SERVER['HTTP_HOST'] ?? '')) ? $back : 'notifications.php');
}

// Open a notification: mark as read and go to its link (own notifications only)
if ($open = input_int('open')) {
    $n = q_one('SELECT * FROM notifications WHERE notification_id = ? AND user_id = ?', [$open, $uid]);
    if ($n) {
        q('UPDATE notifications SET is_read = 1 WHERE notification_id = ?', [$open]);
        redirect($n['link'] && !preg_match('#^(https?:)?//#', $n['link']) ? $n['link'] : 'notifications.php');
    }
    redirect('notifications.php');
}

$filter = input('filter') === 'unread' ? 'unread' : 'all';
$rows = q_all('SELECT * FROM notifications WHERE user_id = ?' . ($filter === 'unread' ? ' AND is_read = 0' : '') . ' ORDER BY created_at DESC, notification_id DESC LIMIT 200', [$uid]);
$unread = (int)q_val('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0', [$uid]);

page_start([
    'title' => 'Notifications',
    'subtitle' => 'Updates about programs, applications and verification results.',
    'active' => 'notifications',
    'actions' => $unread ? '<form method="post">' . csrf_field() . '<input type="hidden" name="action" value="read_all"><button class="btn btn-outline" type="submit">' . icon('check', 16) . 'Mark all as read</button></form>' : '',
]);
?>
<nav class="tabs"><a class="<?= $filter === 'all' ? 'is-active' : '' ?>" href="?filter=all">All</a><a class="<?= $filter === 'unread' ? 'is-active' : '' ?>" href="?filter=unread">Unread<span class="count"><?= $unread ?></span></a></nav>
<div class="card card-flush">
  <?php if (!$rows): ?><?= empty_state('No notifications', $filter === 'unread' ? 'You have read everything.' : 'Updates about your work will show up here.', 'bell') ?><?php endif; ?>
  <?php foreach ($rows as $n): ?>
    <a class="notif-item<?= (int)$n['is_read'] ? '' : ' is-unread' ?>" style="padding:16px 22px" href="<?= e(url('notifications.php?open=' . (int)$n['notification_id'])) ?>">
      <span class="notif-dot tone-<?= e($n['type']) ?>"></span>
      <span style="flex:1"><strong><?= e($n['title']) ?></strong><small><?= e($n['message']) ?></small><em><?= e(fmt_datetime($n['created_at'])) ?></em></span>
      <?php if (!(int)$n['is_read']): ?><span class="badge badge-brand">New</span><?php endif; ?>
    </a>
  <?php endforeach; ?>
</div>
<?php page_end();
