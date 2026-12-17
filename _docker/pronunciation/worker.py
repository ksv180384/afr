"""Private Compose service. One GPU consumer, a durable queue and atomic MP3 publication."""
import hashlib
import json
import logging
import os
import re
from pathlib import Path
import secrets
import sqlite3
import tempfile
import threading
import time
from contextlib import closing
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from urllib.error import URLError
from urllib.parse import parse_qs, urlsplit

import lameenc
import miniaudio

import books
import comfy
import dialogues

OUTPUT = Path("/recordings")
DATABASE = "/queue/jobs.sqlite3"
wake = threading.Event()
connection_error = ""


def connect():
    db = sqlite3.connect(DATABASE, timeout=15)
    db.row_factory = sqlite3.Row
    return db


def destination(key, voice):
    return OUTPUT / key[:2] / f"{key}-{voice}.mp3"


def enqueue(items, replace, model):
    added = 0
    with closing(connect()) as db, db:
        db.execute("BEGIN IMMEDIATE")
        for item in items:
            text = item["text"]
            key = hashlib.sha256(text.encode()).hexdigest()
            for voice in item["voices"]:
                if voice not in comfy.REFERENCES:
                    raise ValueError("Неизвестный голос.")
                target = destination(key, voice)
                if not replace and target.is_file() and target.stat().st_size:
                    continue
                added += db.execute("""
                    INSERT INTO jobs (key, voice, text, seed, model) VALUES (?, ?, ?, ?, ?)
                    ON CONFLICT(key, voice) DO UPDATE SET prompt=NULL, error=NULL, retries=0, seed=excluded.seed, model=excluded.model
                    WHERE jobs.error IS NOT NULL OR jobs.model != excluded.model
                """, (key, voice, text, secrets.randbits(63), model)).rowcount
    wake.set()
    return added


def remove_recordings(keys):
    if not isinstance(keys, list) or not all(isinstance(key, str) and re.fullmatch(r"[a-f0-9]{64}", key) for key in keys):
        raise ValueError("Некорректный список фраз.")
    removed = 0
    with closing(connect()) as db, db:
        db.execute("BEGIN IMMEDIATE")
        for key in keys:
            for voice in comfy.REFERENCES:
                db.execute("DELETE FROM jobs WHERE key=? AND voice=?", (key, voice))
                try:
                    destination(key, voice).unlink()
                    removed += 1
                except FileNotFoundError:
                    pass
    return removed


class OverlongTake(ValueError):
    pass


def encode(audio, path, text):
    pcm = miniaudio.decode(audio, output_format=miniaudio.SampleFormat.SIGNED16, nchannels=1, sample_rate=24000)
    if not pcm.num_frames or not any(pcm.samples):
        raise ValueError("ComfyUI вернул пустую или беззвучную запись.")
    # Allow pauses, slow diction and numbers read out in full.
    limit = 2.0 + 0.22 * len(text) + 0.8 * sum(char.isdigit() for char in text)
    duration = pcm.num_frames / pcm.sample_rate
    if duration > limit:
        raise OverlongTake(f"Запись слишком длинная для этой фразы ({duration:.1f} с при лимите {limit:.1f} с).")
    encoder = lameenc.Encoder()
    encoder.set_channels(1)
    encoder.set_in_sample_rate(24000)
    encoder.set_bit_rate(48)
    encoder.set_quality(2)
    encoded = encoder.encode(pcm.samples.tobytes()) + encoder.flush()
    path.parent.mkdir(parents=True, exist_ok=True)
    with tempfile.NamedTemporaryFile(dir=path.parent, suffix=".part", delete=False) as tmp:
        staged = Path(tmp.name)
    try:
        staged.write_bytes(encoded)
        staged.chmod(0o644)
        os.replace(staged, path)
    finally:
        staged.unlink(missing_ok=True)


def job_keys(job):
    return job["key"], job["voice"], job["seed"]


def active(db, job):
    return db.execute("SELECT 1 FROM jobs WHERE key=? AND voice=? AND seed=?", job_keys(job)).fetchone() is not None


class Cancelled(Exception):
    pass


def cancel_prompt(prompt):
    try:
        comfy.request("/api/jobs/" + prompt + "/cancel", {})
    except (ValueError, OSError):
        logging.exception("Could not interrupt cancelled prompt %s", prompt)


def stop_recordings():
    with closing(connect()) as db, db:
        db.execute("BEGIN IMMEDIATE")
        prompts = db.execute("""SELECT DISTINCT prompt FROM jobs
                                WHERE voice != 'dialogue' AND prompt IS NOT NULL AND error IS NULL""").fetchall()
        stopped = db.execute("DELETE FROM jobs WHERE voice != 'dialogue'").rowcount
    for row in prompts:
        threading.Thread(target=cancel_prompt, args=(row["prompt"],), daemon=True).start()
    return stopped


