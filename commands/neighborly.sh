#!/bin/bash
# FPP command "Neighborly": On or Off. The listener reads this file every couple of seconds.
MEDIADIR="${MEDIADIR:-/home/fpp/media}"
STATE_FILE="$MEDIADIR/config/plugin.neighborly.enabled"
case "$(echo "$1" | tr '[:upper:]' '[:lower:]')" in
  on|1|true)  echo 1 > "$STATE_FILE" ;;
  off|0|false) echo 0 > "$STATE_FILE" ;;
  *) echo "Neighborly: expected On or Off, got '$1'" >&2; exit 1 ;;
esac
chown fpp:fpp "$STATE_FILE" 2>/dev/null
exit 0
