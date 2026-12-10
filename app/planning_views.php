<?php
declare(strict_types=1);

function form_intro(string $heading, string $description): void
{
    ?>
    <section class="section-intro">
        <h2><?=h($heading)?></h2>
        <p><?=h($description)?></p>
    </section>
    <?php
}

function score_card(string $label, mixed $value, string $detail): void
{
    ?>
    <article class="panel metric-card">
        <span><?=h($label)?></span>
        <strong><?=h($value)?></strong>
        <small><?=h($detail)?></small>
    </article>
    <?php
}

function date_navigation(string $page, string $week): void
{
    $date = validate_day($week);
    ?>
    <nav class="week-toolbar toolbar" aria-label="Выбор недели">
        <a class="outline-button" href="<?=h(url($page,['week'=>$date->modify('-7 days')->format('Y-m-d')]))?>">← Предыдущая</a>
        <strong><?=h($date->format('d.m.Y'))?> — <?=h($date->modify('+6 days')->format('d.m.Y'))?></strong>
        <a class="outline-button" href="<?=h(url($page,['week'=>$date->modify('+7 days')->format('Y-m-d')]))?>">Следующая →</a>
        <a href="<?=h(url($page))?>">Сегодня</a>
    </nav>
    <?php
}

function render_smart_plan(int $uid): void
{
    $settings = plan_settings($_GET);
    $plan = load_plan($uid, $settings);
    $total = array_sum(array_map(fn($slot) => $slot['end_minute'] - $slot['start_minute'], $plan['slots']));
    $missing = array_sum(array_column($plan['unplaced'], 'minutes'));
    form_intro('Распределите учебную нагрузку', 'Алгоритм выбирает свободные промежутки календаря, учитывает сроки, важность задач, уже назначенные занятия и дневной лимит. Сначала изучите предложенный план, затем сохраните его.');
    ?>
    <form method="get" class="form plan-settings">
        <?php hidden_field('page','smart_plan'); ?>
        <div class="form-pair">
            <?php field('week','Дата выбранной недели','date',$settings['week']); ?>
            <?php field('daily','Лимит учебы, мин/день','number',$settings['daily'],'min="15" max="720"'); ?>
        </div>
        <div class="form-pair">
            <?php field('start','Начало рабочего дня','time',clock_label($settings['start'])); ?>
            <?php field('end','Конец рабочего дня','time',clock_label($settings['end'])); ?>
        </div>
        <div class="form-pair">
            <?php field('session','Длительность интервала, мин','number',$settings['session'],'min="15" max="120"'); ?>
            <?php field('rest','Перерыв, мин','number',$settings['rest'],'min="0" max="30"'); ?>
        </div>
        <button>Пересчитать предложение</button>
    </form>
    <div class="cards">
        <?php score_card('Новые интервалы',count($plan['slots']),'Запланированные блоки'); ?>
        <?php score_card('Распределено',$total.' мин','Дополнительная учебная нагрузка'); ?>
        <?php score_card('Не распределено',$missing.' мин','Проверьте сроки или дневной лимит'); ?>
    </div>
    <section class="panel">
        <h2>Предварительный план</h2>
        <?php empty_note($plan['slots'],'Нет новых подходящих интервалов. Создайте задачи со сроками на эту неделю или измените параметры.'); ?>
        <?php if ($plan['slots']): ?>
            <div class="scroll-table">
                <table>
                    <thead>
                        <tr><th>Дата</th><th>Время</th><th>Задача</th><th>Минуты</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($plan['slots'] as $slot): ?>
                            <tr>
                                <td><?=h($slot['day'])?></td>
                                <td><?=h(clock_label($slot['start_minute']))?>–<?=h(clock_label($slot['end_minute']))?></td>
                                <td><?=h($slot['title'])?></td>
                                <td><?=$slot['end_minute']-$slot['start_minute']?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php start_form('plan_apply'); ?>
            <?php foreach ($settings as $key=>$val): ?>
                <?php hidden_field($key,in_array($key,['start','end'],true)?clock_label($val):$val); ?>
            <?php endforeach; ?>
            <p class="muted">При сохранении алгоритм повторно проверит актуальный календарь. Перерывы оставляются свободными, но не добавляются отдельными записями.</p>
            <?php end_form('Добавить интервалы в календарь'); ?>
        <?php endif; ?>
    </section>
    <?php if ($plan['unplaced']): ?>
        <section class="panel attention">
            <h2>Задачи, которым не хватило времени</h2>
            <ul class="plain-list">
                <?php foreach ($plan['unplaced'] as $task): ?>
                    <li>
                        <strong><?=h($task['title'])?></strong>
                        <span><?=h($task['due_date'])?> · остаток <?=$task['minutes']?> мин</span>
                    </li>
                <?php endforeach; ?>
            </ul>
            <p>Просроченные задачи не переносятся автоматически. Уточните сроки вручную.</p>
        </section>
    <?php endif;
}

