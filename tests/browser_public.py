"""Public-page Chromium rendering check using actual PHP HTTP responses.
The browser is fed fetched HTML/CSS because direct loopback navigation can be blocked by the test environment. This is not an end-to-end browser navigation test.
"""
from pathlib import Path
from playwright.sync_api import sync_playwright
from urllib.request import urlopen
from urllib.parse import urlencode
import json, os
root=Path(__file__).resolve().parents[1]
out=root/'docs/screenshots-v5'; out.mkdir(exist_ok=True)
base='http://127.0.0.1:8095/'
css=urlopen(base+'assets/style.css').read().decode()
results=[]
def get_html(route,**params):
    with urlopen(base+'index.php?'+urlencode({'page':route,**params})) as res:
        assert res.status==200
        html=res.read().decode()
    return html.replace('<link rel="stylesheet" href="assets/style.css">','<style>'+css+'</style>').replace('<script src="assets/app.js" defer></script>','')
with sync_playwright() as p:
    browser=p.chromium.launch(executable_path=os.environ.get('CHROMIUM','/usr/bin/chromium'),args=['--no-sandbox'])
    for width,height in [(1440,900),(768,1024),(390,844)]:
        page=browser.new_page(viewport={'width':width,'height':height},device_scale_factor=1)
        for route in ['home','workload','faq','about','feedback','login','register']:
            page.set_content(get_html(route))
            assert page.locator('main h1').count()==1
            assert page.evaluate('document.documentElement.scrollWidth <= window.innerWidth + 2'),(route,width)
            if route in ['home','workload']:
                page.screenshot(path=str(out/f'{route}-{width}.png'),full_page=True)
            results.append({'page':route,'width':width,'status':'PASS'})
            print(f'PASS: Chromium rendering {route} {width}')
        page.set_content(get_html('workload',calculate=1,days=5,daily=180,fixed=300,required=700,reserve=15,session=25))
        assert page.get_by_text('Дефицит: 190 мин',exact=False).count()==1
        assert page.evaluate('document.documentElement.scrollWidth <= window.innerWidth + 2')
        page.screenshot(path=str(out/f'workload-shortage-{width}.png'),full_page=True)
        results.append({'page':'workload-calculated-response','width':width,'status':'PASS'})
        print(f'PASS: Chromium rendering calculated response {width}')
        page.close()
    browser.close()
(out/'manifest.json').write_text(json.dumps({'method':'HTTP response HTML/CSS rendering without browser navigation or JS','checks':results},ensure_ascii=False,indent=2),encoding='utf-8')
print('TOTAL:',len(results))
