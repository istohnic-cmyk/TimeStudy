"""HTTP smoke-тест без SQL и без сторонних библиотек. Только локальный стенд."""
from urllib.request import build_opener, HTTPRedirectHandler, Request
from urllib.error import HTTPError
import sys

class NoRedirect(HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        return None

base = (sys.argv[1] if len(sys.argv)>1 else 'http://127.0.0.1:8080').rstrip('/')
opener = build_opener(NoRedirect())

def request(page, data=None):
    req = Request(f'{base}/index.php?page={page}', data=data)
    try:
        with opener.open(req, timeout=5) as res:
            return res.status, res.headers, res.read().decode('utf-8', errors='replace')
    except HTTPError as res:
        return res.code, res.headers, res.read().decode('utf-8', errors='replace')

for page in ['home','workload','faq','about','feedback','login','register']:
    code, headers, body = request(page)
    assert code == 200 and 'class="crumb"' in body and 'Малышев Владислав Владимирович' in body, (page, code)
    assert headers.get('X-Content-Type-Options') == 'nosniff'
    print('PASS: public', page)
for page in ['dashboard','recurring','smart_plan','steps','habits','weekly_review','notes','course_progress','deadlines','recommendations','inbox','admin_security','questions','teacher_stats','teacher_export','gradebook','gradebook_export','my_results','insights','cohort_insights','cohort_export','calendar_download','export','download']:
    code, headers, body = request(page)
    assert code == 303 and 'page=login' in headers.get('Location',''), (page, code)
    print('PASS: authentication required',page)
code, _, _ = request('login',b'action=login')
assert code == 403, code
print('PASS: missing CSRF rejected')
code, _, body = request('absent')
assert code == 404 and 'Страница не найдена' in body
print('PASS: unknown page 404')

code, _, _ = request('login',b'action=login&csrf%5B%5D=bad')
assert code == 403, code
print('PASS: array CSRF rejected')
code, _, _ = request('home&page%5B%5D=x')
assert code == 404, code
print('PASS: array page rejected')
code, headers, _ = request('home')
assert headers.get('Referrer-Policy')=='no-referrer' and 'camera=()' in headers.get('Permissions-Policy','')
print('PASS: privacy response headers')

code, _, body = request('workload&calculate=1&days=5&daily=180&fixed=300&required=700&reserve=15&session=25')
assert code == 200 and 'Дефицит: 190 мин' in body
print('PASS: workload shortage calculation')
code, _, body = request('workload&calculate=1&days%5B%5D=5')
assert code == 200 and 'Некорректный формат поля' in body
print('PASS: workload malformed input handled')
