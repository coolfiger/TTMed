# TTMed nginx configuration

These are the live nginx configs for ttmed.app, kept here so they are versioned.
They are hand-maintained. Rebuilding the domain in Hestia (or changing its SSL or aliases
in the panel) overwrites the live copies; restore them from here.

| Repo file            | Live file                                                  |
|----------------------|------------------------------------------------------------|
| `ttmed.app.conf`     | `/home/coolfiger/conf/web/ttmed.app/nginx.conf`            |
| `ttmed.app.ssl.conf` | `/home/coolfiger/conf/web/ttmed.app/nginx.ssl.conf`        |

Install / restore (after `deploy/pull.sh`):

    D=/home/coolfiger/conf/web/ttmed.app
    R=/home/coolfiger/web/ttmed.app/public_html/deploy/nginx
    sudo cp $D/nginx.conf $D/nginx.conf.bak && sudo cp $D/nginx.ssl.conf $D/nginx.ssl.conf.bak
    sudo cp $R/ttmed.app.conf $D/nginx.conf && sudo cp $R/ttmed.app.ssl.conf $D/nginx.ssl.conf
    sudo nginx -t && sudo systemctl reload nginx

Roll back:

    sudo cp $D/nginx.conf.bak $D/nginx.conf && sudo cp $D/nginx.ssl.conf.bak $D/nginx.ssl.conf
    sudo nginx -t && sudo systemctl reload nginx

## TTMed error page

`ttmed.app.ssl.conf` sends nginx's own 500, 502, 503 and 504 errors (for example while PHP-FPM restarts) to `public/ttmed-error.html`, a static TTMed-branded page. Laravel's error pages are not affected. If Hestia overwrites the live config, this page stops showing until the config is restored.
