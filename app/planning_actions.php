<?php
declare(strict_types=1);

function atomic_user(int $uid, callable $operation): mixed
{
    $db = db();
    $db->beginTransaction();
    try {
        query('SELECT id FROM users WHERE id=? FOR UPDATE', [$uid]);
        $result = $operation();
        $db->commit();
        return $result;
    } catch (Throwable $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $error;
    }
}

function go_to(string $page, array $params = []): never
{
    header('Location: '.url($page, $params), true, 303);
    exit;
}

function limit_request(string $action, string $identifier, int $maximum, int $seconds): void
{
    $address = (string)($_SERVER['REMOTE_ADDR'] ?? 'local');
    $bucket = hash('sha256', $action."\0".$address."\0".$identifier);
    $now = time();
    $db = db();
    $db->beginTransaction();
    try {
        query('INSERT IGNORE INTO request_limits(bucket,window_start,hits) VALUES(?,?,0)', [$bucket, $now]);
        $row = one('SELECT window_start,hits FROM request_limits WHERE bucket=? FOR UPDATE', [$bucket]);
        $expired = $now - (int)$row['window_start'] >= $seconds;
        $hits = $expired ? 0 : (int)$row['hits'];
        if ($hits >= $maximum) {
            $db->commit();
            throw new DomainException('Слишком много запросов. Повторите попытку позднее.');
        }
        query('UPDATE request_limits SET window_start=?,hits=? WHERE bucket=?', [$expired ? $now : $row['window_start'], $hits+1, $bucket]);
        $db->commit();
    } catch (Throwable $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $error;
    }
}

function valid_week(string $value): string
{
    return week_start($value)->format('Y-m-d');
}

function plan_settings(array $input): array
{
    $week = valid_week(scalar_input($input,'week',date('Y-m-d')));
    $start = minute_of_day(scalar_input($input,'start','09:00'));
    $end = minute_of_day(scalar_input($input,'end','19:00'));
    $limits = [
        'daily' => [180, 15, 720],
        'session' => [45, 15, 120],
        'rest' => [10, 0, 30],
    ];
    $result = ['week'=>$week, 'start'=>$start, 'end'=>$end];
    foreach ($limits as $name => [$default, $min, $max]) {
        $number = filter_var($input[$name] ?? $default, FILTER_VALIDATE_INT);
        if ($number === false || $number < $min || $number > $max) {
            throw new DomainException('Проверьте допустимые значения длительности.');
        }
        $result[$name] = $number;
    }
    free_intervals([], $start, $end);
    if ($week < week_start(date('Y-m-d'))->format('Y-m-d') || $week > date('Y-m-d', strtotime('+90 days'))) {
        throw new DomainException('Выберите текущую неделю или ближайшие 90 дней.');
    }
    return $result;
}

function load_plan(int $uid, array $settings): array
{
    $first = $settings['week'];
    $last = validate_day($first)->modify('+6 days')->format('Y-m-d');
    $tasks = rows("SELECT t.*, CASE WHEN COALESCE(s.n,0)>0 THEN s.remaining ELSE t.estimate END AS estimate_left FROM tasks t LEFT JOIN (SELECT task_id,COUNT(*) AS n,SUM(CASE WHEN done=0 THEN minutes ELSE 0 END) AS remaining FROM task_steps GROUP BY task_id) s ON s.task_id=t.id WHERE t.user_id=? AND t.status='open' AND t.due_date<=? ORDER BY t.due_date,t.id", [$uid,$last]);
    foreach ($tasks as &$task) {
        $task['estimate'] = (int)$task['estimate_left'];
    }
    unset($task);
    $blocks = rows('SELECT * FROM schedule_blocks WHERE user_id=? AND day BETWEEN ? AND ? ORDER BY day,start_minute', [$uid, $first, $last]);
    return plan_week($tasks, $blocks, $first, $settings['start'], $settings['end'], $settings['daily'], $settings['session'], $settings['rest'], date('Y-m-d'), minute_of_day(date('H:i')));
}

