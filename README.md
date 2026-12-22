# OwnPass server

The API of OwnPass, a self-hosted password manager. The server is zero-knowledge: it stores only ciphertext and
verifiers, so it can neither read your vault nor learn your master password. Everything is encrypted and decrypted on
the device. The design is in the [specification](https://github.com/ownpass/spec).

PHP 8.4, no framework: PSR-7 and PSR-15 on Laminas Diactoros, [Doctrine DBAL](https://www.doctrine-project.org/projects/dbal.html)
and Doctrine Migrations, without the ORM.

## Run it

To install OwnPass on a server, follow the [install guide](https://ownpass.github.io/install.html). It uses the published
image, `ghcr.io/ownpass/api-server`, which brings the database up to date when it starts.

## Databases

The database is chosen with `DATABASE_URL`. The same code, queries and tests run on all three:

| Database | `DATABASE_URL` |
|---|---|
| SQLite | `sqlite:////data/ownpass.sqlite` |
| PostgreSQL | `postgresql://host/ownpass` |
| MySQL 8 | `mysql://host/ownpass` |

For PostgreSQL and MySQL, give the credentials in `DATABASE_USER` and `DATABASE_PASSWORD`, so they need no escaping.
Choose before the first start: nothing moves the data from one database to another.

## Configuration

Everything comes from environment variables.

| Variable | Meaning |
|---|---|
| `DATABASE_URL`, `DATABASE_USER`, `DATABASE_PASSWORD` | The database, see above. |
| `SERVER_SECRET` | At least 32 characters. Protects the two-step verification secrets, so keep it and back it up: without it every account loses its second factor. |
| `PUBLIC_URL` | The address of the web app, used in invitation mails. |
| `MAIL_DSN`, `MAIL_FROM` | Where mail goes, such as `smtp://user:password@host:587`. Logging in on a new device needs a mailed code. |
| `TRUSTED_PROXIES` | Comma separated addresses (CIDR allowed) of a reverse proxy in front of the API. Without it nobody is trusted and `X-Forwarded-For` is ignored. |
| `EMERGENCY_ACCESS` | `off` turns trusted contacts off. Default on. Give the server and the purge job the same value. |
| `ICONS` | `off` turns website icons off. Default on. The server needs outgoing HTTPS to fetch them. |
| `TOMBSTONE_RETENTION_DAYS` | How long deleted items are remembered for syncing devices. Default 90. Give the server and the purge job the same value. |

## Commands

| Command | What it does |
|---|---|
| `php bin/migrate` | Brings the database up to date. Other arguments go to Doctrine Migrations, such as `migrations:status`. |
| `php bin/purge` | Removes expired tokens, rate limit rows, old invitations and old tombstones, and sends the emergency access reminders (so it needs the mail settings and `PUBLIC_URL`). Run it every hour. |
| `php bin/backup > ownpass.sqlite` | A consistent copy of an SQLite database while the server runs. Use `pg_dump` or `mysqldump` for the others. |

The schema is described once in `src/Database/SchemaDefinition.php`, and the initial migration builds from it.
Until the first release the initial migration may still change. After that, every change to the schema needs a new
migration.

## Develop

The server is developed together with the web app in the main OwnPass repository, which has the Docker Compose setup
(a development database, a mail catcher and the web app). The server can also be tested on its own. The tests read the
cryptographic test vectors of the [specification](https://github.com/ownpass/spec), which must be mounted at `/docs`:

    git clone https://github.com/ownpass/spec ../spec
    docker build --target dev -t ownpass-server .
    docker run --rm -v "$PWD:/app" -v "$PWD/../spec:/docs:ro" ownpass-server sh -c "composer install && vendor/bin/phpunit --testsuite unit && vendor/bin/phpstan analyse"

The unit tests never touch a database. The integration tests need one, and each test works in a scratch database of
its own. Run them against the database that `DATABASE_URL` names:

    docker run --rm -v "$PWD:/app" -v "$PWD/../spec:/docs:ro" -e DATABASE_URL=sqlite:////tmp/ownpass.sqlite \
        ownpass-server vendor/bin/phpunit --testsuite integration

For PostgreSQL or MySQL, start a database, add `--network host`, and set `DATABASE_URL`, `DATABASE_USER` (it must be
allowed to create databases or schemas) and `DATABASE_PASSWORD`. CI runs the integration tests on all three databases.

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md). Report security problems privately, through the [security policy](https://github.com/ownpass/.github/security/policy).

## Licence

Not open source. For now all rights are reserved, except that you may run the official images, read the code and send pull requests. See [LICENSE.md](LICENSE.md). A final licence will follow.
