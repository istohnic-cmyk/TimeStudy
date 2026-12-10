"""Real HTTP + temporary SQLite data. No changes to production PHP files.
The adapter translates a limited subset of MySQL SQL; NOT a MySQL test.
"""
import shutil, socket, subprocess, sys, tempfile, time, json
from pathlib import Path
from urllib.request import urlopen
from bridge import initialize, connect, execute, socket_server
from threading import Thread
ROOT=Path(__file__).resolve().parents[2]
sys.path.insert(0,str(ROOT/'tests'))
import integration_http as suite

def screenshots():
    from playwright.sync_api import sync_playwright
    from os import environ
    out=ROOT/'docs/screenshots-v18'; out.mkdir(exist_ok=True)
    student=suite.Browser()
    assert 'page=dashboard' in student.login(f'student-{suite.RUN}@example.test',suite.NEW_PASSWORD)
    teacher=suite.Browser(); assert 'page=dashboard' in teacher.login(f'teacher-{suite.RUN}@example.test')
    admin=suite.Browser(); assert 'page=dashboard' in admin.login(f'admin-{suite.RUN}@example.test')
    css=urlopen(suite.BASE.split('index.php?')[0]+'assets/style.css').read().decode()
    js=(ROOT/'public/assets/app.js').read_text()
    guest=suite.Browser()
    routes=[(guest,route,{}) for route in suite.public]+[(student,route,{'day':suite.DAY} if route=='agenda' else {}) for route in suite.private]+[(teacher,route,{}) for route in suite.teacher_pages]+[(admin,route,{}) for route in suite.admin_pages]
    if '--new-pages' in sys.argv: routes=[x for x in routes if x[1] in ['dashboard','portfolio','teacher_scenarios','admin_security']]
    results=[]
    with sync_playwright() as p:
        browser=p.chromium.launch(executable_path=environ.get('CHROMIUM','/usr/bin/chromium'),args=['--no-sandbox'])
        for width,height in [(1440,900),(390,844)]:
            page=browser.new_page(viewport={'width':width,'height':height},device_scale_factor=1,locale="ru-RU")
            for client,route,params in routes:
                html=client.get(route,params).replace('<link rel="stylesheet" href="assets/style.css">','<style>'+css+'</style>').replace('<script src="assets/app.js" defer></script>','')
                page.goto('about:blank')
                page.set_content(html)
                if '--release-js' in sys.argv:
                    page.add_script_tag(content=js)
                    menu=page.locator('.sidebar-menu')
                    if menu.count():
                        assert menu.evaluate('(el) => el.open') == (width>800)
                        if width<=800:
                            menu.locator('summary').click()
                            assert menu.evaluate('(el) => el.open')
                            menu.locator('summary').click()
                assert page.locator('main h1').count()==1
                overflow=page.evaluate('document.documentElement.scrollWidth - window.innerWidth')
                if overflow>2:
                    print('FAIL VISUAL:',route,width,overflow,flush=True)
                    results.append({'route':route,'width':width,'status':'FAIL','overflow':overflow})
                    continue
                filename=f'{route}-{width}.png'
                page.screenshot(path=str(out/filename),full_page=True)
                results.append({'route':route,'width':width,'file':filename,'status':'PASS'})
                print('PASS VISUAL:',route,width,flush=True)
            page.close()
        browser.close()
    (out/'manifest.json').write_text(json.dumps({'method':('PHP HTTP responses rendered in Chromium with local JS injection; no HTTP browser navigation' if '--release-js' in sys.argv else 'Rendering PHP HTTP responses with real temporary SQLite test records; Chromium HTML/CSS only, no JS/navigation'),'test_records':True,'checks':results},ensure_ascii=False,indent=2),encoding='utf-8')
    assert all(r['status']=='PASS' for r in results), 'Visual overflow: see manifest'

