<?php
require __DIR__ . '/lib.php'; require_login();
page_header('Gate scanner', 'gate.php'); ?>
<div class="gate">
  <div class="card">
    <p><button type="button" data-mode="qr">QR camera</button> <button type="button" data-mode="face">Face</button> <button type="button" data-mode="nfc">NFC card</button> <button type="button" data-mode="id">ID / USB reader</button></p>
    <div id="qrBox" hidden><video id="cam" playsinline muted hidden></video><canvas id="snap" hidden></canvas>
      <label class="inline"><input type="checkbox" id="staffChk"> Staff checks photo first</label>
      <label class="inline"><input type="checkbox" id="blinkChk" checked> Require blink (face)</label></div>
    <p id="nfcBox" hidden>Tap a student card on the back of the phone.</p>
    <form id="f" hidden><label>Type or scan a student ID (USB or RFID readers type here)
      <input id="code" autocomplete="off" placeholder="STU-1001"></label><button>Record scan</button></form>
  </div>
  <div>
    <div id="verify" class="card" hidden>
      <strong id="vName"></strong>
      <div class="faces"><figure><div id="regPhoto"></div>Registered photo</figure><figure><img id="live" alt="Camera snapshot at the gate">Camera now</figure></div>
      <p><button id="ok" type="button">Approve</button> <button id="no" type="button" class="danger">Reject</button></p>
    </div>
    <div id="result" class="res" role="status" aria-live="polite">Waiting for a scan.</div>
    <ul id="recent" class="plain"></ul>
  </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/jsqr@1.4.0/dist/jsQR.js"></script>
<script src="assets/face.js"></script>
<script>
const CSRF = <?= json_encode(csrf()) ?>;
const $ = id => document.getElementById(id);
const cam = $('cam'), snap = $('snap');
let stream = null, pending = null, lastCode = '', lastAt = 0;

