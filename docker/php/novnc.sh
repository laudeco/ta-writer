#!/bin/sh
# Starts a virtual display and noVNC so the AGIR login window can be seen in a browser on the host.
# The host reaches noVNC only through the port published on 127.0.0.1 (docker-compose.yml): websockify must listen on
# all the container's interfaces for Docker to relay the connection; the VNC server stays on localhost.
# The session carries a logged-in Confluence/Jira cookie: nothing else is exposed.
# Idempotent: the display and the viewer are started only when they are not running. TA Writer starts it by itself
# before a login window (see App\Browser\ChromeSession); AGIR_DISPLAY changes the display number (default :99).
set -e
DISPLAY_NAME=${AGIR_DISPLAY:-:99}
NUMBER=${DISPLAY_NAME#:}
if [ ! -S "/tmp/.X11-unix/X$NUMBER" ]; then
    export DISPLAY=$DISPLAY_NAME
    Xvfb "$DISPLAY_NAME" -screen 0 1440x900x24 >/tmp/xvfb.log 2>&1 &
    x11vnc -display "$DISPLAY_NAME" -forever -nopw -localhost -rfbport 5900 >/tmp/x11vnc.log 2>&1 &
fi
# a finished viewer can stay as a zombie for a while: only a running one counts
if ! ps -eo stat,args | grep -v "^Z" | grep -q "[w]ebsockify"; then
    websockify --web /usr/share/novnc 0.0.0.0:6080 127.0.0.1:5900 >/tmp/novnc.log 2>&1 &
fi
echo "noVNC on http://127.0.0.1:6080/vnc.html"
