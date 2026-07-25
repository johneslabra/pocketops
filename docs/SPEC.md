# PocketOps — Technical Specification

**A web-based management panel that turns an Android phone running Termux into a usable lightweight Linux server.**

- **Version:** 1.0 (specification)
- **Target runtime:** Termux on Android (aarch64), PHP 8.4+
- **Dev runtime:** Windows / macOS / generic Linux, PHP 8.2+
- **Status:** specification approved → phased implementation

---

## 1. Design Principles

These constrain every decision below. When a later section seems over-engineered, it is usually one of these being enforced.

1. **The phone is weak.** Every feature is measured in RAM and wakelock. No websockets daemon, no Docker, no supervisor, no Redis. Polling beats push. SQLite beats MySQL. Blade+Livewire beats a SPA build step.
2. **Shell execution is the entire attack surface.** All privileged behaviour funnels through one auditable chokepoint. Commands are `argv` arrays, never interpolated strings, never passed through a shell.
3. **Two execution paths, never one.** A *whitelisted* runner for everything the UI drives, and a *separate, opt-in, explicitly-dangerous* interactive path for the Terminal. They share no code and no permission.
4. **Termux is not Linux.** No systemd, no `/etc`, no root, no standard FHS. Paths live under `$PREFIX`. Battery, WiFi and sensors require `Termux:API`. The platform layer is abstracted so the app runs (degraded) anywhere.
5. **Fail visibly, degrade gracefully.** A missing binary or a denied Termux permission renders as `unknown`, never as a crash and never as a fake value.
6. **Local-first networking.** Binds to `127.0.0.1` by default. Remote access is the user's explicit choice via Tailscale or an SSH tunnel — never a naked LAN bind with no TLS.

---

## 2. Architecture

### 2.1 Layer diagram

```
┌───────────────────────────────────────────────────────────────┐
│  PRESENTATION                                                  │
│  Livewire 3 components · Blade · Bootstrap 5 · Alpine.js       │
│  wire:poll for live data · no build-step JS framework          │
└───────────────────────┬───────────────────────────────────────┘
                        │  (components call services, never Process)
┌───────────────────────▼───────────────────────────────────────┐
│  APPLICATION / DOMAIN SERVICES                                 │
│  SystemMetricsService   ServiceManager     ProjectManager      │
│  GitService             PackageManager     LogTailService      │
│  ProcessSupervisor      ApiKeyService      ActivityLogger      │
└───────────────────────┬───────────────────────────────────────┘
                        │  (services only speak CommandKey + args)
┌───────────────────────▼───────────────────────────────────────┐
│  EXECUTION CHOKEPOINT                                          │
│  CommandRegistry  →  CommandRunner  →  CommandResult           │
│  whitelist lookup    argv exec, no shell   stdout/stderr/exit  │
│                                                                │
│  ── separate, gated, off by default ──                         │
│  InteractiveShellService  (Terminal only)                      │
└───────────────────────┬───────────────────────────────────────┘
                        │
┌───────────────────────▼───────────────────────────────────────┐
│  PLATFORM DRIVERS   (PlatformDriver contract)                  │
│  TermuxDriver  ·  LinuxDriver  ·  StubDriver (dev on Windows)  │
│  resolves binary paths, /proc parsing, termux-* API calls      │
└───────────────────────┬───────────────────────────────────────┘
                        │
┌───────────────────────▼───────────────────────────────────────┐
│  PERSISTENCE — SQLite (WAL) · Eloquent · encrypted casts       │
└───────────────────────────────────────────────────────────────┘
```

### 2.2 The rule that matters

> A Livewire component or controller that constructs a shell string is a bug.
> A service that calls `Symfony\Component\Process` directly is a bug.
> Only `CommandRunner` and `InteractiveShellService` may spawn a process.

Enforced by an architecture test (Pest + `arch()`), see §11.6.

### 2.3 Platform driver abstraction

The single mechanism that lets this be developed on Windows and run on a phone.

```php
interface PlatformDriver
{
    public function name(): string;               // 'termux' | 'linux' | 'stub'
    public function supports(Capability $c): bool;// BATTERY, WIFI, PROC_STAT, PM2, ...
    public function prefix(): string;             // $PREFIX or '/usr'
    public function homeDir(): string;
    public function which(string $binary): ?string;
    public function readProc(string $path): ?string;
}
```

