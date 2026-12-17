<?php
require __DIR__ . '/lib.php'; require_login();
function reply(array $d): void { header('Content-Type: application/json'); header('Cache-Control: no-store'); echo json_encode($d); exit; }

if (isset($_GET['list'])) {
  $all = faces(); $out = [];
  foreach (db()->query('SELECT code FROM students WHERE active=1')->fetchAll() as $s)
    if (isset($all[$s['code']])) $out[$s['code']] = $all[$s['code']];
  reply(['ok'=>true, 'faces'=>(object)$out]);
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!hash_equals(csrf(), (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''))) reply(['ok'=>false, 'error'=>'Session expired. Reload the page.']);
  $in = json_decode(file_get_contents('php://input'), true) ?: [];
  $code = strtoupper(trim((string)($in['code'] ?? '')));
  if (!db_val('SELECT COUNT(*) FROM students WHERE code=?', [$code])) reply(['ok'=>false, 'error'=>'Unknown student ID.']);
  $samples = $in['samples'] ?? [];
  if ($samples) {
    if (empty($in['consent'])) reply(['ok'=>false, 'error'=>'Parental consent is required.']);
    if (count($samples) !== 3) reply(['ok'=>false, 'error'=>'Three samples are needed.']);
    foreach ($samples as $d) if (!is_array($d) || count($d) !== 128) reply(['ok'=>false, 'error'=>'Bad face data.']);
  }
  audit(($samples ? 'face registered ' : 'face deleted ') . $code);
  reply(face_store($code, $samples ?: null) ? ['ok'=>true] : ['ok'=>false, 'error'=>'Cannot write to the storage folder.']);
}
$students = db()->query('SELECT code,full_name FROM students WHERE active=1 ORDER BY full_name')->fetchAll();
$have = faces();
page_header('Face registration', 'face.php'); ?>
<div class="card">
  <label>Student <select id="who"><?php foreach ($students as $s): ?>
    <option value="<?= e($s['code']) ?>"><?= e($s['full_name'] . ' (' . $s['code'] . ')' . (isset($have[$s['code']]) ? ' ✓' : '')) ?></option><?php endforeach; ?></select></label>
  <label class="inline"><input type="checkbox" id="consent"> The parent or guardian has given written consent</label>
  <video id="cam" playsinline muted></video>
  <p><button type="button" id="reg">Register face</button> <button type="button" id="del" class="danger">Delete face data</button></p>
  <p id="msg" role="status">Only one person should be in front of the camera.</p>
</div>
<script src="assets/face.js"></script>
<script>
const CSRF = <?= json_encode(csrf()) ?>, $ = id => document.getElementById(id);
const say = t => $('msg').textContent = t, wait = ms => new Promise(r => setTimeout(r, ms));
async function send(body){
  try {
    const d = await (await fetch('face.php', {method:'POST', headers:{'Content-Type':'application/json','X-CSRF-Token':CSRF}, body:JSON.stringify(body)})).json();
    say(d.ok ? (body.samples ? 'Face registered.' : 'Face data deleted.') : d.error);
  } catch (e) { say('Could not save. Check the server.'); }
}
$('del').onclick = () => send({code: $('who').value});
$('reg').onclick = async () => {
  if (!$('consent').checked) return say('Tick the consent box first.');
  const cam = $('cam'), code = $('who').value, samples = [];
  $('reg').disabled = $('who').disabled = true;
  try {
    say('Loading face recognition…'); await loadFace();
    cam.srcObject = await navigator.mediaDevices.getUserMedia({video:true}); await cam.play();
    for (let i = 0; i < 40 && samples.length < 3; i++) {
      await wait(700);
      const f = await readFaces(cam);
      if (f.length === 1) samples.push(Array.from(f[0].descriptor));
      say(f.length > 1 ? 'Only one person, please.' : 'Look at the camera. Samples: ' + samples.length + ' of 3');
    }
    if (samples.length === 3) await send({code, consent: true, samples}); else say('No clear face found. Improve the light and try again.');
  } catch (e) { say('Camera or face files did not load. Use HTTPS or localhost and check the internet.'); }
  if (cam.srcObject) cam.srcObject.getTracks().forEach(t => t.stop());
  $('consent').checked = false; $('reg').disabled = $('who').disabled = false;
};
</script>
<?php page_footer();
