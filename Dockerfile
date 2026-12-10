FROM php:8.3-apache
RUN docker-php-ext-install pdo_mysql \
 && a2enmod headers
WORKDIR /var/www/html
COPY app /var/www/html/app
COPY public /var/www/html/public
RUN sed -ri 's!/var/www/html!/var/www/html/public!g' /etc/apache2/sites-available/000-default.conf \
 && printf 'session.use_strict_mode=1\nexpose_php=Off\nupload_max_filesize=2M\npost_max_size=3M\n' > /usr/local/etc/php/conf.d/timestudy.ini
EXPOSE 80