def browser_groups():
    """Actual browser navigation, JS enabled, using isolated SQL bridge."""
    from playwright.sync_api import sync_playwright
    from urllib.parse import urlencode
    out=ROOT/'docs/screenshots-v18'; out.mkdir(exist_ok=True)
    routes=[('student',suite.NEW_PASSWORD,['group_assignments']),('teacher',suite.PASSWORD,['teacher_groups','teacher_stats','review_work']),('admin',suite.PASSWORD,['admin_groups'])]
    result=[]
    with sync_playwright() as p:
        browser=p.chromium.launch(executable_path='/usr/bin/chromium',args=['--no-sandbox'])
        for width,height in [(1440,900),(390,844)]:
            for role,password,pages in routes:
                ctx=browser.new_context(viewport={'width':width,'height':height},device_scale_factor=1)
                page=ctx.new_page()
                page.goto(suite.BASE+'page=login')
                page.locator('input[name=email]').fill(f'{role}-{suite.RUN}@example.test')
                page.locator('input[name=password]').fill(password)
                page.locator('form.form button[type=submit]').click()
                page.wait_for_url('**page=dashboard')
                for route in pages:
                    response=page.goto(suite.BASE+'page='+route)
                    assert response.status==200,(route,response.status)
                    assert page.locator('main h1').count()==1
                    assert page.evaluate('document.documentElement.scrollWidth <= window.innerWidth+2'),(route,width,'overflow')
                    filename=f'{route}-{width}.png'
                    page.screenshot(path=str(out/filename),full_page=True)
                    result.append({'page':route,'width':width,'file':filename,'status':'PASS'})
                    print('PASS BROWSER:',route,width,flush=True)
                ctx.close()
        browser.close()
    (out/'manifest.json').write_text(json.dumps({'method':'Real Chromium HTTP navigation with JavaScript, temporary SQLite SQL adapter','checks':result},ensure_ascii=False,indent=2),encoding='utf-8')

def timing_sample():
    """Sequential local response timings, not a production load test."""
    import statistics
    student=suite.Browser()
    assert 'page=dashboard' in student.login(f'student-{suite.RUN}@example.test',suite.NEW_PASSWORD)
    results=[]
    for route in ('dashboard','tasks','portfolio','insights'):
        student.get(route)  # warm-up
        samples=[]
        for _ in range(15):
            start=time.perf_counter()
            student.get(route)
            samples.append((time.perf_counter()-start)*1000)
        sorted_ms=sorted(samples)
        result={'page':route,'requests':len(samples),'median_ms':round(statistics.median(samples),2),'max_ms':round(max(samples),2)}
        results.append(result)
        print('TIMING:',json.dumps(result),flush=True)
    (ROOT/'docs/timing-v18.json').write_text(json.dumps({'environment':'PHP built-in server, Unix socket SQLite adapter, small test data; sequential HTTP only, no concurrency or production load','results':results},ensure_ascii=False,indent=2),encoding='utf-8')


def main():
    with tempfile.TemporaryDirectory(prefix='timestudy-sql-') as tmp:
        tmp=Path(tmp); db=tmp/'test.sqlite'; initialize(db,ROOT)
        sock_path=tmp/'sql.sock'; bridge=socket_server(sock_path,db); Thread(target=bridge.serve_forever,daemon=True).start()
        for folder in ('app','public'): shutil.copytree(ROOT/folder,tmp/folder)
        core=tmp/'app/core.php'; source=core.read_text()
        start=source.index('function db(): PDO {'); end=source.index('function query(',start)
        # Only the isolated copy is altered. Production uses native PDO_MYSQL.
        core.write_text(source[:start]+'''function db(): PDO {
 static $pdo;
 if (!$pdo) {require_once '''+repr(str(Path(__file__).with_name('adapter.php')))+'''; $pdo=new LocalTestPDO('''+repr(str(sock_path))+''');}
 return $pdo;
}
'''+source[end:])
        with socket.socket() as sock: sock.bind(('127.0.0.1',0)); port=sock.getsockname()[1]
        suite.BASE=f'http://127.0.0.1:{port}/index.php?'
        def sql(statement,params=()):
            conn=connect(db)
            try:
                r=execute(conn,statement,list(params)); return r['rows'] if r['columns'] else {'changed':r['changed']}
            finally: conn.close()
        suite.sql=sql
        log=tmp/'php.log'
        with log.open('w') as output:
            server=subprocess.Popen(['php','-S',f'127.0.0.1:{port}','-t',str(tmp/'public')],stdout=output,stderr=output)
            try:
                for _ in range(100):
                    try:
                        with urlopen(suite.BASE+'page=home',timeout=1) as response: assert response.status==200
                        break
                    except OSError: time.sleep(.05)
                else: raise RuntimeError('PHP server not ready')
                suite.main()
                print('SQL INTEGRITY:',sql('PRAGMA integrity_check'))
                print('SQL FOREIGN KEY CHECK:',sql('PRAGMA foreign_key_check'))
                assert sql('PRAGMA integrity_check')==[{'integrity_check':'ok'}]
                assert sql('PRAGMA foreign_key_check')==[]
                if '--screenshots' in sys.argv: screenshots()
                if '--timing' in sys.argv: timing_sample()
                if '--browser-groups' in sys.argv: browser_groups()
            except Exception:
                print(log.read_text()[-12000:],file=sys.stderr); raise
            finally: server.terminate(); server.wait(timeout=10); bridge.shutdown(); bridge.server_close()
if __name__=='__main__': main()