function render_steps(int $uid): void
{
    $taskId = filter_var($_GET['task'] ?? null, FILTER_VALIDATE_INT);
    $tasks = rows('SELECT id,title,status FROM tasks WHERE user_id=? ORDER BY due_date,id',[$uid]);
    ?>
    <form method="get" class="form">
        <?php hidden_field('page','steps'); ?>
        <?php $options=[''=>'Выберите задачу']; foreach ($tasks as $task) $options[$task['id']]=$task['title']; ?>
        <?php select_field('task','Учебная задача',$options,$taskId); ?>
        <button>Открыть этапы</button>
    </form>
    <?php
    if (!$taskId) {
        empty_note($tasks,'Создайте первую учебную задачу в планировщике.');
        return;
    }
    $task = owned('tasks',$taskId,$uid);
    $steps = rows('SELECT * FROM task_steps WHERE task_id=? ORDER BY position,id',[$taskId]);
    $summary = step_summary($steps);
    $edit = null;
    if (!empty($_GET['edit'])) {
        $edit = own_step($uid,(int)$_GET['edit']);
        if ((int)$edit['task_id'] !== $taskId) {
            throw new DomainException('Этап относится к другой задаче.');
        }
    }
    ?>
    <section class="panel">
        <h2><?=h($task['title'])?></h2>
        <p>Срок <?=h($task['due_date'])?> · выполнено <?=$summary['done']?> из <?=$summary['total']?> этапов</p>
        <progress max="100" value="<?=$summary['percent']?>" aria-label="Выполнение этапов"></progress>
        <div class="cards step-metrics">
            <?php score_card('Сумма оценок',$summary['minutes'].' мин','По всем этапам'); ?>
            <?php score_card('Осталось',$summary['remaining'].' мин','По невыполненным этапам'); ?>
        </div>
        <?php empty_note($steps,'Разбейте большую задачу на конкретные действия.'); ?>
        <ol class="step-list">
            <?php foreach ($steps as $index=>$step): ?>
                <li class="step-row <?=$step['done']?'step-done':''?>">
                    <div>
                        <strong><?=h($step['title'])?></strong>
                        <span><?=$step['minutes']?> мин · <?=$step['done']?'Готово':'В работе'?></span>
                    </div>
                    <?php if ($task['status'] !== 'done'): ?>
                        <div class="row-actions">
                            <?=action_form('step_toggle',['id'=>$step['id']],$step['done']?'Вернуть':'Готово')?>
                            <?php if ($index>0): ?>
                                <?=action_form('step_move',['id'=>$step['id'],'direction'=>'up'],'↑')?>
                            <?php endif; ?>
                            <?php if ($index<count($steps)-1): ?>
                                <?=action_form('step_move',['id'=>$step['id'],'direction'=>'down'],'↓')?>
                            <?php endif; ?>
                            <a href="<?=h(url('steps',['task'=>$taskId,'edit'=>$step['id']]))?>">Изменить</a>
                            <?=action_form('step_delete',['id'=>$step['id']],'Удалить')?>
                        </div>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ol>
        <?php if ($task['status'] !== 'done'): ?>
            <h3><?=$edit?'Изменение этапа':'Новый этап'?></h3>
            <?php start_form('step_save'); ?>
            <?php hidden_field('task_id',$taskId); ?>
            <?php if ($edit) hidden_field('id',$edit['id']); ?>
            <?php field('title','Конкретное действие','text',$edit['title']??'','maxlength="180"'); ?>
            <?php field('minutes','Оценка времени, мин','number',$edit['minutes']??25,'min="1" max="720"'); ?>
            <?php end_form('Сохранить этап'); ?>
            <?php if ($edit): ?><a href="<?=h(url('steps',['task'=>$taskId]))?>">Отменить редактирование</a><?php endif; ?>
        <?php else: ?>
            <p class="muted">Чтобы изменить этапы, верните задачу в работу.</p>
        <?php endif; ?>
    </section>
    <?php
}

