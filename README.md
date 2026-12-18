# AbotRate

Rate anything together and get a leaderboard: Christmas beers, sodas, cakes, wines, films …
A self-hosted web app for Synology Web Station (PHP 8.2 + SQLite, no build step, no libraries to
install), with the same accounts and login as the planner and AbotVault. English and Norwegian.

## What it does

- **Games** made from a ready-made template (Christmas soda test, Christmas beer tasting, wine
  tasting, bake-off, tier list, movie night, blank) and changed freely before and during play.
- **Two ways to play**
  - *Together at one screen* (physical): only the host needs an account. Everyone else is just a
    name, added in setup or during the game. People tap their own name on the shared screen, or
    take turns (in a fixed or random order) passing the phone.
  - *Everyone on their own device* (online): players join through an invite link with their own
    account and rate on their own phone; screens update by themselves. The host can still add
    guests without an account and rate for them.
- **Rating scales**: 1–10, 1–10 with halves, 0–10, 1–100 (slider), dice 1–6, stars 1–5, tiers
  S–F, or your own number range or your own labels ("Fantastic, Good, OK, Bad").
- **Several criteria** with weights (e.g. taste ×2, smell, look).
- **Order of the things**: as listed, random, or picked by the host as you go.
- **Blind test**: things get a letter (A, B, C …) at the start; a pouring list shows the key to
  whoever pours; the names are revealed in the finale.
- **Results** after every round or only at the end, counted as average, median or total. The
  finale reveals the places one at a time from the bottom, then shows the podium, every score,
  fun facts (most generous, strictest, most divisive, taste twins …), everyone's favourite and a
  download for Excel.

## Folder layout

```
public/      web root (index.php, setup.php, assets/) — the ONLY folder the web server may serve
src/         application code (App\ namespace)
views/       PHP templates
lang/        en.php, nb.php
migrations/  numbered SQL files, applied automatically on the first request after an update
data/        database, sessions, logs, app key (created automatically, never served)
bin/         package.ps1, builds the zip you unpack on the NAS (see Updating)
```

## Install on the Synology NAS

Same steps as AbotVault, with its own folder and address.

1. **Packages:** *Web Station* and *PHP 8.2* (already there for the other apps).
2. **PHP profile:** the PHP 8.2 profile the other apps use is fine (`pdo_sqlite`, `sqlite3`,
   `mbstring`, `sodium`, `openssl`, `fileinfo`; `gd` for profile pictures).
3. **Copy the files** to `/web/rating/` (unpack the install package from *Updating* below), so you
   have `/web/rating/public`, `/web/rating/src`, …
4. **Config:** copy `config.sample.php` to `config.php` and set `base_url` to the public address,
   e.g. `https://rating.yourname.myds.me`. Leave `admin_email` as is. `app_name` is the name in
   the top bar.
5. **Data folder:** keep it outside `/web`. Create a shared folder `rating-data` (Control Panel →
   Shared Folder), give the `http` user Read/Write on it, and set
   `'data_dir' => '/volume1/rating-data'` in `config.php`.
6. **Web portal:** Web Station → Web Portal → Create → Name-based, hostname e.g.
   `rating.yourname.myds.me`, port 80/443.
   - Document root: `/web/rating/public`
   - HTTP back-end server: **Apache HTTP Server 2.4**
   - PHP: the PHP 8.2 profile
   With Nginx, set `'pretty_urls' => false` in `config.php`.
7. **HTTPS:** add the address to your Let's Encrypt certificate (as a *Subject Alternative Name* on
   the myds.me certificate) and assign it to the portal under Certificate → Settings.
8. **Create the admin:** open `https://<your-address>/setup.php` and choose a username and password.
   The script creates the admin account and deletes itself. Admin → System checks the server setup.
9. **Backups:** add the `rating-data` folder to a Hyper Backup task.

"Forbidden" when you open the site: the `http` user must be able to read the whole `rating` folder
(File Station → Properties → Permission → user `http`, Read, apply to sub-folders and files).

## Updating

1. On your PC, in the repository folder: `powershell -ExecutionPolicy Bypass -File bin\package.ps1`
   This creates `dist\rating-update-<date>.zip`.
2. Copy the zip to `/web/rating/` in File Station and extract it there with *Overwrite existing
   files*. The zip never contains `config.php`, `setup.php` or any data.
3. Delete the zip. Database changes run automatically on the next page load.

For a fresh install, `bin\package.ps1 -Install` builds `dist\rating-install-<date>.zip`, which also
holds `public/setup.php`.

## Run locally

```bash
cp config.sample.php config.php   # base_url http://localhost:8080, force_https false
php -S localhost:8080 -t public public/index.php
```

Then open http://localhost:8080/setup.php.

## Playing a blind soda test (physical)

1. Home → **Christmas soda test**. Add the sodas (quick-add buttons, or paste one per line) and
   everyone's names (comma separated).
2. **Start the game.** The sodas are shuffled and get letters. Whoever pours opens
   *Host tools → Pouring list* on their own phone (signed in as the host) to see which letter is which.
3. For each soda, everyone taps their name and picks a score. When all names have a ✓, tap
   **Next soda**.
4. After the last one: **To the grand finale**, then *Reveal the next place* until the winner is shown.