| Capability | Termux | Linux | Stub (dev) |
|---|---|---|---|
| CPU / RAM / uptime (`/proc`) | yes | yes | synthetic |
| Storage (`statvfs` / `df`) | yes | yes | synthetic |
| Battery (`termux-battery-status`) | yes¹ | no | synthetic |
| WiFi SSID (`termux-wifi-connectioninfo`) | yes¹ | no | synthetic |
| Temperature (`/sys/class/thermal`) | partial² | yes | synthetic |
| Package manager (`pkg`/`apt`) | yes | yes | synthetic |
| PM2 | if installed | if installed | synthetic |

¹ requires the **Termux:API** app *and* its companion package `pkg install termux-api`. Absent → `unknown`, with an actionable hint in the UI.
² many Android kernels restrict `/sys/class/thermal`; fall back to `termux-battery-status.temperature`.

Driver selection is automatic (`TERMUX_VERSION` env / `$PREFIX` presence / `PHP_OS_FAMILY`) and overridable via `POCKETOPS_DRIVER` in `.env`.

---

## 3. Folder Structure

```
pocketops/
├── app/
│   ├── Console/Commands/
│   │   ├── PocketOpsInstall.php          # interactive first-run setup
│   │   ├── PocketOpsDoctor.php           # environment diagnostics
│   │   └── ReconcileProcesses.php        # scheduled PID reconciliation
│   ├── Contracts/
│   │   ├── PlatformDriver.php
│   │   ├── ServiceDriver.php
│   │   └── MetricsCollector.php
│   ├── Enums/
│   │   ├── Capability.php
│   │   ├── ServiceStatus.php             # RUNNING | STOPPED | UNKNOWN
│   │   ├── Runtime.php                   # PHP | NODE | PYTHON | CUSTOM
│   │   └── ActivityAction.php
│   ├── Exceptions/
│   │   ├── CommandNotWhitelistedException.php
│   │   ├── CommandTimeoutException.php
│   │   └── UnsupportedCapabilityException.php
│   ├── Http/
│   │   ├── Controllers/
│   │   │   ├── Auth/LoginController.php
│   │   │   ├── FileDownloadController.php
│   │   │   ├── FileUploadController.php
│   │   │   ├── LogDownloadController.php
│   │   │   └── Api/V1/{SystemController,ProjectController,ServiceController}.php
│   │   ├── Middleware/
│   │   │   ├── EnsureSetupComplete.php
│   │   │   ├── EnsureTerminalEnabled.php
│   │   │   └── LogActivity.php
│   │   └── Requests/
│   ├── Livewire/
│   │   ├── Dashboard/{Overview,MetricCard,ServiceGrid}.php
│   │   ├── Services/{ServiceList,ServiceCard}.php
│   │   ├── Terminal/{Console,History,Favorites}.php
│   │   ├── Files/{Browser,Editor,UploadZone}.php
│   │   ├── Git/{RepositoryList,RepositoryDetail,CloneModal}.php
│   │   ├── Projects/{ProjectList,ProjectForm,ProjectDetail,EnvEditor}.php
│   │   ├── Logs/{Viewer,SourcePicker}.php
│   │   ├── Runtimes/{PhpServer,NodeApp,PythonApp}.php
│   │   ├── OpenClaw/{Panel,ProviderForm}.php
│   │   ├── ApiKeys/{KeyList,KeyForm}.php
│   │   ├── System/{DiskUsage,ProcessList,PackageManager}.php
│   │   └── Settings/{General,Security,SshInfo,TermuxInfo}.php
│   ├── Models/
│   ├── Policies/
│   ├── Providers/
│   │   ├── AppServiceProvider.php
│   │   └── PlatformServiceProvider.php   # binds PlatformDriver
│   ├── Repositories/
│   │   ├── Contracts/{ProjectRepository,ActivityLogRepository,...}.php
│   │   └── Eloquent/{EloquentProjectRepository,...}.php
│   ├── Services/
│   │   ├── Execution/
│   │   │   ├── CommandRegistry.php
│   │   │   ├── CommandRunner.php
│   │   │   ├── CommandResult.php
│   │   │   ├── ArgumentValidator.php
│   │   │   └── InteractiveShellService.php   # ⚠ terminal only
│   │   ├── Platform/{TermuxDriver,LinuxDriver,StubDriver,DriverFactory}.php
│   │   ├── Metrics/{SystemMetricsService,CpuCollector,MemoryCollector,
│   │   │             StorageCollector,BatteryCollector,NetworkCollector,
│   │   │             ThermalCollector,UptimeCollector}.php
│   │   ├── Process/{ProcessSupervisor,PidFileStore,ProcessProbe}.php
│   │   ├── Services/{ServiceManager,ServiceDetector}.php
│   │   ├── Projects/{ProjectManager,RuntimeResolver,EnvFileWriter}.php
│   │   ├── Git/{GitService,RepositoryScanner}.php
│   │   ├── Files/{FileManagerService,PathGuard,MimeGuesser}.php
│   │   ├── Logs/{LogTailService,LogSourceRegistry}.php
│   │   ├── Packages/{PackageManagerService}.php
│   │   ├── Security/{ApiKeyService,ActivityLogger}.php
│   │   └── OpenClaw/{OpenClawService,OpenClawHealthProbe}.php
│   └── Support/{ByteFormatter,Duration,Ansi.php}
├── bootstrap/app.php
├── config/pocketops.php                  # all panel config
├── database/
│   ├── database.sqlite
│   ├── migrations/
│   └── seeders/{DatabaseSeeder,ServiceDefinitionSeeder,FavoriteCommandSeeder}.php
├── docs/{SPEC.md,INSTALL-TERMUX.md,SECURITY.md}
├── resources/
│   ├── css/app.css                       # Bootstrap 5 + theme tokens
│   ├── js/app.js                          # Alpine + CodeMirror + xterm renderer
│   └── views/
│       ├── components/{layout,ui}/
│       ├── livewire/…
│       └── auth/login.blade.php
├── routes/{web.php,api.php,console.php}
├── scripts/                               # Termux install & boot helpers
│   ├── install.sh
│   ├── pocketops-start.sh
│   └── boot/start-pocketops.sh            # for Termux:Boot
├── storage/app/pocketops/
│   ├── run/                               # *.pid, *.meta.json
│   ├── logs/                              # per-managed-process logs
│   └── backups/
└── tests/{Feature,Unit,Arch}/
```

