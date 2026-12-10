"""Static SQL inventory; does not replace database execution."""
from pathlib import Path
import re,json
root=Path(__file__).resolve().parents[1]
sql=(root/'database/schema.sql').read_text()
tables=re.findall(r'CREATE TABLE\s+(\w+)\s*\(',sql,re.I)
refs=re.findall(r'FOREIGN KEY\s*\([^)]*\)\s*REFERENCES\s+(\w+)\s*\(',sql,re.I)
indexes=re.findall(r'(?:CREATE INDEX\s+|\bINDEX\s+)(\w+)',sql,re.I)
assert len(tables)==len(set(tables))==32, tables
assert set(refs)<=set(tables),set(refs)-set(tables)
assert len(indexes)==len(set(indexes)),indexes
migration=(root/'database/upgrade_v4.sql').read_text()
for name,table in re.findall(r'CREATE INDEX\s+(\w+)\s+ON\s+(\w+)',migration,re.I):
    assert name in indexes and table in tables
print(json.dumps({'tables':len(tables),'foreign_key_references':len(refs),'named_indexes':len(indexes),'tables_list':tables},indent=2,ensure_ascii=False))
