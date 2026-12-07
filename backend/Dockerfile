FROM php:8.3-cli

# Instala dependências do sistema e a extensão do PostgreSQL
RUN apt-get update && apt-get install -y \
    libpq-dev \
    unzip \
    git \
    && docker-php-ext-install pdo pdo_pgsql

# Copia o Composer da imagem oficial
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

# Define a pasta de trabalho dentro do container
WORKDIR /var/www

# Expõe a porta que o artisan serve vai usar
EXPOSE 8000
