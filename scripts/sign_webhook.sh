#!/usr/bin/env bash
# Usage: ./sign_webhook.sh payload.json SECRET
# Prints base64url signature and sends test POST to webhook endpoint
if [ "$#" -lt 2 ]; then
  echo "Usage: $0 payload.json SECRET [webhook_url]"
  exit 1
fi
PAYLOAD_FILE="$1"
SECRET="$2"
WEBHOOK_URL="${3:-http://localhost/sms-gateway/api/onekhusa_webhook.php}"
RAW=$(cat "$PAYLOAD_FILE")
SIG_BIN=$(printf '%s' "$RAW" | openssl dgst -sha256 -hmac "$SECRET" -binary)
SIG_B64=$(printf '%s' "$SIG_BIN" | openssl base64 | tr '+/' '-_' | tr -d '=')

echo "Signature: $SIG_B64"

echo "Posting to $WEBHOOK_URL"
curl -v -X POST "$WEBHOOK_URL" \
  -H "Content-Type: application/json" \
  -H "Signature: $SIG_B64" \
  --data-binary @"$PAYLOAD_FILE"
