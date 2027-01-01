# Use the official image for PHP and Apache (latest stable: 8.5)
FROM php:8.5-apache

# Set the working directory to /var/www/html
WORKDIR /var/www/html

# Install system dependencies, build PHP extensions in parallel, and enable Apache modules
RUN apt-get update && apt-get install -y --no-install-recommends \
    libcurl4-openssl-dev \
    libxml2-dev \
    libzip-dev \
    zlib1g-dev \
    libpng-dev \
    libonig-dev \
    default-mysql-client \
    curl \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql mysqli gd mbstring zip xml \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/* \
    && a2enmod rewrite deflate expires headers

# Use production PHP defaults and tune OPcache + realpath cache
RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && printf '%s\n' \
        'opcache.enable=1' \
        'opcache.memory_consumption=128' \
        'opcache.interned_strings_buffer=16' \
        'opcache.max_accelerated_files=10000' \
        'opcache.revalidate_freq=2' \
        'realpath_cache_size=4096K' \
        'realpath_cache_ttl=600' \
        > /usr/local/etc/php/conf.d/opcache.ini

# Copy script.sh and make it executable
COPY script.sh /usr/local/bin/startup.sh
RUN sed -i 's/\r$//' /usr/local/bin/startup.sh && chmod +x /usr/local/bin/startup.sh

# Configure PHP for larger file uploads (30MB)
RUN printf '%s\n' \
    'upload_max_filesize = 30M' \
    'post_max_size = 35M' \
    'memory_limit = 128M' \
    'max_execution_time = 300' \
    'max_input_time = 300' \
    > /usr/local/etc/php/conf.d/uploads.ini

# Deny dotfiles, compose files, and shell scripts at the web root
RUN printf '%s\n' \
    '<FilesMatch "^\.|^(Dockerfile.*|docker-compose.*|.*\.sh)$">' \
    '    Require all denied' \
    '</FilesMatch>' \
    '<DirectoryMatch "/\.git">' \
    '    Require all denied' \
    '</DirectoryMatch>' \
    > /etc/apache2/conf-available/cloudlog-private-files.conf \
    && a2enconf cloudlog-private-files

# Expose port 80
EXPOSE 80