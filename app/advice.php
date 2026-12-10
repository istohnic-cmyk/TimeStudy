<?php
declare(strict_types=1);

/** Deterministic recommendations based on observed study indicators, not a diagnosis. */
function study_recommendations(array $metrics): array
{
    $result=[];
    $add=static function(string $level,string $title,string $reason,string $action,string $page) use (&$result): void {
        $result[]=['level'=>$level,'title'=>$title,'reason'=>$reason,'action'=>$action,'page'=>$page];
    };
    $overdue=max(0,(int)($metrics['overdue']??0));
    $due=max(0,(int)($metrics['due_soon']??0));
    $unplanned=max(0,(int)($metrics['unplanned']??0));
    $active=max(0,(int)($metrics['active']??0));
    $journal=max(0,(int)($metrics['journal_days']??0));
    $planned=max(0,(int)($metrics['journal_plan']??0));
    $actual=max(0,(int)($metrics['journal_actual']??0));
    $sessions=max(0,(int)($metrics['sessions']??0));
    $unread=max(0,(int)($metrics['unread']??0));
    $revision=max(0,(int)($metrics['revision']??0));
    $questions=max(0,(int)($metrics['questions']??0));
    $correct=min($questions,max(0,(int)($metrics['correct']??0)));
    if ($overdue>0) $add('urgent','Разберите просроченные задачи',"Просрочено: $overdue.",'Проверьте актуальность срока и сократите задачу до конкретного следующего шага.','deadlines');
    if ($revision>0) $add('urgent','Вернитесь к практическим работам',"Требуется доработка: $revision.",'Прочитайте замечания преподавателя и отправьте уточненный ответ.','practice');
    if ($due>0 && $unplanned>0) $add('high','Выделите время на ближайшие сроки',"Ближайших задач: $due; без будущего интервала: $unplanned.",'Сформируйте предложение на неделю и проверьте, помещаются ли задачи в календарь.','smart_plan');
    elseif ($unplanned>0) $add('normal','Назначьте учебные интервалы',"Без будущего интервала: $unplanned.",'Выберите свободные часы с учетом занятий и отдыха.','schedule');
    if ($journal>=3 && $planned>0 && $actual*100<$planned*70) $add('high','Уточните оценку трудоемкости',"За неделю в дневнике: $actual из $planned запланированных минут.",'Разберите причины отклонения; уменьшите объем следующего плана или разбейте задачи на этапы.','journal');
    elseif ($journal>=3 && $planned>0 && $actual*100>$planned*130) $add('normal','Проверьте перегрузку',"Фактическое время: $actual мин при плане $planned мин.",'Пересмотрите оценки и оставьте резерв между занятиями.','weekly_review');
    elseif ($journal<3) $add('normal','Соберите данные о затратах времени',"Дней с записью за неделю: $journal.",'Заполняйте дневник в конце дня; вывод об отклонениях появится после трех записей.','journal');
    if ($active>0 && $sessions===0) $add('normal','Начните с короткого фокус-интервала','За неделю нет завершенных фокус-интервалов.','Выберите одну активную задачу и попробуйте 25 минут работы без переключений.','focus');
    if ($questions>0 && $correct<$questions) $add('normal','Закрепите материал',"Верных последних ответов: $correct из $questions.",'Повторите материалы и ответьте на контрольные вопросы.','learning');
    if ($unread>0) $add('normal','Продолжите обучение',"Не отмечено прочитанными уроков: $unread.",'Выберите следующий урок и выполните его упражнение.','learning');
    if ($active===0) $add('normal','Создайте учебную задачу','Активных задач пока нет.','Запишите конкретный результат, срок и оценку времени.','tasks');
    if (!$result) $add('normal','Сохраните текущий ритм','По доступным показателям нет выраженных отклонений.','Сформулируйте цель следующей недели и проверьте нагрузку.','weekly_review');
    return $result;
}

function recommendation_metrics(int $uid): array
{
    $tasks=one("SELECT COUNT(*) AS active,COALESCE(SUM(due_date<CURDATE()),0) AS overdue,COALESCE(SUM(due_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(),INTERVAL 3 DAY)),0) AS due_soon FROM tasks WHERE user_id=? AND status='open'",[$uid]);
    $unplanned=one("SELECT COUNT(*) AS n FROM tasks t WHERE t.user_id=? AND t.status='open' AND NOT EXISTS (SELECT 1 FROM schedule_blocks b WHERE b.task_id=t.id AND b.user_id=t.user_id AND b.kind='study' AND (b.day>CURDATE() OR (b.day=CURDATE() AND b.end_minute>?)))",[$uid,(int)date('H')*60+(int)date('i')]);
    $journal=one('SELECT COUNT(*) AS journal_days,COALESCE(SUM(planned_minutes),0) AS journal_plan,COALESCE(SUM(actual_minutes),0) AS journal_actual FROM reflections WHERE user_id=? AND day BETWEEN DATE_SUB(CURDATE(),INTERVAL 6 DAY) AND CURDATE()',[$uid]);
    $sessions=one("SELECT COUNT(*) AS sessions FROM focus_sessions WHERE user_id=? AND state='finished' AND started_at>=DATE_SUB(CURDATE(),INTERVAL 6 DAY)",[$uid]);
    $course=user_course_progress($uid);
    $progress=progress_totals($course);
    return $tasks+$journal+$sessions+[
        'unplanned'=>(int)$unplanned['n'],
        'unread'=>$progress['lessons']-$progress['read'],
        'revision'=>count(array_filter($course,static fn($r)=>$r['practice']==='revision')),
        'questions'=>$progress['questions'],
        'correct'=>$progress['correct'],
    ];
}

function render_recommendations(int $uid): void
{
    $metrics=recommendation_metrics($uid);
    $cards=study_recommendations($metrics);
    $labels=['urgent'=>'В первую очередь','high'=>'Высокий приоритет','normal'=>'Следующий шаг'];
    ?>
    <p class="lead">Рекомендации формируются из ваших задач, календаря, учебных результатов и записей за последние семь дней.</p>
    <div class="cards metrics">
        <article class="panel"><span>Активные задачи</span><strong><?=h($metrics['active'])?></strong></article>
        <article class="panel"><span>Без будущего интервала</span><strong><?=h($metrics['unplanned'])?></strong></article>
        <article class="panel"><span>Записи дневника за неделю</span><strong><?=h($metrics['journal_days'])?></strong></article>
    </div>
    <?php foreach($cards as $card): ?>
      <article class="panel advice advice-<?=h($card['level'])?>">
        <p class="muted"><?=h($labels[$card['level']])?></p>
        <h2><?=h($card['title'])?></h2>
        <p><strong>Основание:</strong> <?=h($card['reason'])?></p>
        <p><?=h($card['action'])?></p>
        <a class="button" href="<?=h(url($card['page']))?>">Перейти к инструменту</a>
      </article>
    <?php endforeach; ?>
    <article class="panel"><h2>Как формируются подсказки</h2><p>Правила применяются к сохраненным данным. Если записей в дневнике меньше трех, сравнение факта и плана не интерпретируется. Подсказки не меняют задачи автоматически.</p></article>
    <?php
}
