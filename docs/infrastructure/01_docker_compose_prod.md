# 01 — Konfigurasi `docker-compose.prod.yml`

```yaml
services:
  app:
    build:
      context: .
      dockerfile: docker/frankenphp/Dockerfile.prod
    container_name: his_app
    restart: always
    ports: ["80:80", "443:443", "443:443/udp"]
    env_file: [.env.production]
    environment:
      CLOUDFLARE_API_TOKEN: ${CLOUDFLARE_API_TOKEN}
      HIS_BASE_DOMAIN: ${HIS_BASE_DOMAIN:-his.rs-anda.id}
    volumes:
      - ./docker/frankenphp/Caddyfile:/etc/caddy/Caddyfile:ro
      - storage_app:/app/storage/app
      - caddy_data:/data
      - caddy_config:/config
    depends_on:
      pgbouncer: { condition: service_healthy }
      redis: { condition: service_healthy }
    deploy:
      resources:
        limits: { cpus: "12.0", memory: 32G }
        reservations: { cpus: "4.0", memory: 16G }
    logging:
      driver: "json-file"
      options: { max-size: "20m", max-file: "5" }
    networks: [his_internal]

  queue:
    build:
      context: .
      dockerfile: docker/frankenphp/Dockerfile.prod
    container_name: his_queue
    restart: always
    command: php artisan queue:work redis --queue=high,default,bridging --sleep=2 --tries=3 --max-time=3600 --memory=512
    env_file: [.env.production]
    volumes:
      - storage_app:/app/storage/app
    depends_on:
      pgbouncer: { condition: service_healthy }
      redis: { condition: service_healthy }
    deploy:
      resources:
        limits: { cpus: "6.0", memory: 16G }
        reservations: { cpus: "2.0", memory: 8G }
    logging:
      driver: "json-file"
      options: { max-size: "20m", max-file: "5" }
    networks: [his_internal]

  scheduler:
    build:
      context: .
      dockerfile: docker/frankenphp/Dockerfile.prod
    container_name: his_scheduler
    restart: always
    command: php artisan schedule:work
    env_file: [.env.production]
    depends_on:
      pgbouncer: { condition: service_healthy }
      redis: { condition: service_healthy }
    deploy:
      resources:
        limits: { cpus: "1.0", memory: 2G }
    logging:
      driver: "json-file"
      options: { max-size: "10m", max-file: "3" }
    networks: [his_internal]

  pgbouncer:
    image: edoburu/pgbouncer:v1.23.1-p0
    container_name: his_pgbouncer
    restart: always
    volumes:
      - ./docker/pgbouncer/pgbouncer.ini:/etc/pgbouncer/pgbouncer.ini:ro
      - ./docker/pgbouncer/userlist.txt:/etc/pgbouncer/userlist.txt:ro
    depends_on:
      postgres: { condition: service_healthy }
    deploy:
      resources:
        limits: { cpus: "2.0", memory: 2G }
        reservations: { memory: 1G }
    healthcheck:
      test: ["CMD-SHELL", "pg_isready -h 127.0.0.1 -p 6432 -U his_app_user"]
      interval: 10s
      timeout: 5s
      retries: 5
    networks: [his_internal]

  postgres:
    build:
      context: ./docker/postgres
      dockerfile: Dockerfile.prod
    container_name: his_postgres
    restart: always
    command: postgres -c config_file=/etc/postgresql/postgresql.conf
    environment:
      POSTGRES_DB: his_rs
      POSTGRES_USER: postgres
      POSTGRES_PASSWORD: ${POSTGRES_SUPERUSER_PASSWORD}
      POSTGRES_INITDB_ARGS: "--auth-host=scram-sha-256 --data-checksums"
    volumes:
      - pg_data:/var/lib/postgresql/data
      - ./docker/postgres/postgresql.conf:/etc/postgresql/postgresql.conf:ro
      - ./docker/postgres/pgbackrest.conf:/etc/pgbackrest/pgbackrest.conf:ro
      - ./docker/postgres/init.sql:/docker-entrypoint-initdb.d/01_init.sql:ro
    shm_size: 32g
    deploy:
      resources:
        limits: { cpus: "24.0", memory: 128G }
        reservations: { cpus: "12.0", memory: 64G }
    healthcheck:
      test: ["CMD-SHELL", "pg_isready -U postgres -d his_rs"]
      interval: 10s
      timeout: 5s
      retries: 10
    logging:
      driver: "json-file"
      options: { max-size: "50m", max-file: "5" }
    networks: [his_internal]

  redis:
    image: redis:7-alpine
    container_name: his_redis
    restart: always
    command: >
      redis-server --requirepass ${REDIS_PASSWORD} --appendonly yes
      --maxmemory 12gb --maxmemory-policy noeviction
    volumes: [redis_data:/data]
    deploy:
      resources:
        limits: { cpus: "2.0", memory: 16G }
        reservations: { memory: 8G }
    healthcheck:
      test: ["CMD", "redis-cli", "-a", "${REDIS_PASSWORD}", "ping"]
      interval: 10s
      timeout: 3s
      retries: 5
    networks: [his_internal]

volumes: { pg_data: , redis_data: , storage_app: , caddy_data: , caddy_config: }
networks:
  his_internal:
    driver: bridge
```