function own_step(int $uid, int $id): array
{
    $row = one('SELECT s.* FROM task_steps s JOIN tasks t ON t.id=s.task_id WHERE s.id=? AND t.user_id=?', [$id, $uid]);
    if (!$row) {
        throw new DomainException('Этап задачи недоступен.');
    }
    return $row;
}

function own_habit(int $uid, int $id): array
{
    $row = one('SELECT * FROM habits WHERE id=? AND user_id=?', [$id, $uid]);
    if (!$row) {
        throw new DomainException('Привычка недоступна.');
    }
    return $row;
}

function save_step(int $uid): never
{
    $taskId = integer('task_id', 1, 2147483647);
    $id = empty($_POST['id']) ? null : integer('id', 1, 2147483647);
    $title = value('title', 180);
    $minutes = integer('minutes', 1, 720);
    atomic_user($uid, function () use ($uid, $taskId, $id, $title, $minutes) {
        $task = owned('tasks', $taskId, $uid);
        if ($task['status'] === 'done') {
            throw new DomainException('Сначала откройте завершенную задачу.');
        }
        if ($id !== null) {
            $step = own_step($uid, $id);
            if ((int)$step['task_id'] !== $taskId) {
                throw new DomainException('Этап относится к другой задаче.');
            }
            query('UPDATE task_steps SET title=?,minutes=? WHERE id=? AND task_id=?', [$title, $minutes, $id, $taskId]);
        } else {
            $count = one('SELECT COUNT(*) AS n,COALESCE(MAX(position),0) AS last_pos FROM task_steps WHERE task_id=?', [$taskId]);
            if ((int)$count['n'] >= 50) {
                throw new DomainException('Допускается до 50 этапов в одной задаче.');
            }
            query('INSERT INTO task_steps(task_id,title,minutes,position) VALUES(?,?,?,?)', [$taskId, $title, $minutes, (int)$count['last_pos']+1]);
        }
    });
    flash('Этап сохранен.');
    go_to('steps', ['task'=>$taskId]);
}

function mutate_step(int $uid, string $action): never
{
    $id = integer('id', 1, 2147483647);
    $taskId = atomic_user($uid, function () use ($id, $uid, $action) {
        $step = own_step($uid, $id);
        $taskId = (int)$step['task_id'];
        $task = owned('tasks', $taskId, $uid);
        if ($task['status'] === 'done') {
            throw new DomainException('Завершенная задача защищена от изменения этапов.');
        }
        if ($action === 'step_delete') {
            query('DELETE FROM task_steps WHERE id=?', [$id]);
        } elseif ($action === 'step_toggle') {
            $done = 1 - (int)$step['done'];
            query('UPDATE task_steps SET done=?,completed_at=? WHERE id=?', [$done, $done ? date('Y-m-d H:i:s') : null, $id]);
        } else {
            $direction = value('direction', 4);
            if (!in_array($direction, ['up','down'], true)) {
                throw new DomainException('Неизвестное направление.');
            }
            $operator = $direction === 'up' ? '<' : '>';
            $order = $direction === 'up' ? 'DESC' : 'ASC';
            $neighbor = one("SELECT id,position FROM task_steps WHERE task_id=? AND position $operator ? ORDER BY position $order LIMIT 1", [$taskId, $step['position']]);
            if ($neighbor) {
                query('UPDATE task_steps SET position=? WHERE id=?', [$neighbor['position'], $id]);
                query('UPDATE task_steps SET position=? WHERE id=?', [$step['position'], $neighbor['id']]);
            }
        }
        return $taskId;
    });
    go_to('steps', ['task'=>$taskId]);
}

function save_habit(int $uid): never
{
    $title = value('title', 150);
    $days = $_POST['days'] ?? [];
    if (!is_array($days)) {
        throw new DomainException('Выберите дни недели.');
    }
    $mask = week_mask($days);
    $start = date_value('start_date');
    if ($start < date('Y-m-d') || $start > date('Y-m-d', strtotime('+90 days'))) {
        throw new DomainException('Дата начала должна быть в ближайшие 90 дней.');
    }
    atomic_user($uid, function () use ($uid, $title, $mask, $start) {
        $count = one('SELECT COUNT(*) AS n FROM habits WHERE user_id=? AND archived=0', [$uid]);
        if ((int)$count['n'] >= 20) {
            throw new DomainException('Максимум 20 активных привычек.');
        }
        query('INSERT INTO habits(user_id,title,weekdays,start_date) VALUES(?,?,?,?)', [$uid, $title, $mask, $start]);
    });
    flash('Привычка создана.');
    redirect('habits');
}

