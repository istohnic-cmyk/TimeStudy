"""Build a shared-hosting release from an explicit production allowlist."""
from pathlib import Path
from zipfile import ZipFile, ZIP_DEFLATED
import hashlib, json, sys
root=Path(__file__).resolve().parents[1]
output=Path(sys.argv[1]) if len(sys.argv)>1 else root.parent/'TimeStudy_v18_hosting.zip'
files={}
for path in sorted((root/'app').glob('*.php')):
    if path.name not in {'config.php','seed.php'}:
        files['htdocs/app/'+path.name]=path.read_bytes()
files['htdocs/app/.htaccess']=(root/'app/.htaccess').read_bytes()
for name in ('index.php','assets/app.js','assets/style.css'):
    files['htdocs/public/'+name]=(root/'public'/name).read_bytes()
files['htdocs/index.php']=b'<?php\nheader("Location: public/index.php", true, 302);\nexit;\n'
for name in ('schema.sql','content.sql','upgrade_v2.sql','upgrade_v3.sql','upgrade_v4.sql','upgrade_v7.sql','upgrade_v9.sql','upgrade_v10.sql','upgrade_v11.sql','upgrade_v12.sql','upgrade_v14.sql','upgrade_v15.sql','upgrade_v17.sql'):
    files['sql/'+name]=(root/'database'/name).read_bytes()
files['README.txt']=(root/'docs/hosting-v18.txt').read_bytes()
manifest={name:hashlib.sha256(data).hexdigest() for name,data in files.items()}
with ZipFile(output,'w',ZIP_DEFLATED) as z:
    for name,data in files.items(): z.writestr(name,data)
    z.writestr('SHA256.json',json.dumps(manifest,indent=2))
with ZipFile(output) as z:
    assert z.testzip() is None
    assert 'htdocs/app/config.php' not in z.namelist()
    assert not any('/tests/' in n or '/docs/' in n or n.endswith('.env') for n in z.namelist())
    for name,digest in manifest.items(): assert hashlib.sha256(z.read(name)).hexdigest()==digest
print(f'PASS: hosting bundle verified, {len(manifest)} payload files; {output}')
