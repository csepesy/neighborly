#!/bin/bash
# Stop the listener and remove this plugin's settings files.
: "${FPPDIR:=/opt/fpp}"
. "${FPPDIR}/scripts/common" 2>/dev/null || true
: "${MEDIADIR:=/home/fpp/media}"
/bin/bash "${MEDIADIR}/plugins/neighborly/scripts/postStop.sh" 2>/dev/null || true
if [ "${FPP_PLUGIN_REINSTALL:-0}" != "1" ]; then
    rm -f "${MEDIADIR}/config/plugin.neighborly.json" \
          "${MEDIADIR}/config/plugin.neighborly.status.json" \
          "${MEDIADIR}/config/plugin.neighborly.test"
fi
