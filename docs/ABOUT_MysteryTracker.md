# About: Mystery Tracker (Mystery-Tracker)

**Live URL:** not recorded in the code. The empty `web.config` suggests an IIS (Windows) host.
**Source:** `C:\Development\Mystery-Tracker`
**Last verified:** 2026-10-17, against the code in this folder.

A plain PHP 8.3 app for running scavenger-hunt / escape-room style "mysteries": a player enters a mystery code, works through a chain of clues (with hints and image/PDF files), and enters a final solution code to win. A password-gated admin panel (`admin.php`) authors the content. No framework, Composer or build step. Engineering detail: [`../CLAUDE.md`](../CLAUDE.md).

It appears to be an earlier, simpler cousin of the **Sequence Mystery System** (the Online Detective Portal). Nothing else in the Frenika Devon toolset calls it or is called by it.

## Integration contract

### Owns / does not own

| Owns (source of truth) | Does not own |
|---|---|
| Its mysteries and their intros, clues, hints, solutions and per-mystery CSS (tables `Games`, `Stories`, `Clues`, `Hints`, `Solutions`, `Attributes`), plus uploaded files in `uploads/`. | Products, sales, subscribers, or any other app's data. |

### Inputs

| Input | Where | Required | Optional |
|---|---|---|---|
| Authoring | `admin.php` (`ADMIN_PASSWORD`), POST `action` = `add_` / `edit_` / `delete_` × `mystery` / `intro` / `clue` / `hint` / `solution` / `attribute`; AJAX `save_order`, `save_hint_order` | per form | Files: png, jpg, jpeg, gif, webp, pdf, ≤20 MB. |
| Players | `index.html` → `index.php` (mystery code) → `mystery.php` → `clues.php` → `solution.php` | mystery code | clue access codes (puzzle mode), solution code |

No JSON import. **Working example:** not applicable.

### Outputs and API

No API. The two AJAX actions return JSON to the admin page only.

### Reads from and writes to other apps

None. No outbound calls, no MailerLite.

### Vocabulary it depends on

- Clue mode per mystery: puzzle mode (`puzzleClues` true: type the next clue's code) or free-access mode.
- Table and column names come only from `configs/tables.php` and `configs/columns.php`; `tables2.php` / `columns2.php` are unused.
- No Frenika Devon brand names in the code.

### Constraints

- `DB_MODE` in `configs/db.php`: `sqlite` (tables auto-created) or `mysql` (run `setup.php?confirm=yes` once). It is currently `mysql`.
- Timezone: not set in the code (PHP default).
- **Fails silently:** a player who breaks the session chain is sent back to `index.php`; editing the unused `*2.php` config files has no effect.

### Known quirks

- MySQL credentials and the admin password live in `configs/db.php`, which is gitignored. Copy `configs/db.php.example` to create it.
- `admin.php` is one ~2,400-line file.

**Timezone (2026-10-18, Registry_Spec.md §9.8).** `config.php` now sets **America/Chicago** (none was set before).

**Last verified:** 2026-10-18.
