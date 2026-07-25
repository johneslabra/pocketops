# Installing PocketOps on Termux

Written for the Phase 1 validation deploy. The goal of this first install is to
run `pocketops:doctor` on real hardware and find out what your device can
actually do — not to host anything yet.

---

## 0. Before you start

Install these from **F-Droid**, not the Play Store. The Play Store builds of
Termux are abandoned and will fail to install packages.

| App | Needed for |
|---|---|
| **Termux** | everything |
| **Termux:API** | battery %, charging state, WiFi SSID, temperature |
| **Termux:Boot** | starting the panel when the phone reboots (later phase) |

Installing the Termux:API *app* is only half of it — the companion package is
installed separately in step 1. Both are required or the battery and WiFi tiles
will report `unknown`.

---

## 1. Prepare Termux

```bash
pkg update && pkg upgrade -y

# Runtime and tooling
pkg install -y php composer git openssh termux-api

# Optional: lets the file manager reach ~/storage (Downloads, DCIM, …)
termux-setup-storage

# Keep Android from suspending the panel the moment the screen turns off
termux-wake-lock
```

Confirm the runtime before going further:

```bash
php -v                      # expect 8.2 or newer
php -m | grep -E 'pdo_sqlite|mbstring|openssl|posix'
```

`posix` missing is survivable — process supervision falls back to reading
`/proc` — but note it, because `pocketops:doctor` will flag it.

---

## 2. Get the code onto the phone

**Recommended — a private Git repository.** Push from your development machine,
pull on the phone. This is also how you will deploy every later phase.

```bash
# on the phone
cd ~
git clone https://github.com/<you>/pocketops.git
cd pocketops
```

For a private repo, generate a GitHub personal access token with `repo` scope
and use it as the password when git prompts. Do not paste the token into any
PocketOps screen — it belongs to git, not the panel.

**Alternative — straight over SSH,** no GitHub involved. Start `sshd` on the
phone (`sshd`, then `whoami` and `ifconfig` to get the user and address), and
from your development machine:

```powershell
scp -P 8022 -r .\pocketops u0_a123@192.168.1.42:/data/data/com.termux/files/home/
```

Whichever route you take, `vendor/` and `.env` are deliberately absent — they
are built on the device in the next step.

---

## 3. Install and configure

```bash
cd ~/pocketops

# ~2–5 minutes on a phone. --no-dev skips the test tooling.
composer install --no-dev --optimize-autoloader

cp .env.example .env
php artisan key:generate

touch database/database.sqlite
php artisan migrate --force

php artisan pocketops:install
```

The installer asks for a name, email and password, then prints the next step.

> **Do not move `database/database.sqlite` to `~/storage/shared`.** Android's
> shared storage is a FUSE mount where SQLite's WAL locking is unreliable, and
> the result is a silently corrupted database. `pocketops:doctor` treats this as
> a hard failure and refuses to pass.

---

## 4. The point of this deploy

```bash
php artisan pocketops:doctor
```

Read the **Capabilities** table carefully — it is the whole reason for
installing at this stage. Then send the machine-readable version back so the
next phase can be built against what your device really supports:

```bash
php artisan pocketops:doctor --json > ~/doctor.json
cat ~/doctor.json
```

Specifically worth knowing:

- `signals` — decides whether process supervision uses `posix_kill` or `/proc`
- `thermal` — whether real sensors work, or temperature has to come from the battery
- `battery` / `wifi` / `termux_api` — whether the Termux:API bridge responds
- `proc_stat` / `proc_meminfo` — whether CPU and RAM are readable at all

---

## 5. Run it

```bash
php artisan serve --host=127.0.0.1 --port=8000
```

Open `http://127.0.0.1:8000` in the phone's browser.

### Reaching it from another device

`127.0.0.1` is deliberate. PocketOps has no TLS of its own, so binding to the
LAN would put your session cookie and password on the network in cleartext, on
a panel that can execute commands.

Use one of these instead:

**SSH tunnel** — nothing to install on the phone beyond `sshd`:

```powershell
ssh -p 8022 -L 8000:127.0.0.1:8000 u0_a123@192.168.1.42
# then browse to http://127.0.0.1:8000 on your computer
```

**Tailscale** — install the Tailscale app, join your tailnet, then serve on the
tailnet address. Traffic is encrypted end to end and the panel is not exposed to
the local network.

---

## Troubleshooting

| Symptom | Cause |
|---|---|
| Panel dies when the screen turns off | Android doze. Run `termux-wake-lock`, and exempt Termux from battery optimisation in Android settings. |
| Battery / WiFi tiles say `unknown` | The Termux:API *app* or the `termux-api` *package* is missing. Both are required. |
| `composer install` killed | Out of memory. Try `COMPOSER_MEMORY_LIMIT=-1 composer install --no-dev`. |
| `database is locked` | Another process holds the file. Confirm WAL is on with `php artisan pocketops:doctor`. |
| Permission denied under `~/storage` | `termux-setup-storage` has not been run, or the Android permission was declined. |
| Assets missing / unstyled page | `public/build` was not committed. Run `npm run build` on your development machine and commit it. |