---

## 4. Database Schema

SQLite, WAL journal mode, `foreign_keys=ON`. All timestamps UTC.

### 4.1 Core

**`users`** — single-operator by default; table kept plural for future multi-user.
| column | type | notes |
|---|---|---|
| id | integer pk | |
| name | string | |
| email | string unique | |
| password | string | bcrypt/argon2id |
| two_factor_secret | text null | encrypted, Phase 8 |
| must_change_password | bool default 0 | set by installer |
| last_login_at | timestamp null | |
| last_login_ip | string null | |
| timestamps | | |

**`settings`** — typed key/value, no migration per preference.
| column | type | notes |
|---|---|---|
| id | integer pk | |
| key | string unique | e.g. `ui.theme` |
| value | text null | JSON-encoded |
| type | string | `string\|int\|bool\|json` |
| is_secret | bool default 0 | encrypted at rest when true |
| timestamps | | |

**`activity_logs`** — append-only audit trail. Never editable from the UI.
| column | type | notes |
|---|---|---|
| id | integer pk | |
| user_id | fk null on delete set null | |
| action | string | `ActivityAction` enum value |
| subject_type / subject_id | nullable morph | |
| command_key | string null | whitelist key, if applicable |
| arguments | text null | JSON, **redacted** via `Redactor` |
| exit_code | int null | |
| duration_ms | int null | |
| ip_address | string null | |
| created_at | timestamp | index |

Indexes: `(action, created_at)`, `(user_id, created_at)`.

### 4.2 Services & processes

**`service_definitions`** — detectable services; seeded, user-extendable.
| column | type | notes |
|---|---|---|
| id | integer pk | |
| key | string unique | `sshd`, `php`, `node`, `python`, `git`, `pm2`, `openclaw` |
| label | string | |
| binary | string | probe target for `which` |
| detect_strategy | string | `pgrep\|pidfile\|http\|version_only` |
| detect_argument | string null | pattern / path / URL |
| start_command_key | string null | whitelist key, null ⇒ no control buttons |
| stop_command_key | string null | |
| restart_command_key | string null | |
| is_controllable | bool default 0 | |
| sort_order | int default 0 | |
| timestamps | | |