function check_habit(int $uid): never
{
    $id = integer('id', 1, 2147483647);
    $day = date_value('day');
    atomic_user($uid, function () use ($uid, $id, $day) {
        $habit = own_habit($uid, $id);
        if ($habit['archived'] || $day > date('Y-m-d') || $day < date('Y-m-d', strtotime('-90 days')) || !habit_due((int)$habit['weekdays'], $habit['start_date'], $day)) {
            throw new DomainException('Отметка недоступна для выбранного дня.');
        }
        if (one('SELECT habit_id FROM habit_checks WHERE habit_id=? AND day=?', [$id, $day])) {
            query('DELETE FROM habit_checks WHERE habit_id=? AND day=?', [$id, $day]);
        } else {
            query('INSERT INTO habit_checks(habit_id,day) VALUES(?,?)', [$id, $day]);
        }
    });
    go_to('habits', ['week'=>valid_week($day)]);
}

function save_weekly_review(int $uid): never
{
    $week = valid_week(date_value('week'));
    if ($week > date('Y-m-d') || $week < date('Y-m-d', strtotime('-365 days'))) {
        throw new DomainException('Выберите прошедшую или текущую неделю.');
    }
    $scores = [];
    foreach (['planning','priorities','focus','recovery'] as $key) {
        $scores[$key] = integer($key, 1, 5);
    }
    review_metrics($scores);
    $reflection = value('reflection', 4000);
    $goal = value('next_goal', 500);
    query('INSERT INTO weekly_reviews(user_id,week_start,planning,priorities,focus,recovery,reflection,next_goal) VALUES(?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE planning=VALUES(planning),priorities=VALUES(priorities),focus=VALUES(focus),recovery=VALUES(recovery),reflection=VALUES(reflection),next_goal=VALUES(next_goal)', [$uid, $week, ...array_values($scores), $reflection, $goal]);
    flash('Итоги недели сохранены.');
    go_to('weekly_review', ['week'=>$week]);
}

function save_note(int $uid): never
{
    $id = empty($_POST['id']) ? null : integer('id', 1, 2147483647);
    $lesson = integer('lesson_id', 1, 2147483647);
    $title = value('title', 180);
    $body = value('body', 5000);
    if (!one('SELECT id FROM lessons WHERE id=? AND published=1', [$lesson])) {
        throw new DomainException('Учебный материал недоступен.');
    }
    if ($id !== null) {
        if (!one('SELECT id FROM learning_notes WHERE id=? AND user_id=?', [$id, $uid])) {
            throw new DomainException('Заметка недоступна.');
        }
        query('UPDATE learning_notes SET lesson_id=?,title=?,body=? WHERE id=? AND user_id=?', [$lesson, $title, $body, $id, $uid]);
    } else {
        atomic_user($uid, function () use ($uid, $lesson, $title, $body) {
            $count = one('SELECT COUNT(*) AS n FROM learning_notes WHERE user_id=?', [$uid]);
            if ((int)$count['n'] >= 200) {
                throw new DomainException('Лимит заметок исчерпан.');
            }
            query('INSERT INTO learning_notes(user_id,lesson_id,title,body) VALUES(?,?,?,?)', [$uid, $lesson, $title, $body]);
        });
    }
    flash('Конспект сохранен.');
    redirect('notes');
}

function question_values(): array
{
    $question = value('question', 250);
    $options = [];
    foreach (['a','b','c'] as $letter) {
        $options[$letter] = value('option_'.$letter, 200);
    }
    if (count(array_unique($options)) !== 3) {
        throw new DomainException('Варианты ответа должны различаться.');
    }
    $correct = value('correct', 1);
    if (!isset($options[$correct])) {
        throw new DomainException('Укажите правильный ответ.');
    }
    return [$question, ...array_values($options), $correct, value('explanation', 250)];
}

