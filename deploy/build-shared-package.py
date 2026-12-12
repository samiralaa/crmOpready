#!/usr/bin/env python3
"""
Build an upload-ready zip for shared hosting, with vendor/ and the built
frontend and a fresh production .env.

    python3 deploy/build-shared-package.py [ROOT]
        SQLite, whole app in public_html with the root .htaccess and the
        web installer → deploy/output/devinar-crm-cpanel.zip (+ install token)

    python3 deploy/build-shared-package.py [ROOT] --mysql https://crm.example.com
        MySQL/MariaDB (Hostinger and other panels) → deploy/output/devinar-crm-mysql.zip
        with two folders to unzip next to each other in the site folder:
          crm/          the app, out of the web's reach
          public_html/  only index.php, .htaccess and the built files
        then on the server: php crm/artisan devinar:install

Needs: composer install and npm run build done beforehand.
"""

import argparse
import base64
import os
import secrets
import sys
import time
import zipfile

ARGS = argparse.ArgumentParser()
ARGS.add_argument('root', nargs='?', default=os.path.join(os.path.dirname(__file__), '..'))
ARGS.add_argument('--mysql', metavar='URL', help='site address; builds the MySQL/MariaDB package')
OPTIONS = ARGS.parse_args()

ROOT = os.path.abspath(OPTIONS.root)
OUT_DIR = os.path.join(ROOT, 'deploy', 'output')
OUT = os.path.join(OUT_DIR, 'devinar-crm-mysql.zip' if OPTIONS.mysql else 'devinar-crm-cpanel.zip')

SKIP_DIRS = {
    '.git', 'node_modules', 'tests', 'docker', '.idea', '.vscode', '.fleet', '.zed', '.phpunit.cache',
    'deploy', '.github', 'bootstrap/ssr', 'public/hot',
    # Runtime data of this machine (logs, sessions, caches, dev tools): never shipped.
    'storage', 'bootstrap/cache',
}
SKIP_FILES = {
    '.env', '.env.backup', '.env.production', 'compose.yaml', 'phpunit.xml', 'phpstan.neon', 'pint.json',
    'package.json', 'package-lock.json', 'tsconfig.json', 'vite.config.ts', '.editorconfig', '.gitattributes',
    'public/hot', 'storage/installed.lock',
}
# Folders shipped empty (only their .gitignore): runtime data stays on each machine.
EMPTY_DIRS = [
    'storage/app', 'storage/app/public', 'storage/app/private', 'storage/framework', 'storage/framework/cache',
    'storage/framework/cache/data', 'storage/framework/sessions', 'storage/framework/views',
    'storage/framework/testing', 'storage/logs', 'bootstrap/cache',
]


def skipped(rel: str) -> bool:
    parts = rel.split('/')

    for i in range(1, len(parts) + 1):
        if '/'.join(parts[:i]) in SKIP_DIRS:
            return True

    if rel in SKIP_FILES:
        return True

    if rel.startswith('database/') and (rel.endswith('.sqlite') or parts[-1].startswith('tenant') and '/' not in rel[len('database/'):]):
        return True

    return False


def add_text(z: zipfile.ZipFile, name: str, text: str) -> None:
    # rw-r--r--: the web server must be able to read .htaccess.
    info = zipfile.ZipInfo(name, date_time=time.localtime()[:6])
    info.external_attr = 0o644 << 16
    info.compress_type = zipfile.ZIP_DEFLATED
    z.writestr(info, text)


def add_tree(z: zipfile.ZipFile, prefix: str, skip=lambda rel: False) -> int:
    count = 0

    for directory, dirs, files in os.walk(ROOT):
        rel_dir = os.path.relpath(directory, ROOT).replace(os.sep, '/')
        rel_dir = '' if rel_dir == '.' else rel_dir
        dirs[:] = sorted(d for d in dirs if not skipped(f'{rel_dir}/{d}'.lstrip('/')) and not skip(f'{rel_dir}/{d}'.lstrip('/')))

        for name in sorted(files):
            rel = f'{rel_dir}/{name}'.lstrip('/')

            if skipped(rel) or skip(rel) or os.path.islink(os.path.join(directory, name)):
                continue

            z.write(os.path.join(directory, name), prefix + rel)
            count += 1

    return count


