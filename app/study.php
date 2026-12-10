<?php
declare(strict_types=1);

function minute_of_day(string $time): int
{
    if (!preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D', $time)) {
        throw new DomainException('Укажите время в формате ЧЧ:ММ.');
    }
    [$hour, $minute] = array_map('intval', explode(':', $time));
    return 60 * $hour + $minute;
}

function clock_label(int $minute): string
{
    return sprintf('%02d:%02d', intdiv($minute, 60), $minute % 60);
}

function week_start(string $day): DateTimeImmutable
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $day);
    if (!$date || $date->format('Y-m-d') !== $day) {
        throw new DomainException('Некорректная дата недели.');
    }
    return $date->modify('monday this week');
}

function overlapping(int $start, int $end, int $otherStart, int $otherEnd): bool
{
    return $start < $otherEnd && $end > $otherStart;
}

function duration_delta(int $planned, int $actual): int
{
    return $actual - $planned;
}

function completion_rate(int $completed, int $total): int
{
    return $total > 0 ? (int)round(100 * $completed / $total) : 0;
}

function block_types(): array
{
    return [
        'study' => 'Самостоятельная работа',
        'class' => 'Занятие',
        'break' => 'Перерыв',
        'personal' => 'Личное время',
    ];
}

function submission_states(): array
{
    return [
        'pending' => 'На проверке',
        'revision' => 'Требуется доработка',
        'accepted' => 'Принято',
    ];
}

