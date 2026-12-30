#!/bin/bash
# Builds the app for the App Store: archive.sh <team> [build settings]
#
# With a signature Xcode wants a development profile, and Apple only gives one
# to a team with a registered iPhone. So the archive is built without it. The
# rights of the app are added by hand, because the export for the App Store
# reads them from the archive and then signs everything for real.
set -euo pipefail
TEAM=$1
shift
ARCHIVE=build/App.xcarchive
APP=$ARCHIVE/Products/Applications/GalaxyOfDrones.app

xcodebuild archive -project GalaxyOfDrones.xcodeproj -scheme GalaxyOfDrones -destination "generic/platform=iOS" \
  -archivePath "$ARCHIVE" -derivedDataPath build/data DEVELOPMENT_TEAM="$TEAM" CODE_SIGNING_ALLOWED=NO "$@" \
  > build/archive.log 2>&1 || { grep -E "error" -A3 build/archive.log | head -80; exit 1; }

rights() {
  /usr/libexec/PlistBuddy -c "Add :application-identifier string $TEAM.$2" \
    -c "Add :com.apple.developer.team-identifier string $TEAM" "$1" > /dev/null
}

sed 's/\$(APS_ENVIRONMENT)/production/' App/App.entitlements > build/app.plist
rights build/app.plist eu.galaxyofdrones.app
plutil -create xml1 build/notice.plist
rights build/notice.plist eu.galaxyofdrones.app.notice

# From the inside to the outside, otherwise the outer signature breaks.
if [ -d "$APP/Frameworks" ]; then
  find "$APP/Frameworks" -maxdepth 1 -mindepth 1 -exec codesign --force --sign - {} \;
fi
codesign --force --sign - --generate-entitlement-der --entitlements build/notice.plist "$APP/PlugIns/Notice.appex"
codesign --force --sign - --generate-entitlement-der --entitlements build/app.plist "$APP"
codesign --verify --deep --strict "$APP"

