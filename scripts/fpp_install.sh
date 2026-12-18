#!/bin/bash
# Runs when FPP's Plugin Manager installs or updates Neighborly.
# The listener uses Python 3, which FPP already has, so there is nothing to download.
. ${FPPDIR}/scripts/common 2>/dev/null || true
MEDIADIR="${MEDIADIR:-/home/fpp/media}"
PLUGINDIR="$MEDIADIR/plugins/neighborly"
CONFIG="$MEDIADIR/config/plugin.neighborly.json"

chmod +x "$PLUGINDIR/scripts/"*.sh "$PLUGINDIR/commands/"*.sh 2>/dev/null || true

# Copy the starter recordings into Music (never overwrites one you've edited)
for f in "$PLUGINDIR/recordings/"*.mp3; do
  [ -f "$f" ] || continue
  dest="$MEDIADIR/music/Neighborly-$(basename "$f")"
  [ -f "$dest" ] || cp "$f" "$dest"
done
chown fpp:fpp "$MEDIADIR/music/Neighborly-"*.mp3 2>/dev/null || true

# First install: point the three starter buttons at the starter recordings
if [ ! -f "$CONFIG" ]; then
  cat > "$CONFIG" <<JSON
{
  "messages": {
    "headlights": "Neighborly-headlights.mp3",
    "movecar": "Neighborly-movecar.mp3",
    "radio": "Neighborly-radio.mp3"
  }
}
JSON
  chown fpp:fpp "$CONFIG" 2>/dev/null || true
fi

# Restart FPP's player so the listener and the Neighborly command load
setSetting restartFlag 1 2>/dev/null || true
