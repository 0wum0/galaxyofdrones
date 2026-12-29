"""
Records the sentences of the game with a free speech AI (Piper).

    pip install piper-tts          (ffmpeg is needed too)
    php artisan voice:texts > texts.json
    python3 resources/voice/record.py texts.json <folder with the models>

The models come from https://huggingface.co/rhasspy/piper-voices, see README.md.
Only new sentences are recorded. Delete public/voice to record all of them again.
"""
import hashlib
import io
import json
import os
import subprocess
import sys
import wave
from concurrent.futures import ThreadPoolExecutor

RATE = 24000

# The deep echo of machines.
HALL = 'aecho=0.8:0.7:60|110:0.25|0.15'

# The metallic sound of a robot.
ROBOT = 'flanger=delay=2:depth=1:speed=0.3,aecho=0.8:0.6:12:0.4'

# locale: figure: (model, pitch, speed, effect)
VOICES = {
    'de': {
        'computer': ('de_DE-thorsten-high', 1, 1, None),
        'voss': ('de_DE-kerstin-low', 0.97, 1, None),
        'funke': ('de_DE-thorsten-high', 1.12, 1.04, None),
        'echo': ('de_DE-kerstin-low', 0.86, 0.95, 'flanger=delay=6:depth=3:speed=0.4,' + HALL),
        'rix': ('de_DE-kerstin-low', 1.13, 1.02, None),
        'architect': ('de_DE-thorsten-high', 0.76, 0.92, HALL),
        'falk': ('de_DE-thorsten-high', 1.04, 1.06, None),
        'zara': ('de_DE-kerstin-low', 0.93, 1, None),
        'iris': ('de_DE-kerstin-low', 1.2, 1.02, None),
        'nova': ('de_DE-kerstin-low', 1.04, 1.04, None),
        'brom': ('de_DE-thorsten-high', 0.85, 0.94, None),
        'kobalt': ('de_DE-thorsten-high', 0.98, 0.98, ROBOT),
        'jade': ('de_DE-kerstin-low', 0.89, 0.97, None),
        'orion': ('de_DE-thorsten-high', 0.92, 0.95, HALL),
    },
    'en': {
        'computer': ('en_US-norman-medium', 1, 1, None),
        'voss': ('en_GB-cori-high', 1, 1, None),
        'funke': ('en_US-bryce-medium', 1.05, 1.02, None),
        'echo': ('en_GB-cori-high', 0.86, 0.95, 'flanger=delay=6:depth=3:speed=0.4,' + HALL),
        'rix': ('en_US-kristin-medium', 1.02, 1, None),
        'architect': ('en_US-norman-medium', 0.78, 0.92, HALL),
        'falk': ('en_US-bryce-medium', 0.98, 1.05, None),
        'zara': ('en_US-kristin-medium', 0.94, 1, None),
        'iris': ('en_US-kristin-medium', 1.12, 1.02, None),
        'nova': ('en_GB-cori-high', 1.05, 1.03, None),
        'brom': ('en_US-norman-medium', 0.86, 0.94, None),
        'kobalt': ('en_US-bryce-medium', 0.95, 0.98, ROBOT),
        'jade': ('en_GB-cori-high', 0.92, 0.97, None),
        'orion': ('en_US-norman-medium', 0.93, 0.95, HALL),
    },
}


def key(text):
    """The same number as in VoiceClips.js (FNV-1a over UTF-16)."""
    value = 0x811C9DC5
    data = text.strip().encode('utf-16-le')
    for index in range(0, len(data), 2):
        value = ((value ^ (data[index] | data[index + 1] << 8)) * 0x01000193) & 0xFFFFFFFF
    return f'{value:08x}'


def record(models, folder, voice, text, target):
    from piper import PiperVoice

    model, pitch, speed, effect = voice
    if model not in models:
        models[model] = PiperVoice.load(os.path.join(folder, model + '.onnx'))
    data = io.BytesIO()
    with wave.open(data, 'wb') as file:
        models[model].synthesize_wav(text, file)
    filters = [f'aresample={RATE}', f'asetrate={int(RATE * pitch)}', f'aresample={RATE}', f'atempo={speed / pitch:.4f}']
    if effect:
        filters += ['apad=pad_dur=0.3', effect]
    filters += ['loudnorm=I=-15:TP=-1.5', f'aresample={RATE}']
    subprocess.run(
        ['ffmpeg', '-v', 'error', '-y', '-i', '-', '-af', ','.join(filters), '-ac', '1', '-b:a', '48k', '-map_metadata', '-1', target],
        input=data.getvalue(), check=True,
    )


def locale(name, items, folder):
    target = os.path.join('public', 'voice', name)
    os.makedirs(target, exist_ok=True)
    models, keys = {}, {}
    for item in items:
        number = key(item['text'])
        assert keys.setdefault(number, item['text']) == item['text'], 'Two sentences have the same number.'
        file = os.path.join(target, number + '.mp3')
        if not os.path.exists(file):
            record(models, folder, VOICES[name][item['voice']], item['text'], file)
    for file in os.listdir(target):
        if file.endswith('.mp3') and file[:-4] not in keys:
            os.remove(os.path.join(target, file))
    version = hashlib.sha1()
    for number in sorted(keys):
        with open(os.path.join(target, number + '.mp3'), 'rb') as file:
            version.update(file.read())
    with open(os.path.join(target, 'index.json'), 'w') as file:
        json.dump({'version': version.hexdigest()[:8], 'clips': sorted(keys)}, file)
    return f'{name}: {len(keys)}'


if __name__ == '__main__':
    with open(sys.argv[1]) as source:
        texts = json.load(source)
    with ThreadPoolExecutor() as pool:
        for result in pool.map(lambda name: locale(name, texts[name], sys.argv[2]), texts):
            print(result)
