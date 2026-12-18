# tiger-bridge

Small local service that owns the two pieces of hardware Laravel can't reach
directly: the TigerStop's serial port and the Zebra printer's socket. Runs on
the same PC the TigerStop is physically wired into.

This source lives inside the ForgeDesk repo (absorbed from the standalone
CutFlow deployment) but is **not** part of the ForgeDesk docker-compose
stack in normal operation — the shop tablet with the serial device isn't the
same host that runs ForgeDesk's containers. Deploy it by copying this
`tiger-bridge/` directory to the shop PC and running it there (`npm install`
+ `npm start`, or `docker build`/`docker run` locally on that PC). ForgeDesk
reaches it over plain LAN HTTP via `TIGER_BRIDGE_URL`. The root
`docker-compose.yml` does include an opt-in `bridge` service (profile
`local-bridge`) for the rare case dev/testing happens on a machine that has
the serial device attached directly.

## Why this exists

A browser (and a Laravel app, if it's ever hosted anywhere but localhost)
can't open a COM port or a raw TCP socket. This tiny service can, because it
runs as a normal process on the shop-floor PC. Laravel calls it over
`http://127.0.0.1:9111` for every hardware action.

## Setup

```bash
npm install
cp .env.example .env
# edit .env: set SERIAL_PORT to the TigerStop's COM port, PRINTER_HOST to
# the Zebra's IP, and BRIDGE_TOKEN to a long random value (e.g.
# `openssl rand -hex 32`) — set the same value as TIGER_BRIDGE_TOKEN in
# ForgeDesk's .env. The service refuses to start without BRIDGE_TOKEN set.
npm start
```

## Auth

Every endpoint requires `Authorization: Bearer <BRIDGE_TOKEN>`. This is a
long-lived shared secret, not a per-user credential — its only job is making
sure requests actually came from the ForgeDesk instance that's supposed to
be driving this saw, not just any device on the shop LAN. There's no
per-request expiry or rotation; rotate it manually (update both `.env`
files and restart both services) if it's ever suspected to have leaked.
Requests without a valid token get `401 { "ok": false, "error": "missing or
invalid bridge token" }`.

On top of the token, `ALLOWED_CLIENT_IPS` (comma-separated IPs and/or IPv4
CIDRs) restricts which source addresses may reach the bridge at all —
checked before the token, so an unlisted IP gets `403` even with a valid
token. The only real caller is the ForgeDesk app server (`TigerBridgeClient`
makes every request server-side), so in a normal deployment this should be
set to that one host's IP. Left blank, this layer is skipped and the token
alone gates access. This is a network check on the raw TCP peer address
(not `X-Forwarded-For`), so it only does what you'd expect as long as
nothing is proxying in front of this service — if one ever is added, this
check and `trust proxy` need to be revisited together.

## Running it as a service (start automatically)

**Windows shop PC** (Scheduled Task, restarts itself on crash, logs to
`logs\bridge.log`). From an *Administrator* PowerShell in this folder, after
`.env` is filled in (including `BRIDGE_TOKEN`):

```powershell
# start when the current user logs in (default — the hardware is only
# needed once someone is logged in at the PC)
powershell -ExecutionPolicy Bypass -File .\service\install-windows.ps1

# or start at boot, before login, as SYSTEM
powershell -ExecutionPolicy Bypass -File .\service\install-windows.ps1 -Trigger Startup

# optionally open the firewall to just the ForgeDesk server
... -OpenFirewall -AllowedFrom 192.168.1.10
```

Remove with `.\service\uninstall-windows.ps1`. Re-running the installer
replaces the task. After updating the bridge code, restart it with
`Stop-ScheduledTask TigerBridge; Start-ScheduledTask TigerBridge`.

**Linux host:** see `service/tiger-bridge.service` (systemd) for install steps.

## Stopping it

Stop with Ctrl+C in the console it's running in (`SIGINT`), or `pm2 stop
tiger-bridge` / a service manager's stop action (`SIGTERM`) if it's running
under one. Either one triggers a graceful shutdown: the HTTP server stops
accepting new requests, then the real serial connection (if any — not in
`MOCK_SERIAL` mode) is explicitly closed before the process exits, so the
COM/USB handle is released immediately rather than left for the OS to
reclaim. Some USB-serial adapters otherwise report the port as busy for a
few seconds after an ungraceful kill, which can make a quick restart fail
to reopen it. Killing it harder (`taskkill /F`, `kill -9`) skips all of
this, same as before.

## Endpoints

- `POST /move` — body `{ "inches": 48.375 }`. Sends `MG48.375\r` to the
  TigerStop and resolves once it acks `MGF` (move finished). Also resets the
  cut-sensor stub back to `idle` (see below) since a new move starts a new cut.
- `POST /print` — builds a 1"x4" ZPL label and streams it to the printer on
  port 9100. Body:
  - Part cut: `{ "job", "part", "partUse", "elevation", "size", "uuid" }`
    (`part` is "part number · finish", `size` and `elevation` are already
    formatted strings, `uuid` is the CutLogEntry's uuid — encoded as a QR
    code on the label's right side).
  - Manual entry: `{ "size", "operator", "timestamp", "uuid" }` — no job/part
    fields, per the "manual sticker has only size + cut record data" spec.
  - Drop-rack tag: `{ "kind": "drop" | "scrap", "sku", "size", "detail"?, "image"? }`
    — `sku` is PARTID-FINISHCODE, `size` is the (already floored) length or
    `SCRAP`, `image` is `{ bytesPerRow, total, hex }`, a 1-bit bitmap of the
    profile photo rendered by ForgeDesk. No QR; drops live outside inventory.
- `GET /sensor/status` — `{ "status": "idle" | "cutting" | "complete" }`.
  Polled by Laravel's `nextCut()`/`checkSensor()` flow while
  `cut_sensor_active` is on in Settings.
- `POST /sensor/trigger` — body `{ "status": "idle" | "cutting" | "complete" }`.
  **Dev/test only** — simulates the physical sensor firing until real
  hardware is wired in (see Notes).
- `GET /status` — serial connection state, `version`, and the amp's travel
  limits (`limitMin`/`limitMax`, null until read), for a health check.

## Notes

- Requires TigerSET enabled on the TigerStop amp (firmware v5.60+) — without
  it the serial port doesn't respond to outside commands.
- **Version:** `package.json`'s `version` is reported as `version` in `GET
  /status` and printed at startup (`[tiger-bridge] v0.2.0 listening…`).
  ForgeDesk compares it to `TigerBridgeClient::MIN_BRIDGE_VERSION` and warns
  on the cut station when the bridge is older. Bump it on every change here
  (and raise the minimum in ForgeDesk when Laravel starts relying on it).
  Changelog: 0.7.0 — after the Dec 10 2026 crash (see `logs/serial.log`): commands are written one character at a time (`CHAR_DELAY_MS`, default 3) because the amp was losing characters; `MG` is only sent once two `P` readings agree (the stop is standing still), and a stop found moving on its own is stopped (`MS`) and the request fails; a wrong `MGS` echo, position reports with no echo, a report more than `OVERRUN_TOLERANCE` past the target, or no `MGF` within `MOVE_TIMEOUT_MS` all stop the move at once with `MS`; no `MGS` within `MGS_TIMEOUT_MS` sends a lone `\r` to end a half-received command while the bridge watches; `X EC=2 BAD ARG` is retried; garbled commands get up to 3 tries; an unanswered `P` now fails the move instead of falling back to the echo alone; a failed `/move` returns `position` (where the stop came to rest); replies nobody asked for are logged as `STRAY` and shown as `lastStray` in `/status`. 0.6.0 — `/move` reads the stop's position (`P`) first and skips `MG` when it is already at the target (`skipped: true`), and reads `P` again after a move, failing with "do not cut" if the stop isn't there; `lastPosition` is that measured position (`position`). If `P` can't be read the echo check alone applies. 0.5.0 — a move is only reported good when the amp echoed the requested target (a missing or wrong echo is retried once, then fails with "do not cut"); `/move` now returns the amp-confirmed `ampTarget`; every serial command/reply is logged to `logs\serial.log`. 0.3.0 — job label prints job name, then `WO# <workOrder>` on
  the next line (new optional `workOrder` field on `/print`). 0.2.0 — read travel limits (D10/D11) on connect, reject
  out-of-range `/move`, report `version`/`limitMin`/`limitMax` in `/status`.
  0.1.0 — initial.
- **Travel limits:** on connect the bridge reads the amp's `D10` (max) and
  `D11` (min) and rejects `POST /move` outside them with HTTP 400 (`outOfRange:
  true`) before anything is sent. Until they've been read, only the amp's own
  `ERR_MOVEMAX`/`ERR_MOVEMIN` apply. Protocol reference:
  `../docs/tigerstop-sdk/`. In `MOCK_SERIAL` mode set `MOCK_LIMIT_MIN` /
  `MOCK_LIMIT_MAX` to simulate limits.
- `SERIAL_PORT` will look like `COM3` on Windows or `/dev/ttyUSB0` on Linux.
- If the TigerStop is reset or unplugged, this reconnects automatically every
  3 seconds.
- Set `MOCK_SERIAL=true` to run without any real hardware attached at all —
  no COM port is opened; `portReady` is forced true and `POST /move` just
  logs the command it would have sent (e.g. `MG48.375\r`) and resolves after
  a short simulated delay instead of waiting on a real `MGF` ack. `POST
  /print` also skips the real printer socket in this mode, logging what it
  would have sent and reporting success instead of trying to reach a real
  Zebra printer — useful for exercising ForgeDesk's whole move/print/confirm
  flow standalone on a dev machine with nothing physically attached. `GET
  /status` reports `mockSerial: true` when this is on. Never enable it on
  the real shop-floor deployment.
- The ZPL label layout in `buildZpl()` matches the spec in
  `../docs/cutlist.txt` (1"x4", job/part/use top-left, elevation-length
  bottom-left, QR right side) — adjust dot offsets for your actual printer's
  DPI if labels don't line up.
- **The cut-complete sensor has no real hardware yet.** `sensorState` is an
  in-memory variable a real integration (another serial line, a GPIO/relay
  board, whatever gets picked) should write to instead of `/sensor/trigger`.
  `GET /sensor/status` is the contract Laravel depends on; keep that
  response shape when wiring in real hardware.