**`managed_processes`** — anything PocketOps started itself (PHP server, node app, python app, project, OpenClaw).
| column | type | notes |
|---|---|---|
| id | integer pk | |
| owner_type / owner_id | morph null | Project, or null for ad-hoc |
| label | string | |
| command_key | string | |
| arguments | text | JSON argv tail |
| working_directory | string | |
| pid | int null | |
| pid_file | string | path under `storage/app/pocketops/run` |
| log_file | string | |
| port | int null | unique when not null (soft-checked) |
| status | string | `running\|stopped\|crashed\|unknown` |
| started_at / stopped_at | timestamp null | |
| exit_code | int null | |
| autostart | bool default 0 | started by boot script |
| timestamps | | |

Index: `(status)`, `(owner_type, owner_id)`.

### 4.3 Projects

**`projects`**
| column | type | notes |
|---|---|---|
| id | integer pk | |
| name | string | |
| slug | string unique | |
| directory | string | absolute, validated by `PathGuard` |
| repository_url | string null | |
| runtime | string | `Runtime` enum |
| start_command | text null | stored as JSON argv |
| stop_command | text null | |
| restart_command | text null | |
| port | int null | |
| log_path | string null | override; else managed log |
| autostart | bool default 0 | |
| notes | text null | |
| timestamps / soft deletes | | |

**`project_env_vars`**
| column | type | notes |
|---|---|---|
| id | integer pk | |
| project_id | fk cascade | |
| key | string | `[A-Z_][A-Z0-9_]*` |
| value | text | **encrypted cast** |
| is_secret | bool default 0 | masked in UI + redacted in logs |
| unique(project_id, key) | | |

**`git_repositories`** — discovered or registered checkouts.
| column | type | notes |
|---|---|---|
| id | integer pk | |
| project_id | fk null | |
| path | string unique | |
| remote_url | string null | |
| current_branch | string null | |
| last_synced_at | timestamp null | |
| timestamps | | |

### 4.4 Terminal

**`command_history`**
| id | user_id fk | command text | exit_code int null | duration_ms int null | working_directory string | created_at (index) |

**`favorite_commands`**
| id | user_id fk | label string | command text | sort_order int | timestamps |

### 4.5 Secrets

**`api_keys`**
| column | type | notes |
|---|---|---|
| id | integer pk | |
| provider | string | `openai\|anthropic\|gemini\|openrouter\|groq\|deepseek` |
| label | string | |
| key | text | **encrypted cast**, never returned to the browser |
| last_four | string(4) | the only part ever rendered |
| fingerprint | string | sha256, for dedupe without decrypting |
| is_active | bool default 1 | |
| last_used_at | timestamp null | |
| unique(provider, fingerprint) | | |

Plus Laravel defaults: `sessions`, `cache`, `jobs`, `job_batches`, `failed_jobs`, `personal_access_tokens`.

---

## 5. Models

| Model | Key casts / relations |
|---|---|
| `User` | `hasMany` CommandHistory, FavoriteCommand, ActivityLog; `HasApiTokens` |
| `Setting` | value cast dynamically by `type`; `Setting::get()/set()` cached facade |
| `ActivityLog` | `arguments` → array; `belongsTo` User; morph subject; **no `update()`** (guarded) |
| `ServiceDefinition` | `hasOne` current status (computed, not stored) |
| `ManagedProcess` | `status` → `ServiceStatus`; `arguments` → array; morph owner; scopes `running()`, `stale()` |
| `Project` | `runtime` → `Runtime`; `start_command` → array; `hasMany` EnvVar; `hasOne` GitRepository; `morphMany` ManagedProcess; `SoftDeletes` |
| `ProjectEnvVar` | `value` → `encrypted`; accessor `masked_value` |
| `GitRepository` | `belongsTo` Project |
| `CommandHistory` | `belongsTo` User |
| `FavoriteCommand` | `belongsTo` User |
| `ApiKey` | `key` → `encrypted`; hidden `key`; mutator auto-fills `last_four` + `fingerprint` |

---

## 6. Services

### 6.1 `CommandRegistry` — the whitelist

A static, code-defined map. **Not database-driven** — a DB-editable whitelist is not a whitelist.

```php
CommandKey::GIT_PULL => new CommandSpec(
    key:        'git.pull',
    binary:     'git',
    args:       ['-C', new PathArg('directory'), 'pull', '--ff-only'],
    timeout:    120,
    cwd:        null,
    permission: 'git.write',
);
```

Argument types (`ArgumentValidator`):

