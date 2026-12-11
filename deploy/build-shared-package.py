#!/usr/bin/env python3
"""
Build an upload-ready zip for shared hosting (cPanel), with vendor/ and the
built frontend, a fresh production .env and the root .htaccess.

    python3 deploy/build-shared-package.py            # from the project root

Output: deploy/output/devinar-crm-cpanel.zip, and the install link token.
Needs: composer install and npm run build done beforehand.
"""

import base64
import os
import secrets
import sys
import time
import zipfile

ROOT = os.path.abspath(sys.argv[1] if len(sys.argv) > 1 else os.path.join(os.path.dirname(__file__), '..'))
OUT_DIR = os.path.join(ROOT, 'deploy', 'output')
OUT = os.path.join(OUT_DIR, 'devinar-crm-cpanel.zip')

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


def main() -> None:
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
