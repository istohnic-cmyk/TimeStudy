<?php
declare(strict_types=1);

function record_submission_event(int $submission,int $actor,string $kind,?int $score=null,?string $feedback=null): void
{
    if(!in_array($kind,['submitted','resubmitted','accepted','revision'],true)) {
        throw new LogicException('Unknown submission event');
    }
    if(!db()->inTransaction()) {
        throw new LogicException('Submission event requires transaction');
    }
    query('INSERT INTO submission_events(submission_id,actor_id,event_kind,score,feedback) VALUES(?,?,?,?,?)',[$submission,$actor,$kind,$score,$feedback]);
}

function event_label(string $kind): string
{
    return match($kind) {
        'submitted'=>'Работа отправлена',
        'resubmitted'=>'Работа отправлена повторно',
        'accepted'=>'Работа принята',
        'revision'=>'Возвращена на доработку',
        default=>'Неизвестное событие'
    };
}

function gradebook_group(array $actor): ?array
{
    $groups=accessible_groups($actor);
    $id=selected_group($actor);
    if($id!==null) return permitted_group($actor,$id);
    return $groups[0]??null;
}

function gradebook_rows(array $actor,int $groupId): array
{
    permitted_group($actor,$groupId);
    // Scope in the actual query as well: a reassignment must not expose a foreign group.
    $scope=$actor['role']==='admin'?'1=1':'g.teacher_id=?';
    $params=[$groupId];
    if($actor['role']!=='admin') $params[]=(int)$actor['id'];
    return rows("SELECT u.id AS student_id,u.name AS student_name,l.title AS lesson_title,a.due_date,s.state,s.score,s.reviewed_at
        FROM study_groups g
        JOIN group_members m ON m.group_id=g.id
        JOIN users u ON u.id=m.student_id
        JOIN roles r ON r.id=u.role_id AND r.code='student'
        JOIN group_assignments a ON a.group_id=g.id
        JOIN lessons l ON l.id=a.lesson_id
        LEFT JOIN submissions s ON s.user_id=u.id AND s.lesson_id=l.id
        WHERE g.id=? AND $scope ORDER BY u.name,u.id,a.due_date,a.id",$params);
}

function gradebook_summary(array $items,string $today): array
{
    $out=['total'=>count($items),'accepted'=>0,'pending'=>0,'revision'=>0,'overdue'=>0,'average'=>null];
    $sum=0;
    $count=0;
    foreach($items as $item) {
        $state=$item['state'];
        if(in_array($state,['accepted','pending','revision'],true)) $out[$state]++;
        if(($state===null || $state==='revision') && $item['due_date']<$today) $out['overdue']++;
        if($state==='accepted' && $item['score']!==null) {
            $sum+=(int)$item['score'];
            $count++;
        }
    }
    if($count>0) $out['average']=round($sum/$count,1);
    return $out;
}

function gradebook_export(array $items,string $today): array
{
    $data=[['Студент','Урок','Срок','Состояние','Балл из 10','Дата проверки']];
    foreach($items as $item) {
        $data[]=[$item['student_name'],$item['lesson_title'],$item['due_date'],assignment_status($item['state'],$item['due_date'],$today),$item['score']??'—',$item['reviewed_at']??'—'];
    }
    return $data;
}

function render_gradebook(array $actor): void
{
    $group=gradebook_group($actor);
    $today=date('Y-m-d');
    ?>
    <p class="lead">Журнал назначенных практических работ текущего состава группы. Оценки относятся к последней работе по уроку; повторное назначение не обнуляет оценку.</p>
    <?php if(!$group): ?><p>Нет доступных групп.</p><?php return; endif; ?>
    <form method="get" class="form panel">
        <input type="hidden" name="page" value="gradebook">
        <?php select_field('group_id','Учебная группа',group_choices(accessible_groups($actor)),$group['id']); ?>
        <button type="submit">Открыть журнал</button>
    </form>
    <?php $items=gradebook_rows($actor,(int)$group['id']); $summary=gradebook_summary($items,$today); ?>
    <div class="cards">
        <?php score_card('Назначено',$summary['total'],'Пар студент — урок'); ?>
        <?php score_card('Принято',$summary['accepted'],'Практических работ'); ?>
        <?php score_card('Просрочено',$summary['overdue'],'Не отправлены или требуют доработки'); ?>
        <?php score_card('Средний балл',$summary['average']??'—','Только принятые работы'); ?>
    </div>
    <section class="panel">
        <h2><?=h($group['name'])?></h2>
        <div class="toolbar"><a class="button" href="<?=h(url('gradebook_export',['group_id'=>$group['id']]))?>">Скачать XLSX</a><a href="<?=h(url('review_work'))?>">Проверить работы</a></div>
        <?php empty_note($items,'Нет назначенных работ или студентов.'); ?>
        <div class="gradebook-list">
        <?php foreach($items as $item): ?>
            <article class="grade-row">
                <h3><?=h($item['student_name'])?></h3>
                <p><?=h($item['lesson_title'])?></p>
                <p>Срок: <?=h($item['due_date'])?> · <?=h(assignment_status($item['state'],$item['due_date'],$today))?></p>
                <p>Балл: <?=h($item['score']??'—')?><?php if($item['score']!==null): ?> / 10<?php endif; ?></p>
            </article>
        <?php endforeach; ?>
        </div>
    </section>
    <?php
}

function student_event_rows(int $uid): array
{
    return rows('SELECT e.id,e.event_kind,e.score,e.feedback,e.created_at,l.title FROM submission_events e JOIN submissions s ON s.id=e.submission_id JOIN lessons l ON l.id=s.lesson_id WHERE s.user_id=? ORDER BY e.id DESC LIMIT 200',[$uid]);
}

function render_my_results(array $actor): void
{
    if($actor['role']!=='student') {echo '<p>Раздел предназначен для студентов.</p>';return;}
    $uid=(int)$actor['id'];
    $current=rows('SELECT l.title,s.state,s.score,s.review,s.reviewed_at FROM submissions s JOIN lessons l ON l.id=s.lesson_id WHERE s.user_id=? ORDER BY l.id',[$uid]);
    $history=student_event_rows($uid);
    ?>
    <p class="lead">Текущие результаты практических работ и история отправок и проверок. История записывается начиная с версии 10; ранее сохраненные оценки видны в текущих результатах.</p>
    <section class="panel"><h2>Мои оценки</h2>
        <?php empty_note($current,'Практические работы еще не отправлялись.'); ?>
        <?php foreach($current as $item): ?>
            <article class="grade-row">
                <h3><?=h($item['title'])?></h3>
                <p><?=h(match($item['state']){'accepted'=>'Принято','revision'=>'На доработке',default=>'На проверке'})?> · Балл: <?=h($item['score']??'—')?></p>
                <?php if($item['review']!==null): ?><p><?=nl2br(h($item['review']))?></p><?php endif; ?>
            </article>
        <?php endforeach; ?>
        <a href="<?=h(url('practice'))?>">Открыть практикум</a>
    </section>
    <section class="panel"><h2>История учебных событий</h2>
        <?php empty_note($history,'История пока пуста.'); ?>
        <?php foreach($history as $event): ?>
            <article class="grade-row">
                <p class="muted"><?=h($event['created_at'])?></p>
                <h3><?=h(event_label($event['event_kind']))?> · <?=h($event['title'])?></h3>
                <?php if($event['score']!==null): ?><p>Балл: <?=h($event['score'])?> / 10</p><?php endif; ?>
                <?php if($event['feedback']!==null): ?><p><?=nl2br(h($event['feedback']))?></p><?php endif; ?>
            </article>
        <?php endforeach; ?>
        <p class="muted">Отображаются последние 200 событий. Личные результаты других студентов недоступны.</p>
    </section>
    <?php
}
