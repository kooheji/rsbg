# Deploy RSBG on cPanel / InMotion

Use the `rsbg-v1.0.0-cpanel.zip` asset from the [release](https://github.com/kooheji/rsbg/releases/tag/v1.0.0). It contains the site files, including hidden `.htaccess`, at the top level. There is no build step. The GitHub source archive is for development.

## Upload and verify

1. In cPanel **Domains**, find the document root for `rsbg.kooheji.dev`. Confirm that this domain runs PHP 8.2+ with `curl` and `pdo_sqlite`. InMotion support can verify extension availability for the web PHP pool if it is not shown in cPanel.
2. In **File Manager → Settings**, enable **Show Hidden Files (dotfiles)**. Back up the current document root, including `.htaccess`, outside the public web root. Upload and extract the new ZIP to a temporary directory outside the public web root.
3. Move the extracted site files into the document root. If an existing `.htaccess` contains cPanel PHP handlers, redirects or other host settings, merge the release's rules into it and retain those settings. Verify that the hosting stack honors the release headers and does not re-add `X-Frame-Options` globally to the signature.
4. Purge this domain's NGINX cache in **Cache Manager** if available. Load the home page, generate both an RS3 and an OSRS banner, and paste one embed into a page on another origin to verify that it works. Also open `/preview/social-card.png` and check the home page's HTML metadata.
5. Verify the responses below. If the site fails, restore the backed-up files and `.htaccess`, then purge the cache again.

See [InMotion's File Manager guide](https://www.inmotionhosting.com/support/edu/cpanel/using-file-manager-in-cpanel/) and [Cache Manager guide](https://www.inmotionhosting.com/support/edu/cpanel/cache-manager-cpanel/) for menu details.

```sh
curl -fsS -A 'Mozilla/5.0' -D - -o /dev/null 'https://rsbg.kooheji.dev/'
curl -fsS -A 'Mozilla/5.0' -D - -o /dev/null 'https://rsbg.kooheji.dev/signature.html?username=Zezima&game=rs3'
curl -sS -A 'Mozilla/5.0' -D - -o /dev/null 'https://rsbg.kooheji.dev/proxy.php?player=Zezima&game=osrs'
```

The generator should send a Content Security Policy and deny framing. The signature should send `X-Robots-Tag: noindex` without a frame-denying policy. A successful proxy lookup should return `200`, `text/plain` and `X-RSBG-Cache: MISS` or `HIT`. A stale fallback is marked `STALE`. If the proxy consistently returns `503`, check PHP error logs for cURL, SQLite or state-directory issues.

By default PHP creates a private state directory under its temporary directory. If the host restricts temporary files or regularly purges them, configure `RSBG_STATE_DIR` in the web PHP environment as an absolute path outside every public web root, with permissions `0700` and owned by the PHP user. Use local storage shared by the PHP workers on that host. The app does not trust client-supplied IP headers. If PHP sees only the reverse proxy's IP in `REMOTE_ADDR`, ask the host to configure trusted client-IP forwarding at the web server.

## Enable edge DDoS mitigation

The app can limit outbound requests and reduce PHP work from repeat lookups. It cannot absorb a flood that fills the hosting connection or PHP worker pool. Enable the following separately after the upload works.

- Confirm with InMotion which edge DDoS or WAF service is available on your plan and whether the origin can be restricted to it. If you use Cloudflare, proxy the `rsbg` DNS record, use **Full (strict)** with a valid origin certificate, and enable managed DDoS protection. If you must move authoritative DNS, copy and verify the whole zone first, including mail records. Do not change nameservers just to deploy the ZIP.
- Add a rate-limit rule for the exact `/proxy.php` path, counting by client IP and using **Block**. Start around **20 requests per 10 seconds** if supported and monitor false positives from shared networks. Add the `rsbg.kooheji.dev` hostname condition if your plan supports it. A path-only rule also matches that path on other proxied hostnames in the same zone. Avoid interactive challenges on the proxy or signature page because third-party iframes need to work unattended.
- Cache static images, scripts and CSS at the edge. Keep `/proxy.php` uncached by shared proxies unless you have a tested policy that keeps the full query string and honors the origin's cache controls. Never ignore its query string. Ask InMotion to prevent direct-to-origin access where possible. If direct origin access remains open, the edge alone cannot protect that route.
- Verify both games and a third-party iframe after enabling the edge rules. Watch HTTP `429`, origin errors and cache behavior in the host and edge dashboards after rollout. Do not flood production to test the limits.

Cloudflare references for [proxy status](https://developers.cloudflare.com/dns/proxy-status/), [rate-limit rule fields and plan limits](https://developers.cloudflare.com/waf/rate-limiting-rules/) and [origin protection](https://developers.cloudflare.com/fundamentals/security/protect-your-origin-server/).
