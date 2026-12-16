# katz-api

The API behind [KATZ](https://katz.on-forge.com/). It stores Connect 4 games
between the app's two users and authenticates each of them with their own API
key. Slim 4 on PHP 8.3, with SQLite for storage. The contract is
[docs/api.md](docs/api.md).

## Running it locally

```bash
composer install
cp .env.example .env
php bin/katz migrate
php -S localhost:8080 -t public
```

The API is then at `http://localhost:8080/v1`. Tests: `vendor/bin/phpunit`.

`.env` holds two settings. `DB_PATH` is the SQLite file, relative to the repo
root unless absolute (default `storage/katz.sqlite`). `ALLOWED_ORIGINS` is a
comma-separated list of origins the browser may call from.

## Issuing keys

```bash
php bin/katz user:add <uuid> <username>   # prints the new key once
php bin/katz user:rotate <username>       # replaces it; the old key stops working
php bin/katz user:list
```

Use the UUID the app already holds for that person. Only a SHA-256 hash of
each key is stored, so a lost key can't be recovered, only rotated. Hand keys
over by something better than email.

Starting a game needs exactly one other user, so add both people before
either plays.

## Deploying on Forge

- **Web directory:** `/public`.
- **Deploy script**, after Forge's usual `git pull`:

  ```bash
  composer install --no-dev --optimize-autoloader
  php bin/katz migrate
  ```

- **Environment:**

  ```
  DB_PATH=storage/katz.sqlite
  ALLOWED_ORIGINS=https://katz.on-forge.com
  ```

- **Scheduler:** run `/home/forge/katz-api.on-forge.com/bin/backup.sh`
  nightly (adjust the path to the site directory). It writes an online
  snapshot to `storage/backups/katz-YYYYmmdd-HHMM.sqlite`, keeps the newest 14
  and exits non-zero if the copy fails, so Forge flags it. It needs the
  `sqlite3` command-line tool on the server.

Issue keys over SSH from the site directory with the `user:` commands above.

## Backups: still to decide

The nightly backups sit on the same server as the database, so they cover a
bad deploy or a mistaken command but not losing the server. Where to copy them
off-server is not yet decided.
