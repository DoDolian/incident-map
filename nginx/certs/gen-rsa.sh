#!/usr/bin/env bash
set -euo pipefail

DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
cd "${DIR}"

openssl req \
  -days 3600 \
  -keyout ca-key.pem \
  -newkey rsa:3072 \
  -noenc \
  -out ca.pem \
  -subj '/C=RU/CN=ca.example.com' \
  -x509

openssl req \
  -addext 'keyUsage = critical, digitalSignature' \
  -addext 'extendedKeyUsage = critical, serverAuth' \
  -addext 'subjectAltName = DNS:localhost, IP:127.0.0.1' \
  -keyout ../private/server-key.pem \
  -newkey rsa:3072 \
  -noenc \
  -out server-req.pem \
  -subj '/C=RU/CN=localhost'

openssl x509 \
  -CA ca.pem \
  -CAkey ca-key.pem \
  -CAcreateserial \
  -copy_extensions copyall \
  -days 365 \
  -in server-req.pem \
  -out server-cert.pem \
  -req

openssl verify \
  -CAfile ca.pem \
  server-cert.pem

echo "CA: ${DIR}/ca.pem (установите в систему/браузер для доверенного HTTPS)"
