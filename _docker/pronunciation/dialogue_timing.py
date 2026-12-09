"""Align the player's French word tokens to the finished dialogue recording."""
import unicodedata
from functools import lru_cache

import miniaudio
import numpy as np
import regex
from align import align, load

_model = lru_cache(maxsize=1)(load)
_speaker = regex.compile(r"^[^\S\r\n]*(?:[—–-][^\S\r\n]*)?(?:Léa|Lea|Paul)[^\S\r\n]*:", regex.I | regex.M)
_word = regex.compile(r"[\p{L}\p{N}][\p{L}\p{M}\p{N}]*(?:[’'‑-][\p{L}\p{N}][\p{L}\p{M}\p{N}]*)*")


def word_starts(path, text):
    # Keep one model word per displayed word, including apostrophes and compounds.
    words = _word.findall(_speaker.sub("", text))
    normalized = [unicodedata.normalize("NFC", word).replace("’", "'").replace("‑", "").replace("-", "") for word in words]
    track = miniaudio.decode_file(str(path), output_format=miniaudio.SampleFormat.FLOAT32, nchannels=1, sample_rate=16000)
    segments = align(*_model(), np.frombuffer(track.samples, dtype=np.float32), " ".join(normalized), lang="fr")
    starts = [round(segment["start"] * 1000) for segment in segments]
    if (len(starts) != len(words) or not starts or starts[0] < 0 or starts[-1] >= track.num_frames / 16
            or any(b <= a for a, b in zip(starts, starts[1:]))):
        raise ValueError("Не удалось определить начало каждого слова.")
    return starts
