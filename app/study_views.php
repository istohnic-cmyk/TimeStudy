<?php
declare(strict_types=1);

function area(string $key, string $label, string $value = '', int $limit = 500): void
{
    ?>
    <label><?=h($label)?>
        <textarea name="<?=h($key)?>" maxlength="<?=$limit?>" rows="4" required><?=h($value)?></textarea>
    </label>
    <?php
}

function hidden_field(string $key, mixed $value): void
{
    ?>
    <input type="hidden" name="<?=h($key)?>" value="<?=h($value)?>">
    <?php
}

function render_schedule(int $uid): void
{
    $week = week_start((string)($_GET['week'] ?? date('Y-m-d')));
    $first = $week->format('Y-m-d');
    $last = $week->modify('+6 days')->format('Y-m-d');
    $items = rows('SELECT * FROM schedule_blocks WHERE user_id=? AND day BETWEEN ? AND ? ORDER BY day,start_minute', [$uid, $first, $last]);
    $edit = null;
    if (isset($_GET['edit'])) {
        $edit = one('SELECT * FROM schedule_blocks WHERE id=? AND user_id=?', [(int)$_GET['edit'], $uid]);
        if (!$edit) throw new DomainException('Интервал не найден.');
    }
    $days = ['Понедельник','Вторник','Среда','Четверг','Пятница','Суббота','Воскресенье'];
    ?>
    <p class="lead">Выделяйте время под конкретные учебные задачи. Сервис не разрешает сохранять пересекающиеся интервалы.</p>
    <div class="toolbar week-toolbar">
        <a class="button" href="<?=h(url('schedule',['week'=>$week->modify('-7 days')->format('Y-m-d')]))?>">Предыдущая</a>
        <strong><?=h($week->format('d.m'))?> — <?=h($week->modify('+6 days')->format('d.m.Y'))?></strong>
        <a class="button" href="<?=h(url('schedule',['week'=>$week->modify('+7 days')->format('Y-m-d')]))?>">Следующая</a>
        <a href="<?=h(url('schedule'))?>">Текущая неделя</a>
        <a class="outline-button" href="<?=h(url('recurring'))?>">Повторяющиеся занятия</a>
        <a class="outline-button" href="<?=h(url('calendar_download',['week'=>$first]))?>">Скачать календарь ICS</a>
    </div>
    <section class="week-grid" aria-label="План недели">
        <?php foreach ($days as $index => $name):
            $day = $week->modify('+'.$index.' days')->format('Y-m-d');
            $blocks = array_filter($items, fn($r) => $r['day'] === $day);
            $minutes = array_sum(array_map(fn($r) => (int)$r['end_minute']-(int)$r['start_minute'], $blocks));
            ?>
            <article class="panel day-card <?=$day===date('Y-m-d')?'today':''?>">
                <h2><?=h($name)?></h2>
                <p class="muted"><?=h(date('d.m', strtotime($day)))?> · <?=$minutes?> мин</p>
                <?php empty_note($blocks, 'Свободно'); ?>
                <?php foreach ($blocks as $block): ?>
                    <div class="calendar-block kind-<?=h($block['kind'])?>">
                        <small><?=h(clock_label((int)$block['start_minute']))?>–<?=h(clock_label((int)$block['end_minute']))?></small>
                        <strong><?=h($block['title'])?></strong>
                        <small><?=h(block_types()[$block['kind']]??'Интервал')?></small>
                        <a href="<?=h(url('schedule',['week'=>$day,'edit'=>$block['id']]))?>">Изменить</a>
                        <?=action_form('block_delete',['id'=>$block['id']],'Удалить')?>
                    </div>
                <?php endforeach; ?>
            </article>
        <?php endforeach; ?>
    </section>
    <h2><?=$edit?'Изменение интервала':'Новый интервал'?></h2>
    <?php start_form('block_save');
    if ($edit) hidden_field('id', $edit['id']);
    field('title','Название интервала','text',$edit['title']??'');
    select_field('task_id','Связать с задачей',choices('tasks',$uid),$edit['task_id']??'');
    field('day','Дата','date',$edit['day']??$first);
    ?>
    <div class="form-pair">
        <?php field('start','Начало','time',clock_label((int)($edit['start_minute']??540))); ?>
        <?php field('end','Окончание','time',clock_label((int)($edit['end_minute']??600))); ?>
    </div>
    <?php
    select_field('kind','Тип',block_types(),$edit['kind']??'study');
    end_form('Сохранить интервал');
}