| Type | Rule |
|---|---|
| `PathArg` | must resolve inside an allowed root (§11.3); no `..`; no symlink escape; must exist unless `allowMissing` |
| `EnumArg` | value ∈ fixed set |
| `IntArg` | range-bounded (ports 1024–65535) |
| `SlugArg` | `^[A-Za-z0-9._-]{1,64}$` |
| `BranchArg` | git ref-name safe: no leading `-`, no `..`, no whitespace, no `~^:?*[\` |
| `PackageArg` | `^[a-z0-9][a-z0-9+._-]{0,63}$` |

Every argument is validated **before** the process is constructed. A value that fails validation throws — it is never sanitised-and-continued.

### 6.2 `CommandRunner`

```php
public function run(CommandKey $key, array $args = [], ?RunOptions $o = null): CommandResult;
public function stream(CommandKey $key, array $args, Closure $onOutput): CommandResult;
```

Guarantees:
- Resolves the `CommandSpec`; unknown key → `CommandNotWhitelistedException`.
- Builds `new Process([$binary, ...$args])` — **array form**, so no shell, no globbing, no `;`/`|`/`$()`.
- Absolute binary path resolved through `PlatformDriver::which()`; missing → typed failure, not an exception spam.
- Enforces per-spec timeout, idle timeout, and a hard output cap (default 2 MiB, truncation flagged).
- Scrubs env: passes a minimal allowlist (`PATH`, `HOME`, `PREFIX`, `LANG`, `TERM`) plus explicit per-run vars.
- Writes an `ActivityLog` row with redacted arguments and the exit code, always, including on failure.

`CommandResult`: `exitCode`, `stdout`, `stderr`, `durationMs`, `timedOut`, `truncated`, `successful()`.

### 6.3 `InteractiveShellService` ⚠

Deliberately isolated. Powers only the Terminal.

- Disabled unless `pocketops.terminal.enabled` **and** the authenticated user passes `EnsureTerminalEnabled`.
- Executes `bash -lc <string>` — arbitrary by design, which is the entire point of a terminal. There is no pretence of a whitelist here; pretending would be worse than being explicit.
- Per-session persistent `cwd`; `cd` is intercepted and applied to session state.
- Hard timeout (default 60 s), output cap, and a `pkill` kill-switch bound to the process group.
- Every submission is logged verbatim to `command_history` + `activity_logs`.
- The Settings page states plainly: *enabling this grants full device-level shell access to anyone who can reach this panel.*

Not a true PTY — no `vim`, no `top`, no colour-interactive programs. Real PTY support is roadmap (§13, ttyd).

### 6.4 `SystemMetricsService`

Aggregates collectors, each independently failable, each cached in the `array`+`file` store for 2 s so five polling components cost one read.

| Collector | Source | Fallback |
|---|---|---|
| Cpu | two `/proc/stat` samples 200 ms apart | `unknown` |
| Memory | `/proc/meminfo` (`MemAvailable`) | `unknown` |
| Storage | `disk_free_space` / `disk_total_space` on `$HOME` + `$PREFIX` | `df` parse |
| Battery | `termux-battery-status` (JSON) | `unknown` + install hint |
| Thermal | `/sys/class/thermal/thermal_zone*/temp` | battery temperature |
| Uptime | `/proc/uptime` | `unknown` |
| Network | `termux-wifi-connectioninfo`, `ip -j addr` | `unknown` |
| PublicIp | outbound HTTP, cached 15 min, **opt-in** | disabled |

Public IP lookup is off by default and clearly labelled — it is the only feature that talks to the internet unprompted.

### 6.5 `ProcessSupervisor`

The systemd replacement. No daemon; state lives in PID files + DB.

- **Start:** `setsid nohup <argv> >> log 2>&1 & echo $!` via a dedicated spec; writes `<uuid>.pid` and a `.meta.json` (argv, cwd, started_at, port).
- **Probe:** `posix_kill($pid, 0)` when `ext-posix` is present, else `/proc/<pid>` existence, plus a `/proc/<pid>/cmdline` match to defend against PID reuse.
- **Stop:** `SIGTERM` → wait `grace` (default 5 s) → `SIGKILL`, targeting the process *group*.
- **Reconcile:** scheduled每 minute — marks vanished PIDs `crashed`, appends the log tail to the activity record.
- **Autostart:** `pocketops:start-autostart` invoked by the Termux:Boot script.

PM2 is used for Node when present (`ServiceDetector` decides), because reimplementing PM2 badly helps nobody. Otherwise Node falls back to `ProcessSupervisor`.

### 6.6 Remaining services

| Service | Responsibility |
|---|---|
| `ServiceDetector` | resolves each `ServiceDefinition` to `RUNNING/STOPPED/UNKNOWN` + version string |
| `ServiceManager` | start/stop/restart via whitelist keys; refuses when `is_controllable = false` |
| `ProjectManager` | CRUD, start/stop/restart, delegates to `ProcessSupervisor`, writes `.env` via `EnvFileWriter` (atomic temp+rename, `0600`) |
| `GitService` | status/branches/log/pull/push/clone; parses porcelain v2; **never** handles credentials — push requires a pre-configured SSH key or credential helper, and the UI says so |
| `FileManagerService` | list/read/write/rename/move/delete/upload/download, all paths through `PathGuard` |
| `PathGuard` | `realpath` + allowed-root containment + symlink resolution + deny-list (`$PREFIX/etc`, the panel's own `.env` and `database.sqlite`) |
| `LogTailService` | byte-offset incremental tail, ring-buffered, ANSI→HTML via `Ansi`, search with a bounded scan |
| `PackageManagerService` | `pkg list-installed`, `pkg update`, `apt list --upgradable`; installs are **confirm-gated** and never auto-run |
| `ApiKeyService` | store/rotate/deactivate; decryption only ever server-side, at point of use |
| `OpenClawService` | generic managed-process driver: start/stop/restart/health + provider selection, backed by `managed_processes` and a config file it owns |
| `ActivityLogger` | single writer for the audit trail; owns `Redactor` |

---

## 7. Livewire Components

All read-only live data uses `wire:poll.visible` so a backgrounded tab stops waking the CPU — significant on a phone.

| Component | Route | Poll | Notes |
|---|---|---|---|
| `Dashboard\Overview` | `/` | 5 s | composes MetricCard ×11 + ServiceGrid |
| `Services\ServiceList` | `/services` | 10 s | start/stop/restart with confirm modal |
| `Terminal\Console` | `/terminal` | — | submit-per-command; xterm.js used as a *renderer* only |
| `Files\Browser` | `/files` | — | breadcrumb, sort, multi-select |
| `Files\Editor` | `/files/edit` | — | CodeMirror 6, lazy-loaded, 2 MiB edit cap |
| `Git\RepositoryList` | `/git` | 30 s | |
| `Git\RepositoryDetail` | `/git/{repo}` | 30 s | status, branches, last 50 commits |
| `Projects\ProjectList` | `/projects` | 10 s | |
| `Projects\ProjectDetail` | `/projects/{project}` | 5 s | tabs: overview, env, logs, commands |
| `Logs\Viewer` | `/logs` | 2 s | offset-based tail, pause-on-scroll, search |
| `Runtimes\PhpServer` | `/runtimes/php` | 5 s | port picker, conflict detection |
| `Runtimes\NodeApp` | `/runtimes/node` | 5 s | PM2 list when available |
| `Runtimes\PythonApp` | `/runtimes/python` | 5 s | venv aware |
| `OpenClaw\Panel` | `/openclaw` | 5 s | health, provider, linked API key |
| `ApiKeys\KeyList` | `/api-keys` | — | never renders a full key |
| `System\ProcessList` | `/system/processes` | 5 s | `ps` parse, kill is confirm-gated |
| `System\PackageManager` | `/system/packages` | — | |
| `Settings\General` | `/settings` | — | theme, auto-refresh, poll interval |
| `Settings\Security` | `/settings/security` | — | terminal toggle, password, sessions |

Shared Blade components: `<x-ui.stat-card>`, `<x-ui.status-badge>`, `<x-ui.confirm-button>`, `<x-ui.empty-state>`, `<x-ui.terminal-output>`, `<x-layout.app>`.

---

## 8. Routes

```php
// routes/web.php
Route::middleware('guest')->group(function () {
    Route::get('/login',  [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])
         ->middleware('throttle:5,1');
});

