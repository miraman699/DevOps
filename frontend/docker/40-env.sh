#!/bin/sh
# Write runtime configuration consumed by src/index.html -> window.__env
set -e
cat > /usr/share/nginx/html/env.js <<JS
window.__env = { API_BASE_URL: '${API_BASE_URL:-}' };
JS
echo "env.js written (API_BASE_URL='${API_BASE_URL:-}')"
