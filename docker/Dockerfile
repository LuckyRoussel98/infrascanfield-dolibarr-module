# Custom PHP+Apache image for serving the dolinfras-2026 Dolibarr fork as the runtime.
# We don't use the official `dolibarr/dolibarr` image because we need to run YOUR
# modified Dolibarr (v23 with all InfraS custom modules) bind-mounted live, not the
# vanilla upstream.

FROM php:8.2-apache

ENV DEBIAN_FRONTEND=noninteractive

# System libs needed by the PHP extensions Dolibarr uses.
# Note: IMAP is intentionally NOT installed - libc-client-dev was removed from
# Debian Trixie (the base of php:8.2-apache). Dolibarr's email collector module
# is the only consumer ; it's optional and we don't need it for InfraSScanField
# testing. Add it back via PECL/PIE if a future iteration needs it.
RUN apt-get update && apt-get install -y --no-install-recommends \
		libfreetype6-dev \
		libjpeg62-turbo-dev \
		libpng-dev \
		libwebp-dev \
		libxpm-dev \
		libicu-dev \
		libxml2-dev \
		libxslt1-dev \
		libzip-dev \
		libldap2-dev \
		libldb-dev \
		libonig-dev \
		libcurl4-openssl-dev \
		libsodium-dev \
		libmagickwand-dev \
		ghostscript \
		unzip \
		git \
		curl \
		ca-certificates \
		default-mysql-client \
	&& rm -rf /var/lib/apt/lists/*

# Configure GD with all common image formats
RUN docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp --with-xpm

# LDAP : enable
RUN docker-php-ext-configure ldap --with-ldap

# Build the PHP extensions Dolibarr expects (IMAP omitted, see note above)
RUN docker-php-ext-install -j"$(nproc)" \
		bcmath \
		calendar \
		curl \
		exif \
		gd \
		gettext \
		intl \
		ldap \
		mbstring \
		mysqli \
		opcache \
		pdo_mysql \
		soap \
		sodium \
		sysvsem \
		xsl \
		zip

# Apache modules required by Dolibarr (mod_rewrite for clean URLs, expires/headers for cache)
RUN a2enmod rewrite expires headers

# OPcache + memory tuning for development (relaxed) — override via volume in prod
RUN { \
		echo 'opcache.memory_consumption=128'; \
		echo 'opcache.interned_strings_buffer=16'; \
		echo 'opcache.max_accelerated_files=10000'; \
		echo 'opcache.revalidate_freq=0'; \
		echo 'opcache.validate_timestamps=1'; \
	} > /usr/local/etc/php/conf.d/opcache.ini

RUN { \
		echo 'memory_limit=512M'; \
		echo 'upload_max_filesize=64M'; \
		echo 'post_max_size=64M'; \
		echo 'max_execution_time=300'; \
		echo 'date.timezone=Europe/Paris'; \
	} > /usr/local/etc/php/conf.d/dolibarr.ini

# Apache : .htaccess support inside /var/www/html
RUN sed -i 's|<Directory /var/www/>|<Directory /var/www/>\n\tAllowOverride All|' /etc/apache2/apache2.conf || true

# Document root is /var/www/html ; the docker-compose bind-mount injects dolinfras-2026/htdocs there.
# Documents storage is /var/www/documents — we expose it as a named volume.
RUN mkdir -p /var/www/documents && chown -R www-data:www-data /var/www/documents

# Custom entrypoint generates conf.php from env vars on first boot, then runs Apache.
COPY docker-entrypoint.sh /usr/local/bin/docker-entrypoint.sh
RUN chmod +x /usr/local/bin/docker-entrypoint.sh

EXPOSE 80
ENTRYPOINT ["/usr/local/bin/docker-entrypoint.sh"]
