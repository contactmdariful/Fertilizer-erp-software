"""Build the production .env from environment variables. Used by the deploy workflow."""
import os
import sys


def quote(value: str) -> str:
    return '"' + value.replace('\\', '\\\\').replace('"', '\\"').replace('$', '\\$') + '"'


required = ['APP_URL', 'DB_NAME', 'DB_USER', 'DB_PASSWORD']
missing = [name for name in required if not os.environ.get(name)]
if missing:
    sys.exit('Missing secrets: ' + ', '.join(missing))

values = {
    'APP_NAME': 'Sar Khata',
    'APP_ENV': 'production',
    'APP_DEBUG': 'false',
    'APP_URL': os.environ['APP_URL'].strip(),
    'APP_TIMEZONE': 'Asia/Dhaka',
    'LOG_CHANNEL': 'daily',
    'LOG_LEVEL': 'warning',
    'DB_CONNECTION': 'mysql',
    'DB_HOST': 'localhost',
    'DB_DATABASE': os.environ['DB_NAME'],
    'DB_USERNAME': os.environ['DB_USER'],
    'DB_PASSWORD': os.environ['DB_PASSWORD'],
    'CACHE_STORE': 'database',
    'SESSION_DRIVER': 'array',
    'QUEUE_CONNECTION': 'sync',
    'FILESYSTEM_DISK': 'local',
}
if os.environ.get('APP_KEY'):  # otherwise the server keeps or creates its own
    values['APP_KEY'] = os.environ['APP_KEY'].strip()
descriptor = os.open(sys.argv[1], os.O_WRONLY | os.O_CREAT | os.O_TRUNC, 0o600)
with os.fdopen(descriptor, 'w', encoding='utf-8') as handle:
    handle.writelines(f'{key}={quote(value)}\n' for key, value in values.items())