function render_habits(int $uid): void
{
    $week = week_start((string)($_GET['week']??date('Y-m-d')));
    $first = $week->format('Y-m-d');
    $last = $week->modify('+6 days')->format('Y-m-d');
    $today = date('Y-m-d');
    $days = ['Пн','Вт','Ср','Чт','Пт','Сб','Вс'];
    $habits = rows('SELECT * FROM habits WHERE user_id=? AND archived=0 ORDER BY id',[$uid]);
    form_intro('Небольшие повторяемые действия','Выберите дни, когда вы хотите повторять полезное действие. Отмечайте факт выполнения, а не намерение.');
    date_navigation('habits',$first);
    ?>
    <section class="panel">
        <h2>Трекер недели</h2>
        <?php empty_note($habits,'Активных привычек пока нет.'); ?>
        <?php foreach ($habits as $habit): ?>
            <?php
            $checks = array_column(rows('SELECT day FROM habit_checks WHERE habit_id=? AND day BETWEEN ? AND ?',[$habit['id'],$first,$last]),'day');
            $summary = $first <= $today ? habit_summary($habit,$checks,$first,min($last,$today)) : ['rate'=>0,'done'=>0,'planned'=>0,'streak'=>0];
            ?>
            <article class="habit-item">
                <div class="habit-title">
                    <div>
                        <h3><?=h($habit['title'])?></h3>
                        <span class="muted">С <?=h($habit['start_date'])?> · <?=$summary['done']?> / <?=$summary['planned']?> · <?=$summary['rate']?>%</span>
                    </div>
                    <?=action_form('habit_archive',['id'=>$habit['id']],'В архив')?>
                </div>
                <div class="habit-grid">
                    <?php foreach ($days as $index=>$label): ?>
                        <?php $day=$week->modify('+'.$index.' days')->format('Y-m-d'); $checked=in_array($day,$checks,true); ?>
                        <div class="habit-cell <?=$checked?'checked':''?>">
                            <small><?=h($label)?> <?=h(substr($day,8,2))?></small>
                            <?php if (!habit_due((int)$habit['weekdays'],$habit['start_date'],$day)): ?>
                                <span aria-label="Не запланировано">—</span>
                            <?php elseif ($day>$today || $day<date('Y-m-d',strtotime('-90 days'))): ?>
                                <span aria-label="Отметка недоступна">·</span>
                            <?php else: ?>
                                <?=action_form('habit_check',['id'=>$habit['id'],'day'=>$day],$checked?'✓':'Отметить')?>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
                <progress max="100" value="<?=$summary['rate']?>" aria-label="Доля выполненных привычек"></progress>
            </article>
        <?php endforeach; ?>
    </section>
    <section class="panel">
        <h2>Добавить привычку</h2>
        <?php start_form('habit_save'); ?>
        <?php field('title','Действие','text','','maxlength="150" placeholder="Например, планировать завтра"'); ?>
        <?php field('start_date','Начать с','date',$today,'min="'.h($today).'"'); ?>
        <fieldset>
            <legend>Дни повторения</legend>
            <div class="weekday-select">
                <?php foreach ($days as $index=>$label): ?>
                    <label class="radio">
                        <input type="checkbox" name="days[]" value="<?=$index+1?>" <?=$index<5?'checked':''?>>
                        <?=h($label)?>
                    </label>
                <?php endforeach; ?>
            </div>
        </fieldset>
        <?php end_form('Создать привычку'); ?>
    </section>
    <section class="panel">
        <h2>Архив привычек</h2>
        <?php $archived=rows('SELECT * FROM habits WHERE user_id=? AND archived=1 ORDER BY id DESC LIMIT 50',[$uid]); ?>
        <?php empty_note($archived,'Архив пуст.'); ?>
        <?php foreach ($archived as $habit): ?>
            <p><?=h($habit['title'])?> · с <?=h($habit['start_date'])?></p>
        <?php endforeach; ?>
    </section>
    <?php
}