function study_action(string $action, array $u): void
{
    $uid = (int)$u['id'];
    switch ($action) {
        case 'block_save':
            $id = empty($_POST['id']) ? null : integer('id', 1, 2147483647);
            $title = value('title');
            $day = date_value('day');
            $start = minute_of_day(value('start', 5));
            $end = minute_of_day(value('end', 5));
            $kind = value('kind', 20);
            if ($end <= $start) {
                throw new DomainException('Окончание должно быть позже начала.');
            }
            if (!isset(block_types()[$kind])) {
                throw new DomainException('Выберите тип интервала.');
            }
            db()->beginTransaction();
            try {
                query('SELECT id FROM users WHERE id=? FOR UPDATE', [$uid]);
                $task = optional_owned('tasks', 'task_id', $uid);
                if ($id && !one('SELECT id FROM schedule_blocks WHERE id=? AND user_id=?', [$id, $uid])) {
                    throw new DomainException('Интервал недоступен.');
                }
                $conflict = one('SELECT title FROM schedule_blocks WHERE user_id=? AND day=? AND start_minute<? AND end_minute>? AND id<>?', [$uid, $day, $end, $start, $id ?? 0]);
                if ($conflict) {
                    throw new DomainException('Пересечение с интервалом «'.$conflict['title'].'».');
                }
                $fields = [$task, $title, $day, $start, $end, $kind];
                if ($id) {
                    query('UPDATE schedule_blocks SET task_id=?,title=?,day=?,start_minute=?,end_minute=?,kind=? WHERE id=? AND user_id=?', [...$fields, $id, $uid]);
                } else {
                    query('INSERT INTO schedule_blocks(task_id,title,day,start_minute,end_minute,kind,user_id) VALUES(?,?,?,?,?,?,?)', [...$fields, $uid]);
                }
                db()->commit();
            } catch (Throwable $e) {
                if (db()->inTransaction()) {
                    db()->rollBack();
                }
                throw $e;
            }
            flash('Интервал сохранен.');
            header('Location: '.url('schedule', ['week'=>$day]), true, 303);
            exit;
        case 'block_delete':
            $id = integer('id', 1, 2147483647);
            atomic_user($uid,function() use($id,$uid) {
                query('DELETE FROM schedule_blocks WHERE id=? AND user_id=?', [$id, $uid]);
            });
            redirect('schedule');
        case 'reflection_save':
            $day = date_value('day');
            if ($day > date('Y-m-d')) {
                throw new DomainException('Дневник заполняется за прошедший или текущий день.');
            }
            $plan = integer('planned_minutes', 0, 1440);
            $actual = integer('actual_minutes', 0, 1440);
            $distraction = value('distraction', 500);
            $next = value('next_step', 500);
            query('INSERT INTO reflections(user_id,day,planned_minutes,actual_minutes,distraction,next_step) VALUES(?,?,?,?,?,?) ON DUPLICATE KEY UPDATE planned_minutes=VALUES(planned_minutes),actual_minutes=VALUES(actual_minutes),distraction=VALUES(distraction),next_step=VALUES(next_step)', [$uid, $day, $plan, $actual, $distraction, $next]);
            flash('Запись дневника сохранена.');
            redirect('journal');
        case 'reflection_delete':
            query('DELETE FROM reflections WHERE id=? AND user_id=?', [integer('id', 1, 2147483647), $uid]);
            redirect('journal');
        case 'submission_save':
            require_user(['student']);
            $lesson = integer('lesson_id', 1, 2147483647);
            $answer = value('answer', 5000);
            db()->beginTransaction();
            try {
                if (!one('SELECT id FROM lessons WHERE id=? AND published=1 FOR UPDATE', [$lesson])) {
                    throw new DomainException('Учебный материал недоступен.');
                }
                $previous = one('SELECT id,state FROM submissions WHERE user_id=? AND lesson_id=? FOR UPDATE', [$uid, $lesson]);
                if ($previous && $previous['state'] === 'accepted') {
                    throw new DomainException('Принятая работа больше не редактируется.');
                }
                query("INSERT INTO submissions(user_id,lesson_id,answer) VALUES(?,?,?) ON DUPLICATE KEY UPDATE answer=VALUES(answer),state='pending',score=NULL,reviewer_id=NULL,review=NULL,reviewed_at=NULL,submitted_at=CURRENT_TIMESTAMP", [$uid, $lesson, $answer]);
                $saved=one('SELECT id FROM submissions WHERE user_id=? AND lesson_id=?',[$uid,$lesson]);
                record_submission_event((int)$saved['id'],$uid,$previous?'resubmitted':'submitted');
                db()->commit();
            } catch (Throwable $e) {
                if (db()->inTransaction()) db()->rollBack();
                throw $e;
            }
            flash('Практическая работа передана преподавателю.');
            redirect('practice');
        case 'submission_review':
            require_user(['teacher','admin']);
            $id = integer('id', 1, 2147483647);
            $state = value('state', 20);
            $score = integer('score', 0, 10);
            $review = value('review', 2000);
            if (!in_array($state, ['accepted','revision'], true)) {
                throw new DomainException('Укажите результат проверки.');
            }
            if ($state === 'accepted' && $score < 6) {
                throw new DomainException('Для принятия необходимо не менее 6 баллов.');
            }
            [$scope,$scopeParams]=group_scope($u,'submissions.user_id');
            db()->beginTransaction();
            try {
            $changed = query("UPDATE submissions SET state=?,score=?,review=?,reviewer_id=?,reviewed_at=NOW() WHERE id=? AND state='pending' AND $scope AND EXISTS (SELECT 1 FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=submissions.user_id AND r.code='student')", [$state, $score, $review, $uid, $id,...$scopeParams])->rowCount();
            if (!$changed) {
                throw new DomainException('Работа уже проверена или недоступна.');
            }
            record_submission_event($id,$uid,$state,$score,$review);
            audit($uid, 'submission_review', (string)$id);
            db()->commit();
            } catch(Throwable $e) {
                if(db()->inTransaction()) db()->rollBack();
                throw $e;
            }
            flash('Результат проверки сохранен.');
            redirect('review_work');
        case 'password_change':
            $old = password_input('old_password');
            $new = password_input('new_password');
            $repeat = password_input('repeat_password');
            $row = one('SELECT password_hash FROM users WHERE id=?', [$uid]);
            if (!$row || !password_verify($old, $row['password_hash'])) {
                throw new DomainException('Текущий пароль введен неверно.');
            }
            if (strlen($new) < 10 || strlen($new) > 72 || $new !== $repeat) {
                throw new DomainException('Новый пароль должен содержать от 10 до 72 байт и совпадать с повтором.');
            }
            $hash=password_hash($new,PASSWORD_DEFAULT);
            $changed=query('UPDATE users SET password_hash=? WHERE id=? AND password_hash=?',[$hash,$uid,$row['password_hash']])->rowCount();
            if (!$changed) throw new DomainException('Пароль уже изменен. Войдите заново.');
            session_regenerate_id(true);
            $_SESSION['auth_stamp']=session_stamp($hash);
            unset($_SESSION['csrf']);
            audit($uid, 'password_change');
            flash('Пароль изменен.');
            redirect('profile');
    }
    enhanced_action($action, $u);
}
