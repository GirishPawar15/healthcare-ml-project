# Production Dockerfile for MedCore Health Platform on Render
FROM php:8.2-apache

# Install system dependencies, PHP extension build tools, Python3, pip, venv
RUN apt-get update && apt-get install -y --no-install-recommends \
    python3 \
    python3-pip \
    python3-venv \
    libpng-dev \
    libjpeg-dev \
    libfreetype6-dev \
    libzip-dev \
    zip \
    unzip \
    curl \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j$(nproc) pdo pdo_mysql gd zip \
    && a2enmod rewrite headers \
    && apt-get clean && rm -rf /var/lib/apt/lists/*

# Configure PHP settings for production
RUN { \
    echo 'upload_max_filesize = 32M'; \
    echo 'post_max_size = 32M'; \
    echo 'memory_limit = 512M'; \
    echo 'max_execution_time = 120'; \
    echo 'display_errors = Off'; \
    echo 'log_errors = On'; \
} > /usr/local/etc/php/conf.d/custom-production.ini

# Set up dedicated Python virtual environment at /opt/venv
RUN python3 -m venv /opt/venv
ENV PATH="/opt/venv/bin:$PATH"

# Copy and install Python requirements first for optimal layer caching
WORKDIR /tmp
COPY requirements.txt /tmp/requirements.txt
RUN /opt/venv/bin/pip install --no-cache-dir --upgrade pip setuptools wheel && \
    /opt/venv/bin/pip install --no-cache-dir -r /tmp/requirements.txt

# Set web root working directory
WORKDIR /var/www/html

# Copy application source files
COPY . /var/www/html/

# Flatten directory if nested inside Health or healthcare_platform (merges all assets cleanly)
RUN if [ -d "/var/www/html/Health/healthcare_platform" ]; then \
        cp -a /var/www/html/Health/healthcare_platform/. /var/www/html/ && \
        rm -rf /var/www/html/Health; \
    elif [ -d "/var/www/html/healthcare_platform" ]; then \
        cp -a /var/www/html/healthcare_platform/. /var/www/html/ && \
        rm -rf /var/www/html/healthcare_platform; \
    fi && \
    rm -rf /var/www/html/php

# Configure Apache virtualhost DocumentRoot directory permissions
RUN { \
    echo '<Directory /var/www/html>'; \
    echo '    Options -Indexes +FollowSymLinks'; \
    echo '    AllowOverride All'; \
    echo '    Require all granted'; \
    echo '</Directory>'; \
} >> /etc/apache2/sites-available/000-default.conf

# Setup upload directories and set proper ownership & permissions
RUN mkdir -p /var/www/html/uploads/scans /var/www/html/uploads/reports /var/www/html/assets/images \
    && chown -R www-data:www-data /var/www/html \
    && chmod -R 755 /var/www/html \
    && chmod -R 775 /var/www/html/uploads

# Configure entrypoint script
COPY docker-entrypoint.sh /usr/local/bin/docker-entrypoint.sh
RUN chmod +x /usr/local/bin/docker-entrypoint.sh

# Expose HTTP port 80
EXPOSE 80

ENTRYPOINT ["/usr/local/bin/docker-entrypoint.sh"]
