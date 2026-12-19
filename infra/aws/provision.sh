#!/usr/bin/env bash
# Optional: provision the EC2 instance + least-privilege Security Group with the AWS CLI.
# Prerequisite: `aws configure` (run by YOU — never commit credentials).
#   MY_IP=$(curl -s https://checkip.amazonaws.com) ./infra/aws/provision.sh
set -euo pipefail
REGION="${AWS_REGION:-us-east-1}"
NAME="${NAME:-covertype-devops}"
TYPE="${INSTANCE_TYPE:-t3.small}"
KEY="${KEY_NAME:-covertype-key}"
MY_IP="${MY_IP:?set MY_IP to your public IPv4 for SSH access}"

VPC=$(aws ec2 describe-vpcs --region "$REGION" --filters Name=isDefault,Values=true --query 'Vpcs[0].VpcId' --output text)
AMI=$(aws ssm get-parameter --region "$REGION" --name /aws/service/canonical/ubuntu/server/24.04/stable/current/amd64/hvm/ebs-gp3/ami-id --query Parameter.Value --output text)

if ! aws ec2 describe-key-pairs --region "$REGION" --key-names "$KEY" >/dev/null 2>&1; then
  aws ec2 create-key-pair --region "$REGION" --key-name "$KEY" --key-type ed25519 --query KeyMaterial --output text > "$KEY.pem"
  chmod 400 "$KEY.pem"; echo "Saved private key to $KEY.pem (keep it secret, never commit)"
fi

SG=$(aws ec2 create-security-group --region "$REGION" --group-name "$NAME-sg" --vpc-id "$VPC" \
      --description "Covertype: SSH from admin IP, HTTP/HTTPS + API from anywhere" --query GroupId --output text)
aws ec2 authorize-security-group-ingress --region "$REGION" --group-id "$SG" --ip-permissions \
  "IpProtocol=tcp,FromPort=22,ToPort=22,IpRanges=[{CidrIp=${MY_IP}/32,Description=SSH-admin-only}]" \
  "IpProtocol=tcp,FromPort=80,ToPort=80,IpRanges=[{CidrIp=0.0.0.0/0,Description=HTTP-frontend}]" \
  "IpProtocol=tcp,FromPort=443,ToPort=443,IpRanges=[{CidrIp=0.0.0.0/0,Description=HTTPS}]" \
  "IpProtocol=tcp,FromPort=8080,ToPort=8080,IpRanges=[{CidrIp=0.0.0.0/0,Description=PHP-REST-API}]"

ID=$(aws ec2 run-instances --region "$REGION" --image-id "$AMI" --instance-type "$TYPE" --key-name "$KEY" \
  --security-group-ids "$SG" --user-data file://"$(dirname "$0")/ec2-bootstrap.sh" \
  --block-device-mappings 'DeviceName=/dev/sda1,Ebs={VolumeSize=20,VolumeType=gp3}' \
  --metadata-options HttpTokens=required \
  --tag-specifications "ResourceType=instance,Tags=[{Key=Name,Value=$NAME}]" --query 'Instances[0].InstanceId' --output text)
aws ec2 wait instance-running --region "$REGION" --instance-ids "$ID"
IP=$(aws ec2 describe-instances --region "$REGION" --instance-ids "$ID" --query 'Reservations[0].Instances[0].PublicIpAddress' --output text)
echo "Instance $ID running at $IP — bootstrap takes ~5-8 min. Then open http://$IP/"
