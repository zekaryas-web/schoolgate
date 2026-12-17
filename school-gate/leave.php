<?php
require __DIR__ . '/lib.php'; require_login();
$pdo = db();
$pdo->exec('CREATE TABLE IF NOT EXISTS leaves (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, student_id INT UNSIGNED NOT NULL,
  from_date DATE NOT NULL, to_date DATE NOT NULL, reason VARCHAR(200) NOT NULL,
  approved_by VARCHAR(40) NOT NULL, KEY idx_dates (from_date, to_date),
  FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE) ENGINE=InnoDB');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  if (($_POST['action'] ?? '') === 'delete') {
    $pdo->prepare('DELETE FROM leaves WHERE id=?')->execute([(int)$_POST['id']]); flash('Leave removed.');
  } else {
    $from = $_POST['from'] ?? ''; $to = $_POST['to'] ?? ''; $why = trim($_POST['reason'] ?? '');
    $ok = preg_match('/^\d{4}-\d\d-\d\d$/', $from) && preg_match('/^\d{4}-\d\d-\d\d$/', $to) && $to >= $from && $why !== '';
    if ($ok) {
      $pdo->prepare('INSERT INTO leaves(student_id,from_date,to_date,reason,approved_by) VALUES(?,?,?,?,?)')
        ->execute([(int)$_POST['student'], $from, $to, mb_substr($why, 0, 200), user()['username']]);
      flash('Leave saved.');
    } else flash('Enter a reason and valid dates.', true);
  }
  redirect('leave.php');
}
$students = $pdo->query('SELECT id,code,full_name FROM students WHERE active=1 ORDER BY full_name')->fetchAll();
$list = $pdo->query('SELECT l.*, s.full_name, s.code FROM leaves l JOIN students s ON s.id=l.student_id ORDER BY l.from_date DESC LIMIT 200')->fetchAll();
page_header('Student leave', 'leave.php'); ?>
<form method="post" class="card"><?= csrf_field() ?>
  <label>Student <select name="student" required><?php foreach ($students as $s): ?><option value="<?= (int)$s['id'] ?>"><?= e($s['full_name'] . ' (' . $s['code'] . ')') ?></option><?php endforeach; ?></select></label>
  <label>From <input type="date" name="from" value="<?= date('Y-m-d') ?>" required></label>
  <label>To <input type="date" name="to" value="<?= date('Y-m-d') ?>" required></label>
  <label>Reason <input name="reason" maxlength="200" required></label>
  <button>Approve leave</button>
</form>
<div class="card wide"><table><thead><tr><th>Student</th><th>From</th><th>To</th><th>Reason</th><th>Approved by</th><th></th></tr></thead><tbody>
<?php foreach ($list as $l): ?><tr><td><?= e($l['full_name']) ?> <code><?= e($l['code']) ?></code></td><td><?= e($l['from_date']) ?></td><td><?= e($l['to_date']) ?></td><td><?= e($l['reason']) ?></td><td><?= e($l['approved_by']) ?></td>
  <td><form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$l['id'] ?>"><button class="ghost">Remove</button></form></td></tr><?php endforeach; ?>
</tbody></table></div>
<?php page_footer();
