<?php
session_start();

$valid_user = getenv('SIGNAGE_USER') ?: 'admin';
$valid_pass = getenv('SIGNAGE_PASS') ?: 'signage123';

$dataDir = getenv('SIGNAGE_DATA_DIR') ?: __DIR__;
if (!is_dir($dataDir)) {
    @mkdir($dataDir, 0775, true);
}
$dataFile = rtrim($dataDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'data.json';

$uploadDir = __DIR__ . DIRECTORY_SEPARATOR . 'uploads';
if (!is_dir($uploadDir)) {
    @mkdir($uploadDir, 0775, true);
}

function getDefaultData() {
    return [
        'updated_at' => time(),
        'media' => [],
        'slides' => [
            [
                'id' => 1,
                'heading' => 'Welcome to Digital Signage',
                'body' => 'Deployed on Render. Upload media or add slides from the Admin Module.',
                'duration' => 10
            ]
        ],
        'settings' => [
            'sync_interval' => 5,
            'transition' => 'fade',
            'ticker' => 'Digital Signage • Live Sync Active'
        ],
        'tvs' => []
    ];
}

function readData($file) {
    if (!file_exists($file)) {
        $def = getDefaultData();
        @file_put_contents($file, json_encode($def, JSON_PRETTY_PRINT), LOCK_EX);
        return $def;
    }
    $raw = @file_get_contents($file);
    $parsed = json_decode($raw, true);
    if (!is_array($parsed)) {
        return getDefaultData();
    }
    return array_merge(getDefaultData(), $parsed);
}

function writeData($file, $data) {
    $data['updated_at'] = time();
    @file_put_contents($file, json_encode($data, JSON_PRETTY_PRINT), LOCK_EX);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';

    if ($action === 'login') {
        $user = trim($_POST['username'] ?? '');
        $pass = trim($_POST['password'] ?? '');
        if ($user === $valid_user && $pass === $valid_pass) {
            $_SESSION['signage_auth'] = true;
            $_SESSION['signage_user'] = $user;
            echo json_encode(['ok' => true, 'user' => $user]);
        } else {
            http_response_code(401);
            echo json_encode(['ok' => false, 'message' => 'Invalid username or password.']);
        }
        exit;
    }

    if ($action === 'logout') {
        session_unset();
        session_destroy();
        echo json_encode(['ok' => true]);
        exit;
    }

    if (empty($_SESSION['signage_auth'])) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
        exit;
    }

    $data = readData($dataFile);

    if ($action === 'get_state') {
        echo json_encode(['ok' => true, 'data' => $data]);
        exit;
    }

    if ($action === 'upload_media') {
        $title = trim($_POST['media_title'] ?? 'Untitled Media');
        $duration = max(3, min(300, (int)($_POST['media_duration'] ?? 10)));

        if (empty($_FILES['media_file']['name']) || $_FILES['media_file']['error'] !== UPLOAD_ERR_OK) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'message' => 'Please select a valid image or video file.']);
            exit;
        }

        $origName = basename($_FILES['media_file']['name']);
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        $allowedImg = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        $allowedVid = ['mp4', 'webm', 'ogg'];

        if (!in_array($ext, array_merge($allowedImg, $allowedVid), true)) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'message' => 'Unsupported format. Use JPG, PNG, WEBP, GIF, MP4, or WEBM.']);
            exit;
        }

        $safeName = time() . '_' . preg_replace('/[^A-Za-z0-9._-]/', '_', $origName);
        $destPath = $uploadDir . DIRECTORY_SEPARATOR . $safeName;

        if (!move_uploaded_file($_FILES['media_file']['tmp_name'], $destPath)) {
            http_response_code(500);
            echo json_encode(['ok' => false, 'message' => 'Failed to save uploaded file to uploads/.']);
            exit;
        }

        $type = in_array($ext, $allowedVid, true) ? 'video' : 'image';
        array_unshift($data['media'], [
            'id' => (int)(microtime(true) * 1000),
            'title' => $title ?: $origName,
            'file' => 'uploads/' . $safeName,
            'filename' => $safeName,
            'type' => $type,
            'duration' => $duration
        ]);

        writeData($dataFile, $data);
        echo json_encode(['ok' => true, 'data' => $data]);
        exit;
    }

    if ($action === 'delete_media') {
        $id = (int)($_POST['id'] ?? 0);
        foreach ($data['media'] as $item) {
            if ((int)$item['id'] === $id && !empty($item['filename'])) {
                $target = $uploadDir . DIRECTORY_SEPARATOR . basename($item['filename']);
                if (file_exists($target)) {
                    @unlink($target);
                }
            }
        }
        $data['media'] = array_values(array_filter($data['media'], fn($m) => (int)$m['id'] !== $id));
        writeData($dataFile, $data);
        echo json_encode(['ok' => true, 'data' => $data]);
        exit;
    }

    if ($action === 'add_slide') {
        $heading = trim($_POST['heading'] ?? '');
        $body = trim($_POST['body'] ?? '');
        $duration = max(3, min(300, (int)($_POST['duration'] ?? 10)));
        if ($heading === '') {
            http_response_code(400);
            echo json_encode(['ok' => false, 'message' => 'Headline is required.']);
            exit;
        }
        array_unshift($data['slides'], [
            'id' => (int)(microtime(true) * 1000),
            'heading' => $heading,
            'body' => $body,
            'duration' => $duration
        ]);
        writeData($dataFile, $data);
        echo json_encode(['ok' => true, 'data' => $data]);
        exit;
    }

    if ($action === 'delete_slide') {
        $id = (int)($_POST['id'] ?? 0);
        $data['slides'] = array_values(array_filter($data['slides'], fn($s) => (int)$s['id'] !== $id));
        writeData($dataFile, $data);
        echo json_encode(['ok' => true, 'data' => $data]);
        exit;
    }

    if ($action === 'save_settings') {
        $data['settings']['sync_interval'] = max(2, min(120, (int)($_POST['sync_interval'] ?? 5)));
        $data['settings']['transition'] = in_array($_POST['transition'] ?? 'fade', ['fade', 'cut', 'slide'], true) ? $_POST['transition'] : 'fade';
        $data['settings']['ticker'] = trim($_POST['ticker'] ?? '');
        writeData($dataFile, $data);
        echo json_encode(['ok' => true, 'data' => $data]);
        exit;
    }

    if ($action === 'force_sync') {
        writeData($dataFile, $data);
        echo json_encode(['ok' => true, 'data' => $data]);
        exit;
    }
}

