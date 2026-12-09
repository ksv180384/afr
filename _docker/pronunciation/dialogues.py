"""Publish completed two-voice takes to the lesson editor, including after a worker restart."""
import json
import logging
import re
import secrets
import wave
from pathlib import Path
from urllib.error import HTTPError
from urllib.request import Request, urlopen

import miniaudio
import lameenc

import comfy
from dialogue_timing import word_starts


def key(lesson):
    return f"dialogue:{int(lesson)}"


def enqueue(db, data, model, bulk=False):
    lesson = int(data["lesson"])
    callback = data["callback"]
    if not callback.startswith(f"/api/v1/local/lesson-dialogues/{lesson}/") or not re.fullmatch(r"[A-Za-z0-9/?=&_%.-]+", callback):
        raise ValueError("Некорректный адрес сохранения диалога.")
    text = data["text"]
    if len(text) > 16000:
        raise ValueError("Диалог слишком длинный.")
    comfy.dialogue_lines(text)
    previous = db.execute("SELECT text, model, error FROM jobs WHERE key=?", (key(lesson),)).fetchone()
    if previous and previous["error"] is None:
        if previous["model"] != model:
            raise ValueError("Для этого занятия уже запущена озвучка другой моделью.")
        if not bulk and previous["text"] != text:
            raise ValueError("Для этого занятия уже озвучивается другой текст.")
        return False
    db.execute("""INSERT INTO jobs (key, voice, text, seed, callback, bulk, model) VALUES (?, 'dialogue', ?, ?, ?, ?, ?)
        ON CONFLICT(key, voice) DO UPDATE SET text=excluded.text, seed=excluded.seed, bulk=excluded.bulk,
        model=excluded.model, callback=excluded.callback, prompt=NULL, error=NULL""", (key(lesson), text, secrets.randbits(32), callback, bulk, model))
    return True


def staged(job):
    return Path("/queue") / f"dialogue-{job['key'].split(':')[1]}-{job['seed']}.wav"


def prepare(audio, path):
    rate = 24000
    pcm = miniaudio.decode(audio, output_format=miniaudio.SampleFormat.SIGNED16, nchannels=1, sample_rate=rate)
    if not pcm.num_frames or pcm.num_frames > rate * 300 or not any(pcm.samples):
        raise ValueError("Нужна запись со звуком длительностью до 5 минут.")
    partial = path.with_suffix(".part")
    try:
        with wave.open(str(partial), "wb") as track:
            track.setparams((1, 2, rate, 0, "NONE", "not compressed"))
            track.writeframes(pcm.samples.tobytes())
        partial.replace(path)
    finally:
        partial.unlink(missing_ok=True)


def mp3(path):
    with wave.open(str(path), "rb") as track:
        encoder = lameenc.Encoder()
        encoder.set_channels(1)
        encoder.set_in_sample_rate(track.getframerate())
        encoder.set_out_sample_rate(24000)
        encoder.set_bit_rate(64)
        encoder.set_quality(2)
        return encoder.encode(track.readframes(track.getnframes())) + encoder.flush()


def publish(job, path, active):
    boundary = secrets.token_hex(24)
    # A timing failure must not discard a good take. An editor can still mark it manually.
    try:
        starts = word_starts(path, job["text"])
    except Exception:
        logging.exception("Could not align %s", job["key"])
        starts = []
    if not active():
        return
    body = (f'--{boundary}\r\nContent-Disposition: form-data; name="text"\r\n\r\n{job["text"]}\r\n'
            f'--{boundary}\r\nContent-Disposition: form-data; name="word_starts_ms"\r\n\r\n{json.dumps(starts)}\r\n'
            f'--{boundary}\r\nContent-Disposition: form-data; name="file"; filename="dialogue.mp3"\r\n'
            'Content-Type: audio/mpeg\r\n\r\n').encode() + mp3(path) + f"\r\n--{boundary}--\r\n".encode()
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
