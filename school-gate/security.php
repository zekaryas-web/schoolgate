<?php
require __DIR__ . '/lib.php'; require_login(true);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check(); $pdo = db();
  // Data only: restore into a database freshly created from schema.sql (phpMyAdmin > Import).
  header('Content-Type: application/sql'); header('Cache-Control: no-store');
  header('Content-Disposition: attachment; filename="school-gate-' . date('Y-m-d-Hi') . '.sql"');
  echo "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n";
  foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) {
    echo "DELETE FROM `$t`;\n";
    foreach ($pdo->query("SELECT * FROM `$t`", PDO::FETCH_ASSOC) as $row)
      echo "INSERT INTO `$t` (`" . implode('`,`', array_keys($row)) . '`) VALUES (' .
        implode(',', array_map(function ($v) use ($pdo) { return $v === null ? 'NULL' : $pdo->quote((string)$v); }, $row)) . ");\n";
  }
  echo "SET FOREIGN_KEY_CHECKS=1;\n"; exit;
}
$log = __DIR__ . '/storage/audit.log';
$lines = is_file($log) ? array_reverse(array_slice(file($log, FILE_IGNORE_NEW_LINES), -200)) : [];
page_header('Security', 'security.php'); ?>
<div class="card"><h2>Backup</h2>
  <p class="muted">Downloads the database. Also copy the uploads and storage folders. Keep backups private.</p>
  <form method="post"><?= csrf_field() ?><button>Download backup</button></form></div>
<div class="card wide"><h2>Activity log</h2><table><thead><tr><th>Time</th><th>User</th><th>Address</th><th>Action</th></tr></thead><tbody>
<?php foreach ($lines as $l): ?><tr><?php foreach (array_pad(explode("\t", $l), 4, '') as $c): ?><td><?= e($c) ?></td><?php endforeach; ?></tr><?php endforeach; ?>
</tbody></table></div>
<?php page_footer();