function show(cls, text){ const r = $('result'); r.className = 'res ' + cls; r.textContent = text; }
async function call(action, code, photo){
  try {
    const r = await fetch('api/scan.php', {method:'POST', headers:{'Content-Type':'application/json','X-CSRF-Token':CSRF}, body:JSON.stringify({action, code, photo})});
    return await r.json();
  } catch (e) { return {ok:false, error:'Cannot reach the server. Check the network.'}; }
}
async function record(code, photo){
  const d = await call('record', code, photo);
  if (d.ok) {
    const inn = d.event === 'in'; if (navigator.vibrate) navigator.vibrate(inn ? 120 : [80, 60, 80]);
    show(inn ? 'in' : 'out', (inn ? 'Welcome, ' : 'Goodbye, ') + d.name + '. ' + (inn ? 'Entry' : 'Exit') + ' recorded at ' + d.time + '. ' +
      (d.notifications ? 'Family notified (' + d.notifications + ').' : 'No family contact saved.'));
    const li = document.createElement('li'); li.textContent = d.time + ' – ' + d.name + ' ' + (inn ? 'entered' : 'left');
    $('recent').prepend(li);
  } else show(d.duplicate ? '' : 'err', d.error || 'Scan failed.');
}
async function fromCamera(code){
  if (!$('staffChk').checked) return record(code, mode === 'face' ? snap.toDataURL('image/jpeg', 0.7) : undefined);
  const d = await call('lookup', code);
  if (!d.ok) return show('err', d.error);
  pending = d.code;
  $('vName').textContent = d.name + (d.grade ? ' – ' + d.grade : '') + ' (' + d.code + ')';
  $('regPhoto').innerHTML = '';
  if (d.photo) { const i = document.createElement('img'); i.src = d.photo; i.alt = 'Registered photo of ' + d.name; $('regPhoto').appendChild(i); }
  else { const s = document.createElement('div'); s.className = 'av big'; s.textContent = d.name.split(' ').map(w => w[0]).join(''); $('regPhoto').appendChild(s); }
  $('live').src = snap.toDataURL('image/jpeg', 0.8);
  $('verify').hidden = false; show('', 'Compare the two photos, then approve or reject.');
}
$('ok').onclick = () => { if (!pending) return; const c = pending; pending = null; $('verify').hidden = true; record(c, mode === 'face' ? $('live').src : undefined); };
$('no').onclick = () => { pending = null; $('verify').hidden = true; show('err', 'Rejected by staff. Nothing was recorded.'); };
$('f').onsubmit = e => { e.preventDefault(); const v = $('code').value.trim(); $('code').value = ''; if (v) record(v); $('code').focus(); };
function stopCamera(){
  if (stream) stream.getTracks().forEach(t => t.stop());
  stream = null; cam.hidden = true; pending = null; $('verify').hidden = true;
}
async function startCamera(turn){
  if (!navigator.mediaDevices) return show('err', 'The camera needs HTTPS (or localhost). Choose ID instead.');
  try {
    const s = await navigator.mediaDevices.getUserMedia({video:{facingMode: mode === 'face' ? 'user' : 'environment', width:{ideal:640}}});
    if (turn !== modeTurn) return s.getTracks().forEach(t => t.stop());
    stream = s; cam.srcObject = s; cam.hidden = false; await cam.play();
    try { if (navigator.wakeLock) await navigator.wakeLock.request('screen'); } catch (e) {}
    if (turn !== modeTurn) return;
    if (mode === 'face') return faceLoop(turn);
    if (!window.jsQR) return show('err', 'The QR reader did not load. Check the internet connection and reload.');
    show('', 'Camera on. Hold a QR code in front of it.'); requestAnimationFrame(tick);
  } catch (e) { if (turn === modeTurn) show('err', 'Camera blocked. Allow camera access, then press QR camera again.'); }
}
const nativeNfc = !!(window.AndroidNfc && AndroidNfc.available());
let nfcStop = null;
window.onNativeNfc = code => { if (mode === 'nfc' && code) record(String(code).trim().toUpperCase()); };
function stopNfc(){
  if (nativeNfc) AndroidNfc.stop();
  if (nfcStop) { nfcStop.abort(); nfcStop = null; }
}
async function startNfc(turn){
  if (nativeNfc) {
    if (!AndroidNfc.enabled()) return show('err', 'NFC is turned off. Turn it on in Android settings, then press NFC card again.');
    AndroidNfc.start(); return show('', 'NFC on. Tap a student card.');
  }
  if (!('NDEFReader' in window)) return show('err', 'This device cannot read NFC here. Use Chrome on an Android phone over HTTPS, or the Android app.');
  try {
    const ctl = nfcStop = new AbortController(), reader = new NDEFReader();
    await reader.scan({signal: ctl.signal});
    if (turn !== modeTurn) return;
    show('', 'NFC on. Tap a student card.');
    reader.onreading = ev => {
      if (ctl.signal.aborted) return;
      let code = '';
      for (const rec of ev.message.records) if (rec.recordType === 'text') { code = new TextDecoder(rec.encoding || 'utf-8').decode(rec.data).trim(); break; }
      if (!code) code = ev.serialNumber.replace(/:/g, '');
      record(code.toUpperCase());
    };
  } catch (e) { if (turn === modeTurn) show('err', 'NFC is off or blocked. Turn it on, allow it, then press NFC card again.'); }
}
let mode = '', modeTurn = 0;
// A match must be close, clearly better than the next student, and seen 3 times in a row.
async function faceLoop(turn){
  show('', 'Loading face recognition…');
  let known;
  try {
    await loadFace();
    known = Object.entries((await (await fetch('face.php?list=1', {cache:'no-store'})).json()).faces);
  } catch (e) { if (turn === modeTurn) show('err', 'Face recognition did not load. Check the internet, then press Face again.'); return; }
  if (turn !== modeTurn) return;
  if (!known.length) return show('err', 'No faces registered yet. Open the Faces page first.');
  let bar = $('faceBar');
  if (!bar) { bar = document.createElement('progress'); bar.id = 'faceBar'; bar.max = 100; bar.style.width = '100%'; $('qrBox').prepend(bar); }
  let open, blink, shut, hits, last, wait = false, holdUntil = 0;
  const reset = () => { open = 0; blink = shut = false; hits = 0; last = ''; };
  const step = (pct, text, cls = '') => { bar.value = pct; show(cls, text); };
  // Eye height compared with eye width: it drops when the eye closes.
  const eye = p => { const d = (a, b) => Math.hypot(p[a].x - p[b].x, p[a].y - p[b].y); return (d(1, 5) + d(2, 4)) / (2 * d(0, 3)); };
  const options = new faceapi.TinyFaceDetectorOptions({inputSize: 416, scoreThreshold: 0.4});
  reset();
  while (turn === modeTurn) {
    await new Promise(r => setTimeout(r, 60));
    if (pending || turn !== modeTurn) continue;
    let found = [];
    try { found = await faceapi.detectAllFaces(cam, options).withFaceLandmarks(); } catch (e) {}
    if (turn !== modeTurn) return;
    const free = Date.now() > holdUntil; // keeps the last result readable
    if (found.length !== 1) { reset(); if (!found.length) wait = false; if (free) step(0, found.length ? 'One person at a time.' : 'Look at the camera.'); continue; }
    if (wait) continue; // the recorded person must step away first
    const size = found[0].detection.box.width / cam.videoWidth;
    if (size < 0.15) { reset(); step(10, 'Come closer.'); continue; }
    if (size > 0.75) { reset(); step(10, 'Move back a little.'); continue; }
    const m = found[0].landmarks, ear = (eye(m.getLeftEye()) + eye(m.getRightEye())) / 2;
    if (!blink && $('blinkChk').checked) {
      open = Math.max(open, ear);
      if (ear < open * 0.82) shut = true;
      else if (shut && ear > open * 0.9) blink = true;
      if (!blink) { step(shut ? 45 : 30, shut ? 'Now open your eyes.' : 'Good distance. Open your eyes, then blink slowly.'); continue; }
    }
    if ($('blinkChk').checked && ear < open * 0.85) { step(50, 'Open your eyes.'); continue; }
    let full = [];
    try { full = await readFaces(cam); } catch (e) {}
    if (turn !== modeTurn) return;
    if (full.length !== 1) continue;
    const scores = known.map(([code, list]) => [Math.min(...list.map(d => faceapi.euclideanDistance(full[0].descriptor, d))), code]).sort((a, b) => a[0] - b[0]);
    const [dist, code] = scores[0];
    if (dist > 0.45 || (scores[1] && scores[1][0] - dist < 0.05)) { hits = 0; step(55, 'Face not recognised. Look straight, or use a card or ID.', 'err'); continue; }
    hits = code === last ? hits + 1 : 1; last = code;
    step(55 + hits * 15, 'Checking… hold still.');
    if (hits < 3) continue;
    snap.width = cam.videoWidth; snap.height = cam.videoHeight; snap.getContext('2d').drawImage(cam, 0, 0);
    wait = true; reset(); bar.value = 100;
    await fromCamera(code);
    holdUntil = Date.now() + 3000;
  }
}
function setMode(m){
  const turn = ++modeTurn; mode = m;
  if ($('faceBar')) $('faceBar').remove();
  stopCamera(); stopNfc();
  $('qrBox').hidden = m !== 'qr' && m !== 'face'; $('nfcBox').hidden = m !== 'nfc'; $('f').hidden = m !== 'id';
  document.querySelectorAll('[data-mode]').forEach(b => { const on = b.dataset.mode === m; b.setAttribute('aria-pressed', on); b.style.opacity = on ? '1' : '0.5'; });
  try { localStorage.setItem('gateMode', m); } catch (e) {}
  if (m === 'qr' || m === 'face') startCamera(turn); else if (m === 'nfc') startNfc(turn); else { show('', 'Type or scan a student ID.'); $('code').focus(); }
}
document.querySelectorAll('[data-mode]').forEach(b => b.onclick = () => setMode(b.dataset.mode));
let saved = 'id'; try { saved = localStorage.getItem('gateMode') || 'id'; } catch (e) {}
setMode(['qr','face','nfc','id'].includes(saved) ? saved : 'id');
function tick(){
  if (!stream) return;
  if (!pending && cam.readyState === 4 && cam.videoWidth && window.jsQR) {
    snap.width = cam.videoWidth; snap.height = cam.videoHeight;
    const c = snap.getContext('2d', {willReadFrequently:true}); c.drawImage(cam, 0, 0);
    const d = c.getImageData(0, 0, snap.width, snap.height), q = jsQR(d.data, d.width, d.height);
    if (q && q.data) { const now = Date.now(), fresh = q.data !== lastCode || now - lastAt > 3000; lastCode = q.data; lastAt = now; if (fresh) fromCamera(q.data); }
  }
  requestAnimationFrame(tick);
}
</script>
<?php page_footer();
