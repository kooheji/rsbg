# RuneScape Banner Generator

Create a live RuneScape 3 or Old School RuneScape HiScores banner for a profile, forum signature, or website. Enter a player name, choose the game, and copy the iframe code after the preview loads. The destination needs to allow iframes.

**[Try it live](https://rsbg.kooheji.dev/) · [Download the latest release](https://github.com/kooheji/rsbg/releases/latest) · [Deployment guide](DEPLOYMENT.md)**

| RuneScape 3 | Old School RuneScape |
| --- | --- |
| ![RuneScape 3 banner preview](preview/rs3-banner.png) | ![Old School RuneScape banner preview](preview/osrs-banner.png) |

The frontend has no build step. The PHP proxy reads public Jagex HiScores, and the signature keeps the stats current each time it loads, subject to a short cache. The embed URL is unchanged from earlier versions.

## Run locally

Use PHP 8.2 or newer with the `curl` and `pdo_sqlite` extensions.

```sh
php -S 127.0.0.1:8000
```

Open `http://127.0.0.1:8000/`. The PHP development server does not apply Apache headers. Run `sh tests/check.sh` with PHP and Node.js 20+ for syntax, parser and proxy regression tests. To package a committed checkout, run `sh tools/package-cpanel.sh vX.Y.Z [git-ref]`.

## Self-host

Download the **cPanel upload ZIP** under the release assets and follow the [deployment guide](DEPLOYMENT.md). Generated links default to your current domain and app directory. If you're publishing a fork, adjust the public URL in `index.html`, `robots.txt` and `sitemap.xml`. Only set `SITE_URL` in `config.js` if embed links should point to a different installation.

The app includes origin rate limits and cache controls. Use an edge provider or your hosting provider's mitigation for network-level DDoS protection. See the [security policy](SECURITY.md) for disclosure.

## Credits and license

Project code is [MIT-licensed](LICENSE). RuneScape and Old School RuneScape names, logos and game artwork belong to Jagex or their respective rights holders and are not licensed under the MIT license. This is an unofficial fan project and is not affiliated with Jagex. See the [Jagex Fan Content Policy](https://legal.jagex.com/docs/policies/fan-content-policy).

If the tool is useful to you, you can [support the maintainer on Ko-fi](https://ko-fi.com/kooheji).
