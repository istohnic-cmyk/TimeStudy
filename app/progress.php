<?php
declare(strict_types=1);

function summarize_course(array $lessons, array $questions, array $attempts, array $completed, array $submissions): array
{
    $result = [];
    $questionLesson = [];
    $latest = [];
    foreach ($lessons as $lesson) {
        $id = (int)$lesson['id'];
        $result[$id] = [
            'id'=>$id,
            'slug'=>$lesson['slug'],
            'title'=>$lesson['title'],
            'read'=>false,
            'questions'=>0,
            'answered'=>0,
            'correct'=>0,
            'practice'=>'not_started',
            'score'=>null,
        ];
    }
    foreach ($questions as $question) {
        $id = (int)$question['id'];
        $lesson = (int)$question['lesson_id'];
        if (!isset($result[$lesson])) {
            continue;
        }
        $questionLesson[$id] = $lesson;
        $result[$lesson]['questions']++;
    }
    foreach ($attempts as $attempt) {
        $id = (int)$attempt['question_id'];
        if (!isset($questionLesson[$id])) {
            continue;
        }
        if (!isset($latest[$id]) || (int)$attempt['id'] > (int)$latest[$id]['id']) {
            $latest[$id] = $attempt;
        }
    }
    foreach ($latest as $id=>$attempt) {
        $lesson = $questionLesson[$id];
        $result[$lesson]['answered']++;
        $result[$lesson]['correct'] += (int)$attempt['is_correct'] === 1 ? 1 : 0;
    }
    foreach ($completed as $row) {
        $lesson = (int)$row['lesson_id'];
        if (isset($result[$lesson])) {
            $result[$lesson]['read'] = true;
        }
    }
    foreach ($submissions as $row) {
        $lesson = (int)$row['lesson_id'];
        if (isset($result[$lesson])) {
            $result[$lesson]['practice'] = $row['state'];
            $result[$lesson]['score'] = $row['score'];
        }
    }
    foreach ($result as &$row) {
        $row['percent'] = completion_rate($row['correct'], $row['questions']);
        $row['complete'] = $row['read'] && $row['questions'] > 0 && $row['correct'] === $row['questions'] && $row['practice'] === 'accepted';
    }
    unset($row);
    return array_values($result);
}

function user_course_progress(int $uid): array
{
    $lessons = rows('SELECT id,slug,title FROM lessons WHERE published=1 ORDER BY id');
    $questions = rows('SELECT q.id,q.lesson_id FROM quiz_questions q JOIN lessons l ON l.id=q.lesson_id WHERE l.published=1');
    $attempts = rows('SELECT a.id,a.question_id,a.is_correct FROM quiz_attempts a JOIN (SELECT question_id,MAX(id) AS latest FROM quiz_attempts WHERE user_id=? GROUP BY question_id) b ON b.latest=a.id',[$uid]);
    $completed = rows('SELECT lesson_id FROM lesson_progress WHERE user_id=?',[$uid]);
    $submissions = rows('SELECT lesson_id,state,score FROM submissions WHERE user_id=?',[$uid]);
    return summarize_course($lessons,$questions,$attempts,$completed,$submissions);
}

function progress_totals(array $course): array
{
    $read = count(array_filter($course, fn($row) => $row['read']));
    $done = count(array_filter($course, fn($row) => $row['complete']));
    $accepted = count(array_filter($course, fn($row) => $row['practice'] === 'accepted'));
    $questions = array_sum(array_column($course,'questions'));
    $correct = array_sum(array_column($course,'correct'));
    return [
        'lessons'=>count($course),
        'read'=>$read,
        'complete'=>$done,
        'accepted'=>$accepted,
        'questions'=>$questions,
        'correct'=>$correct,
    ];
}

function course_export(array $course): array
{
    $result = [['Урок','Изучен','Ответов','Верных','Всего вопросов','Практикум','Балл']];
    $states = submission_states()+['not_started'=>'Не начат'];
    foreach ($course as $row) {
        $result[] = [
            $row['title'],
            $row['read']?'Да':'Нет',
            $row['answered'],
            $row['correct'],
            $row['questions'],
            $states[$row['practice']]??'—',
            $row['score']??'—',
        ];
    }
    return $result;
}

function deadline_status(string $due, string $today): array
{
    $delta = (int)validate_day($today)->diff(validate_day($due))->format('%r%a');
    if ($delta < 0) {
        return ['code'=>'late','label'=>'Просрочено','days'=>$delta];
    }
    if ($delta === 0) {
        return ['code'=>'today','label'=>'Сегодня','days'=>0];
    }
    if ($delta <= 3) {
        return ['code'=>'soon','label'=>'В ближайшие 3 дня','days'=>$delta];
    }
    return ['code'=>'later','label'=>'Позднее','days'=>$delta];
}

