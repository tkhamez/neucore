# Installation

<!-- toc -->

- [EVE API Setup](#eve-api-setup)
- [Application Setup](#application-setup)
  * [Run Docker Image](#run-docker-image)
    + [Production environment](#production-environment)
    + [Further Configuration](#further-configuration)
  * [Manual Installation](#manual-installation)
    + [Server Requirements](#server-requirements)
    + [Install/Update](#installupdate)
  * [Docker Development Environment](#docker-development-environment)
- [Post Installation](#post-installation)
  * [Cronjob](#cronjob)
  * [Customization](#customization)
  * [Security](#security)
- [Build Distribution](#build-distribution)
- [Create Docker Image](#create-docker-image)

<!-- tocstop -->

## EVE API Setup

- Visit https://developers.eveonline.com and create a new application.
- Connection Type: "Authentication & API Access", add the required scopes. Scopes for the backend
  are configured with the environment variable NEUCORE_EVE_SCOPES. To use the "auto-allowlist"
  feature for the Watchlist, the scopes must include `esi-corporations.read_corporation_membership.v1`.
- Set the callback to `https://your.domain/login-callback`.

## Application Setup

Below are several alternatives for running Neucore.

All installation methods share the same configuration via environment variables, see [.env.dist](../backend/.env.dist).

### Run Docker Image

You can run Neucore using the [Docker](https://www.docker.com/) image from 
https://hub.docker.com/r/tkhamez/neucore.

This is how you install Docker on Ubuntu 22.04:

```
sudo apt install docker.io
sudo usermod -a -G docker user
sudo systemctl enable docker
```

In the second line replace "user" with your username, after that login again.

If you don't have a database, you can also use Docker to create one, for example:

```shell
docker network create neucore_prod

docker run \
  --volume="$(pwd)/docker-db":/var/lib/mysql \
  --env=MARIADB_USER=neucore \
  --env=MARIADB_PASSWORD=neucore \
  --env=MARIADB_DATABASE=neucore \
  --env=MARIADB_ROOT_PASSWORD=neucore \
  --network=neucore_prod \
  --name=neucore_db_prod \
  --restart=always \
  --detach=true \
  mariadb:10.11

# to stop it again:
docker stop neucore_db_prod
```

A Memcached server is recommended. You can also run it with Docker:

```shell
docker run \
  --network=neucore_prod \
  --name neucore_memcache \
  --restart=always \
  --detach=true \
  memcached:1.6-alpine
````

Next, start Neucore (adjust EVE client ID and secret): 

```shell
docker run \
  --env=NEUCORE_APP_ENV=prod \
  --env=NEUCORE_DATABASE_URL="mysql://neucore:neucore@neucore_db_prod/neucore" \
  --env=NEUCORE_EVE_CALLBACK_URL="http://localhost:8080/login-callback" \
  --env=NEUCORE_EVE_CLIENT_ID=123 \
  --env=NEUCORE_EVE_SECRET_KEY=abc \
  --env=NEUCORE_EVE_SCOPES="esi-corporations.read_corporation_membership.v1" \
  --env=NEUCORE_SESSION_SECURE=0 \
  --env=NEUCORE_MEMCACHED_SERVER=neucore_memcache:11211 \
  --env=NEUCORE_ESI_HEADER_STORAGE=memcached \
  --workdir=/var/www/backend \
  --publish=8080:80 \
  --network=neucore_prod \
  --name=neucore_prod_http \
  --restart=always \
  --detach=true \
  tkhamez/neucore
```

This example uses a Memcached server, remove NEUCORE_ESI_HEADER_STORAGE if you don't want to use it.
If you are not using a database or Memcached server via Docker, you can remove the `--network` argument.

The above will automatically start the container when the server is started if the Docker daemon is running.
The application will be available on port 8080, e.g. http://localhost:8080.

This is how you stop and restart the container or remove it completely:

```shell
# stop and restart:
docker stop neucore_prod_http
docker start neucore_prod_http

# Remove the container to be able to use "docker run" again
docker rm neucore_prod_http
```

Then create the database schema and add the initial data:

```shell
docker exec -u www-data neucore_prod_http vendor/bin/doctrine-migrations migrations:migrate --no-interaction
docker exec -u www-data neucore_prod_http bin/console doctrine-fixtures-load
```

Now login at http://localhost:8080/ (replace localhost with your IP address if you run it on a remote host), 
then make yourself an admin:

```shell
docker exec -u www-data neucore_prod_http bin/console make-admin 1
```

Continue reading [Getting started](../README.md#getting-started).

#### Production Environment

In a production environment you want to run a web server with SSL and remove the `NEUCORE_SESSION_SECURE=0` 
environment variable.

You can do that by setting up a reverse proxy (recommended) or by forwarding the SSL port from the Docker 
container and providing an SSL certificate.

To use SSL from Docker, use the following arguments when running the container:

```
  --volume="/path/to/your/certificate":/etc/ssl/certs/neucore.pem \
  --volume="/path/to/your/key":/etc/ssl/private/neucore.key \
  --publish=443:443 \
```

If you do not have a certificate, you can remove those arguments, but there will be a certificate warning
from your browser.

The application will be available at e.g. https://localhost.

Example reverse proxy configuration for Apache, including necessary setup on Ubuntu 22.04:

```
sudo apt install apache2 certbot python3-certbot-apache
sudo a2enmod ssl proxy proxy_http
sudo a2ensite default-ssl

sudo nano /etc/apache2/sites-available/z-neucore.conf
  <VirtualHost *:443>
    ServerName your.domain.tld
    ProxyPreserveHost On
    ProxyRequests off
    ProxyPass / http://localhost:8080/
    ProxyPassReverse / http://localhost:8080/
  </VirtualHost>

sudo a2ensite z-neucore
sudo certbot --apache

sudo systemctl restart apache2
```

Once the reverse proxy is working, change the callback URL and the "publish" argument of 
Docker so that the port is no longer available for every IP address:

```
--env=NEUCORE_EVE_CALLBACK_URL="https://your.domain.tdl/login-callback" \
--publish=127.0.0.1:8080:80 \
```

#### Further Configuration

To access the database from the host, add the following argument when running the database container, for example:

```
  --publish=127.0.0.1:33060:3306 \
```

To store the logs on the host, create a directory, change its permission, and add a "volume" argument
when running the Neucore container, for example:

```shell
mkdir docker-logs && sudo chown 33 docker-logs
```
```
  --volume="$(pwd)/docker-logs":/var/www/backend/var/logs \
```

To use a custom [custom.js](../frontend/public/custom.js) file, add the following argument, 
for example:

```
  --volume="$(pwd)/custom.js":/var/www/web/dist/custom.js \
```

To add a service plugin, for example, the [Discord Plugin](https://github.com/tkhamez/neucore-discord-plugin),
add the following arguments (note: `$(pwd)/neucore-discord-plugin` is the path on the host where you stored
the plugin), for example:

```
  --volume=$(pwd)/neucore-discord-plugin:/var/www/plugins/discord \
  --env=NEUCORE_PLUGINS_INSTALL_DIR=/var/www/plugins \
  --env=NEUCORE_DISCORD_PLUGIN_DB_DSN="mysql:dbname=neucore_discord;host=192.168.1.2;user=neucore;password=neucore" \
```

### Manual Installation

#### Server Requirements

A Linux server (others may work but were not tested).

To run the application:
* PHP 8.2.0–8.5 (64bit version), see [backend/composer.json](../backend/composer.json) for
  necessary and suggested extensions (apcu, memcached and sodium highly recommended).
* MariaDB or MySQL Server (tested with MariaDB 10.11, 11.4, 11.8, 12.3 and MySQL 8.0.22, 8.4, 9.7).
  Unit tests can also be run with an SQLite in-memory database.
* Optionally, a Memcached server (tested with 1.6).
* An HTTP Server with support for PHP and URL rewriting.
  * Set the document root to the `web` directory.
  * Configure URL rewriting to `app.php`:
    * For Apache there's a [.htaccess](../web/.htaccess) file in the `web` directory (set `AllowOverride All` 
      in your VirtualHost configuration for that directory if you want to use it).
    * For Nginx there's a sample [configuration](../setup/docker-nginx.conf) file in the `setup` directory.

Additionally, for a development environment and to build the application:
* PHP extensions: pdo_sqlite (optional for unit tests), xdebug (optional for debugging)
* Composer >= 2.11
* Node.js 24
* Java runtime >=11 (but only tested with v17) to generate the OpenAPI JavaScript client

#### Install/Update

[Download](https://github.com/tkhamez/neucore/releases) the pre-built distribution
file and extract it.

Copy `backend/.env.dist` file to `backend/.env` and adjust values or
set the required environment variables accordingly.

Make sure that the web server can write to the log and cache directories, by default
`backend/var/logs` and `backend/var/cache`.

The app uses umask 0002 when writing files and directories (the owner and group can read and write).
Please note that both the web server and console user write the same files to the cache directory. 
So make sure they can override each other's files, e.g. by putting them into each other's group, 
using the same user or setting the setgid bit.

If available, the app uses an APCu cache in production mode. It must be cleared during an update:
depending on the setup, restart the web server or php-fpm.

Now you need to run the database migrations and seeds and clear the cache.

If you are using a different cache directory, you must first copy or generate the Doctrine proxy cache files:
```
cp -R backend/var/cache/proxies /path/to/your/cache/proxies
# or
cd backend
bin/doctrine orm:generate-proxies
```

Then execute (adjust the cache path if necessary)
```
cd backend
rm -rf var/cache/di
vendor/bin/doctrine-migrations migrations:migrate --no-interaction
bin/console doctrine-fixtures-load
```

### Docker Development Environment

This needs [Docker Compose](https://docs.docker.com/compose/) V2. Only tested on Linux and once or 
twice on macOS.

Copy `backend/.env.dist` file to `backend/.env` and adjust values, the database password and user 
are both `neucore`, the database host is `neucore_db` and the database name also `neucore`.

Copy `setup/compose.yaml` to `/compose.yaml` and adjust its content if necessary.

- Build the containers:  
  `docker compose build`  
- Start services:  
  `docker compose up`  
- Install the app:  
  `setup/install-docker.sh`
  `docker compose exec neucore_node npm run build`  
- After the first login, make the account with the ID 1 admin:  
  `docker compose exec neucore_php bin/console make-admin 1`
- Run tests and other commands in the php and node containers:  
  `docker compose exec neucore_php /bin/sh`  
  `docker compose exec neucore_node /bin/sh`  

The web application is available at http://localhost:8080, the frontend development server at http://localhost:5173.
The database is also available at `127.0.0.1:30306` and it's data is stored in the `.db` subdirectory.

## Post Installation

### Cronjob

Set up necessary cron jobs, e.g. every 8 hours using a lock file (adjust user and paths):
```
0 4,12,20 * * * neucore /usr/bin/flock -n /tmp/neucore-run-jobs.lock /var/www/neucore/backend/bin/run-jobs.sh
```

The output is logged to backend/var/logs. It can be filtered to see how long each job was running, e.g.:
```
cat app-cli-2022w36.log | grep -E 'Started|Finished' > app-cli-2022w36-filtered.log
```

### Customization

Adjust `web/dist/custom.js` if you want to add you own JavaScript code, e.g. for analytics software. 

### Security

#### DNS Rebinding Protection

Make sure to set the `NEUCORE_ALLOWED_HOSTS` environment variable to an appropriate value - that is, your domain.

#### Rate Limits

Configure IP-based rate limiting by setting the `NEUCORE_RATE_LIMIT_` environment variables to the
appropriate values (see [.env.dist](../backend/.env.dist)).

#### ESI Token Encryption

ESI tokens (access and refresh tokens of characters as well as the mail token) are stored
encrypted in the database if `NEUCORE_TOKEN_ENCRYPTION_KEY` is set and
`NEUCORE_TOKEN_ENCRYPTION_ENABLED` is `1` (the default). The key value must be a base64-encoded,
32 byte key, generated for example with:

```shell
php -r "echo base64_encode(sodium_crypto_secretbox_keygen());"
```

If the key is not set or `NEUCORE_TOKEN_ENCRYPTION_ENABLED` is `0`, newly stored tokens are
unencrypted. Existing tokens keep working and are encrypted automatically the next time they are
updated while encryption is enabled.

To decrypt all existing tokens without encrypting new ones, set `NEUCORE_TOKEN_ENCRYPTION_ENABLED=0`
and run `bin/console encrypt-tokens --decrypt`. The key is still required for decryption. Set
`NEUCORE_TOKEN_ENCRYPTION_ENABLED=1` afterwards to resume encrypting new tokens.

Keep the key secret and back it up: without the correct key, encrypted tokens cannot be decrypted
and characters have to log in again.

#### HTTP Header

It is recommended to set the following security-related HTTP headers in the web server configuration:

```
Strict-Transport-Security "max-age=31536000"
Content-Security-Policy "default-src 'none'; style-src 'self'; script-src 'self'; font-src 'self' data:; img-src 'self' data: https://images.evetech.net; connect-src 'self' https://esi.evetech.net; form-action 'self'; base-uri 'none'; frame-ancestors 'none';"
X-Frame-Options "DENY"
X-Content-Type-Options "nosniff"
Referrer-Policy "same-origin"
Cross-Origin-Embedder-Policy "credentialless"
Cross-Origin-Opener-Policy "same-origin"
Cross-Origin-Resource-Policy "same-origin"
Permissions-Policy: "accelerometer=(), ambient-light-sensor=(), autoplay=(), battery=(), camera=(), cross-origin-isolated=(), display-capture=(), encrypted-media=(), execution-while-not-rendered=(), execution-while-out-of-viewport=(), fullscreen=(), geolocation=(), gyroscope=(), keyboard-map=(), magnetometer=(), microphone=(), midi=(), navigation-override=(), payment=(), picture-in-picture=(), publickey-credentials-get=(), screen-wake-lock=(), sync-xhr=(), usb=(), web-share=(), xr-spatial-tracking=(), clipboard-read=(), clipboard-write=(self), gamepad=(), speaker-selection=(), conversion-measurement=(), focus-without-user-activation=(), hid=(), idle-detection=(), serial=(), trust-token-redemption=(), unload=(), window-management=(), storage-access=(), vertical-scroll=()"
```

Notes:
- `Cross-Origin-Embedder-Policy "credentialless"` is necessary to load images from https://images.evetech.net/.
- For `Permissions-Policy` see also https://github.com/w3c/webappsec-permissions-policy/blob/main/features.md

## Build Distribution

There is a script that builds the distribution package, `setup/dist-docker.sh`. It needs a 
working development environment.

## Create Docker Image

You can create the image yourself. Clone the repository and build a distribution (see below) or
[download](https://github.com/tkhamez/neucore/releases) and place it in the subdirectory `dist`
(create it if it doesn't exist). Make sure there is only one `neucore-*.tar.gz` file. Then execute
the following:

```shell
docker buildx build -f setup/Dockerfile --no-cache -t neucore dist
```
