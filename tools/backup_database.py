"""Local operator tool: native MySQL/MariaDB dump, never a web endpoint."""
import argparse
import gzip
import os
from pathlib import Path
import re
import shutil
import stat
import subprocess
import tempfile

ROOT = Path(__file__).resolve().parents[1]


def backup(database: str, options: Path, output: Path) -> None:
    if not re.fullmatch(r'[A-Za-z0-9_]+', database):
        raise ValueError('Invalid database name')
    options = options.resolve(strict=True)
    output = output.resolve()
    if not options.is_file() or (os.name == 'posix' and stat.S_IMODE(options.stat().st_mode) & 0o077):
        raise ValueError('Client option file must be private (chmod 600)')
    if output.is_relative_to(ROOT) or options.is_relative_to(ROOT):
        raise ValueError('Keep credentials and backups outside the project tree')
    if output.suffixes[-2:] != ['.sql', '.gz']:
        raise ValueError('Output must end in .sql.gz')
    if output.exists():
        raise FileExistsError(output)
    executable = shutil.which('mariadb-dump') or shutil.which('mysqldump')
    if not executable:
        raise RuntimeError('Install mariadb-dump or mysqldump first')
    command = [executable, '--defaults-extra-file='+str(options), '--single-transaction',
               '--quick', '--hex-blob', '--skip-lock-tables', '--no-tablespaces',
               '--default-character-set=utf8mb4', database]
    fd, temporary = tempfile.mkstemp(prefix='.timestudy-', dir=output.parent)
    try:
        with os.fdopen(fd, 'wb') as raw:
            with tempfile.TemporaryFile() as errors:
                with subprocess.Popen(command, stdout=subprocess.PIPE, stderr=errors) as proc:
                    with gzip.GzipFile(fileobj=raw, mode='wb', filename='', mtime=0) as compressed:
                        shutil.copyfileobj(proc.stdout, compressed)
                    if proc.wait() != 0:
                        raise RuntimeError('Database dump failed; verify client, credentials and permissions')
            raw.flush()
            os.fsync(raw.fileno())
        with gzip.open(temporary, 'rb') as result:
            if not result.read(1):
                raise RuntimeError('Empty SQL dump')
            while result.read(1024 * 1024):
                pass
        os.link(temporary, output)  # Atomic no-overwrite publication.
    finally:
        Path(temporary).unlink(missing_ok=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('database')
    parser.add_argument('options', type=Path)
    parser.add_argument('output', type=Path)
    args = parser.parse_args()
    backup(args.database, args.options, args.output)
    print('Backup created; test restoration separately.')
