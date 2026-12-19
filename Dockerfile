FROM php:8.2-apache

# Enable mod_rewrite and headers
RUN a2enmod rewrite headers

# Copy application files
COPY . /var/www/html/

# Ensure storage directory exists and is writable by Apache
RUN mkdir -p /var/www/html/uploads /var/data \
    && chown -R www-data:www-data /var/www/html /var/data \
    && chmod -R 755 /var/www/html

# Configure PHP upload limits for signage media
RUN printf "upload_max_filesize=100M\npost_max_size=100M\nmemory_limit=256M\n" > /usr/local/etc/php/conf.d/signage.ini

# Render injects PORT (default 10000); configure Apache dynamically at startup
RUN sed -i 's/Listen 80/Listen ${PORT}/' /etc/apache2/ports.conf \
    && sed -i 's/:80>/:${PORT}>/' /etc/apache2/sites-available/000-default.conf

COPY render-start.sh /usr/local/bin/render-start.sh
RUN chmod +x /usr/local/bin/render-start.sh

EXPOSE 10000
CMD ["/usr/local/bin/render-start.sh"]