def read(rel: str) -> str:
    with open(os.path.join(ROOT, rel), encoding='utf-8') as f:
        return f.read()


def build_mysql(url: str) -> None:
    url = url.rstrip('/')

    if not url.startswith(('https://', 'http://')):
        sys.exit('--mysql needs the site address, e.g. https://crm.example.com')

    for required in ('vendor/autoload.php', 'public/build/manifest.json'):
        if not os.path.exists(os.path.join(ROOT, required)):
            sys.exit(f'Missing {required}: run composer install and npm run build first.')

    os.makedirs(OUT_DIR, exist_ok=True)
    app_key = 'base64:' + base64.b64encode(secrets.token_bytes(32)).decode()
    env = read('deploy/shared-hosting/env.mysql').replace('__APP_KEY__', app_key).replace('__APP_URL__', url)

    with zipfile.ZipFile(OUT, 'w', zipfile.ZIP_DEFLATED, compresslevel=6) as z:
        # The web side is served from public_html, so crm/public keeps no copies.
        count = add_tree(z, 'crm/', lambda rel: rel in ('public/build', 'public/install.php'))

        for folder in EMPTY_DIRS:
            add_text(z, f'crm/{folder}/.gitignore', '*\n!.gitignore\n')

        add_text(z, 'crm/.env', env)

        add_text(z, 'public_html/index.php', read('deploy/shared-hosting/public_html.index.php'))
        add_text(z, 'public_html/.htaccess', read('public/.htaccess'))

        for name in ('robots.txt', 'favicon.ico'):
            if os.path.exists(os.path.join(ROOT, 'public', name)):
                z.write(os.path.join(ROOT, 'public', name), f'public_html/{name}')

        for directory, dirs, files in os.walk(os.path.join(ROOT, 'public', 'build')):
            dirs.sort()

            for name in sorted(files):
                path = os.path.join(directory, name)
                z.write(path, 'public_html/' + os.path.relpath(path, os.path.join(ROOT, 'public')).replace(os.sep, '/'))
                count += 1

    size = os.path.getsize(OUT) / 1024 / 1024
    print(f'{OUT}\n{count} files, {size:.1f} MB, for {url}')


def main() -> None:
    if OPTIONS.mysql:
        return build_mysql(OPTIONS.mysql)

    for required in ('vendor/autoload.php', 'public/build/manifest.json', 'public/install.php'):
        if not os.path.exists(os.path.join(ROOT, required)):
            sys.exit(f'Missing {required}: run composer install and npm run build first.')

    os.makedirs(OUT_DIR, exist_ok=True)

    app_key = 'base64:' + base64.b64encode(secrets.token_bytes(32)).decode()
    token = secrets.token_hex(20)

    with open(os.path.join(ROOT, 'deploy', 'shared-hosting', 'env.production'), encoding='utf-8') as f:
        env = f.read().replace('__APP_KEY__', app_key).replace('__INSTALL_TOKEN__', token)

    with open(os.path.join(ROOT, 'deploy', 'shared-hosting', 'root.htaccess'), encoding='utf-8') as f:
        htaccess = f.read()

    count = 0
    written = set()

    with zipfile.ZipFile(OUT, 'w', zipfile.ZIP_DEFLATED, compresslevel=6) as z:
        for directory, dirs, files in os.walk(ROOT):
            rel_dir = os.path.relpath(directory, ROOT).replace(os.sep, '/')
            rel_dir = '' if rel_dir == '.' else rel_dir
            dirs[:] = sorted(d for d in dirs if not skipped(f'{rel_dir}/{d}'.lstrip('/')))

            for name in sorted(files):
                rel = f'{rel_dir}/{name}'.lstrip('/')

                if skipped(rel) or os.path.islink(os.path.join(directory, name)):
                    continue

                z.write(os.path.join(directory, name), rel)
                written.add(rel)
                count += 1

        for folder in EMPTY_DIRS:
            add_text(z, f'{folder}/.gitignore', '*\n!.gitignore\n')

        add_text(z, '.env', env)
        add_text(z, '.htaccess', htaccess)

    size = os.path.getsize(OUT) / 1024 / 1024
    print(f'{OUT}\n{count} files, {size:.1f} MB')
    print(f'INSTALL_TOKEN={token}')


if __name__ == '__main__':
    main()
