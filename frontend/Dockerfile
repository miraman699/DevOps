# syntax=docker/dockerfile:1
# ---- Stage 1: build the Angular production bundle ----
FROM node:24-alpine AS build
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY . .
RUN npx ng build --configuration production

# ---- Stage 2: serve static files with Nginx and reverse-proxy /api to PHP ----
FROM nginx:1.27-alpine
LABEL org.opencontainers.image.title="covertype-frontend" \
      org.opencontainers.image.description="Angular UI for the Forest Cover Type research platform"
ENV API_BASE_URL="" \
    BACKEND_UPSTREAM="backend-php:80"
COPY docker/nginx.conf.template /etc/nginx/templates/default.conf.template
COPY docker/40-env.sh /docker-entrypoint.d/40-env.sh
RUN chmod +x /docker-entrypoint.d/40-env.sh
COPY --from=build /app/dist/frontend/browser /usr/share/nginx/html
EXPOSE 80
HEALTHCHECK --interval=15s --timeout=5s --retries=5 CMD wget -qO- http://127.0.0.1/ >/dev/null || exit 1
