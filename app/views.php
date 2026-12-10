<?php
function field(string $name,string $label,string $type='text',mixed $val='',string $attrs=''): void { ?>
 <label><?=h($label)?>
  <input name="<?=h($name)?>" type="<?=h($type)?>" value="<?=h($val)?>" required <?=$attrs?>>
 </label>
 <?php }
function start_form(string $action,bool $file=false): void { ?>
 <form method="post" class="form" <?=$file?'enctype="multipart/form-data"':''?>>
 <?=token()?>
 <input type="hidden" name="action" value="<?=h($action)?>">
 <?php }
function end_form(string $label): void { ?>
 <button type="submit"><?=h($label)?></button>
 </form>
 <?php }
function select_field(string $name,string $label,array $choices,mixed $selected=''): void { ?>
 <label><?=h($label)?>
  <select name="<?=h($name)?>">
   <?php foreach($choices as $id=>$title): ?>
    <option value="<?=h($id)?>" <?=((string)$id===(string)$selected)?'selected':''?>><?=h($title)?></option>
   <?php endforeach; ?>
  </select>
 </label>
 <?php }
function choices(string $table,int $uid): array {
 if (!in_array($table,['tasks','categories','goals'],true)) throw new LogicException('Unknown table');
 $col=$table==='categories'?'name':'title';
 $out=[''=>'Не выбрано'];
 foreach(rows("SELECT id,$col AS label FROM $table WHERE user_id=? ORDER BY $col",[$uid]) as $r) $out[$r['id']]=$r['label'];
 return $out;
}
function empty_note(array $data,string $text): void {
 if (!$data) echo '<p class="empty">'.h($text).'</p>';
}
function navigation(array $items): void { ?>
 <nav class="nav">
 <?php foreach($items as $key=>$title): ?>
  <a href="<?=h(url($key))?>" <?=($_GET['page']??'home')===$key?'aria-current="page"':''?>><?=h($title)?></a>
 <?php endforeach; ?>
 </nav>
 <?php }
