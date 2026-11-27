# LKS Cloud Computing Arena (AWS Cloud Quest / Skill Builder Style)

Lightweight, gamified cloud competition platform and real-time grading dashboard integrated with AWS Academy Learner Lab.

## Architecture & Paths
- **Deployment Root:** `/var/www/lks`
- **Database:** SQLite (`/var/www/lks/database/lomba.db`)
- **Python Virtual Environment Interpreter:** `/var/www/lks/venv/bin/python`
- **Grading Engine:** `/var/www/lks/engine/crawler.py` (invoked asynchronously by PHP via `exec()` with `crawl.lock`)
- **Domain:** `lks.wakhid.web.id`

## Default Judge Credentials
- **Username:** `admin`
- **Password:** `lks2027admin`
