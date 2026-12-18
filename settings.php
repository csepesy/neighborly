<?php
// Neighborly - plugin settings page (Content Setup -> Neighborly)

$pluginName = 'neighborly';
$mediaDir = isset($settings['mediaDirectory']) ? $settings['mediaDirectory'] : '/home/fpp/media';
$configFile = $mediaDir . '/config/plugin.' . $pluginName . '.json';
$statusFile = $mediaDir . '/config/plugin.' . $pluginName . '.status.json';
$enabledFile = $mediaDir . '/config/plugin.' . $pluginName . '.enabled';
$testFile = $mediaDir . '/config/plugin.' . $pluginName . '.test';
$musicDir = $mediaDir . '/music';

$defaults = array(
    'site_url' => '',
    'device_key' => '',
    'poll_seconds' => 2,
    'listen_mode' => 'command',
    'music_slot' => 1,
    'voice_slot' => 2,
    'duck_level' => 25,
    'voice_level' => 100,
    'normal_level' => 100,
    'fade_seconds' => 0.8,
    'messages' => array('headlights' => '', 'movecar' => '', 'radio' => ''),
);
$defaultButtons = array(
    array('id' => 'headlights', 'label' => 'Turn off your headlights', 'emoji' => "\u{1F526}"),
    array('id' => 'movecar', 'label' => 'Please move your car', 'emoji' => "\u{1F697}"),
    array('id' => 'radio', 'label' => 'Turn down your car radio', 'emoji' => "\u{1F4FB}"),
);

$cfg = $defaults;
if (file_exists($configFile)) {
    $loaded = json_decode(file_get_contents($configFile), true);
    if (is_array($loaded)) $cfg = array_merge($cfg, $loaded);
}
$status = array();
if (file_exists($statusFile)) {
    $s = json_decode(file_get_contents($statusFile), true);
    if (is_array($s)) $status = $s;
}

// the neighbors' buttons: edited here, sent to the website by the listener when they change
$buttons = (isset($cfg['buttons']) && is_array($cfg['buttons']) && count($cfg['buttons'])) ? $cfg['buttons'] : $defaultButtons;
$maxButtons = 12;