Route::middleware(['auth', 'setup.complete', 'activity'])->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('/',                    Dashboard\Overview::class)->name('dashboard');
    Route::get('/services',            Services\ServiceList::class);
    Route::get('/files',               Files\Browser::class);
    Route::get('/files/edit',          Files\Editor::class);
    Route::get('/git',                 Git\RepositoryList::class);
    Route::get('/git/{repository}',    Git\RepositoryDetail::class);
    Route::get('/projects',            Projects\ProjectList::class);
    Route::get('/projects/{project}',  Projects\ProjectDetail::class);
    Route::get('/logs',                Logs\Viewer::class);
    Route::get('/runtimes/{runtime}',  Runtimes\Dispatcher::class)
         ->whereIn('runtime', ['php', 'node', 'python']);
    Route::get('/openclaw',            OpenClaw\Panel::class);
    Route::get('/api-keys',            ApiKeys\KeyList::class);
    Route::get('/system/{section}',    System\Dispatcher::class)
         ->whereIn('section', ['disk', 'memory', 'processes', 'packages']);
    Route::get('/settings',            Settings\General::class);
    Route::get('/settings/security',   Settings\Security::class);

    // binary streams — controllers, not Livewire
    Route::get('/download/file',  FileDownloadController::class)
         ->middleware('throttle:30,1');
    Route::post('/upload/file',   FileUploadController::class)
         ->middleware('throttle:20,1');
    Route::get('/download/log/{source}', LogDownloadController::class);

    // terminal — separately gated
    Route::middleware('terminal.enabled')
         ->get('/terminal', Terminal\Console::class);
});

