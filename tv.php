<?php
$dataDir = getenv('SIGNAGE_DATA_DIR') ?: __DIR__;
$dataFile = rtrim($dataDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'data.json';

function loadSignageData($file) {
    if (!file_exists($file)) {
        return [
            'updated_at' => time(),
            'media' => [],
            'slides' => [
                [
                    'id' => 1,
                    'heading' => 'Digital Signage Ready',
                    'body' => 'Waiting for media or announcements from Admin Module.',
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
    $parsed = json_decode(@file_get_contents($file), true);
    return is_array($parsed) ? $parsed : [];
}

if (isset($_GET['poll'])) {
    header('Content-Type: application/json');
    header('Cache-Control: no-store, no-cache, must-revalidate');

    $tvName = preg_replace('/[^A-Za-z0-9 _-]/', '', $_GET['tv'] ?? 'Smart-TV');
    if ($tvName === '') {
        $tvName = 'Smart-TV';
    }
    $tvIp = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    $tvIp = trim(explode(',', $tvIp)[0]);
    $tvKey = md5($tvName . '|' . $tvIp);

    $data = loadSignageData($dataFile);
    if (!isset($data['tvs']) || !is_array($data['tvs'])) {
        $data['tvs'] = [];
    }
    $data['tvs'][$tvKey] = [
        'name' => $tvName,
        'ip' => $tvIp,
        'last_seen' => time()
    ];

    if (is_dir(dirname($dataFile))) {
        @file_put_contents($dataFile, json_encode($data, JSON_PRETTY_PRINT), LOCK_EX);
    }

    echo json_encode([
        'ok' => true,
        'updated_at' => $data['updated_at'] ?? 0,
        'media' => $data['media'] ?? [],
        'slides' => $data['slides'] ?? [],
        'settings' => $data['settings'] ?? ['sync_interval' => 5, 'transition' => 'fade', 'ticker' => '']
    ]);
    exit;
}

$tvLabel = htmlspecialchars($_GET['tv'] ?? 'Smart-TV');
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>TV Player • <?= $tvLabel ?></title>
  <style>
    * { box-sizing: border-box; }
    html, body {
      margin: 0;
      padding: 0;
      width: 100vw;
      height: 100vh;
      overflow: hidden;
      background: #000000;
      color: #ffffff;
      font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
    }
    #stage {
      position: relative;
      width: 100vw;
      height: 100vh;
      display: flex;
      align-items: center;
      justify-content: center;
      background: #020617;
      transition: opacity 0.45s ease;
    }
    #stage.fading { opacity: 0.15; }
    .media-full {
      width: 100%;
      height: 100%;
      object-fit: contain;
      background: #000000;
    }
    .slide-card {
      width: 86%;
      max-width: 1280px;
      padding: 56px;
      border-radius: 24px;
      background: radial-gradient(circle at top left, #1e293b, #0f172a);
      border: 2px solid rgba(56, 189, 248, 0.35);
      box-shadow: 0 24px 64px rgba(0, 0, 0, 0.65);
      text-align: center;
    }
    .slide-card h1 {
      margin: 0 0 20px;
      font-size: clamp(2rem, 4.5vw, 4.2rem);
      line-height: 1.15;
      color: #f8fafc;
    }
    .slide-card p {
      margin: 0;
      font-size: clamp(1.2rem, 2.3vw, 2.2rem);
      line-height: 1.5;
      color: #cbd5e1;
      white-space: pre-wrap;
    }
    .status-pill {
      position: fixed;
      top: 14px;
      right: 16px;
      padding: 6px 12px;
      border-radius: 999px;
      background: rgba(15, 23, 42, 0.72);
      border: 1px solid rgba(148, 163, 184, 0.25);
      font-size: 0.8rem;
      color: #94a3b8;
      z-index: 50;
    }
    .ticker-bar {
      position: fixed;
      left: 0;
      right: 0;
      bottom: 0;
      background: rgba(15, 23, 42, 0.92);
      border-top: 2px solid #38bdf8;
      padding: 12px 24px;
      font-size: clamp(1rem, 1.8vw, 1.5rem);
      font-weight: 600;
      color: #f8fafc;
      white-space: nowrap;
      overflow: hidden;
      z-index: 40;
    }
    .ticker-bar.hidden { display: none; }
  </style>
</head>
<body>
  <div id="statusPill" class="status-pill"><?= $tvLabel ?> • Syncing...</div>
  <div id="stage"></div>
  <div id="tickerBar" class="ticker-bar hidden"></div>

  <script>
    (function () {
      const params = new URLSearchParams(window.location.search);
      const tvName = params.get('tv') || 'Smart-TV';
      const stage = document.getElementById('stage');
      const statusPill = document.getElementById('statusPill');
      const tickerBar = document.getElementById('tickerBar');

      let playlist = [];
      let currentIndex = 0;
      let lastUpdatedAt = null;
      let syncIntervalSec = 5;
      let transitionMode = 'fade';
      let slideTimer = null;

      function buildPlaylist(data) {
        const items = [];
        const media = Array.isArray(data.media) ? data.media : [];
        const slides = Array.isArray(data.slides) ? data.slides : [];

        media.forEach(m => {
          items.push({
            kind: m.type === 'video' ? 'video' : 'image',
            src: m.file,
            title: m.title || '',
            duration: Number(m.duration || 10)
          });
        });

        slides.forEach(s => {
          items.push({
            kind: 'slide',
            heading: s.heading || '',
            body: s.body || '',
            duration: Number(s.duration || 10)
          });
        });

        if (items.length === 0) {
          items.push({
            kind: 'slide',
            heading: 'Digital Signage Connected',
            body: 'Upload media or add slides from the Admin panel.',
            duration: 10
          });
        }
        return items;
      }

      function nextItem() {
        if (playlist.length === 0) return;
        currentIndex = (currentIndex + 1) % playlist.length;
        playCurrent();
      }

      function playCurrent() {
        clearTimeout(slideTimer);
        if (playlist.length === 0) return;
        if (currentIndex >= playlist.length) currentIndex = 0;

        const item = playlist[currentIndex];
        if (transitionMode === 'fade') {
          stage.classList.add('fading');
        }

        setTimeout(() => {
          stage.innerHTML = '';

          if (item.kind === 'image') {
            const img = document.createElement('img');
            img.className = 'media-full';
            img.src = item.src;
            img.alt = item.title;
            img.onerror = () => nextItem();
            stage.appendChild(img);
            slideTimer = setTimeout(nextItem, Math.max(3, item.duration) * 1000);
          } else if (item.kind === 'video') {
            const vid = document.createElement('video');
            vid.className = 'media-full';
            vid.src = item.src;
            vid.autoplay = true;
            vid.muted = true;
            vid.playsInline = true;
            if (playlist.length === 1) {
              vid.loop = true;
            } else {
              vid.onended = () => nextItem();
            }
            vid.onerror = () => nextItem();
            stage.appendChild(vid);
            vid.play().catch(() => {
              slideTimer = setTimeout(nextItem, 10000);
            });
          } else {
            const card = document.createElement('div');
            card.className = 'slide-card';
            const h1 = document.createElement('h1');
            h1.textContent = item.heading;
            const p = document.createElement('p');
            p.textContent = item.body;
            card.appendChild(h1);
            if (item.body) card.appendChild(p);
            stage.appendChild(card);
            slideTimer = setTimeout(nextItem, Math.max(3, item.duration) * 1000);
          }

          stage.classList.remove('fading');
        }, transitionMode === 'fade' ? 180 : 0);
      }

      async function pollServer() {
        try {
          const res = await fetch('tv.php?poll=1&tv=' + encodeURIComponent(tvName) + '&_=' + Date.now());
          const data = await res.json();
          if (!data || !data.ok) return;

          statusPill.textContent = tvName + ' • Live';
          syncIntervalSec = Math.max(2, Number((data.settings && data.settings.sync_interval) || 5));
          transitionMode = (data.settings && data.settings.transition) || 'fade';

          const ticker = data.settings && data.settings.ticker ? String(data.settings.ticker).trim() : '';
          if (ticker) {
            tickerBar.textContent = ticker;
            tickerBar.classList.remove('hidden');
          } else {
            tickerBar.classList.add('hidden');
          }

          if (lastUpdatedAt !== data.updated_at) {
            lastUpdatedAt = data.updated_at;
            playlist = buildPlaylist(data);
            currentIndex = 0;
            playCurrent();
          }
        } catch (err) {
          statusPill.textContent = tvName + ' • Offline (Cached Loop)';
        } finally {
          setTimeout(pollServer, syncIntervalSec * 1000);
        }
      }

      pollServer();
    })();
  </script>
</body>
</html>
