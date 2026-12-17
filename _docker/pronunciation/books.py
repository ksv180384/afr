"""Generate one editable book excerpt. All MP3 frames are 24 kHz mono CBR."""
import base64
import hashlib
import json
import re
import secrets
import tempfile
from pathlib import Path

import lameenc
import miniaudio
import numpy as np

import comfy
from dialogue_timing import word_starts


# «Старый хищник», a synthetic Drama 3 take. Keep book roles out of the vocabulary queue.
WOLF_REFERENCE = (
    "AFR_Wolf_3_reference.flac",
    "C’est pour mieux t’écouter, mon enfant ! C’est pour te manger !",
)
WOLF_STYLE = "male husky older French voice, sly, raspy, speaks in a conspiratorial half whisper, smiling with malice"
BOOK_REFERENCES = {
    "wolf": WOLF_REFERENCE,
    "fairy": (
        "AFR_Cendrillon_Fee.flac",
        "Tu voudrais bien aller au bal, n’est-ce pas ? Va dans le jardin et apporte-moi une citrouille.",
    ),
    "elder": (
        "AFR_Cendrillon_Ainee.flac",
        "Moi, je mettrai mon habit de velours rouge et ma garniture d’Angleterre.",
    ),
    "younger": (
        "AFR_Cendrillon_Cadette.flac",
        "Moi, je n’aurai que ma jupe ordinaire. Mais je mettrai mon manteau à fleurs d’or.",
    ),
    "cat": (
        "AFR_Chat_Botte.flac",
        "Ne vous affligez point, mon maître. Donnez-moi un sac et une paire de bottes, et vous verrez !",
    ),
    "king": (
        "AFR_Chat_Roi.flac",
        "Dis à ton maître que je le remercie et qu’il me fait plaisir. Voilà un fort bel héritage !",
    ),
    "ogre": (
        "AFR_Chat_Ogre.flac",
        "Cela est vrai. Vous allez me voir devenir un lion. Impossible ? Vous allez voir !",
    ),
    "marquis": (
        "AFR_Chat_Marquis.flac",
        "Mes frères pourront gagner leur vie honnêtement en se mettant ensemble. Et moi, que deviendrai-je ?",
    ),
    "villager": (
        "AFR_Chat_Paysan.flac",
        "Ce pré appartient à monsieur le marquis de Carabas. Ces terres sont à lui, sire !",
    ),
    "loisel": (
        "AFR_Parure_Loisel.flac",
        "Regarde, ma chérie, j’ai une bonne nouvelle. Le ministre nous invite à la soirée de lundi. Tu viendras avec moi ?",
    ),
    "forestier": (
        "AFR_Parure_Forestier.flac",
        "Ma chère amie, tu peux choisir ce qui te plaît. Regarde aussi dans ce petit coffret, près de la glace.",
    ),
    "jeweller": (
        "AFR_Parure_Bijoutier.flac",
        "Puis-je voir cet écrin, madame ? Un instant, je vais consulter mon registre. Je vous en prie, asseyez-vous.",
    ),
}


def level_book_voice(samples):
    """Match the volume of quiet takes to the reader without changing pitch or timing."""
    signal = np.asarray(samples, dtype=np.float32)
    rms = max(1.0, float(np.mean(signal ** 2) ** .5))
    peak = max(1.0, float(np.max(np.abs(signal))))
    gain = min(6.0, 3900 / rms, 30000 / peak)
    return (signal * gain).astype("<i2").tobytes()


def voice_parts(text, voice, narration):
    """Keep author interjections in Paul's voice, even within character dialogue."""
    if not narration:
        return [(voice, text)]
    if text.count(narration) != 1:
        raise ValueError("Проверьте границы слов автора.")
    before, _, after = text.partition(narration)
    return [(v, part.strip()) for v, part in [(voice, before), ("paul", narration), (voice, after)]
            if any(c.isalnum() for c in part)]