$isAuthenticated = !empty($_SESSION['signage_auth']);
$currentUser = $_SESSION['signage_user'] ?? $valid_user;
$initialData = readData($dataFile);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Admin Module • Digital Signage (Render)</title>
  <style>
    :root {
      --bg: #0f172a;
      --panel: #1e293b;
      --panel-2: #0b1220;
      --text: #f8fafc;
      --muted: #94a3b8;
      --accent: #38bdf8;
      --accent-2: #22c55e;
      --danger: #ef4444;
      --border: rgba(148, 163, 184, 0.2);
    }
    * { box-sizing: border-box; }
    body {
      margin: 0;
      font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
      background: var(--bg);
      color: var(--text);
      min-height: 100vh;
    }
    .d-none { display: none !important; }
    .login-wrap {
      min-height: 100vh;
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 24px;
      background: radial-gradient(circle at top, #1e293b 0%, #0f172a 70%);
    }
    .card {
      background: var(--panel);
      border: 1px solid var(--border);
      border-radius: 14px;
      padding: 24px;
      box-shadow: 0 12px 32px rgba(0, 0, 0, 0.35);
      margin-bottom: 18px;
    }
    .login-card { width: 100%; max-width: 400px; }
    .muted { color: var(--muted); font-size: 0.9rem; }
    .form-group { margin-bottom: 14px; }
    label { display: block; margin-bottom: 6px; font-size: 0.875rem; color: #cbd5e1; }
    input, select, textarea {
      width: 100%;
      padding: 10px 12px;
      border-radius: 8px;
      border: 1px solid var(--border);
      background: var(--panel-2);
      color: var(--text);
      font-size: 0.95rem;
    }
    .btn {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 8px;
      padding: 10px 16px;
      border-radius: 8px;
      border: 1px solid transparent;
      background: var(--accent);
      color: #06202a;
      font-weight: 600;
      font-size: 0.9rem;
      cursor: pointer;
      text-decoration: none;
    }
    .btn:hover { opacity: 0.92; }
    .btn-secondary { background: rgba(148, 163, 184, 0.16); color: var(--text); border-color: var(--border); }
    .btn-success { background: var(--accent-2); color: #052e16; }
    .btn-danger { background: var(--danger); color: #ffffff; }
    .alert-err {
      margin-top: 12px;
      padding: 10px 12px;
      border-radius: 8px;
      background: rgba(239, 68, 68, 0.15);
      border: 1px solid rgba(239, 68, 68, 0.4);
      color: #fca5a5;
      font-size: 0.88rem;
    }
    .app-shell { display: grid; grid-template-columns: 245px 1fr; min-height: 100vh; }
    @media (max-width: 820px) { .app-shell { grid-template-columns: 1fr; } }
    .sidebar {
      background: var(--panel-2);
      border-right: 1px solid var(--border);
      padding: 20px 14px;
      display: flex;
      flex-direction: column;
      gap: 8px;
    }
    .brand {
      font-weight: 700;
      font-size: 1.05rem;
      padding: 6px 10px 14px;
      border-bottom: 1px solid var(--border);
      margin-bottom: 6px;
    }
    .nav-btn {
      width: 100%;
      text-align: left;
      background: transparent;
      color: #cbd5e1;
      border: 1px solid transparent;
      border-radius: 8px;
      padding: 10px 12px;
      font-size: 0.92rem;
      cursor: pointer;
    }
    .nav-btn:hover { background: rgba(148, 163, 184, 0.1); }
    .nav-btn.active {
      background: rgba(56, 189, 248, 0.16);
      border-color: rgba(56, 189, 248, 0.4);
      color: var(--accent);
      font-weight: 600;
    }
    .main-content { padding: 24px; }
    .topbar {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      justify-content: space-between;
      gap: 12px;
      margin-bottom: 20px;
    }
    .stats-grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
      gap: 14px;
      margin-bottom: 20px;
    }
    .stat-box {
      background: var(--panel);
      border: 1px solid var(--border);
      border-radius: 12px;
      padding: 16px;
    }
    .stat-val { font-size: 1.5rem; font-weight: 700; margin-top: 4px; color: var(--accent); }
    .table-wrap { overflow-x: auto; margin-top: 14px; }
    table { width: 100%; border-collapse: collapse; font-size: 0.9rem; }
    th, td { text-align: left; padding: 10px 12px; border-bottom: 1px solid var(--border); }
    th { color: var(--muted); font-weight: 600; }
    .badge {
      display: inline-block;
      padding: 3px 9px;
      border-radius: 999px;
      font-size: 0.78rem;
      font-weight: 600;
    }
    .badge-on { background: rgba(34, 197, 94, 0.2); color: #86efac; }
    .badge-off { background: rgba(148, 163, 184, 0.2); color: #cbd5e1; }
    .toast-bar {
      position: fixed;
      right: 20px;
      bottom: 20px;
      background: #0f172a;
      color: #f8fafc;
      border: 1px solid var(--accent);
      padding: 12px 16px;
      border-radius: 10px;
      box-shadow: 0 10px 25px rgba(0, 0, 0, 0.45);
      z-index: 9999;
      font-size: 0.9rem;
    }
  </style>
</head>
<body>

  <section id="loginView" class="login-wrap <?= $isAuthenticated ? 'd-none' : '' ?>">
    <div class="card login-card">
      <h1 style="margin:0 0 6px; font-size:1.4rem;">Admin Module Login</h1>
      <p class="muted">Digital Signage • Render Docker</p>
      <form id="loginForm">
        <div class="form-group">
          <label for="loginUsername">Username</label>
          <input id="loginUsername" name="username" type="text" value="<?= htmlspecialchars($valid_user) ?>" required />
        </div>
        <div class="form-group">
          <label for="loginPassword">Password</label>
          <input id="loginPassword" name="password" type="password" placeholder="Enter password" required />
        </div>
        <button type="submit" class="btn" style="width:100%;">Sign In to Admin</button>
        <div id="loginError" class="alert-err d-none"></div>
      </form>
    </div>
  </section>

  <section id="dashboardView" class="app-shell <?= $isAuthenticated ? '' : 'd-none' ?>">
    <aside class="sidebar">
      <div class="brand">Signage Admin Module</div>
      <button type="button" class="nav-btn active" data-section="overview">Overview &amp; Connected TVs</button>
      <button type="button" class="nav-btn" data-section="media">Media Upload (Images/Video)</button>
      <button type="button" class="nav-btn" data-section="content">Announcement Slides</button>
      <button type="button" class="nav-btn" data-section="settings">Playback &amp; Ticker Settings</button>
      <div style="margin-top:auto; padding-top:12px; border-top:1px solid var(--border); display:flex; flex-direction:column; gap:8px;">
        <a href="tv.php?tv=Preview-Screen" target="_blank" class="btn btn-secondary">Open TV Module</a>
        <button type="button" id="logoutBtn" class="btn btn-danger">Logout</button>
      </div>
    </aside>

    <main class="main-content">
      <div class="topbar">
        <div>
          <h2 id="pageTitle" style="margin:0;">Overview &amp; Connected TVs</h2>
          <div class="muted">Signed in as <strong id="activeUserLabel"><?= htmlspecialchars($currentUser) ?></strong></div>
        </div>
        <div style="display:flex; gap:10px; flex-wrap:wrap;">
          <button type="button" id="refreshAllBtn" class="btn btn-secondary">Refresh Status</button>
          <button type="button" id="syncNowBtn" class="btn btn-success">Push Sync to TVs</button>
        </div>
      </div>

      <div id="section-overview" class="section-panel">
        <div class="stats-grid">
          <div class="stat-box">
            <div class="muted">Uploaded Media Files</div>
            <div id="statMediaCount" class="stat-val">0</div>
          </div>
          <div class="stat-box">
            <div class="muted">Text Slides</div>
            <div id="statSlideCount" class="stat-val">0</div>
          </div>
          <div class="stat-box">
            <div class="muted">Online Smart TVs</div>
            <div id="statTvCount" class="stat-val">0</div>
          </div>
        </div>

        <div class="card">
          <h3 style="margin-top:0;">Smart TV URL &amp; Live Heartbeat</h3>
          <p class="muted">
            Open on your Smart TV browser:<br />
            <code id="tvUrlHint" style="color:#38bdf8; font-size:0.95rem;">https://your-app.onrender.com/tv.php?tv=Main-TV</code>
          </p>
          <div class="table-wrap">
            <table>
              <thead>
                <tr>
                  <th>TV Name</th>
                  <th>Client IP</th>
                  <th>Status</th>
                  <th>Last Seen</th>
                </tr>
              </thead>
              <tbody id="tvTableBody"></tbody>
            </table>
          </div>
        </div>
      </div>

      <div id="section-media" class="section-panel d-none">
        <div class="card">
          <h3 style="margin-top:0;">Upload Image or Video for TV Playback</h3>
          <form id="mediaUploadForm" enctype="multipart/form-data">
            <div class="form-group">
              <label for="mediaTitle">Media Title</label>
              <input id="mediaTitle" name="media_title" type="text" placeholder="e.g., Promo Video or Poster" required />
            </div>
            <div class="form-group">
              <label for="mediaDuration">Display Duration in Seconds (for images)</label>
              <input id="mediaDuration" name="media_duration" type="number" min="3" max="300" value="10" required />
            </div>
            <div class="form-group">
              <label for="mediaFile">Select File (JPG, PNG, WEBP, GIF, MP4, WEBM)</label>
              <input id="mediaFile" name="media_file" type="file" accept="image/*,video/mp4,video/webm,video/ogg" required />
            </div>
            <button type="submit" class="btn">Upload &amp; Publish to TV</button>
          </form>

          <div class="table-wrap">
            <table>
              <thead>
                <tr>
                  <th>Title</th>
                  <th>Type</th>
                  <th>File</th>
                  <th>Duration</th>
                  <th>Action</th>
                </tr>
              </thead>
              <tbody id="mediaTableBody"></tbody>
            </table>
          </div>
        </div>
      </div>

      <div id="section-content" class="section-panel d-none">
        <div class="card">
          <h3 style="margin-top:0;">Create Announcement Slide</h3>
          <form id="contentForm">
            <div class="form-group">
              <label for="slideHeading">Headline</label>
              <input id="slideHeading" type="text" placeholder="e.g., Welcome to Our Center" required />
            </div>
            <div class="form-group">
              <label for="slideBody">Message Body</label>
              <textarea id="slideBody" rows="3" placeholder="Enter display text..."></textarea>
            </div>
            <div class="form-group">
              <label for="slideDuration">Duration (seconds)</label>
              <input id="slideDuration" type="number" min="3" max="300" value="10" required />
            </div>
            <button type="submit" class="btn btn-success">Publish Slide</button>
          </form>

          <div class="table-wrap">
            <table>
              <thead>
                <tr>
                  <th>Headline</th>
                  <th>Message</th>
                  <th>Duration</th>
                  <th>Action</th>
                </tr>
              </thead>
              <tbody id="contentTableBody"></tbody>
            </table>
          </div>
        </div>
      </div>

      <div id="section-settings" class="section-panel d-none">
        <div class="card">
          <h3 style="margin-top:0;">TV Sync &amp; Ticker Settings</h3>
          <form id="settingsForm">
            <div class="form-group">
              <label for="syncInterval">TV Sync Poll Interval (seconds)</label>
              <input id="syncInterval" type="number" min="2" max="120" value="5" />
            </div>
            <div class="form-group">
              <label for="transitionMode">Slide Transition</label>
              <select id="transitionMode">
                <option value="fade">Smooth Fade</option>
                <option value="cut">Instant Cut</option>
              </select>
            </div>
            <div class="form-group">
              <label for="tickerText">Bottom Scrolling Ticker Text (leave empty to hide)</label>
              <input id="tickerText" type="text" placeholder="Enter bottom ticker notice..." />
            </div>
            <button type="submit" class="btn">Save Settings</button>
          </form>
        </div>
      </div>
    </main>
  </section>

  <div id="toastBar" class="toast-bar d-none"></div>

  <script>
    (function () {
      let state = <?= json_encode($initialData, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;

      function showToast(msg) {
        const toast = document.getElementById('toastBar');
        toast.textContent = msg;
        toast.classList.remove('d-none');
        clearTimeout(showToast._t);
        showToast._t = setTimeout(() => toast.classList.add('d-none'), 2800);
      }

      function escapeHtml(str) {
        return String(str)
          .replace(/&/g, '&amp;')
          .replace(/</g, '&lt;')
          .replace(/>/g, '&gt;')
          .replace(/"/g, '&quot;');
      }

      async function apiPost(params) {
        const res = await fetch('index.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
          body: new URLSearchParams(params).toString()
        });
        return res.json();
      }

      window.loadAllData = async function loadAllData() {
        const res = await apiPost({ action: 'get_state' });
        if (res && res.ok && res.data) {
          state = res.data;
          renderAll();
        }
      };

      function renderAll() {
        const media = Array.isArray(state.media) ? state.media : [];
        const slides = Array.isArray(state.slides) ? state.slides : [];
        const tvs = state.tvs && typeof state.tvs === 'object' ? Object.values(state.tvs) : [];
        const nowSec = Math.floor(Date.now() / 1000);

        document.getElementById('statMediaCount').textContent = String(media.length);
        document.getElementById('statSlideCount').textContent = String(slides.length);

        const onlineCount = tvs.filter(t => (nowSec - Number(t.last_seen || 0)) <= 20).length;
        document.getElementById('statTvCount').textContent = String(onlineCount);

        const hint = document.getElementById('tvUrlHint');
        if (hint) {
          const base = window.location.href.replace(/index\.php.*$/i, '').replace(/\/$/, '');
          hint.textContent = base + '/tv.php?tv=Main-TV';
        }

        const tvBody = document.getElementById('tvTableBody');
        tvBody.innerHTML = '';
        if (tvs.length === 0) {
          tvBody.innerHTML = '<tr><td colspan="4" class="muted">No TV connected yet. Open <code>tv.php</code> on your TV browser to register.</td></tr>';
        } else {
          tvs.forEach(tv => {
            const age = Math.max(0, nowSec - Number(tv.last_seen || 0));
            const isOnline = age <= 20;
            const tr = document.createElement('tr');
            tr.innerHTML =
              '<td><strong>' + escapeHtml(tv.name || 'TV') + '</strong></td>' +
              '<td>' + escapeHtml(tv.ip || '—') + '</td>' +
              '<td><span class="badge ' + (isOnline ? 'badge-on' : 'badge-off') + '">' + (isOnline ? 'Online' : 'Offline') + '</span></td>' +
              '<td>' + age + 's ago</td>';
            tvBody.appendChild(tr);
          });
        }

        const mediaBody = document.getElementById('mediaTableBody');
        mediaBody.innerHTML = '';
        if (media.length === 0) {
          mediaBody.innerHTML = '<tr><td colspan="5" class="muted">No media uploaded yet.</td></tr>';
        } else {
          media.forEach(m => {
            const tr = document.createElement('tr');
            tr.innerHTML =
              '<td>' + escapeHtml(m.title) + '</td>' +
              '<td>' + escapeHtml(m.type) + '</td>' +
              '<td><code>' + escapeHtml(m.file) + '</code></td>' +
              '<td>' + (m.type === 'video' ? 'Full Video' : Number(m.duration || 10) + 's') + '</td>' +
              '<td><button type="button" class="btn btn-danger" data-del-media="' + m.id + '">Delete</button></td>';
            mediaBody.appendChild(tr);
          });
        }

        const slideBody = document.getElementById('contentTableBody');
        slideBody.innerHTML = '';
        if (slides.length === 0) {
          slideBody.innerHTML = '<tr><td colspan="4" class="muted">No announcement slides added.</td></tr>';
        } else {
          slides.forEach(s => {
            const tr = document.createElement('tr');
            tr.innerHTML =
              '<td>' + escapeHtml(s.heading) + '</td>' +
              '<td>' + escapeHtml(s.body || '') + '</td>' +
              '<td>' + Number(s.duration || 10) + 's</td>' +
              '<td><button type="button" class="btn btn-danger" data-del-slide="' + s.id + '">Delete</button></td>';
            slideBody.appendChild(tr);
          });
        }

        if (state.settings) {
          document.getElementById('syncInterval').value = state.settings.sync_interval || 5;
          document.getElementById('transitionMode').value = state.settings.transition || 'fade';
          document.getElementById('tickerText').value = state.settings.ticker || '';
        }
      }

      function switchSection(name) {
        document.querySelectorAll('.section-panel').forEach(p => {
          p.classList.toggle('d-none', p.id !== 'section-' + name);
        });
        document.querySelectorAll('.nav-btn[data-section]').forEach(b => {
          b.classList.toggle('active', b.getAttribute('data-section') === name);
        });
        const titles = {
          overview: 'Overview & Connected TVs',
          media: 'Media Upload (Images/Video)',
          content: 'Announcement Slides',
          settings: 'Playback & Ticker Settings'
        };
        document.getElementById('pageTitle').textContent = titles[name] || 'Dashboard';
      }

      document.getElementById('loginForm').addEventListener('submit', async (e) => {
        e.preventDefault();
        const errBox = document.getElementById('loginError');
        errBox.classList.add('d-none');
        const res = await apiPost({
          action: 'login',
          username: document.getElementById('loginUsername').value.trim(),
          password: document.getElementById('loginPassword').value
        });
        if (!res.ok) {
          errBox.textContent = res.message || 'Login failed.';
          errBox.classList.remove('d-none');
          return;
        }
        document.getElementById('activeUserLabel').textContent = res.user;
        document.getElementById('loginView').classList.add('d-none');
        document.getElementById('dashboardView').classList.remove('d-none');
        await window.loadAllData();
        showToast('Signed in.');
      });

      document.getElementById('logoutBtn').addEventListener('click', async () => {
        await apiPost({ action: 'logout' });
        document.getElementById('dashboardView').classList.add('d-none');
        document.getElementById('loginView').classList.remove('d-none');
        showToast('Logged out.');
      });

      document.getElementById('mediaUploadForm').addEventListener('submit', async (e) => {
        e.preventDefault();
        const formData = new FormData(e.target);
        formData.append('action', 'upload_media');
        const res = await fetch('index.php', { method: 'POST', body: formData });
        const json = await res.json();
        if (!json.ok) {
          showToast(json.message || 'Upload failed.');
          return;
        }
        state = json.data;
        renderAll();
        e.target.reset();
        document.getElementById('mediaDuration').value = '10';
        showToast('Media uploaded & synced to TVs.');
      });

      document.getElementById('contentForm').addEventListener('submit', async (e) => {
        e.preventDefault();
        const res = await apiPost({
          action: 'add_slide',
          heading: document.getElementById('slideHeading').value.trim(),
          body: document.getElementById('slideBody').value.trim(),
          duration: document.getElementById('slideDuration').value
        });
        if (res.ok) {
          state = res.data;
          renderAll();
          e.target.reset();
          document.getElementById('slideDuration').value = '10';
          showToast('Slide published.');
        }
      });

      document.getElementById('settingsForm').addEventListener('submit', async (e) => {
        e.preventDefault();
        const res = await apiPost({
          action: 'save_settings',
          sync_interval: document.getElementById('syncInterval').value,
          transition: document.getElementById('transitionMode').value,
          ticker: document.getElementById('tickerText').value
        });
        if (res.ok) {
          state = res.data;
          renderAll();
          showToast('Settings saved.');
        }
      });

      document.addEventListener('click', async (e) => {
        const nav = e.target.closest('.nav-btn[data-section]');
        if (nav) {
          switchSection(nav.getAttribute('data-section'));
          return;
        }
        if (e.target.closest('#refreshAllBtn')) {
          await window.loadAllData();
          showToast('Refreshed.');
          return;
        }
        if (e.target.closest('#syncNowBtn')) {
          const res = await apiPost({ action: 'force_sync' });
          if (res.ok) {
            state = res.data;
            renderAll();
            showToast('Sync pushed to all TVs.');
          }
          return;
        }
        const delMedia = e.target.closest('[data-del-media]');
        if (delMedia) {
          const res = await apiPost({ action: 'delete_media', id: delMedia.getAttribute('data-del-media') });
          if (res.ok) {
            state = res.data;
            renderAll();
            showToast('Media deleted.');
          }
          return;
        }
        const delSlide = e.target.closest('[data-del-slide]');
        if (delSlide) {
          const res = await apiPost({ action: 'delete_slide', id: delSlide.getAttribute('data-del-slide') });
          if (res.ok) {
            state = res.data;
            renderAll();
            showToast('Slide deleted.');
          }
        }
      });

      renderAll();
      setInterval(() => {
        if (!document.getElementById('dashboardView').classList.contains('d-none')) {
          window.loadAllData();
        }
      }, 8000);
    })();
  </script>
</body>
</html>
