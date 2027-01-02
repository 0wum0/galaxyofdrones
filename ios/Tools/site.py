"""Takes the pictures and films of the website into the app and writes down their
hashes. Apple does not let a page on https use anything else from there."""
import hashlib
import json
import pathlib
import re
import shutil

IOS = pathlib.Path(__file__).resolve().parent.parent
PUBLIC = IOS.parent / 'public'
TARGET = IOS / 'Site'
SKIPPED = re.compile(r'^(images/(mail|team)/|images/og-|.*\.txt$)')

shutil.rmtree(TARGET, ignore_errors=True)
hashes = {}

for folder in ('images', 'videos'):
    for file in sorted((PUBLIC / folder).rglob('*')):
        path = file.relative_to(PUBLIC).as_posix()

        if file.is_file() and not SKIPPED.search(path):
            copy = TARGET / 'site' / path
            copy.parent.mkdir(parents=True, exist_ok=True)
            shutil.copyfile(file, copy)
            hashes[path] = hashlib.md5(file.read_bytes()).hexdigest()

(TARGET / 'files.json').write_text(json.dumps(hashes, sort_keys=True))
print(f'{len(hashes)} files')
