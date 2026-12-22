# syntax=docker/dockerfile:1
# The demo store: WordPress, WooCommerce, the Zernyar theme and plugins, in one image.
# The first start installs and fills the store; see docker/demo/entrypoint.sh.

FROM node:24-slim AS assets
WORKDIR /src
COPY package.json package-lock.json webpack.config.cjs ./
RUN npm ci --no-audit --no-fund
COPY plugins/ua-commerce-kit/assets plugins/ua-commerce-kit/assets
RUN npm run build

FROM alpine:3.20 AS downloads
RUN apk add --no-cache curl unzip
WORKDIR /plugins
ARG WOOCOMMERCE_VERSION=11.2.1
ARG TRANSLATEPRESS_VERSION=3.3.8
RUN curl -fsSL --retry 3 -o wc.zip "https://downloads.wordpress.org/plugin/woocommerce.${WOOCOMMERCE_VERSION}.zip" \
 && curl -fsSL --retry 3 -o tp.zip "https://downloads.wordpress.org/plugin/translatepress-multilingual.${TRANSLATEPRESS_VERSION}.zip" \
 && unzip -q wc.zip && unzip -q tp.zip && rm ./*.zip

FROM wordpress:cli-2.12-php8.3 AS wpcli

FROM wordpress:7.2.0-php8.3-apache
COPY --from=wpcli /usr/local/bin/wp /usr/local/bin/wp
COPY --chown=www-data:www-data --from=downloads /plugins /usr/src/wordpress/wp-content/plugins
COPY --chown=www-data:www-data plugins/ua-commerce-kit /usr/src/wordpress/wp-content/plugins/ua-commerce-kit
COPY --chown=www-data:www-data --from=assets /src/plugins/ua-commerce-kit/build /usr/src/wordpress/wp-content/plugins/ua-commerce-kit/build
COPY --chown=www-data:www-data plugins/zernyar-demo /usr/src/wordpress/wp-content/plugins/zernyar-demo
COPY --chown=www-data:www-data themes/zernyar /usr/src/wordpress/wp-content/themes/zernyar
COPY --chown=www-data:www-data docker/mu-plugins /usr/src/wordpress/wp-content/mu-plugins
COPY scripts/provision.sh /usr/local/share/zernyar/provision.sh
COPY docker/demo/entrypoint.sh /usr/local/bin/zernyar-entrypoint
RUN chmod +x /usr/local/bin/zernyar-entrypoint && rm -rf /usr/src/wordpress/wp-content/plugins/ua-commerce-kit/tests /usr/src/wordpress/wp-content/plugins/ua-commerce-kit/assets

ENV ZERNYAR_DEMO=1
HEALTHCHECK --interval=10s --timeout=5s --start-period=30s --retries=60 \
  CMD test -f /var/www/html/.zernyar-ready && php -r 'exit(@file_get_contents("http://127.0.0.1/healthz") === "ok" ? 0 : 1);'
ENTRYPOINT ["zernyar-entrypoint"]
CMD ["apache2-foreground"]
