#!/bin/bash
# Start the Neighborly listener in the background when FPP starts.
: "${FPPDIR:=/opt/fpp}"
. "${FPPDIR}/scripts/common" 2>/dev/null || true
: "${MEDIADIR:=/home/fpp/media}"
: "${LOGDIR:=${MEDIADIR}/logs}"
PLUGINDIR="${MEDIADIR}/plugins/neighborly"
PIDFILE="${PLUGINDIR}/listener.pid"
LOGFILE="${LOGDIR}/plugin-neighborly.log"

if [ -f "$PIDFILE" ] && [ -d "/proc/$(cat "$PIDFILE" 2>/dev/null)" ]; then
    exit 0
fi
export MEDIADIR
/bin/bash "${PLUGINDIR}/scripts/detach.sh" nohup /usr/bin/python3 "${PLUGINDIR}/neighborly_listener.py" >> "$LOGFILE" 2>&1 < /dev/null &
echo $! > "$PIDFILE"
