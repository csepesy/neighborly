#!/usr/bin/env python3
"""Neighborly listener for FPP.

Checks the neighbor website every couple of seconds. When someone taps a
button, it turns the show music down (the song keeps playing), plays the
announcement on a second audio slot at full volume, waits for it to finish,
then brings the music back up.

Needs FPP 10 or newer (multi-slot audio: "Play Media" with a stream slot and
"Set Slot Volume").
"""
import json
import os
import signal
import sys
import time
import urllib.error
import urllib.parse
import urllib.request

MEDIADIR = os.environ.get("MEDIADIR", "/home/fpp/media")
PLUGIN = "neighborly"
PLUGINDIR = os.path.join(MEDIADIR, "plugins", PLUGIN)
CONFIG_FILE = os.path.join(MEDIADIR, "config", "plugin." + PLUGIN + ".json")
STATUS_FILE = os.path.join(MEDIADIR, "config", "plugin." + PLUGIN + ".status.json")
TEST_FILE = os.path.join(MEDIADIR, "config", "plugin." + PLUGIN + ".test")
ENABLED_FILE = os.path.join(MEDIADIR, "config", "plugin." + PLUGIN + ".enabled")  # written by the "Neighborly" FPP command
SLOT_VOLUMES = os.path.join(MEDIADIR, "config", "pipewire-stream-slots.json")
MUSIC_DIR = os.path.join(MEDIADIR, "music")
FPP = os.environ.get("NEIGHBORLY_FPP_URL", "http://127.0.0.1")

DEFAULTS = {
    "site_url": "",
    "device_key": "",
    "poll_seconds": 2,
    # When to listen for neighbors: "command" = only after the Neighborly On command (put it in your show playlist),
    # "playlist" = whenever a playlist is playing, "always" = all the time
    "listen_mode": "command",
    "music_slot": 1,        # the slot your show playlist plays on (FPP's default is 1)
    "voice_slot": 2,        # the slot announcements play on
    "duck_level": 25,       # music volume (0-100) while the announcement plays
    "voice_level": 100,     # announcement volume (0-100)
    "normal_level": 100,    # music volume to go back to if FPP has no saved slot level
    "fade_seconds": 0.8,
    "messages": {"headlights": "", "movecar": "", "radio": ""},  # announcement id -> audio file in Music
}

DEFAULT_BUTTONS = [
    {"id": "headlights", "label": "Turn off your headlights", "emoji": "\U0001F526"},
    {"id": "movecar", "label": "Please move your car", "emoji": "\U0001F697"},
    {"id": "radio", "label": "Turn down your car radio", "emoji": "\U0001F4FB"},
]

running = True


def log(msg):
    print(time.strftime("%Y-%m-%d %H:%M:%S"), msg, flush=True)


def stop(*_):
    global running
    running = False


def load_config():
    cfg = dict(DEFAULTS)
    try:
        with open(CONFIG_FILE) as f:
            data = json.load(f)
        if isinstance(data, dict):
            cfg.update(data)
    except FileNotFoundError:
        pass
    except Exception as e:
        log("Could not read settings: %s" % e)
    return cfg


VERSION = "1.2"


def write_status(**kw):
    kw.setdefault("version", VERSION)
    try:
        status = {}
        try:
            with open(STATUS_FILE) as f:
                status = json.load(f)
        except Exception:
            pass
        status.update(kw)
        tmp = STATUS_FILE + ".tmp"
        with open(tmp, "w") as f:
            json.dump(status, f)
        os.replace(tmp, STATUS_FILE)
    except Exception:
        pass


def http(method, url, body=None, headers=None, timeout=10):
    data = None
    hdrs = dict(headers or {})
    hdrs.setdefault("User-Agent", "Mozilla/5.0 (compatible; Neighborly-FPP/1.0)")
    if body is not None:
        data = json.dumps(body).encode()
        hdrs["Content-Type"] = "application/json"
    req = urllib.request.Request(url, data=data, method=method, headers=hdrs)
    with urllib.request.urlopen(req, timeout=timeout) as r:
        raw = r.read().decode("utf-8", "replace")
    try:
        return json.loads(raw)
    except ValueError:
        return raw


# ---- FPP -------------------------------------------------------------------

