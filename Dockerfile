# Dockerfile for Repomanager

# Base image
FROM debian:13-slim AS base

# Metadata
LABEL version="2.0" maintainer="lbr38 <repomanager@protonmail.com>"

# Variables
ARG WWW_DIR="/var/www/repomanager"
ARG DATA_DIR="/var/lib/repomanager"
ARG REPOS_DIR="/home/repo"
ARG MIRRORS_DIR="/home/mirror"
ARG PHP_VERSION="8.4"
ARG DEBIAN_FRONTEND=noninteractive
ARG branch=main

# Export branch as environment variable for /init script
ENV BRANCH=${branch}

# PACKAGES INSTALL
# Add nginx and PHP 8.4 repositories
ADD https://packages.repomanager.net/repo/gpgkeys/packages.repomanager.net.pub /tmp/packages.repomanager.net.gpg
RUN apt-get update -y -qq && apt-get install -y -qq gnupg2 ca-certificates && rm -rf /var/lib/apt/lists/* && \
    cat /tmp/packages.repomanager.net.gpg | gpg --dearmor > /etc/apt/trusted.gpg.d/packages.repomanager.net.gpg && rm -f /tmp/packages.repomanager.net.gpg
RUN echo "deb https://packages.repomanager.net/repo/deb/repomanager-nginx/trixie/nginx/prod trixie nginx" > /etc/apt/sources.list.d/nginx.list && \
   echo "deb https://packages.repomanager.net/repo/deb/repomanager-php/trixie/main/prod trixie main" > /etc/apt/sources.list.d/php.list

# Install dependencies
RUN export DEBIAN_FRONTEND=noninteractive && \
    apt-get update -y -qq && \
    apt-get install -y -qq findutils iputils-ping git rpm librpmsign10 createrepo-c apt-utils curl apt-transport-https dnsutils xz-utils bzip2 zstd vim python3-psutil \
    # Install postfix
    postfix \
    # Install nginx and PHP 8.4 (php-gd: resizing of the icons uploaded for the groups)
    nginx php${PHP_VERSION}-fpm php${PHP_VERSION}-cli php${PHP_VERSION}-sqlite3 php${PHP_VERSION}-xml php${PHP_VERSION}-curl php${PHP_VERSION}-yaml php${PHP_VERSION}-gd php${PHP_VERSION}-opcache sqlite3 \
    # Install xdebug if branch is devel
    $(if [ "$branch" = "devel" ]; then echo "php${PHP_VERSION}-xdebug"; fi) && \
    apt-get -qq autoremove -y && rm -rf /var/lib/apt/lists/*

# Install Trivy (vulnerability scan of the hosts packages)
# The version is pinned: when upgrading, verify the sigstore signature of the release checksums file, then copy the archives sha256 from it
ARG TRIVY_VERSION="0.77.0"
ARG TRIVY_SHA256_AMD64="c9504e6ff8184b91e8e7266c84ad8538f76347f1e5488e07cb083855883cd9a6"
ARG TRIVY_SHA256_ARM64="fd74c0251b136a68532f1cdbe38c3a52c2da1b4f11b0b81f643babfbc36ca595"
RUN case "$(dpkg --print-architecture)" in \
        amd64) TRIVY_ARCH="64bit"; TRIVY_SHA256="$TRIVY_SHA256_AMD64" ;; \
        arm64) TRIVY_ARCH="ARM64"; TRIVY_SHA256="$TRIVY_SHA256_ARM64" ;; \
        *) echo "Unsupported architecture for Trivy: $(dpkg --print-architecture)"; exit 1 ;; \
    esac && \
    curl -fsSL -o /tmp/trivy.tar.gz "https://github.com/aquasecurity/trivy/releases/download/v${TRIVY_VERSION}/trivy_${TRIVY_VERSION}_Linux-${TRIVY_ARCH}.tar.gz" && \
    echo "${TRIVY_SHA256}  /tmp/trivy.tar.gz" | sha256sum -c - && \
    tar -xzf /tmp/trivy.tar.gz -C /usr/local/bin trivy && \
    rm -f /tmp/trivy.tar.gz && \
    chown root:root /usr/local/bin/trivy && chmod 755 /usr/local/bin/trivy

FROM base AS run

ARG WWW_DIR="/var/www/repomanager"
ARG DATA_DIR="/var/lib/repomanager"
ARG REPOS_DIR="/home/repo"
ARG MIRRORS_DIR="/home/mirror"
ARG branch=main

# SERVICES CONFIG

# Configure Nginx
RUN rm -rf /etc/nginx/sites-enabled/default /etc/nginx/conf.d/default.conf /var/www/html
COPY docker/config/nginx/nginx.conf /etc/nginx/nginx.conf
COPY docker/config/nginx/repomanager.conf /etc/nginx/sites-enabled/repomanager.conf

# Configure PHP
COPY docker/config/php/php.ini /etc/php/${PHP_VERSION}/fpm/php.ini
COPY docker/config/php/www.conf /etc/php/${PHP_VERSION}/fpm/pool.d/www.conf
COPY docker/config/php/opcache.ini /etc/php/${PHP_VERSION}/mods-available/opcache.ini
COPY docker/config/php/xdebug.ini /tmp/xdebug.ini
RUN if [ "$branch" = "devel" ]; then cp /tmp/xdebug.ini /etc/php/${PHP_VERSION}/mods-available/xdebug.ini; else rm /tmp/xdebug.ini; fi

# Configure SQLite
RUN echo ".headers on" > /root/.sqliterc && \
    echo ".mode column" >> /root/.sqliterc

# Configure Postfix
COPY docker/config/postfix/main.cf /etc/postfix/main.cf
# Copy master.cf with custom listening port 2525 (to avoid conflict with other mail services on the host) (when networking=host)
COPY docker/config/postfix/master.cf /etc/postfix/master.cf

RUN mkdir -p $WWW_DIR $DATA_DIR $REPOS_DIR $MIRRORS_DIR

# Copy repomanager files
COPY www/ $WWW_DIR/

# Some basic configurations
RUN sed -i 's/# alias ll=/alias ll=/g' /root/.bashrc && \
    echo "alias repomanager-execute=\"su -s /bin/bash -c '/usr/bin/php /var/www/repomanager/tasks/execute.php' www-data\"" >> /root/.bashrc && \
    echo "set ic" > /root/.vimrc && \
    echo "set mouse-=a" >> /root/.vimrc && \
    echo "syntax on" >> /root/.vimrc && \
    echo "set background=dark" >> /root/.vimrc

# Copy entrypoint script
COPY docker/init /init
RUN chmod 700 /init

# Expose port 8080
EXPOSE 8080

# Set working dir
WORKDIR ${DATA_DIR}

# Set healthcheck
# Check if nginx is responding on the expected port (default 8080 if NGINX_LISTEN_PORT is not set)
HEALTHCHECK --interval=30s --timeout=10s --retries=3 \
            CMD /bin/sh -c 'curl -fsS http://127.0.0.1:${NGINX_LISTEN_PORT:-8080} || exit 1'

ENTRYPOINT ["/init"]
