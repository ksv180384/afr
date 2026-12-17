"""Render a take using a reference selected in the V3 voice workflow."""
import json
import os
import re
from urllib.error import HTTPError
from urllib.parse import urlencode
from urllib.request import Request, urlopen

BASE = os.environ.get("COMFYUI_URL", "http://127.0.0.1:8188").rstrip("/")
DRAMA_MODEL = "drama3_w4a8experts_bf16.safetensors"
DRAMA_CODEC = "drama3_codec.safetensors"
REFERENCES = {
    "lea": ("Lea_reference.flac", "Bonjour, je m’appelle Léa. Aujourd’hui, je suis contente de te rencontrer. J’aime apprendre les langues et parler avec mes amis. Et toi, comment vas-tu ?"),
    "paul": ("Paul_reference.flac", "Bonjour, je m’appelle Paul. Je suis français et j’habite à Lyon. J’aime découvrir de nouvelles choses et apprendre les langues étrangères. Je suis ravi de faire ta connaissance."),
}


def request(path, data=None):
    body = json.dumps(data).encode() if data is not None else None
    req = Request(BASE + path, body, {"Content-Type": "application/json"})
    try:
        with urlopen(req, timeout=30) as result:
            return result.read()
    except HTTPError as exc:
        body = exc.read(65536).decode(errors="replace")
        try:
            response = json.loads(body)
        except ValueError:
            response = {}
        detail = ""
        if isinstance(response, dict):
            errors = response.get("node_errors")
            if isinstance(errors, dict):
                for node in errors.values():
                    issues = node.get("errors") if isinstance(node, dict) else None
                    if isinstance(issues, list) and issues:
                        detail = comfy_error_text(issues[0])
                        if detail:
                            break
            detail = detail or comfy_error_text(response.get("error")) or comfy_error_text(response)
        if not detail and (exc.headers or {}).get("Content-Type", "").startswith("text/plain"):
            detail = body.strip()
        raise ValueError(f"ComfyUI (HTTP {exc.code}). {detail[:1000] or 'Не удалось обработать запрос.'}") from exc


def comfy_error_text(error):
    if isinstance(error, str):
        return error.strip()
    if not isinstance(error, dict):
        return ""
    parts = (error.get("message"), error.get("details"))
    return " ".join(part.strip() for part in parts if isinstance(part, str) and part.strip())


def submit(text, voice, seed, model="qwen3-tts"):
    if model == "drama-3":
        role = "Léa" if voice == "lea" else "Paul"
        # Give isolated vocabulary items a sentence ending in the spoken prompt.
        spoken = text + "." if text[-1:].isalnum() else text
        graph = drama_dialogue([(role, spoken)], seed, voices=(voice,))
        graph["3"] = {"class_type": "PreviewAudio", "inputs": {"audio": ["dialogue", 0]}}
        return json.loads(request("/prompt", {"prompt": graph}))["prompt_id"]
    filename, transcript = REFERENCES[voice]
    graph = {
        "1": {"class_type": "LoadAudio", "inputs": {"audio": filename}},
        "2": {"class_type": "FB_Qwen3TTSVoiceClone", "inputs": {
            "ref_audio": ["1", 0], "ref_text": transcript, "target_text": text,
            "model_choice": "1.7B", "device": "cuda", "precision": "bf16", "attention": "sdpa",
            "language": "French", "x_vector_only": False, "seed": seed, "max_new_tokens": 2048,
            "top_p": 0.85, "top_k": 20, "temperature": 0.6, "repetition_penalty": 1.05,
        }},
        "3": {"class_type": "PreviewAudio", "inputs": {"audio": ["2", 0]}},
    }
    return json.loads(request("/prompt", {"prompt": graph}))["prompt_id"]


def dialogue_lines(text):
    lines = []
    for line in text.splitlines():
        line = line.strip().removeprefix("—").removeprefix("–").removeprefix("-").strip().removesuffix("\\").strip()
        if not line:
            continue
        named = re.match(r"^(Léa|Lea|Paul)\s*:\s*(.*)$", line, re.I)
        role = ("Léa", "Paul")[len(lines) % 2]
        if named:
            role = "Paul" if named[1].lower() == "paul" else "Léa"
            line = named[2].strip()
        if not line:
            raise ValueError("Добавьте текст после имени персонажа.")
        lines.append((role, line))
    if not lines:
        raise ValueError("Добавьте хотя бы одну реплику.")
    return lines


