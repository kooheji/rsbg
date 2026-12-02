#!/usr/bin/env sh
set -eu
cd "$(dirname "$0")/.."
for file in proxy.php hiscores.php; do php -l "$file"; done
for file in banner.js config.js script.js signature.js; do node --check "$file"; done
php tests/hiscores.php
node --test tests/banner.test.cjs