def fpp_command(command, *args, timeout=10):
    return http("POST", FPP + "/api/command",
                {"command": command, "args": [str(a) for a in args]}, timeout=timeout)


def fpp_show_playing():
    try:
        st = http("GET", FPP + "/api/fppd/status", timeout=5)
        return isinstance(st, dict) and st.get("status_name") == "playing"
    except Exception:
        return False


def slot_states():
    """Returns {slot_number: 'playing'|'idle'} or None if this FPP has no slots."""
    try:
        res = fpp_command("Media Slot Status", timeout=5)
        if isinstance(res, str):
            res = json.loads(res)
        return {int(s["slot"]): s.get("status", "idle") for s in res}
    except Exception:
        return None


def saved_slot_level(slot, fallback):
    try:
        with open(SLOT_VOLUMES) as f:
            v = json.load(f)["slots"][str(slot)]
        if isinstance(v, int) and 0 <= v <= 100:
            return v
    except Exception:
        pass
    return fallback


def fade(slot, start, end, seconds):
    steps = max(1, int(seconds / 0.1))
    for i in range(1, steps + 1):
        level = round(start + (end - start) * i / steps)
        try:
            fpp_command("Set Slot Volume", slot, level, timeout=3)
        except Exception:
            pass
        time.sleep(seconds / steps)


def announce(cfg, message_id):
    """Plays one announcement. Returns (ok, note)."""
    media = (cfg.get("messages") or {}).get(message_id, "")
    if not media:
        return False, "no audio file chosen for '%s' on the plugin page" % message_id
    if not os.path.isfile(os.path.join(MUSIC_DIR, media)):
        return False, "audio file not found: %s" % media

    music_slot = int(cfg["music_slot"])
    voice_slot = int(cfg["voice_slot"])
    states = slot_states()
    if states is None:
        return False, "this FPP version has no audio slots (needs FPP 10 or newer)"

    music_on = states.get(music_slot) == "playing"
    normal = saved_slot_level(music_slot, int(cfg["normal_level"]))
    duck = min(int(cfg["duck_level"]), normal)
    fade_s = float(cfg["fade_seconds"])
    ducked = False

    try:
        if music_on and duck < normal:
            fade(music_slot, normal, duck, fade_s)
            ducked = True

        fpp_command("Set Slot Volume", voice_slot, int(cfg["voice_level"]))
        # Play Media args: media, loop count, volume adjust, stream slot
        res = fpp_command("Play Media", media, 1, 0, voice_slot)
        if isinstance(res, dict) and res.get("status") == "ERROR":
            return False, "FPP could not play %s: %s" % (media, res.get("message", ""))

        # wait for it to start, then to finish (max 90 seconds)
        started = False
        deadline = time.time() + 90
        while time.time() < deadline and running:
            time.sleep(0.3)
            st = slot_states() or {}
            if st.get(voice_slot) == "playing":
                started = True
            elif started or time.time() > deadline - 85:
                # finished, or never showed as playing within 5 seconds
                break
        time.sleep(0.3)
        return True, ""
    except urllib.error.HTTPError as e:
        return False, "FPP refused a command (%s)" % e.code
    except Exception as e:
        return False, "error: %s" % e
    finally:
        if ducked:
            fade(music_slot, duck, normal, fade_s)


# ---- website ---------------------------------------------------------------

def buttons_of(cfg):
    b = cfg.get("buttons")
    if not isinstance(b, list) or not b:
        b = DEFAULT_BUTTONS
    return [{"id": str(x.get("id", "")), "label": str(x.get("label", "")), "emoji": str(x.get("emoji", ""))} for x in b if x.get("id") and x.get("label")]


def buttons_hash(cfg):
    import hashlib
    return hashlib.sha1(json.dumps(buttons_of(cfg), sort_keys=True).encode()).hexdigest()[:16]


def poll_site(cfg, playing):
    base = cfg["site_url"].rstrip("/")
    url = base + "/api/poll?playing=" + ("1" if playing else "0") + "&bh=" + buttons_hash(cfg)
    return http("GET", url, headers={"Authorization": "Bearer " + cfg["device_key"]}, timeout=10)