$notice = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['save'])) {
        $cfg['site_url'] = trim($_POST['site_url']);
        $cfg['listen_mode'] = in_array($_POST['listen_mode'] ?? '', array('command', 'playlist', 'always')) ? $_POST['listen_mode'] : 'command';
        $cfg['device_key'] = trim($_POST['device_key']);
        $clamp = function ($v, $lo, $hi, $d) { return is_numeric($v) ? max($lo, min($hi, intval($v))) : $d; };
        $cfg['duck_level'] = $clamp($_POST['duck_level'], 0, 100, 25);
        $cfg['voice_level'] = $clamp($_POST['voice_level'], 0, 100, 100);
        $cfg['normal_level'] = $clamp($_POST['normal_level'], 0, 100, 100);
        $cfg['music_slot'] = $clamp($_POST['music_slot'], 1, 5, 1);
        $cfg['voice_slot'] = $clamp($_POST['voice_slot'], 1, 5, 2);
        $msgs = array();
        $newButtons = array();
        $ids_ = isset($_POST['btn_id']) && is_array($_POST['btn_id']) ? $_POST['btn_id'] : array();
        $remove = isset($_POST['save']) && strpos($_POST['save'], 'remove:') === 0 ? intval(substr($_POST['save'], 7)) : -1;
        foreach ($ids_ as $i => $bid) {
            if ($i === $remove) continue;
            $label = trim(substr($_POST['btn_label'][$i] ?? '', 0, 60));
            // first few characters, without needing PHP's mbstring extension (not always installed on FPP)
            $emoji = preg_match('/^\X{0,2}/u', trim($_POST['btn_emoji'][$i] ?? ''), $em) ? $em[0] : '';
            if (strlen($emoji) > 32) $emoji = '';
            $bid = preg_replace('/[^a-z0-9_-]/', '', strtolower($bid));
            if ($bid === '') $bid = 'b' . substr(md5(uniqid('', true)), 0, 8);
            if ($label === '') continue;
            $newButtons[] = array('id' => $bid, 'label' => $label, 'emoji' => $emoji);
            $msgs[$bid] = basename($_POST['btn_file'][$i] ?? '');
        }
        if ($_POST['save'] === 'add' && count($newButtons) < $maxButtons) {
            $newButtons[] = array('id' => 'b' . substr(md5(uniqid('', true)), 0, 8), 'label' => 'New announcement', 'emoji' => "\u{1F4E2}");
        }
        if (!count($newButtons)) $newButtons = $defaultButtons;
        $cfg['buttons'] = $newButtons;
        $buttons = $newButtons;
        $cfg['messages'] = $msgs;
        file_put_contents($configFile, json_encode($cfg, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        $notice = 'Settings saved. They take effect within a few seconds.';
    } elseif (isset($_POST['turn'])) {
        file_put_contents($enabledFile, $_POST['turn'] === 'on' ? "1\n" : "0\n");
        if (!empty($_POST['ajax'])) { while (ob_get_level()) ob_end_clean(); @header('Content-Type: application/json'); echo json_encode(array('ok' => true)); exit; }
    } elseif (isset($_POST['test'])) {
        $id = preg_replace('/[^a-zA-Z0-9_-]/', '', $_POST['test']);
        file_put_contents($testFile, $id);
        $notice = 'Test sent for "' . htmlspecialchars($id) . '". You should hear it within a few seconds.';
    }
}

$audio = array();
if (is_dir($musicDir)) {
    foreach (scandir($musicDir) as $f) {
        if (preg_match('/\.(mp3|wav|ogg|m4a|flac|aac)$/i', $f)) $audio[] = $f;
    }
}
$h = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES); };
$ago = function ($t) {
    if (empty($t)) return 'never';
    $d = time() - intval($t);
    if ($d < 60) return $d . ' seconds ago';
    if ($d < 3600) return intval($d / 60) . ' minutes ago';
    return date('M j g:i a', intval($t));
};
$connected = !empty($status['connected']) && !empty($status['last_poll']) && (time() - intval($status['last_poll']) < 30);
$listening = !empty($status['listening']);
$cmdOn = file_exists($enabledFile) && trim(file_get_contents($enabledFile)) === '1';
?>
<style>
.neighborly { max-width: 760px; }
.neighborly fieldset { border: 1px solid #ccc; border-radius: 8px; padding: 12px 16px; margin-bottom: 16px; }
.neighborly legend { font-weight: bold; padding: 0 6px; }
.neighborly label { display: block; margin: 10px 0 4px; font-weight: 600; }
.neighborly input[type=text], .neighborly input[type=password], .neighborly select { width: 100%; max-width: 520px; padding: 6px; }
.neighborly input[type=number] { width: 90px; padding: 6px; }
.neighborly .hint { color: #666; font-size: 0.9em; }
.neighborly .ok { color: #0a7a2f; font-weight: bold; } .neighborly .bad { color: #b00020; font-weight: bold; }
.neighborly .row { display: flex; gap: 10px; align-items: center; flex-wrap: wrap; }
.neighborly .btnrow { border-top: 1px solid #eee; padding: 10px 0; }
.neighborly input.emoji { width: 56px; text-align: center; font-size: 1.2em; padding: 6px; }
.neighborly input.label { flex: 1; min-width: 200px; max-width: 460px; padding: 6px; }
.neighborly .toggle-row { display: flex; align-items: center; gap: 12px; margin: 4px 0 10px; }
.neighborly .toggle-text { font-size: 1.1em; }
.neighborly .switch { position: relative; display: inline-block; width: 58px; height: 32px; margin: 0; }
.neighborly .switch input { opacity: 0; width: 0; height: 0; }
.neighborly .slider { position: absolute; cursor: pointer; inset: 0; background: #bbb; border-radius: 32px; transition: background .2s; }
.neighborly .slider:before { content: ""; position: absolute; height: 24px; width: 24px; left: 4px; top: 4px; background: #fff; border-radius: 50%; transition: transform .2s; box-shadow: 0 1px 3px rgba(0,0,0,.3); }
.neighborly .switch input:checked + .slider { background: #0a7a2f; }
.neighborly .switch input:checked + .slider:before { transform: translateX(26px); }
.neighborly .switch input:focus-visible + .slider { outline: 2px solid #1565c0; outline-offset: 2px; }
.neighborly .notice { background: #e8f5e9; border: 1px solid #9ccc9f; padding: 8px 12px; border-radius: 6px; margin-bottom: 12px; }
</style>

<div class="neighborly">
<h2>Neighborly</h2>
<?php if ($notice) echo '<div class="notice">' . $h($notice) . '</div>'; ?>

<fieldset>
<legend>Status</legend>
<?php if ($cfg['listen_mode'] === 'command'): ?>
<form method="post" id="nbToggleForm" class="toggle-row">
  <input type="hidden" name="turn" id="nbTurn" value="<?php echo $cmdOn ? 'off' : 'on'; ?>">
  <label class="switch" title="Turn Neighborly on or off">
    <input type="checkbox" id="nbToggle"<?php echo $cmdOn ? ' checked' : ''; ?>>
    <span class="slider"></span>
  </label>
  <span class="toggle-text">Neighborly is <b id="nbState"><?php echo $cmdOn ? 'On' : 'Off'; ?></b></span>
</form>
<?php else: ?>
<p>Neighborly turns on <?php echo $cfg['listen_mode'] === 'always' ? '<b>all the time</b>' : 'whenever <b>a playlist is playing</b>'; ?> (change under When to listen).</p>
<?php endif; ?>
<p>Listening for neighbors: <span id="nbListen"><?php echo $listening ? '<span class="ok">Yes</span>' : '<span class="bad">No</span>'; ?><?php if (!empty($status['why'])) echo ' &mdash; ' . $h($status['why']); ?></span></p>
<p id="nbSiteRow"<?php echo ($listening || !empty($status['error'])) ? '' : ' style="display:none"'; ?>>Website: <span id="nbSite"><?php echo $connected ? '<span class="ok">Connected</span>' : '<span class="bad">Not connected</span>'; ?><?php if (!empty($status['error'])) echo ' &mdash; ' . $h($status['error']); ?></span></p>
<?php if (empty($status['version'])): ?>
<p class="bad" id="nbRestart">Restart FPP to finish updating Neighborly (the background part is still the old version).</p>
<?php endif; ?>
<p>Last neighbor request: <?php echo $h($ago(isset($status['last_request']) ? $status['last_request'] : 0)); ?>
<?php if (!empty($status['last_request_message'])) echo ' (' . $h($status['last_request_message']) . ': ' . $h($status['last_request_result']) . ')'; ?></p>
<?php if (!empty($cfg['site_url']) && !empty($cfg['device_key'])): ?>
<p><a href="<?php echo $h(rtrim($cfg['site_url'], '/') . '/log?key=' . urlencode($cfg['device_key'])); ?>" target="_blank">Open the request log</a> (who pressed what, and when)</p>
<?php endif; ?>
</fieldset>

<form method="post">
<fieldset>
<legend>When to listen</legend>
<select id="listen_mode" name="listen_mode">
  <option value="command"<?php echo $cfg['listen_mode'] === 'command' ? ' selected' : ''; ?>>Only when turned on by the Neighborly command (recommended)</option>
  <option value="playlist"<?php echo $cfg['listen_mode'] === 'playlist' ? ' selected' : ''; ?>>Whenever any playlist is playing</option>
  <option value="always"<?php echo $cfg['listen_mode'] === 'always' ? ' selected' : ''; ?>>All the time</option>
</select>
<p class="hint">For the Neighborly command: in your show playlist, add a <b>Command</b> entry at the start of the Lead In
with <b>Neighborly</b> set to <b>On</b>, and one in the Lead Out set to <b>Off</b>. While it's off, FPP doesn't contact
the website at all, and neighbors see that the show is off.</p>
</fieldset>

<fieldset>
<legend>Website</legend>
<label for="site_url">Website address</label>
<input type="text" id="site_url" name="site_url" placeholder="https://neighborly.yourname.workers.dev" value="<?php echo $h($cfg['site_url']); ?>">
<label for="device_key">Device key</label>
<input type="password" id="device_key" name="device_key" autocomplete="off" value="<?php echo $h($cfg['device_key']); ?>">
<div class="hint">The same DEVICE_KEY you set on the website.</div>
<?php
$info = @json_decode(@file_get_contents(__DIR__ . '/pluginInfo.json'), true);
$home = (is_array($info) && !empty($info['homeURL']) && strpos($info['homeURL'], 'csepesy') === false) ? $info['homeURL'] : '';
if ($home && empty($cfg['site_url'])):
?>
<div class="hint" style="margin-top:8px">No website yet? Open <a href="<?php echo $h($home); ?>#1-make-your-website" target="_blank">the setup steps</a>
and press <b>Deploy to Cloudflare</b>. It takes about 5 minutes and is free.</div>
<?php endif; ?>
</fieldset>

<fieldset>
<legend>Buttons for neighbors</legend>
<div class="hint">Each row is a button on the neighbors' page. Change the text or the emoji, pick the recording it plays
(upload recordings in Content Setup &rarr; File Manager &rarr; Audio), then Save. The website updates within a few seconds
of saving while Neighborly is on.</div>
<?php foreach ($buttons as $i => $b): $bid = $b['id']; $sel = isset($cfg['messages'][$bid]) ? $cfg['messages'][$bid] : ''; ?>
  <div class="btnrow">
    <input type="hidden" name="btn_id[<?php echo $i; ?>]" value="<?php echo $h($bid); ?>">
    <div class="row">
      <input type="text" class="emoji" name="btn_emoji[<?php echo $i; ?>]" value="<?php echo $h($b['emoji'] ?? ''); ?>" maxlength="8" aria-label="Emoji">
      <input type="text" class="label" name="btn_label[<?php echo $i; ?>]" value="<?php echo $h($b['label']); ?>" maxlength="60" aria-label="Button text">
    </div>
    <div class="row">
      <select name="btn_file[<?php echo $i; ?>]" aria-label="Recording for <?php echo $h($b['label']); ?>">
        <option value="">&mdash; choose a recording &mdash;</option>
        <?php foreach ($audio as $f): ?>
          <option value="<?php echo $h($f); ?>"<?php echo $f === $sel ? ' selected' : ''; ?>><?php echo $h($f); ?></option>
        <?php endforeach; ?>
      </select>
      <button type="submit" name="test" value="<?php echo $h($bid); ?>" class="buttons">Test</button>
      <?php if (count($buttons) > 1): ?><button type="submit" name="save" value="remove:<?php echo $i; ?>" class="buttons">Remove</button><?php endif; ?>
    </div>
  </div>
<?php endforeach; ?>
<?php if (count($buttons) < $maxButtons): ?><button type="submit" name="save" value="add" class="buttons">Add a button</button><?php endif; ?>
<div class="hint">Save first, then Test. Test plays the recording through the same steps a neighbor's tap does.</div>
</fieldset>

<fieldset>
<legend>Volume</legend>
<div class="row">
  <div><label for="duck_level">Music while talking</label><input type="number" min="0" max="100" id="duck_level" name="duck_level" value="<?php echo $h($cfg['duck_level']); ?>"> %</div>
  <div><label for="voice_level">Announcement</label><input type="number" min="0" max="100" id="voice_level" name="voice_level" value="<?php echo $h($cfg['voice_level']); ?>"> %</div>
  <div><label for="normal_level">Music normally</label><input type="number" min="0" max="100" id="normal_level" name="normal_level" value="<?php echo $h($cfg['normal_level']); ?>"> %</div>
</div>
<div class="hint">The song keeps playing: it fades down to "Music while talking", the announcement plays on top, then the song fades back up.
"Music normally" is only used if you've never moved the slot 1 fader in FPP's audio mixer; otherwise the mixer's level is restored.</div>
<details><summary>Advanced</summary>
<div class="row">
  <div><label for="music_slot">Show music slot</label><input type="number" min="1" max="5" id="music_slot" name="music_slot" value="<?php echo $h($cfg['music_slot']); ?>"></div>
  <div><label for="voice_slot">Announcement slot</label><input type="number" min="1" max="5" id="voice_slot" name="voice_slot" value="<?php echo $h($cfg['voice_slot']); ?>"></div>
</div>
</details>
</fieldset>

<button type="submit" name="save" value="1" class="buttons">Save settings</button>
</form>
</div>

<script>
(function () {
  var tog = document.getElementById('nbToggle');
  var esc = function (s) { return String(s).replace(/[&<>"']/g, function (c) { return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]; }); };
  function refresh() {
    fetch('/api/configfile/plugin.neighborly.status.json', { cache: 'no-store' }).then(function (r) { return r.ok ? r.json() : null; }).then(function (s) {
      if (!s) return;
      var on = !!s.listening;
      document.getElementById('nbListen').innerHTML = (on ? '<span class="ok">Yes</span>' : '<span class="bad">No</span>') + (s.why ? ' &mdash; ' + esc(s.why) : '');
      var fresh = s.last_poll && (Date.now() / 1000 - s.last_poll < 30);
      document.getElementById('nbSiteRow').style.display = (on || s.error) ? '' : 'none';
      document.getElementById('nbSite').innerHTML = (s.connected && fresh ? '<span class="ok">Connected</span>' : '<span class="bad">Not connected</span>') + (s.error ? ' &mdash; ' + esc(s.error) : '');
      var rs = document.getElementById('nbRestart'); if (rs && s.version) rs.style.display = 'none';
    }).catch(function () {});
  }
  if (tog) tog.addEventListener('change', function () {
    var want = tog.checked ? 'on' : 'off';
    document.getElementById('nbState').textContent = tog.checked ? 'On' : 'Off';
    tog.disabled = true;
    var fd = new FormData(); fd.append('turn', want); fd.append('ajax', '1');
    fetch(window.location.href, { method: 'POST', body: fd }).then(function () {
      tog.disabled = false;
      setTimeout(refresh, 2500); setTimeout(refresh, 5000);
    }).catch(function () { document.getElementById('nbTurn').value = want; document.getElementById('nbToggleForm').submit(); });
  });
  setInterval(refresh, 5000);
})();
</script>
