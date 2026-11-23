# Image PHP du projet : l'image publiée de Sylius, plus l'extension amqp.
# L'extension est nécessaire au transport RabbitMQ de Messenger (symfony/amqp-messenger), utilisé par la
# synchronisation Salesforce (ticket #25). L'image de base est choisie par compose (argument PHP_IMAGE).
ARG PHP_IMAGE=ghcr.io/sylius/sylius-php:8.3-alpine
FROM ${PHP_IMAGE}

USER root
RUN apk add --no-cache rabbitmq-c \
    && apk add --no-cache --virtual .amqp-build-deps $PHPIZE_DEPS rabbitmq-c-dev \
    && pecl install amqp-2.1.2 \
    && docker-php-ext-enable amqp \
    && apk del .amqp-build-deps \
    && rm -rf /tmp/pear
USER sylius
