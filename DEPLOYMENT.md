# Self-host RSBG

RSBG requires PHP 8.2 or newer with the `curl` and `pdo_sqlite` extensions. There is no build step. Use HTTPS for the public site.

## Install or upgrade

1. Download the `rsbg-vX.Y.Z-cpanel.zip` asset for the version you want from [GitHub Releases](https://github.com/kooheji/rsbg/releases). The ZIP contains the files to serve, including the hidden `.htaccess` file.
2. Find the document root for the domain or subdirectory where RSBG will run. On cPanel, check **Domains** and enable **Show Hidden Files (dotfiles)** in File Manager. If upgrading, back up the current installation and its server configuration outside the public web root.
3. Extract the ZIP outside the public web root, then copy its contents into the installation directory. On Apache, merge the shipped `.htaccess` rules with any existing PHP handler or redirect rules. On other servers, apply the equivalent restrictions and headers in the server configuration because `.htaccess` is ignored. Block directory listings and direct web access to `hiscores.php`. The generator should deny framing, but `signature.html` must remain embeddable on other sites.
4. Check the canonical URL, social preview URLs, and sitemap before going live. Update `index.html`, `robots.txt`, and `sitemap.xml` to match the public installation URL. Generated embed links use the current installation by default. Only change `SITE_URL` in `config.js` if they should point to a different installation. If installing in a subdirectory, add the proxy exclusion and sitemap link to the domain's root `robots.txt` if you manage it.
5. Purge any host or CDN cache for the updated site. Open the generator, try one RS3 and one OSRS lookup, and test a copied iframe on another site. If an upgrade fails, restore the backed-up files and server rules, then purge the cache again.

## Verify the deployment

Replace the example URL with the public installation URL, including any subdirectory. Use a player known to appear in the selected game's HiScores.

```sh
RSBG_URL='https://banners.example.com'
curl -fsS -D - -o /dev/null "$RSBG_URL/"
curl -fsS -D - -o /dev/null "$RSBG_URL/signature.html?username=Zezima&game=rs3"
curl -sS -D - -o /dev/null "$RSBG_URL/proxy.php?player=Zezima&game=osrs"
```

- The generator should send a Content Security Policy and deny framing.
- The signature should send `X-Robots-Tag: noindex` without a policy that blocks cross-site framing.
- A successful proxy lookup should return HTTP 200, `text/plain`, and `X-RSBG-Cache` set to `MISS` or `HIT`. A fallback to older stats is marked `STALE`. If requests consistently return HTTP 503, check PHP logs for cURL, SQLite, or state-directory errors.

By default PHP creates a private state directory under its temporary directory. If the host restricts or purges temporary files, set `RSBG_STATE_DIR` in the web PHP environment to an absolute path outside all public web roots. The directory must be owned by the PHP user, have mode `0700`, and be on local storage shared by the site's PHP workers. The app reads the client IP from `REMOTE_ADDR`. Behind a reverse proxy, configure the web server to populate it from trusted proxy addresses only.

## Enable edge DDoS mitigation

The app limits lookups and caches repeat requests. Those controls do not stop a flood from reaching the host. Use your hosting provider's DDoS protection or a reverse-proxy service with managed mitigation.

- If using Cloudflare, proxy the DNS record for the installation, use **Full (strict)** with a valid origin certificate, and confirm managed DDoS protection is active. If moving authoritative DNS is necessary, copy and verify the full DNS zone first, including mail records.
- Rate-limit the exact path to `proxy.php`, including the installation subdirectory if applicable. Scope the rule to the installation hostname where supported, count by client IP, and start around **20 requests per 10 seconds** with a blocking response if your provider supports it. Tune based on legitimate traffic, especially requests from shared networks. A path-only rule can match other proxied sites on the same DNS zone. Avoid interactive challenges on the proxy and signature routes so third-party embeds can load unattended.
- Cache static assets at the edge. Keep the proxy uncached by shared caches unless they honor the origin's cache controls and include the full query string in the cache key. Where supported, restrict direct access to the origin so traffic cannot bypass the edge.
- After enabling the edge controls, test both games and a third-party iframe again. Monitor HTTP 429s, origin errors, and cache behavior after rollout.

See Cloudflare's guides to [proxied DNS](https://developers.cloudflare.com/dns/proxy-status/), [rate-limiting rules](https://developers.cloudflare.com/waf/rate-limiting-rules/), and [origin protection](https://developers.cloudflare.com/fundamentals/security/protect-your-origin-server/) for provider-specific setup.
