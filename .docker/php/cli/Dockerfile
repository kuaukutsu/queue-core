ARG PHP_VERSION=8.4

FROM ghcr.io/kuaukutsu/php:${PHP_VERSION}-cli AS build

# Arguments
ARG UID=10001
ARG WORKDIR="/src"

## general dependencies
RUN install-php-extensions igbinary

# Configure
COPY conf/php.ini /usr/local/etc/php/php.ini

# Add user
RUN <<EOF
    getent group developer || addgroup -g ${UID} developer
    if ! getent passwd ${UID} >/dev/null; then
      adduser -u ${UID} -G developer -s /bin/sh -D developer;
    else
      existing_user=$(getent passwd 1000 | cut -d: -f1) &&
      addgroup ${existing_user} developer;
    fi
EOF

# workdir
RUN <<EOF
    mkdir -p ${WORKDIR}
    chown -R ${UID} ${WORKDIR}
EOF

# composer
COPY --from=composer:latest --link /usr/bin/composer /usr/bin/composer
RUN <<EOF
    mkdir /var/.composer
    chown developer:www-data /var/.composer
EOF
ENV COMPOSER_CACHE_DIR=/var/.composer

FROM build AS tests

RUN install-php-extensions pcov

USER $UID
WORKDIR $WORKDIR
