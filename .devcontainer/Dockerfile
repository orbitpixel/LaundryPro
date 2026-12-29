FROM mcr.microsoft.com/devcontainers/base:noble
RUN apt-get update && DEBIAN_FRONTEND=noninteractive apt-get install -y --no-install-recommends \
    php-cli php-mysql curl default-mysql-client \
    && rm -rf /var/lib/apt/lists/*
