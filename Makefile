COMPOSE := docker compose --env-file infra/.env -f infra/docker-compose.dev.yml

.PHONY: env set-ip up dev andr down down-v logs build seed storage test

## Bootstrap .env files from examples (first-time setup)
env:
	@[ -f backend/.env ]  || cp backend/.env.example  backend/.env
	@[ -f mobile/.env ]   || cp mobile/.env.example   mobile/.env
	@[ -f infra/.env ]    || cp infra/.env.example     infra/.env

## Update EXPO_PUBLIC_API_URL with local machine IP
set-ip: env
	$(eval IP := $(shell ipconfig getifaddr en0 2>/dev/null || ipconfig getifaddr en1 2>/dev/null || ip route get 1.1.1.1 2>/dev/null | awk '{print $$7; exit}'))
	$(eval API_PORT := $(shell grep -E '^API_PORT=' infra/.env 2>/dev/null | cut -d= -f2 || echo 8000))
	@# macOS (BSD) sed needs an explicit backup suffix; .bak works on both.
	@sed -i.bak "s|^EXPO_PUBLIC_API_URL=.*|EXPO_PUBLIC_API_URL=http://$(IP):$(or $(API_PORT),8000)/api/v1|" mobile/.env && rm -f mobile/.env.bak
	$(eval RUSTFS_PORT := $(shell grep -E '^RUSTFS_PORT=' infra/.env 2>/dev/null | cut -d= -f2))
	@grep -q '^AWS_PUBLIC_ENDPOINT=' backend/.env || echo 'AWS_PUBLIC_ENDPOINT=' >> backend/.env
	@sed -i.bak "s|^AWS_PUBLIC_ENDPOINT=.*|AWS_PUBLIC_ENDPOINT=http://$(IP):$(or $(RUSTFS_PORT),9000)|" backend/.env && rm -f backend/.env.bak
	@echo "EXPO_PUBLIC_API_URL -> http://$(IP):$(or $(API_PORT),8000)/api/v1"
	@echo "AWS_PUBLIC_ENDPOINT -> http://$(IP):$(or $(RUSTFS_PORT),9000) (restart php: make up)"

## Start backend containers
up: env
	$(COMPOSE) up -d --build

## Start full dev stack: containers + Expo
dev: set-ip up
	cd mobile && npm run start

## Run android on device
andr: set-ip up
	cd mobile && npx expo run:android --device

## Stop containers
down:
	$(COMPOSE) down

## Stop containers and wipe volumes
down-v:
	$(COMPOSE) down -v

## Stream container logs
logs:
	$(COMPOSE) logs -f

## Rebuild images
build:
	$(COMPOSE) build

## Demo data (admin@inhaz.com / password, drivers, open requests)
seed:
	$(COMPOSE) exec php php artisan db:seed --force

## (Re)create the RustFS bucket
storage:
	$(COMPOSE) exec php php artisan inhaz:storage:init

## Backend test suite (Postgres, inside the container)
test:
	$(COMPOSE) exec postgres psql -U inhaz -tc "SELECT 1 FROM pg_database WHERE datname='inhaz_testing'" | grep -q 1 || $(COMPOSE) exec postgres psql -U inhaz -c "CREATE DATABASE inhaz_testing"
	$(COMPOSE) exec php php artisan test

## Run artisan inside the php container
art:
	$(COMPOSE) exec php php artisan $(filter-out $@,$(MAKECMDGOALS))
%:
	@:
