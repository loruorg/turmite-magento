#!/usr/bin/env bash
# dev/build.sh: writes dist/turmite-magento2-payment-<version>.zip, the package for the Adobe Commerce Marketplace.
set -euo pipefail
cd "$(dirname "$0")/.."
version=$(sed -n 's/^  "version": "\(.*\)",$/\1/p' composer.json)
if [[ ${GITHUB_REF:-} == refs/tags/* && $GITHUB_REF != "refs/tags/v$version" ]]; then
  echo "The tag $GITHUB_REF does not agree with version $version in composer.json. Change one of them." >&2
  exit 1
fi
mkdir -p dist
rm -f dist/*.zip
git archive --format=zip -o "dist/turmite-magento2-payment-$version.zip" HEAD
echo "dist/turmite-magento2-payment-$version.zip"
