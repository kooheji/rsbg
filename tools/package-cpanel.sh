#!/usr/bin/env sh
set -eu
cd "$(dirname "$0")/.."

version=${1:?Usage: sh tools/package-cpanel.sh vX.Y.Z [git-ref]}
ref=${2:-HEAD}
case "$version" in
  v[0-9]*)
    case "$version" in *[!a-zA-Z0-9._-]*) exit 2 ;; esac ;;
  *) exit 2 ;;
esac

mkdir -p dist
file="rsbg-${version}-cpanel.zip"
git archive --format=zip --output="dist/$file" "$ref" -- \
  .htaccess LICENSE banner.js config.js favicon.svg hiscores.php icons index.html \
  preview/social-card.png proxy.php robots.txt script.js signature.css signature.html \
  signature.js sitemap.xml style.css
(cd dist && shasum -a 256 "$file" > "$file.sha256")
printf '%s\n' "dist/$file"
