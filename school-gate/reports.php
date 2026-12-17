<?php
require __DIR__ . '/lib.php'; require_login();
$date = preg_match('/^\d{4}-\d\d-\d\d$/', $_GET['date'] ?? '') ? $_GET['date'] : date('Y-m-d');
$lateAt = preg_match('/^\d\d:\d\d$/', $_GET['late'] ?? '') ? $_GET['late'] : '08:00';
$st = db()->prepare("SELECT s.code, s.full_name, s.grade, s.is_inside,
    MIN(CASE WHEN a.event_type='in' THEN a.scanned_at END) AS first_in,
    MAX(CASE WHEN a.event_type='out' THEN a.scanned_at END) AS last_out
  FROM students s LEFT JOIN attendance a ON a.student_id=s.id AND DATE(a.scanned_at)=?
  WHERE s.active=1 GROUP BY s.id, s.code, s.full_name, s.grade, s.is_inside ORDER BY s.grade, s.full_name");
$st->execute([$date]);
$away = [];
try {
  $lv = db()->prepare('SELECT s.code FROM leaves l JOIN students s ON s.id=l.student_id WHERE ? BETWEEN l.from_date AND l.to_date');
  $lv->execute([$date]); $away = array_flip($lv->fetchAll(PDO::FETCH_COLUMN));
} catch (PDOException $x) {} // no leave recorded yet
$rows = []; $count = ['On time'=>0, 'Late'=>0, 'No entry'=>0, 'On leave'=>0]; $inside = 0;
foreach ($st->fetchAll() as $r) {
  $in = $r['first_in'] ? date('H:i', strtotime($r['first_in'])) : '';
  $status = $in === '' ? (isset($away[$r['code']]) ? 'On leave' : 'No entry') : ($in > $lateAt ? 'Late' : 'On time');
  $count[$status]++; $inside += (int)$r['is_inside'];
  $rows[] = [$r['code'], $r['full_name'], (string)$r['grade'], $status, $in, $r['last_out'] ? date('H:i', strtotime($r['last_out'])) : ''];
}
$head = ['ID', 'Student', 'Grade', 'Status', 'First entry', 'Last exit'];
if (isset($_GET['csv'])) {
  header('Content-Type: text/csv; charset=utf-8');
  header('Content-Disposition: attachment; filename="attendance-' . $date . '.csv"');
  echo "\xEF\xBB\xBF";
  $out = fopen('php://output', 'w');
  // A leading quote stops Excel running a name as a formula.
  foreach (array_merge([$head], $rows) as $row)
    fputcsv($out, array_map(function ($v) { return preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v; }, $row), ',', '"', '\\');
  exit;
}
page_header('Reports', 'reports.php'); ?>
<div class="card wide">
  <form method="get" class="row">
    <label>Date <input type="date" name="date" value="<?= e($date) ?>"></label>
    <label>Late after <input type="time" name="late" value="<?= e($lateAt) ?>"></label>
    <button>Show</button> <button name="csv" value="1">Export for Excel</button>
  </form>
  <p><strong><?= $count['On time'] ?></strong> on time · <strong><?= $count['Late'] ?></strong> late · <strong><?= $count['No entry'] ?></strong> with no entry · <strong><?= $count['On leave'] ?></strong> on leave · <strong><?= $inside ?></strong> inside now</p>
  <table><thead><tr><?php foreach ($head as $h): ?><th><?= e($h) ?></th><?php endforeach; ?></tr></thead><tbody>
  <?php foreach ($rows as $row): ?><tr><?php foreach ($row as $c): ?><td><?= e($c) ?></td><?php endforeach; ?></tr><?php endforeach; ?>
  </tbody></table>
</div>
<?php page_footer();
