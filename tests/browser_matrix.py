"""Visual acceptance against a fresh local SQL stack, never against production.
Requires Playwright (test dependency only). Outputs actual screenshots and a JSON manifest.
"""
from pathlib import Path
import json, sys
from urllib.parse import urlencode
from playwright.sync_api import sync_playwright
from integration_http import BASE, PASSWORD, register, public, private, admin_pages, teacher_pages

if len(sys.argv)!=2 or sys.argv[1] not in ['chromium','firefox','webkit','msedge']:
    raise SystemExit('Usage: python3 tests/browser_matrix.py chromium|firefox|webkit|msedge')
engine=sys.argv[1]
out=Path('test-artifacts')/engine
out.mkdir(parents=True,exist_ok=True)
# register() checks the SQL record and sets roles only in local disposable database.
_,student,_=register('student')
_,teacher,_=register('teacher')
_,admin,_=register('admin')
roles=[('guest',None,public),('student',student,private),('teacher',teacher,teacher_pages),('admin',admin,admin_pages)]
checks=[]
with sync_playwright() as p:
    browser=(p.chromium.launch(channel='msedge') if engine=='msedge' else getattr(p,engine).launch())
    for width,height in [(1440,900),(768,1024),(390,844)]:
        for role,email,routes in roles:
            context=browser.new_context(viewport={'width':width,'height':height},device_scale_factor=1)
            page=context.new_page()
            if email:
                page.goto(BASE+urlencode({'page':'login'}))
                page.locator('input[name=email]').fill(email)
                page.locator('input[name=password]').fill(PASSWORD)
                page.locator('form.form button[type=submit]').click()
                page.wait_for_url('**page=dashboard')
            for route in routes:
                result={'role':role,'page':route,'width':width,'height':height}
                try:
                    response=page.goto(BASE+urlencode({'page':route}),wait_until='networkidle')
                    assert response and response.status==200, f'HTTP {response.status if response else "?"}'
                    assert page.locator('main h1').count()==1, 'missing heading'
                    assert page.locator('.crumb').count()==1, 'missing breadcrumb'
                    assert page.locator('footer').inner_text().find('Малышев Владислав Владимирович')>=0, 'missing author'
                    assert page.evaluate('document.documentElement.scrollWidth <= window.innerWidth + 2'), 'horizontal page overflow'
                    name=f'{role}-{route}-{width}.png'
                    page.screenshot(path=str(out/name),full_page=True)
                    result.update(status='PASS',screenshot=name)
                except Exception as exc:
                    result.update(status='FAIL',message=str(exc))
                checks.append(result)
                print(result['status'],engine,role,route,width,flush=True)
            context.close()
    browser.close()
(out/'manifest.json').write_text(json.dumps(checks,ensure_ascii=False,indent=2),encoding='utf-8')
assert all(x['status']=='PASS' for x in checks),'One or more visual checks failed; see manifest.json.'
