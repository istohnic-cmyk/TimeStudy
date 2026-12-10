<?php
function handle_action(string $action): never {
 check_csrf();
 if ($action==='register') {
  $name=value('name',120); $email=email_value(); limit_request('register','',5,3600); $password=password_input('password');
  if (strlen($password)<10 || strlen($password)>72) throw new DomainException('Пароль: от 10 до 72 байт.');
  if (one('SELECT id FROM users WHERE email=?',[$email])) throw new DomainException('Этот адрес уже зарегистрирован.');
  query('INSERT INTO users(role_id,name,email,password_hash) SELECT id,?,?,? FROM roles WHERE code=\'student\'',[$name,$email,password_hash($password,PASSWORD_DEFAULT)]);
  flash('Регистрация завершена. Войдите в кабинет.'); redirect('login');
 }
 if ($action==='login') {
  $email=email_value(); limit_request('login','',30,900); limit_request('login_account',$email,10,900); $pass=password_input('password');
  $u=one('SELECT id,password_hash FROM users WHERE email=?',[$email]);
  if (!verify_login_password($pass,$u)) throw new DomainException('Неверный адрес или пароль.');
  $hash=$u['password_hash'];
  if (password_needs_rehash($hash,PASSWORD_DEFAULT)) {
   $newHash=password_hash($pass,PASSWORD_DEFAULT);
   $changed=query('UPDATE users SET password_hash=? WHERE id=? AND password_hash=?',[$newHash,$u['id'],$hash])->rowCount();
   if (!$changed) throw new DomainException('Повторите вход.');
   $hash=$newHash;
  }
  audit((int)$u['id'],'login');
  session_regenerate_id(true);
  $_SESSION['uid']=$u['id']; $_SESSION['auth_stamp']=session_stamp($hash); $_SESSION['auth_started']=$_SESSION['auth_last']=time(); unset($_SESSION['csrf']); redirect('dashboard');
 }
 if ($action==='feedback') {
  $email=email_value(); limit_request('feedback','',10,3600); $message=value('message',2000); $u=current_user();
  query('INSERT INTO feedback(user_id,email,message) VALUES(?,?,?)',[$u['id']??null,$email,$message]);
  flash('Сообщение отправлено.'); redirect('feedback');
 }
 $u=require_user(); $uid=(int)$u['id'];
 group_action($action,$u);
 switch($action) {
  case 'logout':
   $_SESSION=[];
   $cookie=session_get_cookie_params();
   setcookie(session_name(),'', ['expires'=>time()-3600,'path'=>$cookie['path'],'domain'=>$cookie['domain'],'secure'=>$cookie['secure'],'httponly'=>true,'samesite'=>'Lax']);
   session_destroy(); redirect('home');
  case 'custom_create':
   custom_create($u);
  case 'custom_lifecycle':
   custom_lifecycle($u);
  case 'custom_submit':
   custom_submit($uid);
  case 'simulator_submit':
   simulator_submit($uid);
  case 'assessment_submit':
   assessment_submit($uid);
  case 'trainer_submit':
   trainer_submit($uid);
  case 'inbox_read':
   $count=inbox_mark($uid,scalar_input($_POST,'fingerprint'));
   flash('Отмечено прочитанными: '.$count);
   redirect('inbox');
  case 'category_add':
   query('INSERT INTO categories(user_id,name) VALUES(?,?)',[$uid,value('name',100)]);
   redirect('categories');
  case 'category_update':
   $id=integer('id',1,2147483647); owned('categories',$id,$uid);
   query('UPDATE categories SET name=? WHERE id=? AND user_id=?',[value('name',100),$id,$uid]); redirect('categories');
  case 'category_delete':
   $id=integer('id',1,2147483647); owned('categories',$id,$uid);
   query('DELETE FROM categories WHERE id=? AND user_id=?',[$id,$uid]); redirect('categories');
  case 'goal_add':
   query('INSERT INTO goals(user_id,title,target_date) VALUES(?,?,?)',[$uid,value('title'),date_value('target_date')]); redirect('goals');
  case 'goal_update':
   $id=integer('id',1,2147483647); owned('goals',$id,$uid);
   query('UPDATE goals SET title=?,target_date=? WHERE id=? AND user_id=?',[value('title'),date_value('target_date'),$id,$uid]); redirect('goals');
  case 'goal_delete':
   $id=integer('id',1,2147483647); owned('goals',$id,$uid);
   query('DELETE FROM goals WHERE id=? AND user_id=?',[$id,$uid]); redirect('goals');
  case 'recurring_apply':
   apply_recurring($uid);
  case 'goal_toggle':
   $id=integer('id',1,2147483647); owned('goals',$id,$uid);
   query('UPDATE goals SET achieved=1-achieved WHERE id=? AND user_id=?',[$id,$uid]); redirect('goals');
  case 'task_save':
   $id=empty($_POST['id'])?null:integer('id',1,2147483647);
   atomic_user($uid,function() use ($uid,$id) {
    $data=[optional_owned('categories','category_id',$uid),optional_owned('goals','goal_id',$uid),value('title'),date_value('due_date'),integer('estimate',1,720),integer('importance',0,1),integer('urgency',0,1)];
    if ($id) {
     owned('tasks',$id,$uid);
     query('UPDATE tasks SET category_id=?,goal_id=?,title=?,due_date=?,estimate=?,importance=?,urgency=? WHERE id=? AND user_id=?',[...$data,$id,$uid]);
    } else query('INSERT INTO tasks(category_id,goal_id,title,due_date,estimate,importance,urgency,user_id) VALUES(?,?,?,?,?,?,?,?)',[...$data,$uid]);
   });
   redirect('tasks');
  case 'task_toggle':
   $id=integer('id',1,2147483647);
   atomic_user($uid, function() use ($id,$uid) {
    $t=owned('tasks',$id,$uid);
    $done=$t['status']!=='done';
    if ($done && one('SELECT id FROM task_steps WHERE task_id=? AND done=0 LIMIT 1',[$id])) {
     throw new DomainException('Сначала завершите все этапы задачи.');
    }
    query('UPDATE tasks SET status=?,completed_at=? WHERE id=? AND user_id=?',[$done?'done':'open',$done?date('Y-m-d H:i:s'):null,$id,$uid]);
   });
   redirect('tasks');
  case 'task_delete':
   $id=integer('id',1,2147483647);
   atomic_user($uid,function() use($uid,$id) {
    owned('tasks',$id,$uid);
    query('DELETE FROM tasks WHERE id=? AND user_id=?',[$id,$uid]);
   });
   redirect('tasks');
  case 'focus_start':
   $minutes=integer('minutes',1,120);
   db()->beginTransaction();
   try {
    query('SELECT id FROM users WHERE id=? FOR UPDATE',[$uid]);
    $task=optional_owned('tasks','task_id',$uid);
    if (one("SELECT id FROM focus_sessions WHERE user_id=? AND state='running'",[$uid])) throw new DomainException('Сначала завершите текущий интервал.');
    query("INSERT INTO focus_sessions(user_id,task_id,planned_minutes,started_at) VALUES(?,?,?,NOW())",[$uid,$task,$minutes]);
    db()->commit();
   } catch(Throwable $e) {db()->rollBack(); throw $e;}
   redirect('focus');
  case 'focus_stop':
   $id=integer('id',1,2147483647); owned('focus_sessions',$id,$uid);
   query("UPDATE focus_sessions SET ended_at=NOW(),actual_seconds=LEAST(planned_minutes*60,GREATEST(0,TIMESTAMPDIFF(SECOND,started_at,NOW()))),state='finished' WHERE id=? AND user_id=? AND state='running'",[$id,$uid]); redirect('focus');
  case 'lesson_done':
   $id=integer('id',1,2147483647);
   if (!one('SELECT id FROM lessons WHERE id=? AND published=1',[$id])) throw new DomainException('Урок недоступен.');
   query('INSERT IGNORE INTO lesson_progress(user_id,lesson_id) VALUES(?,?)',[$uid,$id]); redirect('learning');
  case 'quiz':
   $id=integer('question_id',1,2147483647); $answer=value('answer',1);
   db()->beginTransaction();
   try {
    $q=one('SELECT q.* FROM quiz_questions q JOIN lessons l ON l.id=q.lesson_id WHERE q.id=? AND l.published=1 FOR UPDATE',[$id]);
    if (!$q || !in_array($answer,['a','b','c'],true)) throw new DomainException('Некорректный ответ.');
    $correct=$answer===$q['correct'];
    query('INSERT INTO quiz_attempts(user_id,question_id,answer,is_correct) VALUES(?,?,?,?)',[$uid,$id,$answer,(int)$correct]);
    db()->commit();
   } catch(Throwable $error) {
    if(db()->inTransaction()) db()->rollBack();
    throw $error;
   }
   flash(($correct?'Верно. ':'Пока неверно. ').$q['explanation']); redirect('learning');
  case 'upload':
   $f=$_FILES['file']??null;
   if (!is_array($f) || !is_int($f['error']??null) || $f['error']!==UPLOAD_ERR_OK || !is_string($f['tmp_name']??null) || !is_uploaded_file($f['tmp_name']) || !is_string($f['name']??null)) throw new DomainException('Выберите корректный файл.');
   $bytes=file_get_contents($f['tmp_name'],false,null,0,1000001);
   if ($bytes===false || !valid_upload_size(strlen($bytes))) throw new DomainException('Выберите файл размером до 1 МБ.');
   $mime=(new finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
   if (!allowed_upload_mime($mime)) throw new DomainException('Поддерживаются PDF, TXT, PNG, JPEG.');
   $name=upload_name($f['name']);
   if (!allowed_upload_extension($name,$mime)) throw new DomainException('Расширение файла не соответствует содержимому.');
   atomic_user($uid,function() use ($uid,$name,$mime,$bytes) {
    $quota=one('SELECT COALESCE(SUM(size_bytes),0) AS total FROM attachments WHERE user_id=?',[$uid]);
    if (!within_upload_quota((int)$quota['total'],strlen($bytes))) throw new DomainException('Лимит файлов — 10 МБ.');
    query('INSERT INTO attachments(user_id,original_name,mime,size_bytes,content) VALUES(?,?,?,?,?)',[$uid,$name,$mime,strlen($bytes),$bytes]);
   });
   redirect('files');
  case 'file_delete':
   $id=integer('id',1,2147483647); owned('attachments',$id,$uid);
   query('DELETE FROM attachments WHERE id=? AND user_id=?',[$id,$uid]); redirect('files');
  case 'profile_save':
   query('UPDATE users SET name=? WHERE id=?',[value('name',120),$uid]); redirect('profile');
  case 'role_change':
   require_user(['admin']); $id=integer('id',1,2147483647); $role=value('role',30);
   if ($id===$uid || !in_array($role,['student','teacher','admin'],true)) throw new DomainException('Нельзя изменить собственную роль.');
   atomic_user($id,function() use($id,$role,$uid) {
    if($role!=='teacher' && one('SELECT id FROM study_groups WHERE teacher_id=? LIMIT 1',[$id])) throw new DomainException('Сначала назначьте группам другого преподавателя.');
    if($role!=='student') query('DELETE FROM group_members WHERE student_id=?',[$id]);
    query('UPDATE users SET role_id=(SELECT id FROM roles WHERE code=?) WHERE id=?',[$role,$id]);
    audit($uid,'role_change',(string)$id);
   }); redirect('admin_users');
  case 'lesson_save':
   require_user(['admin','teacher']); $id=integer('id',1,2147483647);
   query('UPDATE lessons SET title=?,body=?,exercise=? WHERE id=?',[value('title',150),value('body',12000),value('exercise',3000),$id]); audit($uid,'lesson_edit',(string)$id); redirect($u['role']==='admin'?'admin_lessons':'teacher');
  case 'lesson_toggle':
   require_user(['admin']); $id=integer('id',1,2147483647);
   query('UPDATE lessons SET published=1-published WHERE id=?',[$id]); audit($uid,'lesson_visibility',(string)$id); redirect('admin_lessons');
  case 'feedback_reply':
   require_user(['admin']); $id=integer('id',1,2147483647);
   query("UPDATE feedback SET response=?,status='closed' WHERE id=?",[value('response',2000),$id]); audit($uid,'feedback_reply',(string)$id); redirect('admin_feedback');
  default: study_action($action,$u);
 }
}