function render_weekly_review(int $uid): void
{
    $week = valid_week((string)($_GET['week']??date('Y-m-d')));
    $row = one('SELECT * FROM weekly_reviews WHERE user_id=? AND week_start=?',[$uid,$week]);
    $labels = [
        'planning'=>'Составление плана',
        'priorities'=>'Выбор приоритетов',
        'focus'=>'Концентрация',
        'recovery'=>'Отдых и перерывы',
    ];
    $scale = [1=>'1 — не получилось',2=>'2 — редко',3=>'3 — иногда',4=>'4 — часто',5=>'5 — стабильно'];
    form_intro('Итоги недели','Это инструмент самоанализа, а не психологическая диагностика. Сопоставьте оценку с конкретными событиями недели.');
    date_navigation('weekly_review',$week);
    if ($row) {
        $metrics = review_metrics($row);
        ?>
        <div class="cards">
            <?php score_card('Средняя самооценка',number_format($metrics['average'],2,',','').' / 5','По четырем аспектам'); ?>
            <?php score_card('Направления улучшения',count($metrics['weak']),'Аспекты с минимальной оценкой'); ?>
        </div>
        <section class="panel">
            <h2>Рекомендации на следующую неделю</h2>
            <?php foreach ($metrics['weak'] as $label=>$advice): ?>
                <p><strong><?=h($label)?>:</strong> <?=h($advice)?></p>
            <?php endforeach; ?>
        </section>
        <?php
    }
    if ($week <= date('Y-m-d') && $week >= date('Y-m-d',strtotime('-365 days'))) {
        start_form('weekly_review_save');
        hidden_field('week',$week);
        foreach ($labels as $key=>$label) {
            select_field($key,$label,$scale,$row[$key]??3);
        }
        area('reflection','Что получилось и что помешало?',$row['reflection']??'',4000);
        area('next_goal','Одно конкретное изменение на следующую неделю',$row['next_goal']??'',500);
        end_form('Сохранить самооценку');
    }
    ?>
    <section class="panel">
        <h2>История самооценки</h2>
        <?php $history=rows('SELECT * FROM weekly_reviews WHERE user_id=? ORDER BY week_start DESC LIMIT 12',[$uid]); ?>
        <?php empty_note($history,'Заполните первый итог недели.'); ?>
        <?php foreach ($history as $item): ?>
            <?php $metric=review_metrics($item); ?>
            <div class="history-row">
                <a href="<?=h(url('weekly_review',['week'=>$item['week_start']]))?>"><?=h($item['week_start'])?></a>
                <progress max="5" value="<?=h($metric['average'])?>" aria-label="Средняя оценка"></progress>
                <strong><?=h(number_format($metric['average'],2,',',''))?></strong>
            </div>
        <?php endforeach; ?>
    </section>
    <?php
}

