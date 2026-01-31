#!/usr/bin/env bash
set -euo pipefail

# Demo test script for AliGenie endpoint
# Usage:
#   ./test_aligenie.sh enc [host] [port] [endpoint]   # send encrypted request (default)
#   ./test_aligenie.sh plain [host] [port] [endpoint] # send plain request JSON
#   ./test_aligenie.sh badenc [host] [port] [endpoint]# send invalid encrypted payload
#   ./test_aligenie.sh gettxt [host] [port]           # GET verification txt

MODE=${1:-enc}
HOST=${2:-localhost}
PORT=${3:-8000}
ENDPOINT=${4:-/aligenie.php}
BASE_URL="http://$HOST:$PORT"

PAYLOAD_FILE="demo/payload.json"
REQ_FILE="demo/request.json"
PUBKEY="demo/public_key.pem"
PRIVKEY="demo/private_key"

# prepare payload
cat > "$PAYLOAD_FILE" <<'JSON'
{"sessionId":"1","utterance":"你好","skillName":"demo","intentName":"你好","requestData":[],"slotEntities":[]}
JSON

function send_plain(){
  echo "==> Sending plain JSON to $BASE_URL$ENDPOINT"
  curl -i -X POST "$BASE_URL$ENDPOINT" -H 'Content-Type: application/json' -d @"$PAYLOAD_FILE" || true
}

function send_encrypted(){
  if [ ! -f "$PUBKEY" ]; then
    if [ ! -f "$PRIVKEY" ]; then
      echo "ERROR: private key not found at $PRIVKEY" >&2
      exit 1
    fi
    echo "Generating public key at $PUBKEY"
    openssl rsa -in "$PRIVKEY" -pubout -out "$PUBKEY"
  fi

  echo "Encrypting payload (RSA, public key) ..."
  # use pkeyutl (rsautl deprecated) to encrypt
  openssl pkeyutl -encrypt -pubin -inkey "$PUBKEY" -in "$PAYLOAD_FILE" -out demo/payload.enc
  base64 -w0 demo/payload.enc > demo/payload.b64
  echo "{\"securityQuery\":\"$(cat demo/payload.b64)\"}" > "$REQ_FILE"

  echo "==> Sending encrypted request to $BASE_URL$ENDPOINT"
  curl -i -X POST "$BASE_URL$ENDPOINT" -H 'Content-Type: application/json' -d @"$REQ_FILE" || true
}

function send_badenc(){
  echo "Creating malformed encrypted input"
  echo "{\"securityQuery\":\"ZmFrZV9kYXRhX3RvX2JyaW5n\"}" > "$REQ_FILE" # base64 of fake_data
  echo "==> Sending BAD encrypted request to $BASE_URL$ENDPOINT"
  curl -i -X POST "$BASE_URL$ENDPOINT" -H 'Content-Type: application/json' -d @"$REQ_FILE" || true
}

function get_txt(){
  fname="/aligenie/8609fbc5021177e60e2500791974149a.txt"
  echo "==> GET $BASE_URL$fname"
  curl -i "$BASE_URL$fname" || true
}

case "$MODE" in
  plain)
    send_plain
    ;;
  enc)
    send_encrypted
    ;;
  badenc)
    send_badenc
    ;;
  gettxt)
    get_txt
    ;;
  *)
    echo "Unknown mode: $MODE"
    echo "Usage: $0 {enc|plain|badenc|gettxt} [host] [port] [endpoint]"
    exit 2
    ;;
esac
