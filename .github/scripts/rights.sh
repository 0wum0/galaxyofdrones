#!/bin/bash
# Stops when a right is missing: rights.sh <app>
set -euo pipefail
RIGHTS=$(codesign -d --entitlements - --xml "$1" 2> /dev/null | plutil -convert json -o - -)
echo "$RIGHTS"
for RIGHT in '"aps-environment":"production"' '"com.apple.developer.game-center":true' 'applinks:galaxyofdrones.eu'; do
  grep -qF "$RIGHT" <<< "$RIGHTS" || { echo "::error::The app lost a right: $RIGHT"; exit 1; }
done
