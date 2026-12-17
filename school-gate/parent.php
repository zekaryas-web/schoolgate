<?php
require __DIR__ . '/lib.php';
header('Cache-Control: no-store');
// Codes are stored hashed. Limits: 3 codes per phone and 20 per address each hour, 5 guesses per code.
function otp_store(callable $fn) {
  $f = __DIR__ . '/storage/parent_otp.json';
  $lock = fopen($f . '.lock', 'c'); flock($lock, LOCK_EX);
  $all = is_file($f) ? (json_decode(file_get_contents($f), true) ?: []) : [];
  $all = array_filter($all, function ($r) { return $r['start'] > time() - 3600; });
  $result = $fn($all);
  file_put_contents($f, json_encode($all)); flock($lock, LOCK_UN);
  return $result;
}
$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check(); $act = $_POST['action'] ?? '';
  if ($act === 'logout') { unset($_SESSION['parent'], $_SESSION['otp_phone']); redirect('parent.php'); }
  if ($act === 'send') {
    $phone = normalize_phone($_POST['phone'] ?? '');
    $known = $phone !== '' && db_val('SELECT COUNT(*) FROM guardians g JOIN students s ON s.id=g.student_id WHERE g.phone=? AND s.active=1', [$phone]);
    $code = (string)random_int(100000, 999999);
    $allowed = otp_store(function (&$all) use ($phone, $code, $known) {
      $ip = 'ip:' . ($_SERVER['REMOTE_ADDR'] ?? '');
      $p = $all[$phone] ?? ['start'=>time(), 'sent'=>0]; $a = $all[$ip] ?? ['start'=>time(), 'sent'=>0];
      if ($p['sent'] >= 3 || $a['sent'] >= 20) return false;
      $p['sent']++; $a['sent']++; $all[$ip] = $a;
      $p['hash'] = $known ? password_hash($code, PASSWORD_DEFAULT) : ''; $p['until'] = time() + 300; $p['tries'] = 0;
      $all[$phone] = $p; return true;
    });
    if ($allowed && $known) {
      try { send_sms($phone, cfg('school_name') . " parent code: $code. Valid for 5 minutes."); }
      catch (Throwable $x) { log_message('Parent code SMS failed: ' . $x->getMessage()); }
    }
    $_SESSION['otp_phone'] = $phone;
    $msg = $allowed ? 'If that number is registered, a code has been sent.' : 'Too many requests. Try again in an hour.';
  }
  if ($act === 'verify') {
    $phone = $_SESSION['otp_phone'] ?? ''; $code = trim($_POST['code'] ?? '');
    $ok = $phone !== '' && otp_store(function (&$all) use ($phone, $code) {
      $p = $all[$phone] ?? null;
      if (!$p || empty($p['hash']) || $p['until'] < time() || $p['tries'] >= 5) return false;
      $all[$phone]['tries']++;
      if (!password_verify($code, $p['hash'])) return false;
      $all[$phone]['hash'] = ''; return true;
    });
    if ($ok) { session_regenerate_id(true); $_SESSION['parent'] = $phone; unset($_SESSION['otp_phone']); redirect('parent.php'); }
    $msg = 'Wrong or expired code.';
  }
}
$parent = $_SESSION['parent'] ?? '';
$kids = [];
if ($parent !== '') {
  $st = db()->prepare('SELECT DISTINCT s.id, s.full_name, s.grade, s.is_inside FROM students s JOIN guardians g ON g.student_id=s.id WHERE g.phone=? AND s.active=1');
  $st->execute([$parent]); $kids = $st->fetchAll();
}
?><!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Parent Portal</title><link rel="stylesheet" href="assets/style.css"><meta name="theme-color" content="#14213d"></head>
<body class="login"><main class="card narrow"><h1><?= e(cfg('school_name')) ?></h1><p class="muted">Parent Portal</p>
<?php if ($msg): ?><p class="flash"><?= e($msg) ?></p><?php endif; ?>
<?php if ($parent === ''): ?>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="send">
    <label>Your phone number<input name="phone" type="tel" required placeholder="0911 000 000"></label><button>Send me a code</button></form>
  <?php if (!empty($_SESSION['otp_phone'])): ?>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="verify">
    <label>Code from SMS<input name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required></label><button>Sign in</button></form>
  <?php endif; ?>
<?php else: foreach ($kids as $k):
  $st = db()->prepare('SELECT event_type, scanned_at FROM attendance WHERE student_id=? ORDER BY scanned_at DESC LIMIT 20'); $st->execute([$k['id']]); ?>
  <h2><?= e($k['full_name']) ?></h2>
  <p><?= e($k['grade']) ?> · <span class="pill <?= $k['is_inside'] ? 'in' : 'out' ?>"><?= $k['is_inside'] ? 'At school' : 'Not at school' ?></span></p>
  <table><tbody><?php foreach ($st->fetchAll() as $a): ?><tr><td><?= $a['event_type'] === 'in' ? 'Arrived' : 'Left' ?></td><td><?= e(date('D d M, h:i A', strtotime($a['scanned_at']))) ?></td></tr><?php endforeach; ?></tbody></table>
<?php endforeach; if (!$kids): ?><p>No active students are linked to this number.</p><?php endif; ?>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="logout"><button class="ghost">Sign out</button></form>
<?php endif; ?>
</main></body></html>
