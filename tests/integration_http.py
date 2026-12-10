"""Run against a fresh *local disposable* Compose database; uses real HTTP + SQL assertions.
Usage: python3 tests/integration_http.py. Never point at a production site.
"""
from datetime import datetime, timedelta, timezone
from http.cookiejar import CookieJar
from urllib.error import HTTPError
from urllib.parse import urlencode
from urllib.request import build_opener, HTTPRedirectHandler, HTTPCookieProcessor, Request
from pathlib import Path
from io import BytesIO
from zipfile import ZipFile
import json, re, subprocess, uuid, secrets, sys

ROOT=Path(__file__).resolve().parents[1]
BASE='http://127.0.0.1:8080/index.php?'
RUN=uuid.uuid4().hex[:12]
PASSWORD=secrets.token_hex(16)
NEW_PASSWORD=secrets.token_hex(16)
TODAY=datetime.now(timezone(timedelta(hours=3))).date()
DAY=(TODAY+timedelta(days=1)).isoformat()
WEEK=(TODAY+timedelta(days=7-TODAY.weekday())).isoformat()

class NoRedirect(HTTPRedirectHandler):
    def redirect_request(self,*args,**kwargs): return None

class Browser:
    def __init__(self): self.opener=build_opener(NoRedirect(),HTTPCookieProcessor(CookieJar()))
    def request(self,page,params=None,data=None,content_type=None):
        headers={} if content_type is None else {'Content-Type':content_type}
        req=Request(BASE+urlencode({'page':page,**(params or {})}),data=data,headers=headers)
        try: res=self.opener.open(req,timeout=20)
        except HTTPError as err: res=err
        with res: return res.code,res.headers,res.read()
    def get(self,page,params=None,code=200):
        status,headers,body=self.request(page,params)
        assert status==code,(page,status,body[:400])
        return body.decode('utf-8')
    def token(self,page):
        body=self.get(page)
        match=re.search(r'name="csrf" value="([0-9a-f]{64})"',body)
        assert match,('missing token',page)
        return match.group(1)
    def post(self,page,action,expected=303,**fields):
        token=self.token(page)
        data=urlencode({'csrf':token,'action':action,**fields},doseq=True).encode()
        status,headers,body=self.request(page,data=data)
        assert status==expected,(page,action,status,body[:400])
        return headers
    def login(self,email,password=PASSWORD):
        headers=self.post('login','login',email=email,password=password)
        return headers.get('Location','')
    def upload(self,name,payload):
        token=self.token('files'); boundary='ts'+uuid.uuid4().hex
        body=(f'--{boundary}\r\nContent-Disposition: form-data; name="csrf"\r\n\r\n{token}\r\n'
              f'--{boundary}\r\nContent-Disposition: form-data; name="action"\r\n\r\nupload\r\n'
              f'--{boundary}\r\nContent-Disposition: form-data; name="file"; filename="{name}"\r\nContent-Type: application/octet-stream\r\n\r\n').encode()+payload+f'\r\n--{boundary}--\r\n'.encode()
        return self.request('files',data=body,content_type='multipart/form-data; boundary='+boundary)

# SQL queries run only through local Compose and use bound parameters.
def sql(statement,params=()):
    code="require '/var/www/html/app/core.php'; $p=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR); $s=query($p[0],$p[1]); echo json_encode($s->columnCount()?$s->fetchAll():['changed'=>$s->rowCount()],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);"
    proc=subprocess.run(['docker','compose','exec','-T','web','php','-r',code],cwd=ROOT,input=json.dumps([statement,list(params)]),text=True,capture_output=True,check=True)
    return json.loads(proc.stdout)

def one(statement,params=()):
    items=sql(statement,params); assert len(items)==1,(statement,items); return items[0]

def check(condition,label):
    assert condition,label
    print('PASS:',label,flush=True)

public=['home','course','planning','matrix','pomodoro','smart','procrastination','review','workload','faq','about','feedback','login','register']
private=['dashboard','agenda','inbox','schedule','recurring','journal','practice','tasks','categories','goals','priorities','focus','learning','stats','period_report','files','profile','smart_plan','steps','habits','weekly_review','notes','course_progress','deadlines','recommendations','group_assignments','my_results','trainer','trainer_results','learning_route','assessment','insights','simulator','assigned_scenarios','portfolio']
admin_pages=['admin_home','admin_users','admin_lessons','admin_feedback','admin_audit','admin_security','admin_groups']
teacher_pages=['teacher','review_work','questions','teacher_stats','teacher_groups','gradebook','cohort_insights','teacher_scenarios']

def register(role):
    browser=Browser(); email=f'{role}-{RUN}@example.test'
    result=browser.post('register','register',name=f'Test {role}',email=email,password=PASSWORD)
    assert 'page=login' in result.get('Location','')
    row=one('SELECT u.id,u.password_hash,r.code FROM users u JOIN roles r ON r.id=u.role_id WHERE u.email=?',[email])
    check(row['code']=='student' and row['password_hash']!=PASSWORD,'register '+role+' as student; password hashed')
    if role in ['teacher','admin']:
        sql('UPDATE users SET role_id=(SELECT id FROM roles WHERE code=?) WHERE id=?',[role,row['id']])
    check('page=dashboard' in browser.login(email),'login '+role)
    return browser,email,int(row['id'])

