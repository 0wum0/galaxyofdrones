"""Takes the pictures, films, fonts, styles and scripts of the website into the
app and writes down their hashes. The voices are large and every player only
needs one language, so the app loads them once and keeps them."""
import hashlib
import json
import pathlib
import re
import shutil

IOS = pathlib.Path(__file__).resolve().parent.parent
PUBLIC = IOS.parent / 'public'
TARGET = IOS / 'Site'
SKIPPED = re.compile(r'^(images/mail/|images/og-|(css|js)/(admin|screenshot)|.*\.txt$)')

shutil.rmtree(TARGET, ignore_errors=True)
hashes = {}

for folder in ('css', 'fonts', 'images', 'js', 'videos'):
    for file in sorted((PUBLIC / folder).rglob('*')):
        path = file.relative_to(PUBLIC).as_posix()

        if file.is_file() and not SKIPPED.search(path):
            copy = TARGET / 'site' / path
            copy.parent.mkdir(parents=True, exist_ok=True)
            shutil.copyfile(file, copy)
            hashes[path] = hashlib.md5(file.read_bytes()).hexdigest()

(TARGET / 'files.json').write_text(json.dumps(hashes, sort_keys=True))
print(f'{len(hashes)} files')
