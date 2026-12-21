#!/usr/bin/env sh

DIR=$(cd -P -- "$(dirname -- "$0")" && pwd -P)

# generate the OpenAPI client

VERSION=7.25.0
FILENAME=openapi-generator-cli-${VERSION}.jar

if [ ! -f "${DIR}"/${FILENAME} ]; then
    # repo1.maven.org is rate-limited, which often causes problems with GitHub Actions.
    # Use Google's mirror instead.
    SOURCE=maven-central.storage-download.googleapis.com
    wget https://$SOURCE/maven2/org/openapitools/openapi-generator-cli/${VERSION}/${FILENAME} \
        -O "${DIR}"/${FILENAME}
fi

rm -Rf "${DIR}"/neucore-js-client/*
mkdir -p "${DIR}"/neucore-js-client

java -jar "${DIR}"/${FILENAME} generate \
    -c "${DIR}"/neucore-js-client-config.json \
    -i "${DIR}"/../web/frontend-api-3.yml \
    -g typescript-fetch \
    -o "${DIR}"/neucore-js-client

# The typescript-fetch generator does not emit a package.json; write a minimal
# one so the client can be consumed as a file: dependency (Vite transpiles the
# raw TypeScript, there is no build step).
cat > "${DIR}"/neucore-js-client/package.json <<'EOF'
{
    "name": "neucore-js-client",
    "version": "0.0.0",
    "description": "Neucore frontend API client (generated, TypeScript, fetch-based)",
    "license": "MIT",
    "type": "module",
    "main": "index.ts",
    "types": "index.ts",
    "files": [
        "index.ts",
        "runtime.ts",
        "apis",
        "models"
    ]
}
EOF
