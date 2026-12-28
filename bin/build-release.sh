#!/usr/bin/env bash
#
# Erstellt das fertige Paket für Webhosting aus dem letzten Commit.
# Aufruf: bin/build-release.sh [Zieldatei.zip]
#
set -euo pipefail

root="$(cd "$(dirname "$0")/.." && pwd)"
target="$(realpath -m "${1:-$root/galaxyofdrones.zip}")"
work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT

git -C "$root" archive --format=tar HEAD | tar -x -C "$work"

cd "$work"
composer install --no-dev --no-interaction --no-progress --prefer-dist --optimize-autoloader --no-scripts

# Überschreibt beim Aktualisieren die Paketliste der alten Version
php artisan package:discover --quiet
rm -f bootstrap/cache/services.php

# Wird auf dem Server nicht gebraucht
rm -rf .github tests bin resources/images resources/js resources/sass \
    .editorconfig .env.testing.example .eslintrc.js .gitattributes .gitignore .styleci.yml \
    package.json yarn.lock webpack.mix.js phpunit.xml server.php

rm -f "$target"
zip -qr -X "$target" .

echo "Fertig: $target ($(du -h "$target" | cut -f1))"
