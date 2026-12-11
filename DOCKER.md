# Docker setup

This runs the Core PHP replacement, not the original Laravel application.
Install Docker Desktop with Compose and start Docker before proceeding. Run
the commands below in PowerShell from the `counsel-php` directory.
The website listens only on this laptop at `http://127.0.0.1:8196`, so it
does not change the original website on port 80 or the Laragon preview on
8195. MySQL is not exposed on a host port.

The image contains application code and dependencies, **not database records,
private credentials, or uploads**. MySQL and private lawyer credentials use
separate Docker volumes and persist across container restarts and rebuilds.
This setup is intended for local use, not a production deployment.

## Configure

```powershell
if (-not (Test-Path .\docker.env)) { Copy-Item .\docker.env.example .\docker.env }
if (-not (Test-Path .\docker-transfer)) { New-Item -ItemType Directory .\docker-transfer }
```

Edit `docker.env` locally. Set `COUNSEL_DB_PASSWORD` and
`MYSQL_ROOT_PASSWORD` to different, long random alphanumeric passwords.
Optionally set `GROQ_API_KEY` and the mail settings there. AI and email need
working external services; no API key or real data is included. Keep this
file private: it is ignored by Git and excluded from the build context.
Changing MySQL passwords in `docker.env` after the volume is initialized does
not update existing MySQL accounts.

Start MySQL:

```powershell
docker compose --env-file docker.env up -d db
```

Choose **one** database initialization method below. Both refuse to import
if the target database already contains tables. Neither reads or modifies the
original Laravel database or its private snapshot. A failed SQL import can
leave a partially initialized database: do not retry into it or remove a
volume containing data. Investigate and use a separate empty Compose project
for a fresh attempt.

### Option A: new empty application

```powershell
docker compose --env-file docker.env --profile tools run --rm import schema
```

This loads only `database/schema.sql`; it does not create user accounts or
sample records. Once the app is running, create the initial administrator
interactively:

```powershell
docker compose --env-file docker.env exec app counsel-create-admin admin@example.invalid "Counsel Administrator"
```

Use your own email and a unique password. The command hides password input and
refuses to create another super administrator if one already exists.

### Option B: privately transfer existing replacement data

1. On the source laptop, stop writes to the **`counsel_php` replacement
   database** and make a protected backup. Export its structure and data
   together as UTF-8 SQL using a trusted local MySQL client or phpMyAdmin.
   Include all tables and relationships. Do **not** export the original
   Laravel `counsel` database or use `database/counsel-snapshot.sql`. Configure
   the export without database-creation or `USE` statements, `DROP` statements,
   or GTID settings so that it imports into the empty `counsel_php` target.
2. Transfer that export privately to the new laptop and place it at
   `counsel-php\docker-transfer\database.sql`. It contains sensitive user
   records and password hashes: do not commit, email, or publish it. The
   transfer directory is ignored by Git and excluded from the image.
3. If the source replacement uses private credential uploads, privately copy
   the **contents** of its workspace `storage\private` directory into
   `counsel-php\docker-transfer\private`, preserving subdirectories and file
   names. These files are separate from MySQL. Keep their source unchanged.
4. On the new laptop, import into the empty Docker database and, if applicable,
   into the empty private-files volume:

   ```powershell
   docker compose --env-file docker.env --profile tools run --rm import database
   docker compose --env-file docker.env --profile tools run --rm import files
   ```

   Run the second command only when `docker-transfer\private` exists. It
   refuses to overwrite a nonempty private-files volume. These commands do
   not delete the transfer files; after verifying the new copy, store or
   dispose of them according to your security policy.

5. If the export came from an older replacement schema, review its
   compatibility and run the additive migration after starting the app:

   ```powershell
   docker compose --env-file docker.env exec app php schema/migrate-additions.php
   ```

   Sign in with an existing account and verify the records and credential
   downloads locally. Password hashes are transferred unchanged; no passwords
   are reset. Existing sessions are not transferred. External photo URLs
   still depend on their original hosts.

Database exports may need adjustment for MySQL 8.4 permissions and version
compatibility. Never run untrusted SQL. A database export is a point-in-time
copy: it will not include later changes on the source laptop.

## Start and stop

```powershell
docker compose --env-file docker.env up -d --build app
docker compose --env-file docker.env ps
docker compose --env-file docker.env stop
docker compose --env-file docker.env start
```

After initialization, open `http://127.0.0.1:8196/`. If that port is in use,
set `COUNSEL_HTTP_PORT` in `docker.env` to a free port and recreate the app
container with `docker compose --env-file docker.env up -d app`.
`stop` and `start` retain both data volumes. Do not use
`docker compose down -v`, which deletes those volumes and their data.
Keep independent, protected backups of both the database and private files;
Docker volumes are not backups.

## Back up a Docker installation for another laptop

Move any existing `docker-transfer\database.sql` and
`docker-transfer\private` to protected storage first; the backup commands
refuse to overwrite them. Stop the app to prevent writes while both parts are
copied, then create the backup:

```powershell
docker compose --env-file docker.env stop app
docker compose --env-file docker.env --profile tools run --rm backup database
docker compose --env-file docker.env --profile tools run --rm backup files
docker compose --env-file docker.env start app
```

The resulting `docker-transfer\database.sql` and `docker-transfer\private`
contain sensitive data. Transfer them privately and follow Option B on the
other laptop. If a backup command fails, it can leave an incomplete output;
do not treat that output as a backup. Restart the app once the backup attempt
is finished, and keep the old verified backups intact.
