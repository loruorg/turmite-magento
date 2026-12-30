# The PHP image of dev/shop.sh: docker build --network host -t turmite-magento-php:8.3 dev
FROM php:8.3-cli-alpine
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
ADD --chmod=755 https://github.com/mlocati/docker-php-extension-installer/releases/latest/download/install-php-extensions /usr/local/bin/
RUN apk add --no-cache bash git unzip patch icu-data-full \
 && install-php-extensions bcmath ftp gd intl pdo_mysql soap sockets xsl zip \
 && printf 'memory_limit=4G\nmax_execution_time=600\nopcache.memory_consumption=512\nopcache.max_accelerated_files=65000\nrealpath_cache_size=16M\n' \
    >/usr/local/etc/php/conf.d/magento.ini