def main():
    guest=Browser()
    for page in public:
        body=guest.get(page); check('Малышев Владислав Владимирович' in body and 'class="crumb"' in body,'public '+page)
    check(guest.request('dashboard')[0]==303,'guest denied dashboard')
    status,headers,_=guest.request('home')
    check(headers.get('X-Content-Type-Options')=='nosniff' and headers.get('X-Frame-Options')=='DENY','anti-sniff and frame headers')
    check(headers.get('Cache-Control')=='no-store' and headers.get('X-Robots-Tag')=='noindex, nofollow','no cache and no indexing headers')
    check("frame-ancestors 'none'" in headers.get('Content-Security-Policy',''),'CSP prohibits framing')
    try:
        guest.opener.open(Request(BASE+'page=home',method='PUT'),timeout=10)
        raise AssertionError('PUT accepted')
    except HTTPError as e:
        check(e.code==405 and 'GET' in e.headers.get('Allow',''),'unsupported HTTP method rejected')
    guest.get('home',{'page[]':'home'},code=404); check(True,'array page rejected')
    check(guest.request('login',data=b'action=login&csrf%5B%5D=bad')[0]==403,'array CSRF rejected')
    a,email,uid=register('student'); b,_,bid=register('other'); teacher,_,tid=register('teacher'); admin,_,aid=register('admin')
    for page in private: check('class="crumb"' in a.get(page),'student page '+page)
    a.get('schedule',{'week[]':'2026-12-14'},code=404); check(True,'array calendar week rejected')
    a.get('journal',{'edit[]':1},code=404); check(True,'array reflection ID rejected')
    a.get('export',{'kind':'invalid'},code=404); check(True,'unknown export kind rejected')
    a.get('export',{'format':'invalid'},code=404); check(True,'unknown export format rejected')
    a.get('export',{'format[]':'xlsx'},code=404); check(True,'array export format rejected')
    check('sidebar-menu' in a.get('dashboard'),'responsive disclosure present')
    for page in admin_pages:
        admin.get(page); a.get(page,code=403); check(True,'admin role boundary '+page)
    for page in teacher_pages:
        teacher.get(page); a.get(page,code=403); check(True,'teacher role boundary '+page)
    teacher.get('admin_users',code=403)
    check(True,'teacher denied admin users')
    admin.post('admin_groups','group_create',name='Группа А '+RUN,teacher_id=tid)
    gid=one('SELECT id FROM study_groups WHERE name=?',['Группа А '+RUN])['id']
    admin.post('admin_groups','group_enroll',group_id=gid,student_id=uid)
    admin.post('admin_groups','group_enroll',group_id=gid,student_id=bid)
    check(int(one('SELECT COUNT(*) AS n FROM group_members WHERE group_id=?',[gid])['n'])==2,'admin enrolls two students')
    a.post('group_assignments','group_enroll',expected=403,group_id=gid,student_id=uid)
    check(True,'student cannot change enrollment')
    lesson_id=one('SELECT id FROM lessons WHERE slug=?',['planning'])['id']
    teacher.post('teacher_groups','group_assign',group_id=gid,lesson_id=lesson_id,due_date=DAY,instructions='Составьте план учебной недели')
    check('Составьте план учебной недели' in a.get('group_assignments'),'student sees assigned lesson')
    teacher.post('teacher_groups','group_assign',group_id=gid,lesson_id=lesson_id,due_date=DAY,instructions='Уточненный план учебной недели')
    check(int(one('SELECT COUNT(*) AS n FROM group_assignments WHERE group_id=?',[gid])['n'])==1 and 'Уточненный план' in a.get('group_assignments'),'assignment update is unique')
    dup=Browser(); dup.post('register','register',name='Duplicate',email=email,password=PASSWORD)
    check(int(one('SELECT COUNT(*) AS n FROM users WHERE email=?',[email])['n'])==1,'duplicate email rejected')
    a.post('categories','category_add',name='Учеба')
    category=one('SELECT id FROM categories WHERE user_id=? AND name=?',[uid,'Учеба'])['id']
    a.post('goals','goal_add',title='Сдать проект',target_date=DAY)
    goal=one('SELECT id FROM goals WHERE user_id=?',[uid])['id']
    title='Практика <тест>'
    a.post('tasks','task_save',title=title,due_date=DAY,estimate=60,importance=1,urgency=1,category_id=category,goal_id=goal,id='')
    task=one('SELECT id,title,status,category_id,goal_id FROM tasks WHERE user_id=?',[uid])
    task_id=int(task['id']); check(task['title']==title and int(task['category_id'])==int(category) and int(task['goal_id'])==int(goal),'task with foreign keys persisted')
    check('Практика &lt;тест&gt;' in a.get('tasks'),'task text escaped')
    check('Практика &lt;тест&gt;' in a.get('agenda',{'day':DAY}),'agenda shows own task')
    check('Практика &lt;тест&gt;' not in b.get('agenda',{'day':DAY}),'agenda isolates other user')
    a.get('agenda',{'day':'2026-02-30'},code=404); check(True,'invalid agenda day rejected')
    a.get('tasks',{'edit[]':task_id},code=404); check(True,'array task ID rejected')
    b.get('tasks',{'edit':task_id},code=404); b.post('tasks','task_delete',id=task_id)
    check(one('SELECT title FROM tasks WHERE id=?',[task_id])['title']==title,'foreign task inaccessible and unchanged')
    a.post('categories','category_update',id=category,name='Учебные задачи')
    check(one('SELECT name FROM categories WHERE id=?',[category])['name']=='Учебные задачи','category rename persisted')
    b.post('categories','category_update',id=category,name='Forbidden')
    check(one('SELECT name FROM categories WHERE id=?',[category])['name']=='Учебные задачи','foreign category cannot change')
    a.post('goals','goal_update',id=goal,title='Подготовить проект',target_date=DAY)
    check(one('SELECT title FROM goals WHERE id=?',[goal])['title']=='Подготовить проект','goal edited')
    check('Практика &lt;тест&gt;' in a.get('tasks',{'q':'<тест>','category':category}),'combined task filters')
    check('Найдено задач: 0' in b.get('tasks',{'q':'<тест>','category':category}),'filters respect owner')
    check('Найдено задач: 0' in a.get('tasks',{'q':'%'}),'literal wildcard not broad match')
    a.post('steps','step_save',task_id=task_id,title='Первый шаг',minutes=30,id='')
    step=one('SELECT id FROM task_steps WHERE task_id=?',[task_id])['id']
    a.post('tasks','task_toggle',id=task_id)
    check(one('SELECT status FROM tasks WHERE id=?',[task_id])['status']=='open','incomplete step blocks completion')
    a.post('steps','step_toggle',id=step); a.post('tasks','task_toggle',id=task_id)
    check(one('SELECT status FROM tasks WHERE id=?',[task_id])['status']=='done','completed steps allow task completion')
    a.post('tasks','task_toggle',id=task_id)
    a.post('schedule','block_save',task_id=task_id,title='Занятие',day=DAY,start='09:00',end='10:00',kind='study',id='')
    a.post('schedule','block_save',task_id=task_id,title='Пересечение',day=DAY,start='09:30',end='10:30',kind='study',id='')
    a.post('schedule','block_save',task_id=task_id,title='Соседний интервал',day=DAY,start='10:00',end='11:00',kind='study',id='')
    check(int(one('SELECT COUNT(*) AS n FROM schedule_blocks WHERE user_id=?',[uid])['n'])==2,'overlap rejected, adjacent interval accepted')
    check('Соседний интервал' in a.get('agenda',{'day':DAY}),'agenda shows saved schedule')
    check('Соседний интервал' not in b.get('agenda',{'day':DAY}),'agenda schedule owner isolation')
    repeat={'title':'Повторяющийся семинар','first':DAY,'weeks':2,'start':'09:30','end':'10:30','kind':'class','days[]':[datetime.fromisoformat(DAY).isoweekday()]}
    # Post via schedule, a page with a CSRF token; the recurring preview itself uses GET.
    a.post('schedule','recurring_apply',**repeat)
    check(int(one('SELECT COUNT(*) AS n FROM schedule_blocks WHERE user_id=? AND title=?',[uid,repeat['title']])['n'])==0,'conflict rejects entire recurring series')
    repeat.update(start='12:00',end='13:00')
    a.post('schedule','recurring_apply',**repeat)
    check(int(one('SELECT COUNT(*) AS n FROM schedule_blocks WHERE user_id=? AND title=?',[uid,repeat['title']])['n'])==2,'two recurring intervals saved')
    a.post('schedule','recurring_apply',**repeat)
    check(int(one('SELECT COUNT(*) AS n FROM schedule_blocks WHERE user_id=? AND title=?',[uid,repeat['title']])['n'])==2,'duplicate recurring application rejected')
    a.post('journal','reflection_save',day=TODAY.isoformat(),planned_minutes=120,actual_minutes=90,distraction='Сообщения',next_step='Отключить уведомления')
    a.post('journal','reflection_save',day=TODAY.isoformat(),planned_minutes=120,actual_minutes=95,distraction='Сообщения',next_step='Отключить уведомления')
    check(int(one('SELECT actual_minutes FROM reflections WHERE user_id=? AND day=?',[uid,TODAY.isoformat()])['actual_minutes'])==95,'journal upsert')
    a.post('focus','focus_start',task_id=task_id,minutes=25)
    a.post('focus','focus_start',task_id=task_id,minutes=25)
    session=one('SELECT id FROM focus_sessions WHERE user_id=? AND state=?',[uid,'running'])['id']
    a.post('focus','focus_stop',id=session)
    check(one('SELECT state FROM focus_sessions WHERE id=?',[session])['state']=='finished','focus single active and stop')
    lesson=one('SELECT id FROM lessons WHERE slug=?',['planning'])['id']
    question=one('SELECT id,correct FROM quiz_questions WHERE lesson_id=? ORDER BY id LIMIT 1',[lesson])
    a.post('planning','lesson_done',id=lesson)
    a.post('learning','quiz',question_id=question['id'],answer=question['correct'])
    check(int(one('SELECT is_correct FROM quiz_attempts WHERE user_id=? AND question_id=?',[uid,question['id']])['is_correct'])==1,'quiz answer recorded')
    a.post('practice','submission_save',lesson_id=lesson,answer='Учебный план на неделю')
    submission=one('SELECT id FROM submissions WHERE user_id=? AND lesson_id=?',[uid,lesson])['id']
    a.post('practice','submission_review',expected=403,id=submission,state='accepted',score=10,review='Forbidden')
    teacher.post('review_work','submission_review',id=submission,state='accepted',score=8,review='Принято')
    review=one('SELECT state,reviewer_id FROM submissions WHERE id=?',[submission])
    check(review['state']=='accepted' and int(review['reviewer_id'])==tid,'teacher reviews, student forbidden')
    def lesson_metrics(html):
        section=re.search(r'data-lesson="'+str(lesson)+r'">(.*?)</article>',html,re.S).group(1)
        return dict(re.findall(r'data-metric="([a-z]+)">([^<]+)</dd>',section))
    stats=teacher.get('teacher_stats')
    metrics=lesson_metrics(stats)
    check(metrics['read']=='1 / 2','teacher summary counts only student accounts')
    check(metrics['accuracy']=='100%' and metrics['accepted']=='1' and metrics['average']=='8 / 10','teacher summary correct aggregate metrics')
    check(email not in stats and 'Учебный план на неделю' not in stats and 'Практика &lt;тест&gt;' not in stats,'teacher aggregate omits private contents and identity')
    wrong=next(x for x in 'abc' if x!=question['correct'].lower()).upper() if question['correct'].isupper() else next(x for x in 'abc' if x!=question['correct'])
    a.post('learning','quiz',question_id=question['id'],answer=wrong)
    metrics2=lesson_metrics(teacher.get('teacher_stats'))
    check(metrics2['answered']==metrics['answered'] and metrics2['accuracy']=='0%','teacher summary uses latest answer without double counting')
    a.post('learning','quiz',question_id=question['id'],answer=question['correct'])
    check(lesson_metrics(admin.get('teacher_stats'))==metrics,'admin can read same aggregate')
    check(guest.request('teacher_export')[0]==303 and a.request('teacher_export')[0]==403,'teacher export access restricted')
    status,headers,payload=teacher.request('teacher_export')
    check(status==200 and 'course-summary.xlsx' in headers.get('Content-Disposition',''),'teacher export HTTP response')
    with ZipFile(BytesIO(payload)) as z:
        sheet=z.read('xl/worksheets/sheet1.xml').decode()
        check('Охват ответов' in sheet and 'Средний балл' in sheet and email not in sheet,'teacher export contains aggregate only')
    a.post('notes','note_save',id='',lesson_id=lesson,title='Конспект',body='Планировать с фиксированных занятий')
    check('Конспект' in a.get('notes'),'note persisted')
    a.post('habits','habit_save',title='Читать 20 минут',**{'days[]':[TODAY.isoweekday()]},start_date=TODAY.isoformat())
    habit=one('SELECT id FROM habits WHERE user_id=?',[uid])['id']
    a.post('habits','habit_check',id=habit,day=TODAY.isoformat())
    check(int(one('SELECT COUNT(*) AS n FROM habit_checks WHERE habit_id=?',[habit])['n'])==1,'habit check persisted')
    # Move one student to another teacher: the old teacher loses access immediately.
    sql("INSERT INTO users(role_id,name,email,password_hash) SELECT id,?,?,? FROM roles WHERE code='teacher'",['Second teacher','second-'+RUN+'@example.test','not-a-login-hash'])
    tid2=one('SELECT id FROM users WHERE email=?',['second-'+RUN+'@example.test'])['id']
    admin.post('admin_groups','group_create',name='Группа Б '+RUN,teacher_id=tid2)
    gid2=one('SELECT id FROM study_groups WHERE name=?',['Группа Б '+RUN])['id']
    admin.post('admin_groups','group_enroll',group_id=gid2,student_id=bid)
    check('Уточненный план' not in b.get('group_assignments'),'transfer removes previous group assignments')
    check(lesson_metrics(teacher.get('teacher_stats'))['read']=='1 / 1','teacher analytics scoped to own group')
    check(teacher.request('teacher_stats',{'group_id':gid2})[0]==404,'foreign group analytics rejected')
    check(teacher.request('teacher_export',{'group_id':gid2})[0]==404,'foreign group export rejected')
    teacher.post('teacher_groups','group_assign',group_id=gid2,lesson_id=lesson_id,due_date=DAY,instructions='Запрещено')
    check(int(one('SELECT COUNT(*) AS n FROM group_assignments WHERE group_id=?',[gid2])['n'])==0,'foreign assignment rejected')
    b.post('practice','submission_save',lesson_id=lesson_id,answer='Чужая работа')
    foreign=one('SELECT id FROM submissions WHERE user_id=? AND lesson_id=?',[bid,lesson_id])['id']
    check('Чужая работа' not in teacher.get('review_work'),'foreign submission hidden')
    teacher.post('review_work','submission_review',id=foreign,state='accepted',score=8,review='Запрещено')
    check(one('SELECT state FROM submissions WHERE id=?',[foreign])['state']=='pending','foreign submission update rejected')
    admin.post('admin_users','role_change',id=tid,role='student')
    check(one('SELECT r.code FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=?',[tid])['code']=='teacher','cannot demote assigned teacher')
    check('Принято' in a.get('group_assignments'),'assigned work reflects accepted submission')
    check('Test student' in teacher.get('gradebook',{'group_id':gid}) and 'Балл: 8' in teacher.get('gradebook',{'group_id':gid}),'gradebook displays accepted score')
    check(teacher.request('gradebook',{'group_id':gid2})[0]==404,'foreign gradebook denied')
    check(teacher.request('gradebook_export',{'group_id':gid2})[0]==404,'foreign gradebook export denied')
    check(a.request('gradebook')[0]==403 and a.request('gradebook_export')[0]==403,'student cannot read group gradebook')
    status,headers,payload=teacher.request('gradebook_export',{'group_id':gid})
    check(status==200 and 'gradebook.xlsx' in headers.get('Content-Disposition',''),'gradebook export response')
    with ZipFile(BytesIO(payload)) as z:
        sheet=z.read('xl/worksheets/sheet1.xml').decode()
        check('Test student' in sheet and 'Принято' in sheet and email not in sheet,'gradebook XLSX contains scoped scores without email')
    check('Работа принята' in a.get('my_results') and 'Работа отправлена' in a.get('my_results'),'student sees current result and review history')
    check('Работа принята' not in b.get('my_results'),'review history isolated by owner')
    check([r['event_kind'] for r in sql('SELECT event_kind FROM submission_events WHERE submission_id=? ORDER BY id',[submission])]==['submitted','accepted'],'submission and acceptance events persisted')

    check(lesson_metrics(teacher.get('teacher_stats',{'group_id':gid}))['read']=='1 / 1','selected group analytics')
    admin.post('admin_groups','group_remove',group_id=gid2,student_id=bid)
    check(int(one('SELECT COUNT(*) AS n FROM group_members WHERE student_id=?',[bid])['n'])==0,'admin can remove enrollment')
    a.post('weekly_review','weekly_review_save',week=TODAY.isoformat(),planning=4,priorities=4,focus=3,recovery=5,reflection='Подготовить отчет',next_goal='Завершить задания')
    check(int(one('SELECT COUNT(*) AS n FROM weekly_reviews WHERE user_id=?',[uid])['n'])==1,'weekly review persisted')
    a.post('feedback','feedback',email=email,message='Тестовое обращение '+RUN)
    fid=one('SELECT id FROM feedback WHERE user_id=?',[uid])['id']
    admin.post('admin_feedback','feedback_reply',id=fid,response='Ответ тестового администратора')
    check('Ответ тестового администратора' in a.get('profile'),'feedback reply visible to owner')
    inbox=a.get('inbox')
    check('Практика &lt;тест&gt;' in inbox and 'Практическая работа принята' in inbox and 'Ответ тестового администратора' in inbox,'inbox combines deadlines, reviews and replies')
    check('Ответ тестового администратора' not in b.get('inbox'),'inbox owner isolation')
    task_fingerprint=re.search(r'name="fingerprint" value="([a-f0-9]{64})"',inbox).group(1)
    b.post('inbox','inbox_read',fingerprint=task_fingerprint)
    check(int(one('SELECT COUNT(*) AS n FROM notification_reads WHERE user_id=?',[bid])['n'])==0,'cannot mark another user notification')
    a.post('inbox','inbox_read',fingerprint=task_fingerprint)
    check(int(one('SELECT COUNT(*) AS n FROM notification_reads WHERE user_id=?',[uid])['n'])==1,'single notification read persisted')
    a.post('inbox','inbox_read',fingerprint='all')
    check('Непрочитанные: 0' in a.get('inbox',{'filter':'unread'}),'mark all and unread filter')
    check(int(one('SELECT COUNT(*) AS n FROM notification_reads WHERE user_id=?',[uid])['n'])==4,'four independent source records')
    a.post('tasks','task_save',id=task_id,title=title,due_date=TODAY.isoformat(),estimate=60,importance=1,urgency=1,category_id=category,goal_id=goal)
    check('Срок задачи сегодня' in a.get('inbox',{'filter':'unread'}),'changed deadline generates new unread event')
    a.post('tasks','task_save',id=task_id,title=title,due_date=DAY,estimate=60,importance=1,urgency=1,category_id=category,goal_id=goal)
    a.post('inbox','inbox_read',fingerprint='all')
    check('Непрочитанные: 0' in a.get('inbox'),'mark all remains idempotent')
    a.get('inbox',{'filter[]':'unread'},code=404); check(True,'malformed inbox filter rejected')

    check(a.upload('notes.txt',b'Local test document\n')[0]==303,'file upload response')
    attachment=one('SELECT id,size_bytes FROM attachments WHERE user_id=?',[uid])
    status,_,payload=a.request('download',{'id':attachment['id']})
    check(status==200 and payload==b'Local test document\n','file stored and downloaded byte-for-byte')
    b.get('download',{'id':attachment['id']},code=404); check(True,'foreign attachment denied')
    a.get('download',{'id[]':attachment['id']},code=404); check(True,'array attachment ID rejected')
    a.get('period_report',{'from[]':DAY},code=404); check(True,'array report date rejected')
    a.upload('bad.php',b'<?php echo "bad"; ?>')
    check(int(one('SELECT COUNT(*) AS n FROM attachments WHERE user_id=?',[uid])['n'])==1,'PHP upload rejected')
    for fmt,member in [('docx','word/document.xml'),('xlsx','xl/worksheets/sheet1.xml')]:
        status,_,payload=a.request('export',{'format':fmt}); assert status==200
        with ZipFile(BytesIO(payload)) as z: check(member in z.namelist(),'valid '+fmt+' export package')
    status,_,payload=a.request('calendar_download',{'week':DAY})
    check(status==200 and b'BEGIN:VEVENT' in payload and b'END:VCALENDAR' in payload,'calendar export')
    check('Основание:' in a.get('recommendations'),'recommendations based on stored indicators')
    lesson2=one('SELECT id FROM lessons WHERE id<>? AND published=1 ORDER BY id LIMIT 1',[lesson])['id']
    a.post('practice','submission_save',lesson_id=lesson2,answer='Первая версия задания')
    sub2=one('SELECT id FROM submissions WHERE user_id=? AND lesson_id=?',[uid,lesson2])['id']
    teacher.post('review_work','submission_review',id=sub2,state='revision',score=4,review='Уточнить оценку времени')
    a.post('practice','submission_save',lesson_id=lesson2,answer='Уточненная версия задания')
    teacher.post('review_work','submission_review',id=sub2,state='accepted',score=9,review='Исправления приняты')
    teacher.post('review_work','submission_review',id=sub2,state='accepted',score=10,review='Запрещенная повторная оценка')
    events=sql('SELECT event_kind,score,feedback FROM submission_events WHERE submission_id=? ORDER BY id',[sub2])
    check([e['event_kind'] for e in events]==['submitted','revision','resubmitted','accepted'],'revision and resubmission history retained; duplicate rejected')
    check(int(events[1]['score'])==4 and int(events[3]['score'])==9,'historic grades retained independently of current grade')
    check('Уточнить оценку времени' in a.get('my_results') and 'Исправления приняты' in a.get('my_results'),'historical feedback visible to owner')
    check('Уточнить оценку времени' not in b.get('my_results'),'historical feedback not visible to other student')
    check(guest.request('trainer')[0]==303,'guest denied trainer')
    a.post('trainer','trainer_submit',case_id=1,case_version=1,choice=0)
    a.post('trainer','trainer_submit',case_id=1,case_version=1,choice=1)
    a.post('trainer','trainer_submit',case_id=2,case_version=1,choice=0)
    attempts=sql('SELECT case_id,choice,is_correct FROM trainer_attempts WHERE user_id=? ORDER BY id',[uid])
    check([int(x['is_correct']) for x in attempts]==[0,1,1],'trainer stores server-scored attempts')
    check('Последний ответ верный' in a.get('trainer'),'trainer displays latest feedback')
    check('Первый шаг — получено' in a.get('trainer_results'),'achievement based on actual attempts')
    check('Первый шаг — пока не получено' in b.get('trainer_results'),'trainer history isolated by user')
    a.post('trainer','trainer_submit',case_id=999,case_version=1,choice=0)
    a.post('trainer','trainer_submit',case_id=1,case_version=2,choice=0)
    a.post('trainer','trainer_submit',case_id=1,case_version=1,choice=5)
    check(int(one('SELECT COUNT(*) AS n FROM trainer_attempts WHERE user_id=?',[uid])['n'])==3,'invalid case, version and choice rejected')
    check(int(one('SELECT COUNT(*) AS n FROM trainer_attempts WHERE user_id=?',[bid])['n'])==0,'no foreign attempt inserted')
    check(guest.request('assessment')[0]==303,'guest denied assessment')
    check('Еще не разобрано ситуаций' in a.get('learning_route'),'route shows incomplete coverage')
    answers={f'answers[{i}]':c for i,c in enumerate([0,1,2,0,1,2,0,1],1)}
    wrong={**answers,'answers[1]':1,'answers[2]':0}
    a.post('assessment','assessment_submit',assessment_version=1,**wrong)
    check(int(one('SELECT score FROM assessment_attempts WHERE user_id=?',[uid])['score'])==6,'assessment scored server side')
    check('Ошибки итоговой проверки: 2' in a.get('learning_route'),'route uses assessment errors')
    a.post('assessment','assessment_submit',assessment_version=1,**answers)
    check([int(r['score']) for r in sql('SELECT score FROM assessment_attempts WHERE user_id=? ORDER BY id',[uid])]==[6,8],'assessment history preserved')
    check('Последний результат: 8 из 8' in a.get('assessment'),'latest score displayed')
    check('Вы еще не проходили итоговую проверку' in b.get('assessment'),'assessment owner isolation')
    a.post('assessment','assessment_submit',assessment_version=2,**answers)
    a.post('assessment','assessment_submit',assessment_version=1,**{'answers[1]':0})
    a.post('assessment','assessment_submit',assessment_version=1,**{**answers,'answers[1]':9})
    a.post('assessment','assessment_submit',assessment_version=1,**{**answers,'answers[9]':0})
    check(int(one('SELECT COUNT(*) AS n FROM assessment_attempts WHERE user_id=?',[uid])['n'])==2,'invalid assessment submissions rejected')
    check(int(one('SELECT COUNT(*) AS n FROM assessment_attempts WHERE user_id=?',[bid])['n'])==0,'no foreign assessment records')
    period={'from':TODAY.isoformat(),'to':TODAY.isoformat()}
    personal=a.get('insights',period)
    check('95 мин' in personal and '120 мин' in personal and 'Отклонение: -25 мин' in personal,'paired diary values and deviation')
    check('Первый балл: 6; последний: 8; изменение: 2.' in personal,'assessment trend in selected period')
    check('Нет записей дневника' in b.get('insights',period) and 'Нет попыток за период' in b.get('insights',period),'personal insights isolated')
    check('Нет записей дневника' in a.get('insights',{'from':DAY,'to':DAY}),'unrecorded day is not an observation')
    a.get('insights',{'from[]':DAY},code=404); check(True,'malformed insight period rejected')
    a.get('insights',{'from':'2020-01-01','to':DAY},code=404); check(True,'overlong insight period rejected')
    for fmt,member in [('xlsx','xl/worksheets/sheet1.xml'),('docx','word/document.xml')]:
        status,_,payload=a.request('export',{'kind':'insights','format':fmt,**period})
        with ZipFile(BytesIO(payload)) as z:
            xml=z.read(member).decode()
            check(status==200 and 'Средняя абсолютная ошибка' in xml and '95' in xml and 'Попытка 2' in xml,'personal insights '+fmt+' export')
    group=teacher.get('cohort_insights',{'group_id':gid})
    check('Среднее парное изменение, балл</dt><dd>2</dd>' in group,'group paired mean uses repeat participants')
    check(email not in group and 'Отключить уведомления' not in group,'group insights omit identities and diary')
    teacher.get('cohort_insights',{'group_id':gid2},code=404); check(True,'foreign group insight denied')
    check(guest.request('cohort_export')[0]==303 and a.request('cohort_export')[0]==403,'cohort export role protected')
    status,_,payload=teacher.request('cohort_export',{'group_id':gid})
    with ZipFile(BytesIO(payload)) as z:
        xml=z.read('xl/worksheets/sheet1.xml').decode()
        check(status==200 and 'Среднее парное изменение' in xml and email not in xml,'cohort aggregate xlsx')
    check(guest.request('simulator')[0]==303,'guest denied simulator')
    ranks={f'ranks[{i}]':v for i,v in enumerate([1,2,3,0,0],1)}
    a.post('simulator','simulator_submit',simulator_version=1,case_id=1,**ranks)
    record=one('SELECT score,used_minutes,order_json FROM simulator_attempts WHERE user_id=?',[uid])
    check(int(record['score'])==18 and int(record['used_minutes'])==95 and json.loads(record['order_json'])==[1,2,3],'simulator server calculates score and reserve')
    check('Ваш результат: 18 из' in a.get('simulator'),'simulator shows result and reference')
    check('Пока нет попыток' in b.get('simulator'),'simulator owner isolation')
    check('Пока нет попыток' in a.get('simulator',{'case_id':2}),'simulator scenario isolation')
    a.post('simulator','simulator_submit',simulator_version=1,case_id=1,**{**ranks,'ranks[2]':1})
    a.post('simulator','simulator_submit',simulator_version=2,case_id=1,**ranks)
    a.post('simulator','simulator_submit',simulator_version=1,case_id=1,**{'ranks[1]':1})
    check(int(one('SELECT COUNT(*) AS n FROM simulator_attempts WHERE user_id=?',[uid])['n'])==1,'invalid simulator forms do not save')
    a.post('simulator','simulator_submit',simulator_version=1,case_id=1,**{f'ranks[{i}]':0 for i in range(1,6)})
    check([int(x['score']) for x in sql('SELECT score FROM simulator_attempts WHERE user_id=? ORDER BY id',[uid])]==[18,0],'simulator history includes deferred plan')
    check('Лучший: 18' in a.get('simulator'),'simulator history best score')
    a.post('simulator','simulator_submit',simulator_version=1,case_id=1,**ranks)
    a.get('simulator',{'case_id[]':1},code=404); check(True,'malformed simulator scenario rejected')
    fields={'title':'Подготовка к экзамену '+RUN,'context':'Учебная ситуация: ограниченное время.','budget':100,'reserve':15,'due_date':DAY,'tasks[1][name]':'Обязательное задание','tasks[1][duration]':30,'tasks[1][deadline]':45,'tasks[1][points]':6,'tasks[2][name]':'Повторение темы','tasks[2][duration]':40,'tasks[2][deadline]':85,'tasks[2][points]':4}
    teacher.post('teacher_scenarios','custom_create',group_id=gid,**fields)
    sc=one('SELECT id,optimum_score FROM custom_scenarios WHERE group_id=?',[gid]); sid=int(sc['id'])
    check(int(sc['optimum_score'])==10,'custom scenario optimum persisted')
    check(fields['title'] in a.get('assigned_scenarios'),'assigned custom scenario visible to group member')
    check(fields['title'] not in b.get('assigned_scenarios'),'custom scenario hidden from unrelated student')
    b.get('assigned_scenarios',{'scenario_id':sid},code=404); check(True,'custom scenario direct ID restricted')
    teacher.post('teacher_scenarios','custom_create',group_id=gid2,**fields)
    check(int(one('SELECT COUNT(*) AS n FROM custom_scenarios WHERE group_id=?',[gid2])['n'])==0,'custom creation denied for foreign group')
    a.post('assigned_scenarios','custom_create',expected=403,group_id=gid,**fields)
    teacher.post('teacher_scenarios','custom_create',group_id=gid,**{**fields,'reserve':100})
    check(int(one('SELECT COUNT(*) AS n FROM custom_scenarios WHERE group_id=?',[gid])['n'])==1,'invalid custom budget rejected')
    a.post('assigned_scenarios','custom_submit',scenario_id=sid,**{'ranks[1]':2,'ranks[2]':1})
    a.post('assigned_scenarios','custom_submit',scenario_id=sid,**{'ranks[1]':1,'ranks[2]':2})
    check([int(r['score']) for r in sql('SELECT score FROM custom_scenario_attempts WHERE user_id=? AND scenario_id=? ORDER BY id',[uid,sid])]==[4,10],'custom scoring and history saved')
    check('Последний балл: 10 из 10' in a.get('assigned_scenarios'),'custom feedback rendered')
    check('4 / 10 / 10' in teacher.get('teacher_scenarios'),'teacher sees first latest best scores')
    b.post('assigned_scenarios','custom_submit',scenario_id=sid,**{'ranks[1]':1,'ranks[2]':2})
    a.post('assigned_scenarios','custom_submit',scenario_id=sid,**{'ranks[1]':1,'ranks[2]':1})
    check(int(one('SELECT COUNT(*) AS n FROM custom_scenario_attempts WHERE scenario_id=?',[sid])['n'])==2,'foreign and duplicate ranks do not insert attempts')
    portfolio=a.get('portfolio')
    check('Портфолио учебных достижений' in portfolio and '8 / 8' in portfolio and fields['title'] in portfolio,'portfolio combines stored course results')
    check('18 / 21' in portfolio and '4 / 10' in portfolio and '10 / 10' in portfolio,'portfolio first latest and best distinct scores')
    check(fields['title'] not in b.get('portfolio') and '8 / 8' not in b.get('portfolio'),'portfolio owner and group isolation')
    check(guest.request('portfolio')[0]==303 and teacher.request('portfolio')[0]==403 and admin.request('portfolio')[0]==403,'portfolio role restriction')
    check(teacher.request('export',{'kind':'portfolio'})[0]==403 and guest.request('export',{'kind':'portfolio'})[0]==303,'portfolio export role restriction')
    for fmt,member in [('xlsx','xl/worksheets/sheet1.xml'),('docx','word/document.xml')]:
        status,headers,payload=a.request('export',{'kind':'portfolio','format':fmt,'user_id':bid})
        with ZipFile(BytesIO(payload)) as z:
            xml=z.read(member).decode()
            check(status==200 and 'portfolio.'+fmt in headers['Content-Disposition'] and fields['title'] in xml and '8 / 8' in xml and email not in xml,'portfolio '+fmt+' owner export')
        status,_,payload=b.request('export',{'kind':'portfolio','format':fmt,'user_id':uid})
        with ZipFile(BytesIO(payload)) as z:
            xml=z.read(member).decode()
            check(status==200 and fields['title'] not in xml and '8 / 8' not in xml,'portfolio '+fmt+' cross-user parameter ignored')
    a.post('assigned_scenarios','custom_lifecycle',expected=403,scenario_id=sid,mode='archive')
    check(one('SELECT archived_at FROM custom_scenarios WHERE id=?',[sid])['archived_at'] is None,'student cannot archive')
    teacher.post('teacher_scenarios','custom_lifecycle',scenario_id=sid,mode='archive')
    stamp=one('SELECT archived_at FROM custom_scenarios WHERE id=?',[sid])['archived_at']
    check(stamp is not None,'teacher archives own scenario')
    archived=a.get('assigned_scenarios',{'scenario_id':sid})
    check('Сценарий архивирован' in archived and 'Последний балл: 10 из 10' in archived and 'value="custom_submit"' not in archived,'archive read-only with previous results')
    a.post('dashboard','custom_submit',scenario_id=sid,**{'ranks[1]':1,'ranks[2]':2})
    check(int(one('SELECT COUNT(*) AS n FROM custom_scenario_attempts WHERE scenario_id=?',[sid])['n'])==2,'archived scenario rejects new attempt on server')
    teacher.post('teacher_scenarios','custom_lifecycle',scenario_id=sid,mode='archive')
    check(one('SELECT archived_at FROM custom_scenarios WHERE id=?',[sid])['archived_at']==stamp and int(one("SELECT COUNT(*) AS n FROM audit_log WHERE action='custom_scenario_archive' AND detail=?",[str(sid)])['n'])==1,'archive idempotent and audited once')
    check(fields['title'] in a.get('portfolio'),'archived scenario retained in portfolio')
    check('4 / 10 / 10' in teacher.get('teacher_scenarios'),'archive retains aggregate results')
    admin.post('teacher_scenarios','custom_lifecycle',scenario_id=sid,mode='reopen')
    check(one('SELECT archived_at FROM custom_scenarios WHERE id=?',[sid])['archived_at'] is None,'admin reopens archived scenario')
    check('value="custom_submit"' in a.get('assigned_scenarios',{'scenario_id':sid}),'reopened scenario accepts forms')
    a.post('assigned_scenarios','custom_submit',scenario_id=sid,**{'ranks[1]':1,'ranks[2]':2})
    check(int(one('SELECT COUNT(*) AS n FROM custom_scenario_attempts WHERE scenario_id=?',[sid])['n'])==3,'reopened scenario accepts attempt')
    admin.post('admin_groups','group_enroll',group_id=gid2,student_id=uid)
    a.get('assigned_scenarios',{'scenario_id':sid},code=404)
    check('4 / 10 / 10' not in teacher.get('teacher_scenarios'),'transfer removes custom scenario access and teacher scores')
    check(fields['title'] not in a.get('portfolio'),'portfolio hides former group assignments')
    admin.post('admin_groups','group_enroll',group_id=gid,student_id=uid)
    check('4 / 10 / 10' in teacher.get('teacher_scenarios'),'reenrollment restores preserved results')
    old_session=Browser(); check('page=dashboard' in old_session.login(email),'second session')
    a.post('profile','password_change',old_password=PASSWORD,new_password=NEW_PASSWORD,repeat_password=NEW_PASSWORD)
    check(old_session.request('dashboard')[0]==303,'other session revoked after password change')
    a.get('dashboard'); check(True,'current session remains active')
    check('page=login' in Browser().login(email,PASSWORD),'old password denied')
    check('page=dashboard' in Browser().login(email,NEW_PASSWORD),'new password accepted')
    a.post('dashboard','logout'); check(a.request('dashboard')[0]==303,'logout invalidates session')

if __name__=='__main__':
    if len(sys.argv)!=1: raise SystemExit('Only the fixed local Compose endpoint is supported.')
    main()
