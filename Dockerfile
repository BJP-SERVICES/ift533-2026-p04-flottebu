FROM php:8.2-cli

# Installation des paquets et extensions nécessaires
RUN apt-get update && apt-get install -y \
    git \
    unzip \
    curl \
    iputils-ping \
    && docker-php-ext-install sockets pcntl bcmath \
    && rm -rf /var/lib/apt/lists/*

# Récupération de Composer
COPY --from=composer:2.7 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# Copie des fichiers de configuration
COPY composer.json ./

# Copie de l'ensemble du projet
COPY . .

# Exposer le port de l'application
EXPOSE 8080

# Script d'entrée par défaut avec routage vers index.php
CMD ["php", "-S", "0.0.0.0:8080", "-t", "src/backend/public", "src/backend/public/index.php"]