// routes/api.php — Sanctum tokens, for scripts/automation
Route::middleware(['auth:sanctum', 'throttle:60,1'])->prefix('v1')->group(function () {
    Route::get('system/metrics',            [SystemController::class, 'metrics']);
    Route::get('services',                  [ServiceController::class, 'index']);
    Route::post('services/{service}/{act}', [ServiceController::class, 'act'])
         ->whereIn('act', ['start', 'stop', 'restart']);
    Route::apiResource('projects', ProjectController::class)->only(['index', 'show']);
    Route::post('projects/{project}/{act}', [ProjectController::class, 'act'])
         ->whereIn('act', ['start', 'stop', 'restart']);
});
```

**Controllers exist only where Livewire is the wrong tool**: authentication, binary up/downloads, and the token API. Everything interactive is a Livewire component. No controller in this project calls a service that spawns a process without going through the same service layer the components use.

---

## 9. Security Architecture

### 9.1 Threat model

The realistic adversary is **anyone else on the WiFi**, not a nation state. The panel grants device-level code execution; treat it as an SSH server with a web UI.

| Threat | Control |
|---|---|
| Command injection | argv-only execution, no shell, typed argument validation, static whitelist |
| Path traversal | `PathGuard`: realpath + allowed-root containment + symlink resolution + deny-list |
| Unauthenticated access | auth on every route, no public endpoints beyond `/login` |
| Brute force | `throttle:5,1` on login, exponential lockout after 10 failures, logged |
| Session theft | `SESSION_SECURE_COOKIE` when HTTPS, `SameSite=Lax`, regenerate on login, 2 h idle timeout |
| CSRF | Laravel default on all state-changing routes (Livewire inherits) |
| Secret disclosure | `encrypted` casts, `$hidden`, `last_four`-only rendering, `Redactor` on every log write |
| Network exposure | binds `127.0.0.1` by default; changing it shows an explicit warning |
| Privilege creep | terminal off by default behind its own middleware and settings flag |
| Repudiation | append-only `activity_logs` with command key, argv, exit code, IP |

### 9.2 Not claimed

Stated plainly so nobody assumes otherwise: **there is no TLS by default and no sandbox.** Termux runs as a single unprivileged Android UID; anything PocketOps can do, the panel's user can do. This is a personal-server tool, not multi-tenant hosting. Remote access = Tailscale or `ssh -L`, documented in `INSTALL-TERMUX.md`.

### 9.3 Allowed filesystem roots

Configured in `config/pocketops.php`, default `$HOME` and `$HOME/storage` (Termux shared storage). `$PREFIX` is **read-only browsable**; the panel's own `.env`, `database.sqlite` and `storage/app/pocketops/run` are denied outright, read and write.

### 9.4 Authentication

Session auth for the UI. Sanctum **personal access tokens** for the API only — abilities scoped (`system:read`, `services:write`, `projects:write`), shown once at creation, revocable, `last_used_at` tracked.

### 9.5 Rate limits

`login` 5/min · `api` 60/min/token · `terminal` 30/min · `upload` 20/min · `download` 30/min · `package-install` 5/min.

### 9.6 Enforcement tests

```php
arch('only the runner spawns processes')
    ->expect(['Symfony\Component\Process', 'exec', 'shell_exec', 'proc_open', 'system', 'passthru', 'popen'])
    ->toOnlyBeUsedIn(['App\Services\Execution']);

arch('components never touch execution internals')
    ->expect('App\Livewire')->not->toUse('App\Services\Execution\CommandRunner');  // services only
