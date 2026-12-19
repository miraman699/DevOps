#!/usr/bin/env bash
# Run the playbook from a containerised control node (Linux/macOS/Windows Git Bash).
set -euo pipefail
cd "$(dirname "$0")"
docker build -q -t covertype-ansible . >/dev/null
MSYS_NO_PATHCONV=1 docker run --rm -v /var/run/docker.sock:/var/run/docker.sock \
  -v "$(pwd):/ansible" covertype-ansible "$@"
