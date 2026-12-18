#!/bin/bash
# Stop the Neighborly listener before FPP starts, so only one copy ever runs.
: "${FPPDIR:=/opt/fpp}"
. "${FPPDIR}/scripts/common" 2>/dev/null || true
: "${MEDIADIR:=/home/fpp/media}"
PIDFILE="${MEDIADIR}/plugins/neighborly/listener.pid"
if [ -f "$PIDFILE" ]; then
    PID=$(cat "$PIDFILE" 2>/dev/null)
    if [ -n "$PID" ] && [ -d "/proc/$PID" ]; then
        kill -TERM "$PID" 2>/dev/null || sudo -n kill -TERM "$PID" 2>/dev/null
        for i in 1 2 3 4 5; do [ -d "/proc/$PID" ] || break; sleep 1; done
        [ -d "/proc/$PID" ] && (kill -KILL "$PID" 2>/dev/null || sudo -n kill -KILL "$PID" 2>/dev/null)
    fi
    rm -f "$PIDFILE"
fi
pkill -f neighborly_listener.py 2>/dev/null || true