```

---

## 10. Development Phases

Each phase ends with a runnable app and green tests. Nothing is "wired up later".

| # | Phase | Contents | Exit criteria |
|---|---|---|---|
| **1** | **Foundation** | Laravel 12 scaffold, SQLite+WAL, Livewire 3, Bootstrap 5 dark theme, layout shell, auth + login, `config/pocketops.php`, `PlatformDriver` + 3 drivers, `PocketOpsDoctor` | Login works; `artisan pocketops:doctor` reports the driver and capabilities on both Windows and Termux |
| **2** | **Execution core** | `CommandRegistry`, `ArgumentValidator`, `CommandRunner`, `CommandResult`, `ActivityLogger` + `Redactor`, arch tests | 100% of whitelist keys unit-tested incl. injection attempts; audit rows written |
| **3** | **Dashboard & metrics** | all collectors, `SystemMetricsService`, caching, `Overview` + `MetricCard`, graceful `unknown` states | 11 tiles render real data on a phone, synthetic on Windows |
| **4** | **Services** | `ServiceDefinition` seeder, `ServiceDetector`, `ServiceManager`, `ServiceList/Card` | SSH/PHP/Node/Python/Git/PM2 detected; sshd start/stop/restart works |
| **5** | **Process supervision** | `PidFileStore`, `ProcessSupervisor`, `ProcessProbe`, `ReconcileProcesses` scheduler, queue worker | a started process survives a panel restart and is correctly reattached |
| **6** | **Files & logs** | `PathGuard`, `FileManagerService`, `Browser`, `Editor` (CodeMirror), upload/download, `LogTailService`, `Viewer` | traversal test suite passes; 100 MB log tails without OOM |
| **7** | **Git & projects** | `GitService`, `RepositoryScanner`, `ProjectManager`, `EnvFileWriter`, project CRUD + lifecycle, runtime pages (PHP/Node/Python) | clone → configure → start → view logs, end to end |
| **8** | **Secrets & OpenClaw** | `ApiKeyService`, `KeyList/Form`, `OpenClawService` + health probe + provider config | keys encrypted at rest, never rendered; OpenClaw start/stop/health green |
| **9** | **System & settings** | disk/memory/process list, `PackageManagerService`, settings, SSH & Termux info, activity log viewer | package update flow works on-device |
| **10** | **Terminal** | `InteractiveShellService`, `EnsureTerminalEnabled`, `Console`, history, favorites, kill-switch | disabled by default; enabling requires an explicit typed confirmation |
| **11** | **Hardening & packaging** | `install.sh`, Termux:Boot script, `pocketops:install`, backups, docs, full test pass, perf pass on real hardware | cold install on a clean Termux in under 10 minutes |

---

## 11. Future Roadmap

- **True PTY terminal** — proxy `ttyd` (available in Termux) behind the panel's auth for real `vim`/`top`/colour support, replacing the submit-per-command console.
- **Reverse proxy & tunnels** — managed Cloudflare Tunnel / Tailscale Funnel so projects get a public HTTPS URL without port forwarding.
- **TLS by default** — self-signed cert generation + optional ACME via DNS-01 when a tunnel is configured.
- **Scheduled tasks UI** — cron-like jobs on top of Laravel Scheduler with `termux-job-scheduler` for doze-resistant wakeups.
- **Backups** — scheduled project + SQLite snapshots to shared storage, with restore.
- **Webhooks & auto-deploy** — pull-and-restart on push, once a tunnel exists.
- **Battery-aware scheduling** — pause polling and background jobs below a battery threshold or when unplugged.
- **Multi-device** — one panel enrolling several phones as agents over Tailscale.
- **2FA (TOTP)** and per-token IP pinning.
- **Metric history** — retain 24 h of CPU/RAM/temp in SQLite for sparklines, pruned nightly.

---

## 12. Known Constraints

Honest limitations, so they are not discovered as bugs:

1. **Android doze** kills background processes aggressively. Requires `termux-wake-lock` and battery-optimisation exemption; documented in install guide.
2. **No PTY** in Phase 10 — see roadmap.
3. **No root** — cannot manage ports < 1024, cannot see other apps' processes, `ps` output is limited to the Termux UID.
4. **`/sys/class/thermal` is often unreadable** on stock Android; temperature may be battery-only.
5. **SQLite + WAL on shared storage is unsafe** — the database must live on Termux internal storage, never `~/storage/shared`.
6. **Git push needs pre-configured credentials** — the panel will not prompt for or store git passwords.