function show_page(string $page,?array $u,array $content): void {
 $uid=(int)($u['id']??0);
 if (isset($content[$page])) {
  $l=one('SELECT * FROM lessons WHERE slug=? AND published=1',[$page]);
  if (!$l) {echo '<p>Урок пока недоступен.</p>'; return;}
  ?>
  <article class="panel lesson">
   <p class="lead"><?=nl2br(h($l['body']))?></p>
   <h2>Практическое задание</h2>
   <p><?=nl2br(h($l['exercise']))?></p>
   <?php if ($u): ?>
    <?=action_form('lesson_done',['id'=>$l['id']],'Отметить урок пройденным')?>
   <?php else: ?>
    <a class="button" href="<?=h(url('register'))?>">Начать обучение</a>
   <?php endif; ?>
  </article>
  <?php return;
 }
 switch($page) {
 case 'home': ?>
  <section class="hero">
   <span class="eyebrow">Учебная самостоятельность</span>
   <h2>Управляйте временем, а не списком дел</h2>
   <p>Шесть коротких уроков, умное планирование недели, учебные привычки, контроль сроков и учет учебных интервалов.</p>
   <a class="button" href="<?=h(url($u?'dashboard':'register'))?>">Перейти к практике</a>
   <a class="secondary" href="<?=h(url('course'))?>">Посмотреть курс</a>
   <a class="secondary" href="<?=h(url('workload'))?>">Рассчитать нагрузку</a>
  </section>
  <div class="cards">
   <article class="panel"><h2>Изучайте</h2><p>Разберите методы планирования на примерах из студенческой жизни.</p></article>
   <article class="panel"><h2>Применяйте</h2><p>Назначьте срок, оцените трудоемкость и выберите приоритет для каждой задачи.</p></article>
   <article class="panel"><h2>Анализируйте</h2><p>Сопоставьте план с фактической работой и уточните следующий недельный план.</p></article>
  </div>
  <section class="panel">
   <h2>Учебные инструменты в личном кабинете</h2>
   <div class="cards">
    <article class="panel"><h3>Умный план</h3><p>Распределение задач по свободным интервалам с учетом сроков, приоритетов и дневной нагрузки.</p><a href="<?=h(url($u?'smart_plan':'register'))?>">Попробовать</a></article>
    <article class="panel"><h3>Привычки</h3><p>Выберите дни повторения и отмечайте конкретные выполненные действия.</p><a href="<?=h(url($u?'habits':'register'))?>">Открыть трекер</a></article>
    <article class="panel"><h3>Мой прогресс</h3><p>Соберите результаты чтения, контрольных вопросов и практических работ в одном отчете.</p><a href="<?=h(url($u?'course_progress':'register'))?>">Посмотреть прогресс</a></article>
   </div>
  </section>
  <?php break;
 case 'course': ?>
  <div class="cards">
   <?php foreach(rows('SELECT slug,title,exercise FROM lessons WHERE published=1 ORDER BY id') as $l): ?>
    <article class="panel">
     <h2><?=h($l['title'])?></h2>
     <p><?=h($l['exercise'])?></p>
     <a href="<?=h(url($l['slug']))?>">Открыть урок</a>
    </article>
   <?php endforeach; ?>
  </div>
  <?php break;
 case 'faq': ?>
  <article class="panel">
   <details open><summary>Нужно ли регистрироваться?</summary><p>Материалы курса открыты всем. Для сохранения задач, результатов тестов и интервалов нужен личный кабинет.</p></details>
   <details><summary>Можно ли изменить срок задачи?</summary><p>Да. Откройте задачу в списке и нажмите «Изменить».</p></details>
   <details><summary>Как учитывается время?</summary><p>Сервер сохраняет начало и окончание интервала. Учитывается не более запланированной длительности одного интервала.</p></details>
   <details><summary>Как получить отчет?</summary><p>В разделе «Статистика» выгрузите список задач в XLSX.</p></details>
   <details><summary>Кто видит мои файлы?</summary><p>Загрузка и скачивание выполняются только после проверки владельца записи.</p></details>
  </article>
  <?php break;
 case 'about': ?>
  <article class="panel"><h2>О проекте</h2><p>TimeStudy — учебное приложение по тайм-менеджменту для самостоятельной работы студентов. Проект разработан на PHP, HTML, CSS и JavaScript с SQL-базой MySQL.</p><p>Автор: Малышев Владислав Владимирович. Тема ВКР: «Разработка учебного приложения по тайм-менеджменту».</p><p>Сервис не заменяет электронный университет и не изменяет официальное расписание или оценки.</p></article>
  <?php break;
 case 'feedback':
  start_form('feedback');
  field('email','Электронная почта','email',$u['email']??'','maxlength="190"'); ?>
  <label>Ваш вопрос<textarea name="message" maxlength="2000" required rows="6"></textarea></label>
  <?php end_form('Отправить'); break;
 case 'login':
  start_form('login'); field('email','Электронная почта','email'); field('password','Пароль','password'); end_form('Войти'); break;
 case 'register':
  start_form('register'); field('name','Имя','text','','maxlength="120"'); field('email','Электронная почта','email'); field('password','Пароль (не менее 10 символов)','password','','minlength="10" maxlength="72"'); end_form('Зарегистрироваться'); break;
 case 'dashboard':
  $stats=one("SELECT COUNT(*) AS total,COALESCE(SUM(status='done'),0) AS done,COALESCE(SUM(status='open' AND due_date<CURDATE()),0) AS overdue FROM tasks WHERE user_id=?",[$uid]);
  $focus=one('SELECT COALESCE(SUM(actual_seconds),0) AS sec FROM focus_sessions WHERE user_id=? AND DATE(started_at)=CURDATE()',[$uid]); ?>
  <p class="lead">Здравствуйте, <?=h($u['name'])?>! Выберите одну задачу, которую реально выполнить сегодня.</p>
  <div class="cards metrics">
   <article class="panel"><span>Всего задач</span><strong><?=h($stats['total'])?></strong></article>
   <article class="panel"><span>Выполнено</span><strong><?=h($stats['done'])?></strong></article>
   <article class="panel"><span>Просрочено</span><strong><?=h($stats['overdue'])?></strong></article>
   <article class="panel"><span>Фокус сегодня, мин</span><strong><?=h(round($focus['sec']/60,1))?></strong></article>
  </div>
  <article class="panel"><h2>Ближайшие задачи</h2>
   <?php $items=rows("SELECT * FROM tasks WHERE user_id=? AND status='open' ORDER BY due_date,importance DESC LIMIT 5",[$uid]); empty_note($items,'Добавьте первую задачу в планировщике.'); ?>
   <?php foreach($items as $t): ?><p><?=h($t['due_date'])?> · <?=h($t['title'])?></p><?php endforeach; ?>
   <a href="<?=h(url('tasks'))?>">Открыть планировщик</a> · <a href="<?=h(url('agenda'))?>">Сегодня</a> · <a href="<?=h(url('recommendations'))?>">Получить рекомендации</a>
  </article>
  <?php break;
 case 'tasks':
  $edit=isset($_GET['edit'])?owned('tasks',get_positive_id($_GET,'edit'),$uid):[];
  start_form('task_save'); ?>
  <h2><?= $edit?'Редактирование задачи':'Новая задача' ?></h2>
  <input type="hidden" name="id" value="<?=h($edit['id']??'')?>">
  <?php field('title','Название','text',$edit['title']??'','maxlength="180"');
  field('due_date','Срок','date',$edit['due_date']??date('Y-m-d'));
  field('estimate','План, мин','number',$edit['estimate']??30,'min="1" max="720"');
  select_field('category_id','Категория',choices('categories',$uid),$edit['category_id']??'');
  select_field('goal_id','Цель',choices('goals',$uid),$edit['goal_id']??'');
  select_field('importance','Важность',[0=>'Обычная',1=>'Высокая'],$edit['importance']??1);
  select_field('urgency','Срочность',[0=>'Не срочно',1=>'Срочно'],$edit['urgency']??0);
  end_form('Сохранить задачу');
  $filters=task_filters($_GET);
  [$where,$params,$order]=task_query_parts($uid,$filters,date('Y-m-d'));
  $count=(int)one("SELECT COUNT(*) AS n FROM tasks t WHERE $where",$params)['n'];
  $pageCount=max(1,(int)ceil($count/20));
  $currentPage=min($pageCount,$filters['p']);
  $offset=($currentPage-1)*20;
  $items=rows("SELECT t.*,c.name AS category FROM tasks t LEFT JOIN categories c ON c.id=t.category_id AND c.user_id=t.user_id WHERE $where ORDER BY $order LIMIT 20 OFFSET $offset",$params); ?>
  <section class="panel">
   <h2>Найти задачу</h2>
   <form method="get" class="form compact-form">
    <input type="hidden" name="page" value="tasks">
    <label>Название или часть названия<input type="search" name="q" value="<?=h($filters['q'])?>" maxlength="100" placeholder="Например, отчет"></label>
    <?php select_field('filter','Состояние',['all'=>'Все','open'=>'Активные','done'=>'Выполненные','overdue'=>'Просроченные','today'=>'На сегодня'],$filters['filter']); ?>
    <?php select_field('category','Категория',choices('categories',$uid),$filters['category']); ?>
    <?php select_field('sort','Сортировка',['due'=>'По сроку','priority'=>'По приоритету','newest'=>'Сначала новые'],$filters['sort']); ?>
    <button type="submit">Применить фильтры</button><a href="<?=h(url('tasks'))?>">Сбросить</a>
   </form>
   <p>Найдено задач: <?=$count?>. Страница <?=$currentPage?> из <?=$pageCount?>.</p>
   <div class="toolbar">
    <?php if($currentPage>1): ?><a class="button" href="<?=h(url('tasks',array_replace($filters,['p'=>$currentPage-1])))?>">Назад</a><?php endif; ?>
    <?php if($currentPage<$pageCount): ?><a class="button" href="<?=h(url('tasks',array_replace($filters,['p'=>$currentPage+1])))?>">Далее</a><?php endif; ?>
   </div>
  </section>
  <?php empty_note($items,'В этом списке пока нет задач.'); ?>
  <?php foreach($items as $t): ?>
   <article class="panel task">
    <h3><?=h($t['title'])?></h3>
    <p><?=h($t['due_date'])?> · <?=h($t['estimate'])?> мин · <?=h($t['category']??'Без категории')?></p>
    <p><?=h(quadrant((int)$t['importance'],(int)$t['urgency']))?> · <?=$t['status']==='done'?'Выполнена':'Активна'?></p>
    <a href="<?=h(url('tasks',['edit'=>$t['id']]))?>">Изменить</a>
    <a href="<?=h(url('steps',['task'=>$t['id']]))?>">Этапы задачи</a>
    <?=action_form('task_toggle',['id'=>$t['id']],$t['status']==='done'?'Возобновить':'Выполнено')?>
    <?=action_form('task_delete',['id'=>$t['id']],'Удалить')?>
   </article>
  <?php endforeach; break;
 case 'categories':
  $edit=isset($_GET['edit'])?owned('categories',(int)scalar_input($_GET,'edit'),$uid):null;
  start_form($edit?'category_update':'category_add');
  if($edit) hidden_field('id',$edit['id']);
  field('name','Название категории','text',$edit['name']??'','maxlength="100"'); end_form($edit?'Сохранить':'Добавить');
  if($edit) echo '<p><a href="'.h(url('categories')).'">Отменить редактирование</a></p>';
  $items=rows('SELECT c.*,COUNT(t.id) AS task_count FROM categories c LEFT JOIN tasks t ON t.category_id=c.id AND t.user_id=c.user_id WHERE c.user_id=? GROUP BY c.id,c.user_id,c.name ORDER BY c.name',[$uid]);
  empty_note($items,'Создайте категорию, например «Учеба».');
  foreach($items as $c): ?>
   <article class="panel task"><h3><?=h($c['name'])?></h3><p>Задач: <?=h($c['task_count'])?></p>
    <a href="<?=h(url('categories',['edit'=>$c['id']]))?>">Изменить</a>
    <a href="<?=h(url('tasks',['category'=>$c['id']]))?>">Задачи категории</a>
    <?=action_form('category_delete',['id'=>$c['id']],'Удалить категорию')?>
   </article>
  <?php endforeach; break;
 case 'goals':
  $edit=isset($_GET['edit'])?owned('goals',(int)scalar_input($_GET,'edit'),$uid):null;
  start_form($edit?'goal_update':'goal_add');
  if($edit) hidden_field('id',$edit['id']);
  field('title','Измеримый результат','text',$edit['title']??'','maxlength="180"');
  field('target_date','Дата достижения','date',$edit['target_date']??date('Y-m-d')); end_form($edit?'Сохранить':'Добавить цель');
  if($edit) echo '<p><a href="'.h(url('goals')).'">Отменить редактирование</a></p>';
  $items=rows("SELECT g.*,COUNT(t.id) AS total,COALESCE(SUM(t.status='done'),0) AS done FROM goals g LEFT JOIN tasks t ON t.goal_id=g.id AND t.user_id=g.user_id WHERE g.user_id=? GROUP BY g.id,g.user_id,g.title,g.target_date,g.achieved ORDER BY g.target_date",[$uid]);
  empty_note($items,'Сформулируйте первую SMART-цель.');
  foreach($items as $g): ?>
   <article class="panel"><h3><?=h($g['title'])?></h3><p><?=h($g['target_date'])?> · <?=$g['achieved']?'Достигнута':'В работе'?></p>
    <p>Связанных задач выполнено: <?=h($g['done'])?> из <?=h($g['total'])?></p>
    <?php if((int)$g['total']>0): ?><progress max="<?=h($g['total'])?>" value="<?=h($g['done'])?>" aria-label="Выполненные задачи цели"></progress><?php endif; ?>
    <a href="<?=h(url('goals',['edit'=>$g['id']]))?>">Изменить</a>
    <?=action_form('goal_toggle',['id'=>$g['id']],$g['achieved']?'Возобновить':'Достигнута')?>
    <?=action_form('goal_delete',['id'=>$g['id']],'Удалить цель')?>
   </article>
  <?php endforeach; break;
 case 'priorities':
  $items=rows("SELECT * FROM tasks WHERE user_id=? AND status='open' ORDER BY due_date",[$uid]); ?>
  <div class="matrix">
   <?php foreach([[1,1],[1,0],[0,1],[0,0]] as [$a,$b]): ?>
    <article class="panel"><h2><?=h(quadrant($a,$b))?></h2>
    <?php $group=array_filter($items,fn($t)=>(int)$t['importance']===$a&&(int)$t['urgency']===$b); empty_note($group,'Нет задач'); ?>
    <?php foreach($group as $t): ?><p><a href="<?=h(url('tasks',['edit'=>$t['id']]))?>"><?=h($t['title'])?></a> · <?=h($t['due_date'])?></p><?php endforeach; ?>
    </article>
   <?php endforeach; ?>
  </div>
  <?php break;
 case 'focus':
  $active=one("SELECT *,GREATEST(0,planned_minutes*60-TIMESTAMPDIFF(SECOND,started_at,NOW())) AS remaining FROM focus_sessions WHERE user_id=? AND state='running'",[$uid]);
  if($active): ?>
   <article class="panel"><h2>Текущий интервал</h2><div id="timer" class="timer" data-seconds="<?=h($active['remaining'])?>">--:--</div><?=action_form('focus_stop',['id'=>$active['id']],'Завершить и сохранить')?></article>
  <?php else:
   start_form('focus_start'); select_field('task_id','Задача',choices('tasks',$uid)); field('minutes','Длительность, мин','number',25,'min="1" max="120"'); end_form('Начать интервал');
  endif;
  $items=rows("SELECT f.*,t.title FROM focus_sessions f LEFT JOIN tasks t ON t.id=f.task_id WHERE f.user_id=? AND f.state='finished' ORDER BY started_at DESC LIMIT 30",[$uid]); ?>
  <h2>История интервалов</h2>
  <?php empty_note($items,'Завершенные интервалы появятся здесь.'); foreach($items as $f): ?><article class="panel"><p><?=h($f['started_at'])?> · <?=h($f['title']??'Без задачи')?> · <?=h(round($f['actual_seconds']/60,1))?> / <?=h($f['planned_minutes'])?> мин</p></article><?php endforeach; break;
 case 'learning':
  $lessons=rows('SELECT l.*,p.completed_at FROM lessons l LEFT JOIN lesson_progress p ON p.lesson_id=l.id AND p.user_id=? WHERE l.published=1 ORDER BY l.id',[$uid]);
  foreach($lessons as $l): ?>
   <article class="panel"><h2><?=h($l['title'])?></h2><p><?=$l['completed_at']?'Пройден':'Не пройден'?> · <a href="<?=h(url($l['slug']))?>">Открыть материал</a></p>
   <?php foreach(rows('SELECT * FROM quiz_questions WHERE lesson_id=?',[$l['id']]) as $q):
    start_form('quiz'); ?>
    <input type="hidden" name="question_id" value="<?=h($q['id'])?>">
    <fieldset><legend><?=h($q['question'])?></legend>
     <?php foreach(['a','b','c'] as $key): ?><label class="radio"><input type="radio" name="answer" value="<?=$key?>" required> <?=h($q['option_'.$key])?></label><?php endforeach; ?>
    </fieldset>
    <?php end_form('Проверить ответ'); endforeach; ?>
   </article>
  <?php endforeach; break;
 case 'stats':
  $s=one("SELECT COUNT(*) AS total,COALESCE(SUM(status='done'),0) AS done,COALESCE(SUM(estimate),0) AS planned FROM tasks WHERE user_id=?",[$uid]);
  $f=one('SELECT COALESCE(SUM(actual_seconds),0) AS actual FROM focus_sessions WHERE user_id=?',[$uid]);
  $q=one('SELECT COUNT(*) AS total,COALESCE(SUM(is_correct),0) AS correct FROM quiz_attempts WHERE user_id=?',[$uid]);
  $percent=$s['total']?round(100*$s['done']/$s['total']):0; ?>
  <article class="panel"><h2>Выполнение задач</h2><progress max="100" value="<?=h($percent)?>"></progress><p><?=h($percent)?>% · <?=h($s['done'])?> из <?=h($s['total'])?></p></article>
  <div class="cards metrics"><article class="panel"><span>План, мин</span><strong><?=h($s['planned'])?></strong></article><article class="panel"><span>Факт фокус-сессий, мин</span><strong><?=h(round($f['actual']/60,1))?></strong></article><article class="panel"><span>Правильные ответы</span><strong><?=h($q['correct'])?> / <?=h($q['total'])?></strong></article></div>
  <article class="panel"><h2>По задачам</h2><table><thead><tr><th>Задача</th><th>План, мин</th><th>Факт, мин</th></tr></thead><tbody>
  <?php foreach(rows('SELECT t.title,t.estimate,COALESCE(SUM(f.actual_seconds),0) AS actual FROM tasks t LEFT JOIN focus_sessions f ON f.task_id=t.id AND f.user_id=t.user_id WHERE t.user_id=? GROUP BY t.id,t.title,t.estimate ORDER BY t.id',[$uid]) as $r): ?><tr><td><?=h($r['title'])?></td><td><?=h($r['estimate'])?></td><td><?=h(round($r['actual']/60,1))?></td></tr><?php endforeach; ?>
  </tbody></table><p><a class="button" href="<?=h(url('export'))?>">Скачать XLSX</a> <a class="button" href="<?=h(url('export',['format'=>'docx']))?>">Скачать DOCX</a></p></article>
  <?php break;
 case 'files':
  start_form('upload',true); ?><label>Учебный файл (PDF, TXT, JPEG, PNG, до 1 МБ)<input type="file" name="file" accept=".pdf,.txt,.jpg,.jpeg,.png" required></label><?php end_form('Загрузить');
  $items=rows('SELECT id,original_name,size_bytes FROM attachments WHERE user_id=? ORDER BY id DESC',[$uid]); empty_note($items,'Нет загруженных материалов.');
  foreach($items as $f): ?><article class="panel"><a href="<?=h(url('download',['id'=>$f['id']]))?>"><?=h($f['original_name'])?></a><p><?=h(round($f['size_bytes']/1024,1))?> КБ</p><?=action_form('file_delete',['id'=>$f['id']],'Удалить')?></article><?php endforeach; break;
 case 'profile':
  start_form('profile_save'); field('name','Имя','text',$u['name']); ?><p>Адрес: <?=h($u['email'])?></p><p>Роль: <?=h($u['role'])?></p><?php end_form('Сохранить');
  foreach(rows('SELECT message,response,status FROM feedback WHERE user_id=? ORDER BY id DESC',[$uid]) as $r): ?><article class="panel"><h3>Обращение</h3><p><?=h($r['message'])?></p><p>Ответ: <?=h($r['response']??'На рассмотрении')?></p></article><?php endforeach; break;
 case 'admin_home':
  ?><div class="cards metrics"><?php foreach(['users'=>'Пользователи','lessons'=>'Уроки','feedback'=>'Обращения','audit_log'=>'События'] as $table=>$label): ?><article class="panel"><span><?=h($label)?></span><strong><?=h(one("SELECT COUNT(*) AS n FROM $table")['n'])?></strong></article><?php endforeach; ?></div><?php break;
 case 'admin_users':
  foreach(rows('SELECT u.id,u.name,u.email,r.code FROM users u JOIN roles r ON u.role_id=r.id ORDER BY u.id') as $r): ?><article class="panel"><h3><?=h($r['name'])?></h3><p><?=h($r['email'])?></p><?php if((int)$r['id']!==$uid): start_form('role_change'); ?><input type="hidden" name="id" value="<?=h($r['id'])?>"><?php select_field('role','Роль',['student'=>'Студент','teacher'=>'Преподаватель','admin'=>'Администратор'],$r['code']); end_form('Изменить роль'); else: ?><p>Ваш аккаунт</p><?php endif; ?></article><?php endforeach; break;
 case 'teacher':
 case 'admin_lessons':
  foreach(rows('SELECT * FROM lessons ORDER BY id') as $l): ?><article class="panel"><p><?= $l['published']?'Опубликован':'Скрыт' ?></p><?php start_form('lesson_save'); ?><input type="hidden" name="id" value="<?=h($l['id'])?>"><?php field('title','Название','text',$l['title']); ?><label>Материал<textarea name="body" rows="5" required><?=h($l['body'])?></textarea></label><label>Упражнение<textarea name="exercise" rows="3" required><?=h($l['exercise'])?></textarea></label><?php end_form('Обновить урок'); if($u['role']==='admin') echo action_form('lesson_toggle',['id'=>$l['id']],$l['published']?'Скрыть':'Опубликовать'); ?></article><?php endforeach; break;
 case 'admin_feedback':
  $items=rows('SELECT * FROM feedback ORDER BY id DESC LIMIT 100'); empty_note($items,'Обращений нет.'); foreach($items as $r): ?><article class="panel"><h3><?=h($r['email'])?></h3><p><?=h($r['message'])?></p><?php start_form('feedback_reply'); ?><input type="hidden" name="id" value="<?=h($r['id'])?>"><label>Ответ<textarea name="response" required maxlength="2000"><?=h($r['response']??'')?></textarea></label><?php end_form('Ответить'); ?></article><?php endforeach; break;
 case 'admin_audit':
  $items=rows('SELECT a.*,u.name FROM audit_log a LEFT JOIN users u ON u.id=a.user_id ORDER BY a.id DESC LIMIT 100'); ?><article class="panel"><table><thead><tr><th>Время</th><th>Пользователь</th><th>Действие</th><th>Объект</th></tr></thead><tbody><?php foreach($items as $r): ?><tr><td><?=h($r['created_at'])?></td><td><?=h($r['name']??'—')?></td><td><?=h($r['action'])?></td><td><?=h($r['detail'])?></td></tr><?php endforeach; ?></tbody></table></article><?php break;
 }
}