function deadline_groups(array $tasks, string $today): array
{
    $groups = ['late'=>[],'today'=>[],'soon'=>[],'later'=>[]];
    foreach ($tasks as $task) {
        if ($task['status'] !== 'open') {
            continue;
        }
        $status = deadline_status($task['due_date'],$today);
        $task['delta'] = $status['days'];
        $groups[$status['code']][] = $task;
    }
    foreach ($groups as &$group) {
        usort($group,'task_order');
    }
    unset($group);
    return $groups;
}

function render_course_progress(int $uid): void
{
    $course = user_course_progress($uid);
    $totals = progress_totals($course);
    $states = submission_states()+['not_started'=>'Не начат'];
    form_intro('Образовательная траектория','Прогресс учитывает чтение, последние ответы на контрольные вопросы и принятие практической работы. Повторные попытки не увеличивают количество освоенных вопросов.');
    ?>
    <div class="cards">
        <?php score_card('Изучено',$totals['read'].' / '.$totals['lessons'],'Уроков отмечено'); ?>
        <?php score_card('Верных ответов',$totals['correct'].' / '.$totals['questions'],'Последние ответы'); ?>
        <?php score_card('Практикум',$totals['accepted'].' / '.$totals['lessons'],'Работ принято'); ?>
        <?php score_card('Освоено полностью',$totals['complete'].' / '.$totals['lessons'],'Все три условия'); ?>
    </div>
    <div class="cards progress-grid">
        <?php foreach ($course as $row): ?>
            <article class="panel">
                <span class="status-label"><?=$row['complete']?'Освоено':'В процессе'?></span>
                <h2><?=h($row['title'])?></h2>
                <p>Материал: <?=$row['read']?'Изучен':'Еще не отмечен'?></p>
                <progress max="100" value="<?=$row['percent']?>" aria-label="Доля верных ответов"></progress>
                <p>Тест: <?=$row['correct']?> из <?=$row['questions']?> верных · <?=$row['answered']?> ответов</p>
                <p>Практическая работа: <?=h($states[$row['practice']]??'—')?> <?php if ($row['score']!==null): ?>· <?=h($row['score'])?> / 10<?php endif; ?></p>
                <div class="row-actions">
                    <a href="<?=h(url($row['slug']))?>">Материал</a>
                    <a href="<?=h(url('learning'))?>">Тесты</a>
                    <a href="<?=h(url('practice'))?>">Практикум</a>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
    <?php empty_note($course,'Нет опубликованных уроков.'); ?>
    <section class="panel">
        <h2>Выгрузка индивидуальных результатов</h2>
        <p>В документ попадают только результаты вашей учетной записи.</p>
        <a class="button" href="<?=h(url('export',['kind'=>'course','format'=>'xlsx']))?>">Скачать XLSX</a>
        <a class="button" href="<?=h(url('export',['kind'=>'course','format'=>'docx']))?>">Скачать DOCX</a>
    </section>
    <?php
}

function render_deadlines(int $uid): void
{
    $today = date('Y-m-d');
    $tasks = rows("SELECT id,title,due_date,importance,urgency,estimate,status FROM tasks WHERE user_id=? AND status='open'",[$uid]);
    $groups = deadline_groups($tasks,$today);
    $labels = ['late'=>'Просроченные','today'=>'На сегодня','soon'=>'На ближайшие три дня','later'=>'Позднее'];
    form_intro('Контроль сроков','Задачи сгруппированы по календарной дате. Просроченные сроки не изменяются автоматически. Для каждой задачи можно открыть редактирование или этапы.');
    ?>
    <div class="cards">
        <?php foreach ($groups as $code=>$items): ?>
            <?php score_card($labels[$code],count($items),array_sum(array_column($items,'estimate')).' мин по исходным оценкам'); ?>
        <?php endforeach; ?>
    </div>
    <?php foreach ($groups as $code=>$items): ?>
        <section class="panel deadline-<?=$code?>">
            <h2><?=h($labels[$code])?></h2>
            <?php empty_note($items,'Задач нет.'); ?>
            <?php foreach ($items as $task): ?>
                <article class="deadline-item">
                    <div>
                        <h3><?=h($task['title'])?></h3>
                        <p class="muted"><?=h($task['due_date'])?> · <?=$task['estimate']?> мин · <?=h(quadrant((int)$task['importance'],(int)$task['urgency']))?></p>
                    </div>
                    <div class="row-actions">
                        <a href="<?=h(url('tasks',['edit'=>$task['id']]))?>">Изменить</a>
                        <a href="<?=h(url('steps',['task'=>$task['id']]))?>">Этапы</a>
                        <?=action_form('task_toggle',['id'=>$task['id']],'Завершить')?>
                    </div>
                </article>
            <?php endforeach; ?>
        </section>
    <?php endforeach; ?>
    <?php
}
