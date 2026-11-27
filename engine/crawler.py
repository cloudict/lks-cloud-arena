#!/usr/bin/env python3
"""
/var/www/lks/engine/crawler.py
Parallel AWS Academy Learner Lab Crawler & Grading Engine.
Uses fcntl file locking (crawl.lock) so executions never overlap.
"""
import os
import sys
import fcntl
import sqlite3
import importlib.util
from concurrent.futures import ThreadPoolExecutor, as_completed

APP_ROOT = os.path.abspath(os.path.join(os.path.dirname(__file__), '..'))
DB_PATH = os.path.join(APP_ROOT, 'database', 'lomba.db')
MODULES_DIR = os.path.join(APP_ROOT, 'modules')
LOCK_FILE = os.path.join(APP_ROOT, 'database', 'crawl.lock')

try:
    import boto3
except ImportError:
    boto3 = None


def load_grader(module_folder: str):
    grader_path = os.path.join(MODULES_DIR, module_folder, 'grader.py')
    if not os.path.exists(grader_path):
        return None
    spec = importlib.util.spec_from_file_location(f"grader_{module_folder}", grader_path)
    mod = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(mod)
    return mod


def grade_one(event_id: int, participant: dict, module: dict) -> list:
    if boto3 is None:
        return []
    ak = (participant.get('access_key') or '').strip()
    sk = (participant.get('secret_key') or '').strip()
    st = (participant.get('session_token') or '').strip()
    region = (participant.get('aws_region') or 'us-east-1').strip()
    p_code = participant['participant_code']
    m_folder = module['folder_name']
    m_dir = os.path.join(MODULES_DIR, m_folder)

    if not ak or not sk:
        return []

    grader = load_grader(m_folder)
    if grader is None or not hasattr(grader, 'evaluate'):
        return []

    try:
        session = boto3.Session(
            aws_access_key_id=ak,
            aws_secret_access_key=sk,
            aws_session_token=st if st else None,
            region_name=region,
        )
        results = grader.evaluate(session, m_dir, p_code)
        rows = []
        for r in (results or []):
            rows.append((
                event_id,
                participant['id'],
                module['id'],
                str(r.get('challenge_id', 'ch1')),
                str(r.get('challenge_name', 'Challenge')),
                int(r.get('max_points', 0)),
                int(r.get('earned_points', 0)),
                str(r.get('status', 'PENDING')),
                str(r.get('details', '')),
            ))
        return rows
    except Exception as exc:
        return [(
            event_id,
            participant['id'],
            module['id'],
            'system_error',
            'AWS Session / Grader Error',
            0,
            0,
            'ERROR',
            str(exc)[:250],
        )]


def main():
    os.makedirs(os.path.dirname(LOCK_FILE), exist_ok=True)
    lock_fp = open(LOCK_FILE, 'w')
    try:
        fcntl.flock(lock_fp, fcntl.LOCK_EX | fcntl.LOCK_NB)
    except BlockingIOError:
        # Another crawl is already running
        sys.exit(0)

    try:
        if not os.path.exists(DB_PATH):
            return
        conn = sqlite3.connect(DB_PATH, timeout=10)
        conn.row_factory = sqlite3.Row
        cur = conn.cursor()

        events = cur.execute("SELECT id FROM events WHERE status = 'ACTIVE'").fetchall()
        if not events:
            return

        all_rows = []
        tasks = []
        with ThreadPoolExecutor(max_workers=10) as pool:
            for ev in events:
                ev_id = ev['id']
                participants = [dict(r) for r in cur.execute(
                    "SELECT * FROM participants WHERE event_id = ?", (ev_id,)
                ).fetchall()]
                modules = [dict(r) for r in cur.execute(
                    """SELECT m.* FROM modules m
                       JOIN event_modules em ON em.module_id = m.id
                       WHERE em.event_id = ? AND em.is_active = 1""",
                    (ev_id,)
                ).fetchall()]

                for p in participants:
                    for m in modules:
                        tasks.append(pool.submit(grade_one, ev_id, p, m))

            for fut in as_completed(tasks):
                res = fut.result()
                if res:
                    all_rows.extend(res)

        if all_rows:
            cur.executemany(
                """INSERT INTO challenge_scores
                   (event_id, participant_id, module_id, challenge_id, challenge_name,
                    max_points, earned_points, status, details, updated_at)
                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, datetime('now'))
                   ON CONFLICT(event_id, participant_id, module_id, challenge_id)
                   DO UPDATE SET
                     challenge_name = excluded.challenge_name,
                     max_points = excluded.max_points,
                     earned_points = excluded.earned_points,
                     status = excluded.status,
                     details = excluded.details,
                     updated_at = CASE
                       WHEN challenge_scores.earned_points != excluded.earned_points
                         OR challenge_scores.status != excluded.status
                       THEN datetime('now')
                       ELSE challenge_scores.updated_at
                     END""",
                all_rows,
            )
            conn.commit()
        conn.close()
    finally:
        fcntl.flock(lock_fp, fcntl.LOCK_UN)
        lock_fp.close()


if __name__ == '__main__':
    main()