def generate(db, job):
    dialogue = job["voice"] == "dialogue"
    prompt = job["prompt"]
    if not prompt:
        if not active(db, job):
            raise Cancelled()
        prompt = (comfy.submit_dialogue(job["text"], job["seed"], job["model"]) if dialogue
                  else comfy.submit(job["text"], job["voice"], job["seed"], job["model"]))
        with db:
            db.execute("UPDATE jobs SET prompt=? WHERE key=? AND voice=? AND seed=?", (prompt, *job_keys(job)))
    while True:
        if not active(db, job):
            cancel_prompt(prompt)
            raise Cancelled()
        output = "track" if dialogue else "3"
        audio = comfy.result(prompt, output)
        if audio is not None:
            break
        # A ComfyUI restart can discard its history and queue.
        queue = json.loads(comfy.request("/queue"))
        if not any(row[1] == prompt for name in ("queue_running", "queue_pending") for row in queue[name]):
            audio = comfy.result(prompt, output)
            if audio is None:
                raise ValueError("Задание исчезло из очереди ComfyUI. Повторите генерацию.")
            break
        time.sleep(2)
    return audio


def render(db, job):
    keys = (job["key"], job["voice"])
    if job["voice"] == "dialogue":
        path = dialogues.staged(job)
        if not path.is_file():
            dialogues.prepare(generate(db, job), path)
        if active(db, job):
            dialogues.publish(job, path, lambda: active(db, job))
    else:
        audio = generate(db, job)
        # Serialize publication with deletion and replacement of this take.
        with db:
            db.execute("BEGIN IMMEDIATE")
            if active(db, job):
                try:
                    encode(audio, destination(*keys), job["text"])
                except OverlongTake:
                    if job["retries"] >= 2:
                        raise
                    db.execute("""UPDATE jobs SET prompt=NULL, seed=?, retries=retries+1
                                  WHERE key=? AND voice=? AND seed=?""", (secrets.randbits(63), *job_keys(job)))
                    return
                db.execute("DELETE FROM jobs WHERE key=? AND voice=? AND seed=?", job_keys(job))
        return
    with db:
        db.execute("DELETE FROM jobs WHERE key=? AND voice=? AND seed=?", job_keys(job))
    if job["voice"] == "dialogue":
        path.unlink(missing_ok=True)


def consume():
    global connection_error
    with closing(connect()) as db:
        while True:
            job = db.execute("SELECT * FROM jobs WHERE error IS NULL ORDER BY (voice='dialogue') DESC, rowid LIMIT 1").fetchone()
            if job is None:
                wake.wait(3)
                wake.clear()
                continue
            try:
                render(db, job)
                connection_error = ""
            except Cancelled:
                if job["voice"] == "dialogue":
                    dialogues.staged(job).unlink(missing_ok=True)
            except (URLError, ConnectionError, TimeoutError) as exc:
                connection_error = "Очередь ждёт подключения к генератору или сайту."
                time.sleep(8)
            except Exception as exc:
                connection_error = ""
                with db:
                    db.execute("UPDATE jobs SET error=? WHERE key=? AND voice=? AND seed=?",
                               (str(exc)[:1000], *job_keys(job)))
                if job["voice"] == "dialogue":
                    dialogues.staged(job).unlink(missing_ok=True)


