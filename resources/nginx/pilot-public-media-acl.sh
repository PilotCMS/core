#!/usr/bin/env bash
# Grant the nginx user read access to public Pilot media only.
# Required:
#   PILOT_ROOT=/path/to/pilot
#   NGINX_USER=nginx-worker-user
# Do not run this on production without explicit approval.

set -euo pipefail

: "${PILOT_ROOT:?Set PILOT_ROOT to the Pilot CMS root}"
: "${NGINX_USER:?Set NGINX_USER to the nginx worker user}"

if ! command -v setfacl >/dev/null 2>&1; then
    echo "setfacl is required" >&2
    exit 1
fi

if ! id "${NGINX_USER}" >/dev/null 2>&1; then
    echo "nginx user ${NGINX_USER} does not exist" >&2
    exit 1
fi

STORAGE="${PILOT_ROOT}/storage"
APP="${STORAGE}/app"
PUBLIC="${APP}/public"

if [[ ! -d "${STORAGE}" || ! -d "${APP}" || ! -d "${PUBLIC}" ]]; then
    echo "Expected storage directories under ${PILOT_ROOT}" >&2
    exit 1
fi

# Traverse only. Do not grant list/read on storage itself.
setfacl -m "u:${NGINX_USER}:x" "${STORAGE}" "${APP}"
setfacl -d -m "u:${NGINX_USER}:x" "${STORAGE}" "${APP}"

# Existing and future public files.
setfacl -R -m "u:${NGINX_USER}:rx" "${PUBLIC}"
setfacl -R -d -m "u:${NGINX_USER}:rx" "${PUBLIC}"

# After storage is traversable, keep private trees closed to nginx.
for private in "${STORAGE}/logs" "${STORAGE}/framework" "${APP}/private"; do
    if [[ -e "${private}" ]]; then
        setfacl -m "u:${NGINX_USER}:---" "${private}"
        chmod o-rwx "${private}"
    fi
done

public_acl="$(getfacl -p "${PUBLIC}")"
if [[ "${public_acl}" != *"user:${NGINX_USER}:r-x"* ]]; then
    echo "nginx user ${NGINX_USER} cannot read ${PUBLIC}" >&2
    exit 1
fi

for private in "${STORAGE}/logs" "${STORAGE}/framework" "${APP}/private"; do
    if [[ -e "${private}" ]]; then
        private_acl="$(getfacl -p "${private}")"
        if [[ "${private_acl}" == *"user:${NGINX_USER}:r"* ]]; then
            echo "nginx user ${NGINX_USER} can still read ${private}" >&2
            exit 1
        fi
    fi
done

echo "ACL update complete for ${NGINX_USER} on ${PUBLIC}"
