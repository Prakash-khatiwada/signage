RENDER DEPLOYMENT PACKAGE (DIGITAL SIGNAGE)
============================================

Files included:
- index.php        (Admin module using SIGNAGE_USER / SIGNAGE_PASS / SIGNAGE_DATA_DIR env vars)
- tv.php           (Full-screen TV player + heartbeat polling + X-Forwarded-For IP detection)
- Dockerfile       (PHP 8.2 + Apache configured for Render's dynamic $PORT)
- render-start.sh  (Startup script binding Apache to $PORT and preparing data directory)
- render.yaml      (Blueprint config for Render Web Service)
- .dockerignore    (Excludes local runtime artifacts)
- uploads/.gitkeep

Deploy steps:
1. Push these files to a GitHub repository.
2. In Render, create a New Web Service from the repo (Runtime: Docker).
3. Set environment variables:
     SIGNAGE_USER = your admin username
     SIGNAGE_PASS = your strong password
     SIGNAGE_DATA_DIR = /var/data (if using a paid Render Disk mounted at /var/data)
4. Note on Free Tier: Container filesystem resets on redeploy/restart; for durable
   data.json + uploads across restarts, attach a Render Disk or migrate to DB + object storage.