function render_notes(int $uid): void
{
    $lessons = rows('SELECT id,title FROM lessons WHERE published=1 ORDER BY id');
    $options = [];
    foreach ($lessons as $lesson) {
        $options[$lesson['id']] = $lesson['title'];
    }
    $edit = null;
    if (!empty($_GET['edit'])) {
        $edit = one('SELECT * FROM learning_notes WHERE id=? AND user_id=?',[(int)$_GET['edit'],$uid]);
        if (!$edit) {
            throw new DomainException('Заметка не найдена.');
        }
    }
    $filter = (int)($_GET['lesson']??0);
    $params = [$uid];
    $sql = 'SELECT n.*,l.title AS lesson_title FROM learning_notes n JOIN lessons l ON l.id=n.lesson_id WHERE n.user_id=?';
    if ($filter>0) {
        $sql .= ' AND n.lesson_id=?';
        $params[] = $filter;
    }
    $notes = rows($sql.' ORDER BY n.updated_at DESC,n.id DESC LIMIT 200',$params);
    form_intro('Личный конспект','Сохраняйте примеры применения метода, свои вопросы и идеи. Заметки видны только владельцу.');
    ?>
    <form method="get" class="form">
        <?php hidden_field('page','notes'); ?>
        <?php select_field('lesson','Фильтр по уроку',[0=>'Все уроки']+$options,$filter); ?>
        <button>Показать</button>
    </form>
    <section class="panel">
        <h2><?=$edit?'Редактировать заметку':'Создать заметку'?></h2>
        <?php if ($options): ?>
            <?php start_form('note_save'); ?>
            <?php if ($edit) hidden_field('id',$edit['id']); ?>
            <?php select_field('lesson_id','Учебный материал',$options,$edit['lesson_id']??$filter); ?>
            <?php field('title','Заголовок','text',$edit['title']??'','maxlength="180"'); ?>
            <?php area('body','Текст конспекта',$edit['body']??'',5000); ?>
            <?php end_form('Сохранить заметку'); ?>
            <?php if ($edit): ?><a href="<?=h(url('notes'))?>">Отмена</a><?php endif; ?>
        <?php else: ?>
            <p>Нет опубликованных уроков.</p>
        <?php endif; ?>
    </section>
    <div class="cards note-grid">
        <?php empty_note($notes,'Заметки не найдены.'); ?>
        <?php foreach ($notes as $note): ?>
            <article class="panel note-card">
                <small><?=h($note['lesson_title'])?> · <?=h($note['updated_at'])?></small>
                <h2><?=h($note['title'])?></h2>
                <p><?=nl2br(h($note['body']))?></p>
                <div class="row-actions">
                    <a href="<?=h(url('notes',['edit'=>$note['id']]))?>">Изменить</a>
                    <?=action_form('note_delete',['id'=>$note['id']],'Удалить')?>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
    <?php
}

