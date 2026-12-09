"""Install the pinned CavaAlign CPU model and reference implementation in the worker image."""
import hashlib
import sys
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path
from urllib.request import urlopen

BASE = "https://huggingface.co/cava-reader/cavaalign-v1/resolve/8f8b0fafe5800d4d259feaf4af16eb7efd2a3d66/"
ROOT = Path(sys.argv[1]) if len(sys.argv) > 1 else Path("/opt/cavaalign")
checksums = dict(line.split()[::-1] for line in urlopen(BASE + "SHA256SUMS", timeout=60).read().decode().splitlines())


def install(name):
    data = urlopen(BASE + name, timeout=120).read()
    if hashlib.sha256(data).hexdigest() != checksums["./" + name]:
        raise ValueError(f"Incorrect CavaAlign checksum: {name}")
    path = ROOT / name
    path.parent.mkdir(parents=True, exist_ok=True)
    path.write_bytes(data)


with ThreadPoolExecutor(max_workers=4) as pool:
    list(pool.map(install, ("LICENSE", "README.md", "align.py", "align_config.json", "cavaalign.onnx",
                            "cavaalign/__init__.py", "cavaalign/align.py", "cavaalign/romanize.py", "cavaalign/vocab.py")))