function render_journal(int $uid): void
{
    $entries = rows('SELECT * FROM reflections WHERE user_id=? ORDER BY day DESC LIMIT 60', [$uid]);
    $edit = isset($_GET['edit']) ? one('SELECT * FROM reflections WHERE id=? AND user_id=?', [(int)$_GET['edit'],$uid]) : null;
    $plan = array_sum(array_column($entries, 'planned_minutes'));
    $actual = array_sum(array_column($entries, 'actual_minutes'));
    ?>
    <p class="lead">Сопоставьте ожидаемую и фактическую нагрузку. В дневнике учитываются самостоятельные записи, а не автоматически измеренное время.</p>
    <div class="cards metrics">
        <article class="panel"><span>Записей</span><strong><?=count($entries)?></strong></article>
        <article class="panel"><span>План, мин</span><strong><?=$plan?></strong></article>
        <article class="panel"><span>Факт, мин</span><strong><?=$actual?></strong></article>
        <article class="panel"><span>Отклонение, мин</span><strong><?=duration_delta($plan,$actual)?></strong></article>
    </div>
    <h2>Итоги дня</h2>
    <?php start_form('reflection_save');
    field('day','Дата','date',$edit['day']??date('Y-m-d'),'max="'.date('Y-m-d').'"');
    ?>
    <div class="form-pair">
        <?php field('planned_minutes','План, мин','number',$edit['planned_minutes']??120,'min="0" max="1440"'); ?>
        <?php field('actual_minutes','Факт, мин','number',$edit['actual_minutes']??0,'min="0" max="1440"'); ?>
    </div>
    <?php area('distraction','Что помешало выполнить план?',$edit['distraction']??'');
    area('next_step','Как изменить план на следующий день?',$edit['next_step']??'');
    end_form('Сохранить итоги'); ?>
    <h2>История наблюдений</h2>
    <?php empty_note($entries,'Записей пока нет.'); ?>
    <?php foreach ($entries as $entry): ?>
        <article class="panel">
            <h3><?=h($entry['day'])?></h3>
            <p>План: <?=h($entry['planned_minutes'])?> мин. Факт: <?=h($entry['actual_minutes'])?> мин.</p>
            <p><strong>Помехи:</strong> <?=h($entry['distraction'])?></p>
            <p><strong>Следующий шаг:</strong> <?=h($entry['next_step'])?></p>
            <a href="<?=h(url('journal',['edit'=>$entry['id']]))?>">Открыть запись</a>
            <?=action_form('reflection_delete',['id'=>$entry['id']],'Удалить')?>
        </article>
    <?php endforeach;
}

function render_practice(array $u): void
{
    $uid = (int)$u['id'];
    $lessons = rows('SELECT l.id,l.title,l.exercise,s.answer,s.state,s.score,s.review FROM lessons l LEFT JOIN submissions s ON s.lesson_id=l.id AND s.user_id=? WHERE l.published=1 ORDER BY l.id', [$uid]);
    ?>
    <p class="lead">Выполните упражнения после изучения темы. Преподаватель оценивает практическое применение метода по десятибалльной шкале.</p>
    <?php if ($u['role'] !== 'student'): ?>
        <article class="panel"><p>Отправка работ доступна студентам.</p><a href="<?=h(url('review_work'))?>">Перейти к проверке</a></article>
    <?php return; endif; ?>
    <?php empty_note($lessons,'Нет опубликованных заданий.'); ?>
    <?php foreach ($lessons as $lesson): ?>
        <article class="panel">
            <h2><?=h($lesson['title'])?></h2>
            <p><?=h($lesson['exercise'])?></p>
            <p class="status-label"><?=h(submission_states()[$lesson['state']??'']??'Не отправлено')?></p>
            <?php if ($lesson['score'] !== null): ?>
                <p>Оценка: <?=h($lesson['score'])?> из 10.</p>
                <p>Комментарий преподавателя: <?=h($lesson['review'])?></p>
            <?php endif; ?>
            <?php if ($lesson['state'] === 'accepted'): ?>
                <p><?=nl2br(h($lesson['answer']))?></p>
            <?php else:
                start_form('submission_save');
                hidden_field('lesson_id',$lesson['id']);
                area('answer','Результат выполнения',$lesson['answer']??'',5000);
                end_form('Отправить на проверку');
            endif; ?>
        </article>
    <?php endforeach;
}

function render_reviews(): void
{
    $actor=require_user(['teacher','admin']);
    [$scope,$params]=group_scope($actor,'s.user_id');
    $items = rows("SELECT s.*,u.name,l.title FROM submissions s JOIN users u ON u.id=s.user_id JOIN roles r ON r.id=u.role_id JOIN lessons l ON l.id=s.lesson_id WHERE r.code='student' AND $scope ORDER BY (s.state='pending') DESC,s.submitted_at DESC LIMIT 100",$params);
    ?>
    <p class="lead">Оцените конкретность результата, применение метода и возможность воспроизвести предложенный план. Принятие работы — от 6 баллов.</p>
    <article class="panel">
        <h2>Критерии оценки</h2>
        <table>
            <thead><tr><th>Критерий</th><th>Максимум</th></tr></thead>
            <tbody>
                <tr><td>Соответствие учебному заданию</td><td>4</td></tr>
                <tr><td>Конкретность и измеримость</td><td>3</td></tr>
                <tr><td>Обоснование и выполнимость</td><td>3</td></tr>
            </tbody>
        </table>
    </article>
    <?php empty_note($items,'Студенты еще не отправили работы.'); ?>
    <?php foreach ($items as $item): ?>
        <article class="panel">
            <h2><?=h($item['title'])?></h2>
            <p><?=h($item['name'])?> · <?=h($item['submitted_at'])?></p>
            <p class="status-label"><?=h(submission_states()[$item['state']]??$item['state'])?></p>
            <p><?=nl2br(h($item['answer']))?></p>
            <?php if ($item['state'] === 'pending'):
                start_form('submission_review');
                hidden_field('id',$item['id']);
                field('score','Балл','number',6,'min="0" max="10"');
                select_field('state','Результат',['accepted'=>'Принято','revision'=>'Доработать']);
                area('review','Аргументация оценки','',2000);
                end_form('Сохранить оценку');
            else: ?>
                <p>Балл: <?=h($item['score'])?>. <?=h($item['review'])?></p>
            <?php endif; ?>
        </article>
    <?php endforeach;
}

function render_password_form(): void
{
    ?>
    <h2>Изменение пароля</h2>
    <?php start_form('password_change');
    field('old_password','Текущий пароль','password','','autocomplete="current-password"');
    field('new_password','Новый пароль','password','','minlength="10" maxlength="72" autocomplete="new-password"');
    field('repeat_password','Повтор нового пароля','password','','minlength="10" maxlength="72" autocomplete="new-password"');
    end_form('Изменить пароль');
}