function render_question_editor(): void
{
    $lessons = rows('SELECT id,title FROM lessons ORDER BY id');
    $options = array_column($lessons,'title','id');
    $lesson = (int)($_GET['lesson']??0);
    if (!$lesson && $options) {
        $lesson = (int)array_key_first($options);
    }
    if (!isset($options[$lesson])) {
        echo '<p>Добавьте учебный материал.</p>';
        return;
    }
    $questions = rows('SELECT q.*, (SELECT COUNT(*) FROM quiz_attempts a WHERE a.question_id=q.id) AS answers FROM quiz_questions q WHERE q.lesson_id=? ORDER BY q.id',[$lesson]);
    $edit = null;
    if (!empty($_GET['edit'])) {
        $edit = one('SELECT * FROM quiz_questions WHERE id=? AND lesson_id=?',[(int)$_GET['edit'],$lesson]);
        if (!$edit || one('SELECT id FROM quiz_attempts WHERE question_id=? LIMIT 1',[$edit['id']])) {
            throw new DomainException('Вопрос недоступен для редактирования.');
        }
    }
    ?>
    <form method="get" class="form">
        <?php hidden_field('page','questions'); ?>
        <?php select_field('lesson','Урок',$options,$lesson); ?>
        <button>Открыть вопросы</button>
    </form>
    <section class="panel">
        <h2><?=$edit?'Изменение вопроса':'Новый контрольный вопрос'?></h2>
        <p>Три различных ответа, один правильный. Объяснение показывается студенту после ответа.</p>
        <?php start_form('question_save'); ?>
        <?php hidden_field('lesson_id',$lesson); ?>
        <?php if ($edit) hidden_field('id',$edit['id']); ?>
        <?php area('question','Формулировка',$edit['question']??'',250); ?>
        <?php foreach (['a','b','c'] as $letter): ?>
            <?php field('option_'.$letter,'Вариант '.strtoupper($letter),'text',$edit['option_'.$letter]??'','maxlength="200"'); ?>
        <?php endforeach; ?>
        <?php select_field('correct','Правильный ответ',['a'=>'A','b'=>'B','c'=>'C'],$edit['correct']??'a'); ?>
        <?php area('explanation','Объяснение',$edit['explanation']??'',250); ?>
        <?php end_form('Сохранить вопрос'); ?>
    </section>
    <section class="panel">
        <h2>Банк вопросов: <?=h($options[$lesson])?></h2>
        <?php empty_note($questions,'Вопросов пока нет.'); ?>
        <?php foreach ($questions as $question): ?>
            <article class="question-item">
                <h3><?=h($question['question'])?></h3>
                <?php foreach (['a','b','c'] as $letter): ?>
                    <p class="<?=$letter===$question['correct']?'correct-answer':''?>"><?=strtoupper($letter)?>. <?=h($question['option_'.$letter])?></p>
                <?php endforeach; ?>
                <p class="muted"><?=h($question['explanation'])?></p>
                <p>Ответов: <?=$question['answers']?></p>
                <?php if ((int)$question['answers']===0): ?>
                    <a href="<?=h(url('questions',['lesson'=>$lesson,'edit'=>$question['id']]))?>">Изменить</a>
                <?php else: ?>
                    <small>Редактирование закрыто для сохранения корректности истории.</small>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </section>
    <?php
}

function render_security(): void
{
    $total = one('SELECT COUNT(*) AS n FROM request_limits');
    $active = one('SELECT COUNT(*) AS n FROM request_limits WHERE window_start>=?',[time()-3600]);
    $events = rows("SELECT a.action,a.detail,a.created_at,u.name FROM audit_log a LEFT JOIN users u ON u.id=a.user_id WHERE a.action IN ('login','password_change','role_change','limits_cleanup') ORDER BY a.id DESC LIMIT 30");
    ?>
    <div class="cards">
        <?php score_card('Счетчики запросов',$total['n'],'Всего в базе'); ?>
        <?php score_card('Недавние счетчики',$active['n'],'За последний час'); ?>
    </div>
    <section class="panel">
        <h2>Ограничения доступа</h2>
        <p>Вход: не более 30 запросов с одного IP за 15 минут и 10 на сочетание IP и учетной записи. Регистрация: 5 в час. Обратная связь: 10 в час.</p>
        <p>Авторизованный сеанс ограничен 30 минутами бездействия и 12 часами с момента входа. После истечения срока необходим повторный вход.</p>
        <p>Идентификаторы счетчиков сохраняются в виде хешей. Очистка удаляет записи старше суток, не затрагивая журнал действий.</p>
        <?=action_form('limits_cleanup',[],'Очистить старые счетчики')?>
    </section>
    <section class="panel">
        <h2>Последние события доступа</h2>
        <?php empty_note($events,'Событий пока нет.'); ?>
        <div class="scroll-table">
            <table>
                <thead><tr><th>Дата</th><th>Пользователь</th><th>Событие</th></tr></thead>
                <tbody>
                    <?php foreach ($events as $event): ?>
                        <tr>
                            <td><?=h($event['created_at'])?></td>
                            <td><?=h($event['name']??'Удаленная запись')?></td>
                            <td><?=h($event['action'])?> <?=h($event['detail'])?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
    <?php
}
