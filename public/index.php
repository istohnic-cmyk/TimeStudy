<?php
declare(strict_types=1);
// Buffer accidental output from configuration and included PHP files.
ob_start();
ini_set('display_errors','0');
ini_set('session.use_strict_mode','1');
ini_set('session.use_only_cookies','1');
ini_set('session.use_trans_sid','0');
session_set_cookie_params(['httponly'=>true,'secure'=>!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off','samesite'=>'Lax']);
session_start();
date_default_timezone_set('Europe/Moscow');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
header("Content-Security-Policy: default-src 'self'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'");
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
 header('Strict-Transport-Security: max-age=86400');
}
if (!in_array($_SERVER['REQUEST_METHOD']??'GET',['GET','HEAD','POST'],true)) {
 header('Allow: GET, HEAD, POST');
 http_response_code(405);
 exit('Метод запроса не поддерживается.');
}
require __DIR__.'/../app/core.php';
require __DIR__.'/../app/security.php';
require __DIR__.'/../app/advice.php';
require __DIR__.'/../app/study.php';
require __DIR__.'/../app/planning.php';
require __DIR__.'/../app/planning_actions.php';
require __DIR__.'/../app/planning_views.php';
require __DIR__.'/../app/progress.php';
require __DIR__.'/../app/calendar_export.php';
require __DIR__.'/../app/study_views.php';
require __DIR__.'/../app/analytics.php';
require __DIR__.'/../app/actions.php';
require __DIR__.'/../app/views.php';
require __DIR__.'/../app/export.php';
function send_download(string $data, string $mime, string $disposition): never {
 // Office packages must begin with the ZIP signature, without BOM or whitespace.
 if (ob_get_level() > 0) ob_clean();
 header('Content-Type: '.$mime);
 header('Content-Disposition: '.$disposition);
 echo $data;
 exit;
}
require __DIR__.'/../app/workload.php';
require __DIR__.'/../app/workload_views.php';
require __DIR__.'/../app/agenda.php';
require __DIR__.'/../app/inbox.php';
require __DIR__.'/../app/teacher_stats.php';
require __DIR__.'/../app/groups.php';
require __DIR__.'/../app/gradebook.php';
require __DIR__.'/../app/trainer.php';
require __DIR__.'/../app/assessment.php';
require __DIR__.'/../app/insights.php';
require __DIR__.'/../app/simulator.php';
require __DIR__.'/../app/custom_scenarios.php';
require __DIR__.'/../app/portfolio.php';
$content=require __DIR__.'/../app/content.php';
$public=['home'=>'Главная','course'=>'Курс'];
foreach($content as $slug=>$data) $public[$slug]=$data[0];
$public+=['workload'=>'Калькулятор нагрузки','faq'=>'Вопросы','about'=>'О проекте','feedback'=>'Обратная связь','login'=>'Вход','register'=>'Регистрация'];
$private=['dashboard'=>'Обзор','agenda'=>'Сегодня','inbox'=>'Уведомления','schedule'=>'План недели','recurring'=>'Повторяющиеся занятия','journal'=>'Дневник','practice'=>'Практикум','tasks'=>'Задачи','categories'=>'Категории','goals'=>'Цели','priorities'=>'Приоритеты','focus'=>'Таймер','learning'=>'Обучение','stats'=>'Статистика','period_report'=>'Отчет за период','insights'=>'Эффективность обучения','files'=>'Файлы','profile'=>'Профиль','smart_plan'=>'Умный план','steps'=>'Этапы задач','habits'=>'Привычки','weekly_review'=>'Итоги недели','notes'=>'Конспекты','course_progress'=>'Мой прогресс','trainer'=>'Тренажер','simulator'=>'Симулятор дня','assigned_scenarios'=>'Сценарии группы','trainer_results'=>'Достижения','portfolio'=>'Портфолио','learning_route'=>'Учебный маршрут','assessment'=>'Итоговая проверка','my_results'=>'Мои оценки','group_assignments'=>'Задания группы','deadlines'=>'Сроки','recommendations'=>'Рекомендации'];
$admin=['admin_home'=>'Панель управления','admin_users'=>'Пользователи','admin_lessons'=>'Уроки','admin_feedback'=>'Обращения','admin_audit'=>'Журнал','admin_security'=>'Безопасность','admin_groups'=>'Учебные группы'];
$pages=$public+$private+$admin+['teacher'=>'Редактор преподавателя','review_work'=>'Проверка практических работ','questions'=>'Банк вопросов','teacher_stats'=>'Аналитика курса','teacher_groups'=>'Задания групп','teacher_scenarios'=>'Конструктор сценариев','gradebook'=>'Журнал успеваемости','cohort_insights'=>'Динамика обучения','cohort_export'=>'Экспорт динамики','gradebook_export'=>'Экспорт журнала','teacher_export'=>'Сводный экспорт','download'=>'Скачивание','export'=>'Экспорт','calendar_download'=>'Экспорт календаря'];
$rawPage=$_GET['page']??'home';
$page=is_string($rawPage)?$rawPage:'notfound';
if (!isset($pages[$page])) {http_response_code(404); $page='notfound';}
try {
 validate_query_shape($_GET,$page);
 refresh_auth_session(time());
 $u=current_user();
 if(isset($private[$page])||in_array($page,['download','export','calendar_download'],true)) $u=require_user();
 if(in_array($page,['assigned_scenarios','portfolio'],true)) $u=require_user(['student']);
 if(isset($admin[$page])) $u=require_user(['admin']);
 if(in_array($page,['teacher','review_work','questions','teacher_stats','teacher_groups','teacher_scenarios','gradebook','cohort_insights','cohort_export','gradebook_export','teacher_export'],true)) $u=require_user(['teacher','admin']);
 if($_SERVER['REQUEST_METHOD']==='POST') {
  try {handle_action(scalar_input($_POST,'action',''));}
  catch(DomainException $e) {flash($e->getMessage()); redirect(isset($pages[$page])?$page:'home');}
  catch(PDOException $e) {error_log($e->getMessage()); flash('Не удалось сохранить запись. Проверьте данные и повторите попытку.'); redirect(isset($pages[$page])?$page:'home');}
 }
 if($page==='cohort_export') {
  $data=cohort_export(cohort_data($u,selected_group($u)));
  send_download(make_xlsx($data),'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet','attachment; filename="cohort-insights.xlsx"');
 }
 if($page==='gradebook_export') {
  $group=gradebook_group($u);
  if(!$group) throw new DomainException('Нет доступных групп.');
  send_download(make_xlsx(gradebook_export(gradebook_rows($u,(int)$group['id']),date('Y-m-d'))),'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet','attachment; filename="gradebook.xlsx"');
 }
 if($page==='teacher_export') {
  $export=make_xlsx(teacher_export_data(teacher_course_stats($u,selected_group($u))));
  send_download($export,'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet','attachment; filename="course-summary.xlsx"');
 }
 if($page==='calendar_download') {ob_clean(); render_calendar_download((int)$u['id']);}
 if($page==='download') {
  $f=owned('attachments',get_positive_id($_GET,'id'),(int)$u['id']);
  send_download($f['content'],'application/octet-stream',"attachment; filename*=UTF-8''".rawurlencode($f['original_name']));
 }
 if($page==='export') {
  $kind=scalar_input($_GET,'kind','tasks');
  $format=scalar_input($_GET,'format','xlsx');
  if (!in_array($format,['docx','xlsx'],true)) throw new DomainException('Неизвестный формат отчета.');
  $filename='tasks';
  switch ($kind) {
   case 'portfolio':
    $u=require_user(['student']);
    $data=portfolio_export(portfolio_data((int)$u['id']),$u['name'],date('Y-m-d'));
    $filename='portfolio';
    break;
   case 'course':
    $data=course_export(user_course_progress((int)$u['id']));
    break;
   case 'period':
    [$from,$to]=report_period();
    $data=period_export_data(report_series((int)$u['id'],$from,$to));
    break;
   case 'insights':
    [$from,$to]=report_period();
    $data=personal_insights_export(personal_insights((int)$u['id'],$from,$to));
    break;
   case 'tasks':
   case '':
    $data=[['Задача','Срок','План, мин','Выполнена']];
    foreach(rows('SELECT title,due_date,estimate,status FROM tasks WHERE user_id=? ORDER BY due_date',[$u['id']]) as $r) {
     $data[]=[$r['title'],$r['due_date'],$r['estimate'],$r['status']==='done'?'Да':'Нет'];
    }
    break;
   default:
    throw new DomainException('Неизвестный вид отчета.');
  }
  if($format==='docx') {
   send_download(make_docx($data),'application/vnd.openxmlformats-officedocument.wordprocessingml.document','attachment; filename="'.$filename.'.docx"');
  } else {
   send_download(make_xlsx($data),'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet','attachment; filename="'.$filename.'.xlsx"');
  }
  exit;
 }
 ob_start();
 if($page==='notfound') echo '<p>Страница не найдена.</p>';
 else if($page==='portfolio') render_portfolio($u);
 else if($page==='insights') render_personal_insights((int)$u['id']);
 else if($page==='cohort_insights') render_cohort($u);
 else if($page==='workload') render_workload();
 else if($page==='gradebook') render_gradebook($u);
 else if($page==='assigned_scenarios') render_assigned_scenarios($u);
 else if($page==='teacher_scenarios') render_teacher_scenarios($u);
 else if($page==='simulator') render_simulator((int)$u['id']);
 else if($page==='trainer') render_trainer((int)$u['id']);
 else if($page==='learning_route') render_learning_route((int)$u['id']);
 else if($page==='assessment') render_assessment((int)$u['id']);
 else if($page==='trainer_results') render_trainer_results((int)$u['id']);
 else if($page==='my_results') render_my_results($u);
 else if($page==='teacher_stats') render_teacher_stats($u);
 else if($page==='admin_groups') render_admin_groups($u);
 else if($page==='teacher_groups') render_teacher_groups($u);
 else if($page==='group_assignments') render_group_assignments($u);
 else if($page==='inbox') render_inbox((int)$u['id']);
 else if($page==='agenda') render_agenda((int)$u['id']);
 else if($page==='recurring') render_recurring((int)$u['id']);
 else if($page==='course_progress') render_course_progress((int)$u['id']);
 else if($page==='recommendations') render_recommendations((int)$u['id']);
 else if($page==='deadlines') render_deadlines((int)$u['id']);
 else if($page==='smart_plan') render_smart_plan((int)$u['id']);
 else if($page==='steps') render_steps((int)$u['id']);
 else if($page==='habits') render_habits((int)$u['id']);
 else if($page==='weekly_review') render_weekly_review((int)$u['id']);
 else if($page==='notes') render_notes((int)$u['id']);
 else if($page==='questions') render_question_editor();
 else if($page==='admin_security') render_security();
 else if($page==='schedule') render_schedule((int)$u['id']);
 else if($page==='journal') render_journal((int)$u['id']);
 else if($page==='practice') render_practice($u);
 else if($page==='review_work') render_reviews();
 else if($page==='period_report') render_period_report((int)$u['id']);
 else {show_page($page,$u,$content); if($page==='profile') render_password_form();}
 $body=ob_get_clean();
} catch(DomainException $e) {
 if(ob_get_level()) ob_end_clean();
 http_response_code(404); $body='<p>'.h($e->getMessage()).'</p>'; $u=$u??null;
} catch(Throwable $e) {
 if(ob_get_level()) ob_end_clean();
 error_log($e->getMessage()); http_response_code(503); $u=null;
 $body='<article class="panel"><h2>Сервис временно недоступен</h2><p>Не удалось подключиться к базе данных или обработать запрос. Проверьте настройки установки.</p></article>';
}
$title=$pages[$page]??'Страница не найдена';
?><!doctype html>
<html lang="ru">
<head>
 <meta charset="utf-8">
 <meta name="viewport" content="width=device-width, initial-scale=1">
 <title><?=h($title)?> — TimeStudy</title>
 <link rel="stylesheet" href="assets/style.css">
 <script src="assets/app.js" defer></script>
</head>
<body>
<a class="skip-link" href="#main-content">К основному содержанию</a>
<header class="header">
 <div class="brand"><a href="<?=h(url('home'))?>">TimeStudy</a><span>Учебный тайм-менеджмент</span></div>
 <?php navigation($public); ?>
 <?php if($u): ?><div class="account"><a href="<?=h(url('dashboard'))?>"><?=h($u['name'])?></a><?=action_form('logout',[],'Выйти')?></div><?php endif; ?>
</header>
<div class="layout <?=$u?'with-side':''?>">
 <?php if($u): ?>
 <aside class="sidebar"><details class="sidebar-menu" open><summary>Личный кабинет — разделы</summary><a class="jump-content" href="#main-content">К содержанию страницы</a>
 <?php navigation(array_intersect_key($private,array_flip(['dashboard','agenda','inbox']))); ?>
 <?php foreach([
  'Планирование'=>['schedule','recurring','tasks','categories','goals','priorities','smart_plan','steps','deadlines'],
  'Концентрация и рефлексия'=>['focus','journal','habits','weekly_review','recommendations'],
  'Учебный курс'=>['learning','practice','trainer','simulator','assigned_scenarios','trainer_results','portfolio','learning_route','assessment','notes','course_progress','my_results','group_assignments'],
  'Данные и профиль'=>['stats','period_report','insights','files','profile'],
 ] as $group=>$keys): ?>
  <section class="nav-group"><h3><?=h($group)?></h3><?php navigation(array_intersect_key($private,array_flip($u['role']==='student'?$keys:array_diff($keys,['assigned_scenarios','portfolio'])))); ?></section>
 <?php endforeach; ?>
 <?php if($u['role']==='admin'): ?><h2>Администрирование</h2><?php navigation($admin+['review_work'=>'Проверка работ','questions'=>'Банк вопросов','teacher_stats'=>'Аналитика курса','teacher_groups'=>'Задания групп','teacher_scenarios'=>'Конструктор сценариев','gradebook'=>'Журнал успеваемости','cohort_insights'=>'Динамика обучения']); endif; ?>
 <?php if($u['role']==='teacher'): ?><h2>Преподавателю</h2><?php navigation(['teacher'=>'Редактор уроков','review_work'=>'Проверка работ','questions'=>'Банк вопросов','teacher_stats'=>'Аналитика курса','teacher_groups'=>'Задания групп','teacher_scenarios'=>'Конструктор сценариев','gradebook'=>'Журнал успеваемости','cohort_insights'=>'Динамика обучения']); endif; ?>
 </details></aside>
 <?php endif; ?>
 <main id="main-content">
  <div class="crumb"><a href="<?=h(url('home'))?>">Главная</a> / <?php if(isset($private[$page])&&$page!=='dashboard'): ?><a href="<?=h(url('dashboard'))?>">Личный кабинет</a> / <?php endif; ?><?=h($title)?></div>
  <h1><?=h($title)?></h1>
  <?php if(isset($_SESSION['flash'])): ?><div class="notice" role="status"><?=h($_SESSION['flash'])?></div><?php unset($_SESSION['flash']); endif; ?>
  <?=$body?>
 </main>
</div>
<footer>TimeStudy · Автор: Малышев Владислав Владимирович · 2026</footer>
</body>
</html>