def send_buttons(cfg):
    """Only called when the website says its copy of the buttons is out of date."""
    base = cfg["site_url"].rstrip("/")
    try:
        http("POST", base + "/api/buttons", {"buttons": buttons_of(cfg), "hash": buttons_hash(cfg)},
             headers={"Authorization": "Bearer " + cfg["device_key"]}, timeout=10)
        log("Sent %d buttons to the website" % len(buttons_of(cfg)))
    except Exception as e:
        log("Could not send buttons to the website: %s" % e)


def tell_site_off(cfg):
    """One last check-in so the website shows the show as off right away."""
    if not cfg.get("site_url") or not cfg.get("device_key"):
        return
    try:
        http("GET", cfg["site_url"].rstrip("/") + "/api/poll?off=1",
             headers={"Authorization": "Bearer " + cfg["device_key"]}, timeout=10)
    except Exception as e:
        log("Could not tell the website the show is off: %s" % e)


def command_enabled():
    try:
        with open(ENABLED_FILE) as f:
            return f.read().strip() == "1"
    except FileNotFoundError:
        return False


def should_listen(cfg, playing):
    mode = cfg.get("listen_mode", "command")
    if mode == "always":
        return True, "always on"
    if mode == "playlist":
        return playing, "a playlist is playing" if playing else "waiting for a playlist to start"
    on = command_enabled()
    return on, "turned on" if on else "turned off (use the switch, or the Neighborly On command in your playlist)"


def report(cfg, req_id, ok, note):
    base = cfg["site_url"].rstrip("/")
    try:
        http("POST", base + "/api/done",
             {"id": req_id, "status": "played" if ok else "failed", "note": note},
             headers={"Authorization": "Bearer " + cfg["device_key"]}, timeout=10)
    except Exception as e:
        log("Could not report result to website: %s" % e)


def main():
    signal.signal(signal.SIGTERM, stop)
    signal.signal(signal.SIGINT, stop)
    log("Neighborly listener started")
    last_err = None
    listening = None
    cfg = load_config()
    while running:
        cfg = load_config()

        # "Test" button on the plugin page
        if os.path.exists(TEST_FILE):
            try:
                with open(TEST_FILE) as f:
                    test_id = f.read().strip()
                os.remove(TEST_FILE)
                log("Test announcement: %s" % test_id)
                ok, note = announce(cfg, test_id)
                write_status(last_test=time.time(), last_test_result="played" if ok else note)
                log("Test result: %s" % ("played" if ok else note))
            except Exception as e:
                log("Test failed: %s" % e)

        if not cfg.get("site_url") or not cfg.get("device_key"):
            write_status(connected=False, error="Website address and device key not set yet")
            time.sleep(5)
            continue

        playing = fpp_show_playing()
        on, why = should_listen(cfg, playing)
        if on != listening:
            log("Listening for neighbors: %s (%s)" % ("yes" if on else "no", why))
            if listening and not on:
                tell_site_off(cfg)
            listening = on
        if not on:
            write_status(connected=False, listening=False, why=why, error="")
            time.sleep(2)
            continue

        try:
            data = poll_site(cfg, playing)
            write_status(connected=True, listening=True, why=why, last_poll=time.time(), error="")
            if isinstance(data, dict) and data.get("sendButtons"):
                send_buttons(cfg)
            if last_err:
                log("Connected to website again")
                last_err = None
            req = data.get("request") if isinstance(data, dict) else None
            if req:
                log("Request #%s: %s" % (req["id"], req["message"]))
                ok, note = announce(cfg, req["message"])
                log("Request #%s %s" % (req["id"], "played" if ok else "failed: " + note))
                report(cfg, req["id"], ok, note)
                write_status(last_request=time.time(), last_request_message=req["message"],
                             last_request_result="played" if ok else note)
                continue  # check again straight away
        except urllib.error.HTTPError as e:
            err = "website said %s%s" % (e.code, " (check the device key)" if e.code == 401 else "")
            if err != last_err:
                log(err)
            last_err = err
            write_status(connected=False, error=err)
        except Exception as e:
            err = "can't reach website: %s" % e
            if err != last_err:
                log(err)
            last_err = err
            write_status(connected=False, error=err)

        # if the website can't be reached, wait longer between tries
        time.sleep(10 if last_err else max(1, float(cfg.get("poll_seconds", 2))))
    if listening:
        tell_site_off(cfg)
    log("Neighborly listener stopped")


if __name__ == "__main__":
    sys.exit(main())