function save_question(array $u): never
{
    require_user(['teacher','admin']);
    $uid = (int)$u['id'];
    $lesson = integer('lesson_id', 1, 2147483647);
    $id = empty($_POST['id']) ? null : integer('id', 1, 2147483647);
    $fields = question_values();
    $db = db();
    $db->beginTransaction();
    try {
        if (!one('SELECT id FROM lessons WHERE id=? FOR UPDATE', [$lesson])) {
            throw new DomainException('Урок не найден.');
        }
        if ($id) {
            $q = one('SELECT id FROM quiz_questions WHERE id=? AND lesson_id=? FOR UPDATE', [$id, $lesson]);
            if (!$q || one('SELECT id FROM quiz_attempts WHERE question_id=? LIMIT 1', [$id])) {
                throw new DomainException('Нельзя изменять вопрос, по которому уже есть ответы. Создайте новый вопрос.');
            }
            query('UPDATE quiz_questions SET question=?,option_a=?,option_b=?,option_c=?,correct=?,explanation=? WHERE id=? AND lesson_id=?', [...$fields, $id, $lesson]);
        } else {
            $count = one('SELECT COUNT(*) AS n FROM quiz_questions WHERE lesson_id=?', [$lesson]);
            if ((int)$count['n'] >= 30) {
                throw new DomainException('В одном уроке допускается до 30 вопросов.');
            }
            query('INSERT INTO quiz_questions(question,option_a,option_b,option_c,correct,explanation,lesson_id) VALUES(?,?,?,?,?,?,?)', [...$fields, $lesson]);
        }
        audit($uid, 'question_save', (string)$lesson);
        $db->commit();
    } catch (Throwable $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $error;
    }
    flash('Контрольный вопрос сохранен.');
    go_to('questions', ['lesson'=>$lesson]);
}

function enhanced_action(string $action, array $u): never
{
    $uid = (int)$u['id'];
    switch ($action) {
        case 'plan_apply':
            $settings = plan_settings($_POST);
            $total = atomic_user($uid, function () use ($uid, $settings) {
                $plan = load_plan($uid, $settings);
                foreach ($plan['slots'] as $slot) {
                    query("INSERT INTO schedule_blocks(user_id,task_id,title,day,start_minute,end_minute,kind) VALUES(?,?,?,?,?,?,'study')", [$uid,$slot['task_id'],$slot['title'],$slot['day'],$slot['start_minute'],$slot['end_minute']]);
                }
                return count($plan['slots']);
            });
            flash('Добавлено учебных интервалов: '.$total.'. План пересчитан перед сохранением.');
            go_to('schedule', ['week'=>$settings['week']]);
        case 'step_save':
            save_step($uid);
        case 'step_delete':
        case 'step_toggle':
        case 'step_move':
            mutate_step($uid, $action);
        case 'habit_save':
            save_habit($uid);
        case 'habit_check':
            check_habit($uid);
        case 'habit_archive':
            $id = integer('id', 1, 2147483647);
            own_habit($uid, $id);
            query('UPDATE habits SET archived=1 WHERE id=? AND user_id=?', [$id, $uid]);
            redirect('habits');
        case 'weekly_review_save':
            save_weekly_review($uid);
        case 'note_save':
            save_note($uid);
        case 'note_delete':
            query('DELETE FROM learning_notes WHERE id=? AND user_id=?', [integer('id',1,2147483647),$uid]);
            redirect('notes');
        case 'question_save':
            save_question($u);
        case 'limits_cleanup':
            require_user(['admin']);
            $removed = query('DELETE FROM request_limits WHERE window_start<?', [time()-86400])->rowCount();
            audit($uid, 'limits_cleanup', (string)$removed);
            flash('Удалено устаревших счетчиков: '.$removed.'.');
            redirect('admin_security');
        default:
            throw new DomainException('Неизвестное действие.');
    }
}
