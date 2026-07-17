FROM php:8.3-fpm

ENV ACCEPT_EULA=Y

#WORKDIR /var/www/

RUN apt-get update && apt-get install -y \
		libfreetype-dev \
		libjpeg62-turbo-dev \
		libpng-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j$(nproc) gd \
    && docker-php-ext-install mysqli pdo pdo_mysql bcmath && docker-php-ext-enable pdo_mysql


RUN apt-get update && apt-get install -y libmemcached-dev libssl-dev zlib1g-dev 

RUN apt-get update && apt-get upgrade -y && apt-get install -y git

RUN set -ex \
    && apt-get update \
    && DEBIAN_FRONTEND=noninteractive apt-get install -y libmemcached-dev \
    && rm -rf /var/lib/apt/lists/* \
    && MEMCACHED="`mktemp -d`" \
    && curl -skL https://github.com/php-memcached-dev/php-memcached/archive/master.tar.gz | tar zxf - --strip-components 1 -C $MEMCACHED \
    && docker-php-ext-configure $MEMCACHED \
    && docker-php-ext-install $MEMCACHED \
    && rm -rf $MEMCACHED

##RUN apt-get install zip unzip 
RUN apt-get update \
     && apt-get install -y libzip-dev \
     && docker-php-ext-install zip


 RUN apt-get update \
        && apt-get install -y --no-install-recommends \
            gnupg \
            unixodbc \
            unixodbc-dev \
        && curl https://packages.microsoft.com/keys/microsoft.asc | tee /etc/apt/trusted.gpg.d/microsoft.asc \
        && curl https://packages.microsoft.com/config/debian/11/prod.list | tee /etc/apt/sources.list.d/mssql-release.list \
        && apt-get update \
        && ACCEPT_EULA=Y apt-get install -y msodbcsql18 \
        && apt-get clean \
        && rm -rf /var/lib/apt/lists/*


#RUN pear clear-cache
#RUN pecl install -f sqlsrv 
#RUN pecl install -f pdo_sqlsrv

RUN docker-php-ext-enable sqlsrv pdo_sqlsrv

RUN curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer

RUN echo 'date.timezone="America/Sao_Paulo"' >> /usr/local/etc/php/conf.d/date.ini \
    && echo 'opcache.enable=1' >> /usr/local/etc/php/conf.d/opcache.conf \
    && echo 'opcache.validate_timestamps=1' >> /usr/local/etc/php/conf.d/opcache.conf \
    && echo 'opcache.fast_shutdown=1' >> /usr/local/etc/php/conf.d/opcache

#CMD ["chown", "-R", "www-data:www-data", "/var/www/projects"]
#CMD ["chmod", "-R", "755", "/var/www/projects"]
#CMD ["composer", "update"]
#CMD ["php", "artisan", "serve"]
#RUN chown -R www-data:www-data /var/www/
#RUN chmod -R 755 /var/www/