def qwen_dialogue(lines, seed):
    # API form of french-dialogue.json: two clone prompts, a role bank and one merged track.
    graph = {}
    settings = {"model_choice": "1.7B", "device": "cuda", "precision": "bf16", "attention": "sdpa"}
    roles = {}
    for index, (voice, role) in enumerate([("lea", "Léa"), ("paul", "Paul")], start=1):
        source, clone = f"audio{index}", f"voice{index}"
        filename, transcript = REFERENCES[voice]
        graph[source] = {"class_type": "LoadAudio", "inputs": {"audio": filename}}
        graph[clone] = {"class_type": "FB_Qwen3TTSVoiceClonePrompt", "inputs": {
            **settings, "ref_audio": [source, 0], "ref_text": transcript, "x_vector_only": False,
        }}
        roles.update({f"role_name_{index}": role, f"prompt_{index}": [clone, 0]})
    graph["roles"] = {"class_type": "FB_Qwen3TTSRoleBank", "inputs": roles}
    graph["dialogue"] = {"class_type": "FB_Qwen3TTSDialogueInference", "inputs": {
        **settings, "role_bank": ["roles", 0], "script": "\n".join(f"{role}: {line}" for role, line in lines), "language": "French",
        "pause_linebreak": 0.3, "period_pause": 0, "comma_pause": 0, "question_pause": 0, "hyphen_pause": 0,
        "merge_outputs": True, "batch_size": 1, "seed": seed, "max_new_tokens_per_line": 2048,
        "top_p": 0.9, "top_k": 30, "temperature": 0.75, "repetition_penalty": 1.05,
    }}
    return graph


def drama_dialogue(lines, seed, voices=("lea", "paul")):
    slots = {("Léa" if voice == "lea" else "Paul"): index for index, voice in enumerate(voices)}
    script = "\n".join(f"<|speaker:{slots[role]}|> {line} [language: fr]" for role, line in lines)
    return drama_graph(script, seed, voices, REFERENCES)


def drama_graph(script, seed, voices, references):
    graph = {
        "model": {"class_type": "Drama3Loader", "inputs": {
            "model_name": DRAMA_MODEL, "experts": "in RAM", "expert_cache_gb": 0.0,
            "second_gpu": "none", "split_layer": 0, "pin_experts": True}},
        "codec": {"class_type": "Drama3CodecLoader", "inputs": {"codec_name": DRAMA_CODEC}},
    }
    inputs = {
        "model": ["model", 0], "seed": seed, "temperature": 1.0, "top_p": 0.9, "top_k": 0,
        "max_frames": 0, "split_long_text": True, "speakers": "one take per line", "voice_guidance": 0.0,
        "text": script,
    }
    # Keep reference branches in every prompt so ComfyUI retains their cached
    # encodings across runs of a single speaker. Only connected voices are executed.
    for index, (voice, (filename, transcript)) in enumerate(references.items()):
        source = f"audio{index}"
        graph[source] = {"class_type": "LoadAudio", "inputs": {"audio": filename}}
        graph[voice] = {"class_type": "Drama3EncodeVoice", "inputs": {
            "codec": ["codec", 0], "audio": [source, 0], "transcript": transcript}}
    for slot, voice in enumerate(voices):
        inputs[f"voices.voice{slot}"] = [voice, 0]
    graph["codes"] = {"class_type": "Drama3Generate", "inputs": inputs}
    graph["dialogue"] = {"class_type": "Drama3Decode", "inputs": {
        "codec": ["codec", 0], "codes": ["codes", 0], "shorten_long_pauses": True}}
    return graph


DIALOGUE_MODELS = {"qwen3-tts": qwen_dialogue, "drama-3": drama_dialogue}


def check_model(model):
    if model not in DIALOGUE_MODELS:
        raise ValueError("Выберите Qwen3-TTS или Drama 3.")
    if model != "drama-3":
        return
    for node, field, filename, folder in (
        ("Drama3Loader", "model_name", DRAMA_MODEL, "diffusion_models"),
        ("Drama3CodecLoader", "codec_name", DRAMA_CODEC, "vae"),
    ):
        try:
            info = json.loads(request("/object_info/" + node))
        except OSError as exc:
            raise ValueError("Не удалось проверить Drama 3. Проверьте подключение к ComfyUI.") from exc
        if node not in info:
            raise ValueError("ComfyUI не видит узлы ComfyUI-Drama3. Установите узлы и перезапустите ComfyUI.")
        spec = info[node]["input"]["required"][field]
        options = spec[0] if isinstance(spec[0], list) else spec[1].get("options", [])
        if filename not in options:
            raise ValueError(f"ComfyUI не видит {filename}. Поместите файл в models/{folder} и обновите список моделей.")


def submit_dialogue(text, seed, model):
    graph = DIALOGUE_MODELS[model](dialogue_lines(text), seed)
    graph["track"] = {"class_type": "PreviewAudio", "inputs": {"audio": ["dialogue", 0]}}
    return json.loads(request("/prompt", {"prompt": graph}))["prompt_id"]


def result(prompt, output="3"):
    entry = json.loads(request("/history/" + prompt)).get(prompt)
    if not entry:
        return None
    audio = entry.get("outputs", {}).get(output, {}).get("audio", [])
    if not audio:
        events = entry.get("status", {}).get("messages", [])
        detail = next((info.get("exception_message") for event, info in events if event == "execution_error"), None)
        raise ValueError(detail or "ComfyUI завершил задание без аудио.")
    file = audio[0]
    return request("/view?" + urlencode({key: file[key] for key in ("filename", "subfolder", "type")}))
