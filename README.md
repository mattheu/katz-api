# katz-api

The API behind [KATZ](https://katz.on-forge.com/). It stores Connect 4 games
between the app's two users and authenticates each of them with their own API
key. Slim 4 on PHP 8.3, with MySQL 8 for storage. The contract is
[docs/api.md](docs/api.md).

## Running it locally

```bash
composer install
cp .env.example .env   # then fill in the database settings
php bin/katz migrate
php -S localhost:8080 -t public
```

The API is then at `http://localhost:8080/v1`.

`.env` holds the database connection (`DB_HOST`, default `127.0.0.1`;
`DB_PORT`, default 3306; `DB_NAME`; `DB_USER`; `DB_PASS`) and
`ALLOWED_ORIGINS`, a comma-separated list of origins the browser may call from.

Tests need their own MySQL database, set with the same names prefixed `TEST_`.
They empty it on every run, so never point them at real data. A throwaway
container does the job:

```bash
docker run -d --name katz-mysql -e MYSQL_ROOT_PASSWORD=root -e MYSQL_DATABASE=katz_test \
  -e MYSQL_USER=katz -e MYSQL_PASSWORD=katz -p 33061:3306 mysql:8.0
vendor/bin/phpunit
```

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
  DB_NAME=katz
  DB_USER=...
  DB_PASS=...
  ALLOWED_ORIGINS=https://katz.on-forge.com
  ```

  `DB_HOST` and `DB_PORT` only need setting if MySQL isn't on the same server.

- **Scheduler:** run `/home/forge/katz-api.on-forge.com/bin/backup.sh`
  nightly (adjust the path to the site directory). It writes a consistent
  `mysqldump` to `storage/backups/katz-YYYYmmdd-HHMMSS.sql.gz`, keeps the
  newest 14 and exits non-zero if the dump fails or comes out incomplete, so
  Forge flags it. Restore with `gunzip -c <file> | mysql <database>`.

Issue keys over SSH from the site directory with the `user:` commands above.

## Backups: still to decide

The nightly backups sit on the same server as the database, so they cover a
bad deploy or a mistaken command but not losing the server. Where to copy them
off-server is not yet decided.
