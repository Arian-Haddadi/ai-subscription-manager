FROM php:8.3-cli-alpine
WORKDIR /app
COPY public/ public/
COPY src/ src/
COPY bin/ bin/
COPY tests/ tests/
ENV DATA_DIR=/data
RUN mkdir -p /data && chown www-data:www-data /data
USER www-data
EXPOSE 8080
CMD ["php", "-d", "display_errors=0", "-S", "0.0.0.0:8080", "-t", "public"]
