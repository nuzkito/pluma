# Node stage: used only by the `node` service in docker-compose.yml, which
# installs node_modules into the mounted repo and runs the Vite dev server.
FROM alpine:3.23 AS node-cli

RUN apk add --no-cache nodejs npm \
    && npm install -g npm@12 \
    && npm cache clean --force

# npm's default cache lives in $HOME, which is not writable when the container
# runs as the host user. Create it upfront so the volume mounted there inherits
# the ownership instead of belonging to root.
ENV npm_config_cache=/tmp/npm

RUN mkdir -p /tmp/npm && chown 1000:1000 /tmp/npm

WORKDIR /pluma

ENTRYPOINT ["npm"]

# Browser stage: used only by the `browser` service in docker-compose.yml, so
# agents can test the editor in Chrome and Firefox with Puppeteer.
FROM node:24-trixie-slim AS browser

RUN apt-get update \
    && apt-get install -y --no-install-recommends chromium firefox-esr fonts-liberation \
    && rm -rf /var/lib/apt/lists/* \
    && npm install -g puppeteer-core@25.14.0 \
    && npm cache clean --force

ENV NODE_PATH=/usr/local/lib/node_modules \
    CHROME_PATH=/usr/bin/chromium \
    FIREFOX_PATH=/usr/bin/firefox-esr \
    HOME=/tmp

CMD ["sleep", "infinity"]

# Composer stage: PHP with Composer, the tools it needs to fetch packages and
# the extensions composer.json requires (gd), so the platform check passes.
# The build below uses it, and so does the `composer` service in
# docker-compose.yml, which installs into the mounted repo.
FROM php:8.5-cli-alpine AS composer-cli

RUN apk add --no-cache git unzip libpng-dev libjpeg-turbo-dev freetype-dev \
    && docker-php-ext-configure gd --with-jpeg --with-freetype \
    && docker-php-ext-install gd

# Pest's test impact analysis records which source lines each test covers, so it
# needs a coverage driver. Without one it silently records nothing and every run
# re-runs the whole suite. pcov is used instead of Xdebug because it only does
# coverage, which is all this needs, and is much faster at it.
RUN apk add --no-cache --virtual .pcov-build-deps $PHPIZE_DEPS \
    && pecl install pcov \
    && docker-php-ext-enable pcov \
    && apk del .pcov-build-deps

# The CLI runs without OPcache by default, so every test compiles again the
# views and config files it loads. The file cache shares the compiled code
# between the processes of a parallel run. The optimizer is off because it can
# remove lines that pcov would otherwise report as covered, and files are always
# revalidated because some tests rewrite a view right after rendering it.
RUN mkdir -p /tmp/opcache && chown 1000:1000 /tmp/opcache \
    && printf 'opcache.enable_cli = 1\nopcache.file_cache = /tmp/opcache\nopcache.revalidate_freq = 0\nopcache.optimization_level = 0\n' > /usr/local/etc/php/conf.d/99-opcache.ini

# Short tags break any template starting with an XML declaration.
RUN printf 'short_open_tag = Off\n' > /usr/local/etc/php/conf.d/99-short-open-tag.ini

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Composer keeps its cache and config under $COMPOSER_HOME; the default ($HOME)
# is not writable when the container runs as the host user. Create it upfront so
# a volume mounted there inherits the ownership instead of belonging to root.
ENV COMPOSER_HOME=/tmp/composer

RUN mkdir -p /tmp/composer && chown 1000:1000 /tmp/composer

# Pest keeps the test impact analysis graph under $HOME, which defaults to the
# unwritable `/` when the container runs as the host user. Point it somewhere
# writable so a volume mounted there keeps the graph between runs; without it
# every `--rm` run starts cold and re-runs the whole suite.
ENV HOME=/tmp/pest

RUN mkdir -p /tmp/pest && chown 1000:1000 /tmp/pest

WORKDIR /pluma

ENTRYPOINT ["composer"]

# Build stage: install dependencies and scaffold the test site from template/,
# filled with the example content from demo/.
FROM composer-cli AS builder

COPY . .

RUN --mount=type=cache,target=/tmp/composer/cache \
    composer install --no-dev --no-interaction --no-progress

WORKDIR /site

RUN cp -a /pluma/template/. /site/

# The scaffold has no pages and /site is built from scratch every time the
# container is recreated, so the image ships an example site: a page with
# Markdown samples, a tag and the settings the demo shows off already on.
RUN cp -a /pluma/demo/. /site/

# Final stage: only PHP and the scaffolded site. The application code,
# vendor/, .env and public/build come from the bind mount at runtime.
# Alpine's php85 packages with just the extensions Laravel needs (plus gd,
# required to optimize image assets at generation time) are still much
# smaller than the official monolithic PHP build.
FROM alpine:3.23

RUN apk add --no-cache \
        php85>=8.5.12 \
        php85-ctype \
        php85-curl \
        php85-dom \
        php85-fileinfo \
        php85-gd \
        php85-iconv \
        php85-mbstring \
        php85-openssl \
        php85-session \
        php85-simplexml \
        php85-tokenizer \
        php85-xml \
        php85-xmlreader \
        php85-xmlwriter \
    && ln -s /usr/bin/php85 /usr/bin/php \
    # PHP discards bigger uploads before the application sees them, so the limit
    # must match the one Livewire enforces on temporary uploads (12 MB), plus
    # some room in post_max_size for the rest of the multipart request.
    && printf 'upload_max_filesize = 12M\npost_max_size = 13M\n' > /etc/php85/conf.d/99-uploads.ini

COPY --from=builder --chown=1000:1000 /site /site

WORKDIR /site

EXPOSE 8000 8001

CMD ["php", "/pluma/bin/pluma", "serve", "--host=0.0.0.0"]
