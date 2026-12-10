"""Test-only SQLite transport, never a production database adapter."""
import base64, json, re, sqlite3, sys
from datetime import datetime, timezone, timedelta
from pathlib import Path
TZ=timezone(timedelta(hours=3))
def now(): return datetime.now(TZ).strftime('%Y-%m-%d %H:%M:%S')
def translate(sql):
    sql=re.sub(r'\s+FOR UPDATE\b','',sql,flags=re.I)
    sql=re.sub(r'\bINSERT IGNORE\b','INSERT OR IGNORE',sql,flags=re.I)
    sql=re.sub(r'\bON DUPLICATE KEY UPDATE\b','ON CONFLICT DO UPDATE SET',sql,flags=re.I)
    if 'ON CONFLICT DO UPDATE SET' in sql: sql=re.sub(r'\bVALUES\((\w+)\)',r'excluded.\1',sql,flags=re.I)
    sql=re.sub(r'DATE_(ADD|SUB)\(CURDATE\(\),\s*INTERVAL (\d+) DAY\)',lambda m: f"date(CURDATE(),'{ '+' if m[1].upper()=='ADD' else '-'}{m[2]} day')".replace("' +","'+"),sql,flags=re.I)
    sql=re.sub(r'TIMESTAMPDIFF\(SECOND,', 'SECONDS_BETWEEN(',sql,flags=re.I)
    sql=re.sub(r'\bCURRENT_TIMESTAMP\b','NOW()',sql,flags=re.I)
    return sql

def connect(path):
    db=sqlite3.connect(path,isolation_level=None,timeout=10)
    db.row_factory=sqlite3.Row
    db.execute('PRAGMA foreign_keys=ON')
    db.create_function('NOW',0,now)
    db.create_function('CURDATE',0,lambda:now()[:10])
    db.create_function('GREATEST',-1,max)
    db.create_function('LEAST',-1,min)
    db.create_function('SECONDS_BETWEEN',2,lambda a,b:int((datetime.fromisoformat(b)-datetime.fromisoformat(a)).total_seconds()))
    return db

def initialize(path,root):
    schema=(root/'database/schema.sql').read_text()
    schema=re.sub(r'^SET NAMES .*?;\s*','',schema,flags=re.M)
    indexes=[]
    def table(m):
        name,body=m.groups()
        def index(i):
            indexes.append(f'CREATE INDEX {i[1]} ON {name}({i[2]});')
            return ''
        body=re.sub(r'^ *INDEX (\w+)\(([^)]+)\),? *$',index,body,flags=re.M)
        body=re.sub(r',\s*$', '', body)
        body=re.sub(r'INT PRIMARY KEY AUTO_INCREMENT','INTEGER PRIMARY KEY AUTOINCREMENT',body)
        body=re.sub(r'\s+UNSIGNED\b','',body)
        body=re.sub(r'\s+ON UPDATE CURRENT_TIMESTAMP','',body)
        body=re.sub(r'DEFAULT CURRENT_TIMESTAMP','DEFAULT (datetime(\'now\',\'+3 hours\'))',body)
        return f'CREATE TABLE {name} ({body});'
    schema=re.sub(r'CREATE TABLE (\w+) \((.*?)\) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;',table,schema,flags=re.S)
    db=connect(path)
    db.executescript(schema+'\n'+'\n'.join(indexes))
    db.executescript((root/'database/content.sql').read_text())
    print('SQL tables:',db.execute("SELECT count(*) FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'").fetchone()[0])
    db.close()

def execute(db,sql,params):
    # PDO execute(array) treats strings as text. BLOB upload is the only binary parameter.
    binary_upload=sql.startswith('INSERT INTO attachments(')
    values=[]
    for i,v in enumerate(params):
        if isinstance(v,dict) and 'b64' in v:
            b=base64.b64decode(v['b64']); v=b if binary_upload and i==4 else b.decode('utf-8')
        values.append(v)
    c=db.execute(translate(sql),values)
    rows=[{k:({'b64':base64.b64encode(v).decode()} if isinstance(v,bytes) else v) for k,v in dict(r).items()} for r in c.fetchall()] if c.description else []
    return {'rows':rows,'columns':len(c.description or []),'changed':max(0,c.rowcount),'last':c.lastrowid or 0}

def handle(db, line):
    try:
        p=json.loads(line); op=p['op']
        if op=='query': result=execute(db,p['sql'],p['params'])
        elif op=='begin': db.execute('BEGIN IMMEDIATE'); result=True
        elif op=='commit': db.commit(); result=True
        elif op=='rollback': db.rollback(); result=True
        else: raise ValueError('unsupported operation')
        return json.dumps({'ok':True,'result':result})+'\n'
    except Exception as exc: return json.dumps({'ok':False,'error':str(exc)})+'\n'

def socket_server(path, db_path):
    import socketserver
    class Handler(socketserver.StreamRequestHandler):
        def handle(self):
            db=connect(db_path)
            try:
                for line in self.rfile:
                    self.wfile.write(handle(db,line).encode()); self.wfile.flush()
            finally: db.close()
    return socketserver.ThreadingUnixStreamServer(str(path), Handler)
