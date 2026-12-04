"""Publish completed two-voice takes to the lesson editor, including after a worker restart."""
import json
import re
import secrets
import wave
from pathlib import Path
from urllib.error import HTTPError
from urllib.request import Request, urlopen

import miniaudio

import comfy


def key(lesson):
    return f"dialogue:{int(lesson)}"


def enqueue(db, data):
    lesson = int(data["lesson"])
    callback = data["callback"]
    if not callback.startswith(f"/api/v1/local/lesson-dialogues/{lesson}/") or not re.fullmatch(r"[A-Za-z0-9/?=&_%.-]+", callback):
        raise ValueError("Некорректный адрес сохранения диалога.")
    text = data["text"]
    if len(text) > 16000:
        raise ValueError("Диалог слишком длинный.")
    comfy.dialogue_script(text)
    with db:
        db.execute("BEGIN IMMEDIATE")
        previous = db.execute("SELECT text, error FROM jobs WHERE key=?", (key(lesson),)).fetchone()
        if previous and previous["error"] is None:
            if previous["text"] != text:
                raise ValueError("Для этого занятия уже озвучивается другой текст.")
            return
        db.execute("""INSERT INTO jobs (key, voice, text, seed, callback) VALUES (?, 'dialogue', ?, ?, ?)
            ON CONFLICT(key, voice) DO UPDATE SET text=excluded.text, seed=excluded.seed,
            callback=excluded.callback, prompt=NULL, error=NULL""", (key(lesson), text, secrets.randbits(32), callback))


def staged(job):
    return Path("/queue") / f"dialogue-{job['key'].split(':')[1]}-{job['seed']}.wav"


def prepare(audio, path):
    rate = 24000
    pcm = miniaudio.decode(audio, output_format=miniaudio.SampleFormat.SIGNED16, nchannels=1, sample_rate=rate)
    if not pcm.num_frames or pcm.num_frames > rate * 300 or not any(pcm.samples):
        raise ValueError("Нужна запись со звуком длительностью до 5 минут.")
    if pcm.num_frames * 2 + 44 > 10 * 1024 * 1024:
        rate = 16000
        pcm = miniaudio.decode(audio, output_format=miniaudio.SampleFormat.SIGNED16, nchannels=1, sample_rate=rate)
    partial = path.with_suffix(".part")
    try:
        with wave.open(str(partial), "wb") as track:
            track.setparams((1, 2, rate, 0, "NONE", "not compressed"))
            track.writeframes(pcm.samples.tobytes())
        partial.replace(path)
    finally:
        partial.unlink(missing_ok=True)


def publish(job, path):
    boundary = secrets.token_hex(24)
    body = (f'--{boundary}\r\nContent-Disposition: form-data; name="text"\r\n\r\n{job["text"]}\r\n'
            f'--{boundary}\r\nContent-Disposition: form-data; name="file"; filename="dialogue.wav"\r\n'
            'Content-Type: audio/wav\r\n\r\n').encode() + path.read_bytes() + f"\r\n--{boundary}--\r\n".encode()
    request = Request("http://afr-nginx" + job["callback"], body,
                      {"Accept": "application/json", "Content-Type": "multipart/form-data; boundary=" + boundary})
    try:
        with urlopen(request, timeout=30) as response:
            if json.load(response).get("saved") is not True:
                raise ValueError("Сайт не подтвердил сохранение записи.")
    except HTTPError as exc:
        if exc.code >= 500 or exc.code == 429:
            raise ConnectionError("Сайт пока не принял запись.") from exc
        raise ValueError("Не удалось прикрепить запись. Обновите редактор и проверьте актуальную версию диалога.") from exc
