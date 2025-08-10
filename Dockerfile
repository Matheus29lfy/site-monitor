FROM php:8.2-cli

# Instala dependências do sistema e extensões do PHP
RUN apt-get update && apt-get install -y \
    git unzip libzip-dev zip dnsutils curl \
    && docker-php-ext-install zip

# Instala Composer
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Define pasta de trabalho
WORKDIR /var/www

# Copia os arquivos do Laravel
COPY . .

# Instala dependências do Laravel
RUN composer install --no-interaction --prefer-dist --optimize-autoloader

# Permissões de storage e cache
RUN chmod -R 777 storage bootstrap/cache

# Comando padrão para rodar Artisan
CMD ["php", "artisan", "sites:check"]
