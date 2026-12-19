# Security Group — least-privilege inbound rules (`covertype-devops-sg`)

| Type        | Protocol | Port | Source            | Purpose                                  |
|-------------|----------|------|-------------------|------------------------------------------|
| SSH         | TCP      | 22   | `<your-IP>/32`    | Admin shell only from your own IP        |
| HTTP        | TCP      | 80   | `0.0.0.0/0`       | Angular UI (Nginx) + `/api` reverse proxy |
| HTTPS       | TCP      | 443  | `0.0.0.0/0`       | Reserved for TLS (Let's Encrypt)          |
| Custom TCP  | TCP      | 8080 | `0.0.0.0/0`       | PHP REST API (direct / CORS mode)         |

Not exposed: the Flask ML service (port 5000) is reachable **only** on the internal
`covertype-net` Docker bridge network — it has no host port mapping.
Outbound: default (all) for apt/docker pulls.
