ARG PHP_VERSION=8.3

FROM ghcr.io/kuaukutsu/agent-skills:codex-php${PHP_VERSION} AS build

# Arguments
ARG UID=10001
ARG WORKDIR="/src"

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

# composer
COPY --from=composer:latest --link /usr/bin/composer /usr/bin/composer
RUN <<EOF
    mkdir /var/.composer
    chown developer /var/.composer
EOF
ENV COMPOSER_CACHE_DIR=/var/.composer

FROM build AS agent

# actionlint: для локальной проверки схемы, выражений и команд GitHub Actions
COPY --from=rhysd/actionlint:1.7.12 /usr/local/bin/actionlint /usr/local/bin/actionlint
RUN apk add --no-cache shellcheck

# extensions for debug and tests
RUN install-php-extensions pcov xdebug

# igbinary: ставим в каталог расширений, но не включаем глобально
RUN <<EOF
    set -eu
    install-php-extensions igbinary
    rm -f "$(php-config --ini-dir)"/*igbinary*.ini
EOF

USER $UID
WORKDIR $WORKDIR

# PATH
ENV PATH="/home/developer/.local/bin:${PATH}"

# rtk https://github.com/rtk-ai/rtk
RUN <<EOF
    curl -fsSL https://raw.githubusercontent.com/rtk-ai/rtk/refs/heads/master/install.sh | sh
    rtk init --codex
EOF

# herdr
RUN curl -fsSL https://releases.herdr.dev/app/install.sh | sh

RUN <<EOF
  git config --global user.name "Dmitriy Krivopalov"
  git config --global user.email "dimarik82@gmail.com"
EOF

ENTRYPOINT ["agent.sh"]
CMD ["bash", "-l"]