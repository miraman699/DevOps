#!/usr/bin/env bash
# One-shot EC2 bootstrap for Ubuntu 22.04/24.04 (paste as EC2 "User data", or run via SSH:
#   curl -fsSL https://raw.githubusercontent.com/miraman699/DevOps/main/infra/aws/ec2-bootstrap.sh | sudo bash
# Installs Docker Engine + Compose plugin + Ansible, clones the repo, deploys the stack,
# runs the Ansible monitoring playbook and the E2E gate against the public IP.
set -euxo pipefail
exec > >(tee -a /var/log/covertype-bootstrap.log) 2>&1
REPO_URL="${REPO_URL:-https://github.com/miraman699/DevOps.git}"
APP_USER="${APP_USER:-ubuntu}"
APP_DIR="/home/${APP_USER}/DevOps"

export DEBIAN_FRONTEND=noninteractive
apt-get update -y
apt-get install -y ca-certificates curl git gnupg

# --- Docker Engine + Compose plugin (official Docker apt repository) ---
install -m 0755 -d /etc/apt/keyrings
curl -fsSL https://download.docker.com/linux/ubuntu/gpg -o /etc/apt/keyrings/docker.asc
chmod a+r /etc/apt/keyrings/docker.asc
echo "deb [arch=$(dpkg --print-architecture) signed-by=/etc/apt/keyrings/docker.asc] https://download.docker.com/linux/ubuntu $(. /etc/os-release && echo "$VERSION_CODENAME") stable" \
  > /etc/apt/sources.list.d/docker.list
apt-get update -y
apt-get install -y docker-ce docker-ce-cli containerd.io docker-buildx-plugin docker-compose-plugin
systemctl enable --now docker
usermod -aG docker "${APP_USER}"

# --- Ansible control node on the Docker host (isolated venv, system-wide collection) ---
apt-get install -y python3-venv
python3 -m venv /opt/ansible
/opt/ansible/bin/pip install --quiet --upgrade pip ansible-core
ln -sf /opt/ansible/bin/ansible /opt/ansible/bin/ansible-playbook /opt/ansible/bin/ansible-galaxy /usr/local/bin/
ansible-galaxy collection install community.docker -p /usr/share/ansible/collections

# --- Small instances: add swap so image builds do not OOM ---
if [ ! -f /swapfile ]; then
  fallocate -l 2G /swapfile && chmod 600 /swapfile && mkswap /swapfile && swapon /swapfile
  echo '/swapfile none swap sw 0 0' >> /etc/fstab
fi

# --- Deploy ---
[ -d "${APP_DIR}" ] || sudo -u "${APP_USER}" git clone "${REPO_URL}" "${APP_DIR}"
cd "${APP_DIR}"
TOKEN=$(curl -sX PUT http://169.254.169.254/latest/api/token -H "X-aws-ec2-metadata-token-ttl-seconds: 300" || true)
PUBLIC_IP=$(curl -s -H "X-aws-ec2-metadata-token: ${TOKEN}" http://169.254.169.254/latest/meta-data/public-ipv4 || hostname -I | awk '{print $1}')
cp -n .env.example .env
sed -i "s#^CORS_ALLOWED_ORIGINS=.*#CORS_ALLOWED_ORIGINS=http://${PUBLIC_IP},http://localhost,http://localhost:4200#" .env
chown "${APP_USER}:${APP_USER}" .env
docker compose up -d --build --wait --wait-timeout 600
docker compose ps | tee /home/${APP_USER}/compose_ps.txt

# --- Ansible: install & verify monitoring tools across all containers ---
(cd ansible && ansible-playbook -i inventory.ini install_monitoring.yml 2>&1 | tee /home/${APP_USER}/ansible_output.txt) || true
(cd ansible && ansible-playbook -i inventory.ini install_monitoring.yml 2>&1 | tee /home/${APP_USER}/ansible_output_run2.txt) || true

# --- E2E against the public address ---
python3 e2e/test_e2e.py --frontend "http://${PUBLIC_IP}" --backend "http://${PUBLIC_IP}:8080" 2>&1 | tee /home/${APP_USER}/e2e_public.txt || true
python3 e2e/benchmark.py --base "http://${PUBLIC_IP}" --n 100 2>&1 | tee /home/${APP_USER}/benchmark_public.txt || true
chown "${APP_USER}:${APP_USER}" /home/${APP_USER}/*.txt
echo "Deployed: http://${PUBLIC_IP}/  |  API: http://${PUBLIC_IP}:8080/api/health"
