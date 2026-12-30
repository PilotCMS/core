# nginx media delivery

Pilot keeps PHP-FPM on the path for CMS pages, image lookup, version checks, first-time transforms, and missing-file 404s. Existing public files and cached variants should be sent by nginx.

Do not raise PHP-FPM `pm.max_children` as the primary fix. Do not `chmod 755` the whole `storage` directory.

## Public `/storage/` files

Laravel's `public/storage` symlink points at `storage/app/public`. nginx can serve those files directly when it can traverse `storage` and `storage/app` and read `storage/app/public`.

Use `resources/nginx/pilot-media.conf.example`. Replace `PILOT_PUBLIC_STORAGE` with the absolute `storage/app/public` path, and add this to the existing PHP location:

```nginx
fastcgi_param HTTP_X_PILOT_ACCEL 1;
```

`/storage/` uses a 5-minute cache because some public files, including `assets/thumbnails/{id}.webp`, can be regenerated at the same path.

Missing `/storage/` files rewrite to `index.php` so PHP can generate a legacy transform or return 404.

Native `/assets/{id}/{filename}` URLs still enter PHP so Pilot can check `v=`, negotiate `format=auto`, and generate a missing variant. After the file exists, set `PILOT_IMAGE_ACCEL_REDIRECT=/internal-pilot-assets`. Pilot uses accel only when nginx also sends `X-Pilot-Accel: 1`. If that header is missing, PHP keeps streaming the file.

## Permissions

Grant the nginx user execute on `storage` and `storage/app`, and read/execute on `storage/app/public` only. Confirm the nginx user cannot read `storage/logs` or `storage/app/private`.

```sh
PILOT_ROOT=/path/to/pilot NGINX_USER=nginx-worker-user \
    bash vendor/pilotcms/core/resources/nginx/pilot-public-media-acl.sh
```