def speech_text(text):
    spoken = " ".join(text.strip("«»— ").split())
    # A parenthetical narrator interjection is recorded as a separate line.
    if spoken.startswith("(") and spoken.endswith(")"):
        spoken = spoken[1:-1].strip()
    # Use the same silent final s for the marquis in all voices.
    spoken = re.sub(r"\bCarabas\b", "Caraba", spoken)
    # A trailing dialogue colon can make the model invent the next line.
    if spoken.endswith((':', ';', ',')):
        spoken = spoken[:-1].rstrip() + '.'
    elif spoken and spoken[-1].isalnum():
        spoken += '.'
    return spoken.replace("long-tems", "longtemps").replace("enfans", "enfants").replace("complaisans", "complaisants")


def submit_parts(parts):
    # Each part has one connected voice. A narrator inside dialogue stays independent.
    references = dict(comfy.REFERENCES)
    for voice, _ in parts:
        if voice in BOOK_REFERENCES:
            references[voice] = BOOK_REFERENCES[voice]
    graph = {}
    for i, (voice, text) in enumerate(parts):
        line = speech_text(text)
        if voice == "wolf":
            line = f"[{WOLF_STYLE}] {line}"
        script = f"<|speaker:0|> {line} [language: fr]"
        branch = comfy.drama_graph(script, secrets.randbits(48), (voice,), references)
        codes = branch.pop("codes")
        decode = branch.pop("dialogue")
        graph.update(branch)
        graph[f"codes{i}"] = codes
        decode["inputs"]["codes"] = [f"codes{i}", 0]
        graph[f"decode{i}"] = decode
        output = "3" if len(parts) == 1 else f"take{i}"
        graph[output] = {"class_type": "PreviewAudio", "inputs": {"audio": [f"decode{i}", 0]}}
    return json.loads(comfy.request("/prompt", {"prompt": graph}))["prompt_id"]


def excerpt(data):
    text = data["fr"].strip()
    voice = data["voice"]
    if not text or len(text) > 1200 or (voice not in BOOK_REFERENCES and voice not in comfy.REFERENCES):
        raise ValueError("Проверьте текст и голос отрывка.")
    parts = voice_parts(text, voice, data.get("narration"))
    if not data.get("prompt"):
        return {"prompt": submit_parts(parts)}
    if not re.fullmatch(r"[a-fA-F0-9-]{36}", data["prompt"]):
        raise ValueError("Неверный номер задания ComfyUI.")
    clips = []
    for i, (role, phrase) in enumerate(parts):
        audio = comfy.result(data["prompt"], "3" if len(parts) == 1 else f"take{i}")
        if audio is None:
            return {"pending": True}
        pcm = miniaudio.decode(audio, output_format=miniaudio.SampleFormat.SIGNED16, nchannels=1, sample_rate=24000)
        if not any(pcm.samples) or pcm.num_frames / 24000 > 2 + len(phrase) * .22:
            raise ValueError("Проверьте длительность дубля. Попробуйте озвучить заново.")
        clips.append(level_book_voice(pcm.samples) if role in BOOK_REFERENCES else pcm.samples.tobytes())
    encoder = lameenc.Encoder()
    encoder.set_channels(1)
    encoder.set_in_sample_rate(24000)
    encoder.set_bit_rate(64)
    encoder.set_quality(2)
    raw = bytes(encoder.encode(bytes(7200).join(clips) + bytes(9600)) + encoder.flush())
    with tempfile.TemporaryDirectory() as folder:
        path = Path(folder) / "take.mp3"
        path.write_bytes(raw)
        starts = word_starts(path, text)
    # No ID3 or VBR headers. At 64 kbps each millisecond takes exactly 8 bytes.
    return {"audio": base64.b64encode(raw).decode(), "take": hashlib.sha256(raw).hexdigest(),
            "ms": len(raw) // 8, "starts": starts}