class Api(BaseHTTPRequestHandler):
    def reply(self, code, data):
        body = json.dumps(data, ensure_ascii=False).encode()
        self.send_response(code)
        self.send_header("Content-Type", "application/json")
        self.send_header("Content-Length", str(len(body)))
        self.end_headers()
        self.wfile.write(body)

    def do_GET(self):
        url = urlsplit(self.path)
        if url.path == "/dialogues/bulk":
            with closing(connect()) as db:
                jobs = db.execute("SELECT key, error FROM jobs WHERE voice='dialogue' AND bulk=1 ORDER BY rowid")
                pending = 0
                errors = {}
                for job in jobs:
                    if job["error"] is None:
                        pending += 1
                    else:
                        errors[job["key"].removeprefix("dialogue:")] = job["error"]
                return self.reply(200, {"pending": pending, "failed": len(errors), "errors": errors,
                                       "message": connection_error if pending else ""})
        if url.path == "/dialogues":
            lesson = parse_qs(url.query).get("lesson", [""])[0]
            if not lesson.isdecimal():
                return self.reply(422, {})
            with closing(connect()) as db:
                job = db.execute("SELECT text, model, prompt IS NOT NULL AS running, error FROM jobs WHERE key=?",
                                 (dialogues.key(lesson),)).fetchone()
                return self.reply(200, {"job": dict(job) if job else None, "message": connection_error if job else ""})
        if url.path != "/jobs":
            return self.reply(404, {})
        keys = parse_qs(url.query).get("keys", [""])[0].split(",")[:50]
        with closing(connect()) as db:
            marks = ",".join("?" for _ in keys)
            jobs = db.execute(f"SELECT key, voice, model, prompt IS NOT NULL AS running, error FROM jobs WHERE key IN ({marks})", keys)
            totals = db.execute("SELECT COUNT(*) AS total, COUNT(error) AS failed FROM jobs WHERE voice != 'dialogue'").fetchone()
            self.reply(200, {"jobs": [dict(row) for row in jobs], "pending": totals["total"] - totals["failed"],
                             "failed": totals["failed"], "message": connection_error if totals["total"] > totals["failed"] else ""})

    def do_POST(self):
        if self.path not in ("/books", "/jobs", "/jobs/stop", "/jobs/remove-recordings", "/dialogues", "/dialogues/bulk", "/dialogues/stop"):
            return self.reply(404, {})
        try:
            size = int(self.headers.get("Content-Length", 0))
            if not 0 < size <= 16 * 1024 * 1024:
                return self.reply(413, {})
            data = json.loads(self.rfile.read(size))
            if self.path == "/books":
                try:
                    return self.reply(200, books.excerpt(data))
                except (URLError, TimeoutError) as exc:
                    return self.reply(422, {"message": f"Проверьте подключение к ComfyUI. {exc}"})
            if self.path == "/jobs/stop":
                return self.reply(200, {"stopped": stop_recordings()})
            if self.path == "/jobs/remove-recordings":
                return self.reply(200, {"removed": remove_recordings(data["keys"])})
            if self.path == "/dialogues/stop":
                with closing(connect()) as db, db:
                    db.execute("BEGIN IMMEDIATE")
                    cancelled = db.execute("SELECT key, seed, prompt, error FROM jobs WHERE voice='dialogue' AND bulk=1").fetchall()
                    db.execute("DELETE FROM jobs WHERE voice='dialogue' AND bulk=1")
                for job in cancelled:
                    dialogues.staged(job).unlink(missing_ok=True)
                    if job["prompt"] and not job["error"]:
                        threading.Thread(target=cancel_prompt, args=(job["prompt"],), daemon=True).start()
                return self.reply(200, {"stopped": len(cancelled)})
            if self.path.startswith("/dialogues"):
                model = data.get("model", "qwen3-tts")
                if self.path == "/dialogues" or data["items"]:
                    comfy.check_model(model)
                with closing(connect()) as db, db:
                    db.execute("BEGIN IMMEDIATE")
                    if self.path.endswith("/bulk"):
                        added = []
                        errors = {}
                        for item in data["items"]:
                            try:
                                if dialogues.enqueue(db, item, model, bulk=True):
                                    added.append(item["lesson"])
                            except ValueError as exc:
                                errors[item["lesson"]] = str(exc)
                        result = {"added": added, "errors": errors}
                    else:
                        dialogues.enqueue(db, data, model)
                        result = {"queued": True}
                wake.set()
                return self.reply(202, result)
            model = data.get("model", "drama-3")
            if data["items"]:
                comfy.check_model(model)
            self.reply(202, {"added": enqueue(data["items"], data.get("replace") is True, model)})
        except (ValueError, KeyError, TypeError) as exc:
            self.reply(422, {"message": str(exc)})

    def log_message(self, *args):
        pass


if __name__ == "__main__":
    with closing(connect()) as db, db:
        db.execute("""CREATE TABLE IF NOT EXISTS jobs (
            key TEXT NOT NULL, voice TEXT NOT NULL, text TEXT NOT NULL, seed INTEGER NOT NULL,
            prompt TEXT, error TEXT, UNIQUE(key, voice))""")
        if "callback" not in [row["name"] for row in db.execute("PRAGMA table_info(jobs)")]:
            db.execute("ALTER TABLE jobs ADD COLUMN callback TEXT")
        if "bulk" not in [row["name"] for row in db.execute("PRAGMA table_info(jobs)")]:
            db.execute("ALTER TABLE jobs ADD COLUMN bulk INTEGER NOT NULL DEFAULT 0")
        if "model" not in [row["name"] for row in db.execute("PRAGMA table_info(jobs)")]:
            db.execute("ALTER TABLE jobs ADD COLUMN model TEXT NOT NULL DEFAULT 'qwen3-tts'")
        if "retries" not in [row["name"] for row in db.execute("PRAGMA table_info(jobs)")]:
            db.execute("ALTER TABLE jobs ADD COLUMN retries INTEGER NOT NULL DEFAULT 0")
    threading.Thread(target=consume, daemon=True).start()
    ThreadingHTTPServer(("", 8080), Api).serve_forever()
