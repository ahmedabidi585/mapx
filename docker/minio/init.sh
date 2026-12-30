#!/bin/sh
set -e
mc alias set local http://minio:9000 "$MINIO_ROOT_USER" "$MINIO_ROOT_PASSWORD"
mc mb --ignore-existing "local/${MINIO_INVOICES_BUCKET:-mapx-invoices}"
mc mb --ignore-existing "local/${MINIO_ORDERS_BUCKET:-mapx-order-files}"
mc anonymous set none "local/${MINIO_INVOICES_BUCKET:-mapx-invoices}"
mc anonymous set none "local/${MINIO_ORDERS_BUCKET:-mapx-order-files}"
echo "MinIO private buckets ready (invoices, order-files)."
