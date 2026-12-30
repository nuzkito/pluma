.PHONY: up stop down logs install update outdated build test format

# Start the development environment (editor, site preview and Vite dev server).
up:
	docker compose up -d

# Stop the development environment, keeping the containers and the test site.
stop:
	docker compose stop

# Stop and remove the development environment containers, resetting the test site.
down:
	docker compose down

# Follow the logs of the development environment.
logs:
	docker compose logs -f

# Install the PHP and frontend dependencies into the repository.
install:
	test -e .env || echo 'APP_ENV=local' > .env
	docker compose run --rm composer install
	docker compose run --rm node install

# Update the PHP and frontend dependencies to the latest versions.
update:
	docker compose run --rm composer update
	docker compose run --rm node update
	make build

# Show the PHP and frontend dependencies that have newer versions available.
outdated:
	docker compose run --rm composer outdated
	-docker compose run --rm node outdated

# Compile the assets into public/build/.
build:
	docker compose run --rm node run build

# Run the tests affected by the changes since the last run, replaying the rest
# from the test impact analysis cache.
test:
	docker compose run --rm --entrypoint php composer vendor/bin/pest --tia --parallel

# Format the PHP code with Pint.
format:
	docker compose run --rm --entrypoint php composer vendor/bin/pint
