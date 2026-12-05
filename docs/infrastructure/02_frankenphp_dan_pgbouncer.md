# 02 — FrankenPHP (Wildcard SSL) & PgBouncer

## 1. `docker/frankenphp/Dockerfile.prod`
Build custom FrankenPHP dengan plugin `caddy-dns/cloudflare` untuk Wildcard TLS Multi-Tenant:

```dockerfile
FROM dunglas/frankenphp:1-builder-php8.3-alpine AS builder

RUN XCADDY_SETCAP=1 \
    CGO_ENABLED=1 \
    XCADDY_GO_BUILD_FLAGS="-ldflags='-w -s'" \
    xcaddy build \
    --output /usr/local/bin/frankenphp \
    --with github.com/dunglas/frankenphp/caddy \
    --with github.com/caddy-dns/cloudflare

FROM node:22-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci
COPY resources ./resources
COPY vite.config.js ./
COPY app/Modules ./app/Modules
RUN npm run build

FROM dunglas/frankenphp:1-php8.3-alpine

COPY --from=builder /usr/local/bin/frankenphp /usr/local/bin/frankenphp

RUN install-php-extensions pdo_pgsql pgsql redis pcntl bcmath intl zip opcache

RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
RUN { \
    echo 'opcache.enable=1'; \
    echo 'opcache.memory_consumption=256'; \
    echo 'opcache.interned_strings_buffer=32'; \
    echo 'opcache.max_accelerated_files=20000'; \
    echo 'opcache.validate_timestamps=0'; \
    echo 'memory_limit=512M'; \
    echo 'upload_max_filesize=50M'; \
    echo 'post_max_size=55M'; \
    } > "$PHP_INI_DIR/conf.d/99-his-prod.ini"

WORKDIR /app
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-scripts --prefer-dist --optimize-autoloader

COPY . .
COPY --from=assets /app/public/build /app/public/build
RUN php artisan package:discover --ansi \
    && chown -R www-data:www-data /app/storage /app/bootstrap/cache

CMD ["frankenphp", "run", "--config", "/etc/caddy/Caddyfile"]
```

## 2. `docker/frankenphp/Caddyfile`
```caddyfile
{
    frankenphp {
        num_threads 24
        worker {
            file /app/public/index.php
            num 16
        }
    }
    servers {
        protocols h1 h2 h3
    }
}

{$HIS_BASE_DOMAIN}, *.{$HIS_BASE_DOMAIN} {
    root * /app/public
    encode zstd br gzip

    tls {
        dns cloudflare {env.CLOUDFLARE_API_TOKEN}
        resolvers 1.1.1.1 8.8.8.8
    }

    header {
        Strict-Transport-Security "max-age=31536000; includeSubDomains; preload"
        X-Content-Type-Options "nosniff"
        X-Frame-Options "SAMEORIGIN"
        Referrer-Policy "strict-origin-when-cross-origin"
        -Server
        -X-Powered-By
    }

    @hidden path /.*
    respond @hidden 404

    php_server {
        resolve_root_symlink
    }
}
```

## 3. PgBouncer (`docker/pgbouncer/pgbouncer.ini`)
```ini
[databases]
his_rs = host=postgres port=5432 dbname=his_rs

[pgbouncer]
listen_addr = 0.0.0.0
listen_port = 6432
auth_type = scram-sha-256
auth_file = /etc/pgbouncer/userlist.txt

# WAJIB 'session' jika SetTenantContext memakai set_config(..., false)
pool_mode = session
server_reset_query = DISCARD ALL

max_client_conn = 1500
default_pool_size = 120
min_pool_size = 20
reserve_pool_size = 30
reserve_pool_timeout = 3

server_idle_timeout = 300
client_idle_timeout = 0
query_timeout = 60
ignore_startup_parameters = extra_float_digits, search_path

log_connections = 0
log_disconnections = 0
log_pooler_errors = 1
stats_period = 60
```

### Generate `docker/pgbouncer/userlist.txt`
Ambil hash SCRAM-SHA-256 dari PostgreSQL:
```sql
SELECT rolname, rolpassword FROM pg_authid WHERE rolname = 'his_app_user';
```
