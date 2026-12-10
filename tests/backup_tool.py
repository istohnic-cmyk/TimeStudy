"""File-handling tests with a stub client, not actual MySQL."""
import gzip, sys, tempfile
from pathlib import Path
from unittest.mock import patch
sys.path.insert(0,str(Path(__file__).resolve().parents[1]/'tools'))
from backup_database import backup

def check(condition,label):
    assert condition,label
    print('PASS:',label)

def rejects(fn,kind,label):
    try: fn()
    except kind: check(True,label)
    else: raise AssertionError(label)

with tempfile.TemporaryDirectory() as temp:
    root=Path(temp); options=root/'client.cnf'; options.write_text('[client]\n'); options.chmod(0o600)
    tool=root/'mariadb-dump'; tool.write_text('#!/bin/sh\nprintf "CREATE TABLE sample (id INT);\\n"\n'); tool.chmod(0o700)
    with patch('backup_database.shutil.which',return_value=str(tool)):
        out=root/'backup.sql.gz'; backup('test_db',options,out)
        check(gzip.decompress(out.read_bytes())==b'CREATE TABLE sample (id INT);\n','gzip payload preserved')
        check(out.stat().st_mode & 0o077 == 0,'private backup permissions')
        rejects(lambda:backup('test_db',options,out),FileExistsError,'no overwrite')
        rejects(lambda:backup('--bad',options,root/'bad.sql.gz'),ValueError,'invalid database identifier')
        options.chmod(0o644)
        rejects(lambda:backup('test_db',options,root/'bad.sql.gz'),ValueError,'public credentials refused')
        options.chmod(0o600)
        tool.write_text('#!/bin/sh\nprintf partial\nexit 1\n')
        rejects(lambda:backup('test_db',options,root/'bad.sql.gz'),RuntimeError,'failed dump rejected')
        check(not (root/'bad.sql.gz').exists() and not list(root.glob('.timestudy-*')),'failed dump leaves no output')
        tool.write_text('#!/bin/sh\nexit 0\n')
        rejects(lambda:backup('test_db',options,root/'empty.sql.gz'),RuntimeError,'empty dump rejected')
