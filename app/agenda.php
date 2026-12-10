<?php
declare(strict_types=1);

function agenda_day(array $input): string
{
    $day=scalar_input($input,'day',date('Y-m-d'));
    $date=DateTimeImmutable::createFromFormat('!Y-m-d',$day);
    if(!$date || $date->format('Y-m-d')!==$day) {
        throw new DomainException('Укажите действительную дату.');
    }
    return $day;
}

function agenda_summary(array $tasks,array $blocks,array $sessions,string $day,int $minute): array
{
    $due=[];
    $overdue=[];
    $completed=0;
    $estimate=0;
    foreach($tasks as $task) {
        if($task['status']==='done') {
            if($task['due_date']===$day) $completed++;
            continue;
        }
        if($task['due_date']>$day) continue;
        $estimate+=(int)$task['estimate'];
        if($task['due_date']<$day) $overdue[]=$task;
        else $due[]=$task;
    }
    $busy=0;
    $study=0;
    $next=null;
    $active=null;
    foreach($blocks as $block) {
        $start=(int)$block['start_minute'];
        $end=(int)$block['end_minute'];
        $busy+=max(0,$end-$start);
        if($block['kind']==='study') $study+=max(0,$end-$start);
        if($start<=$minute && $minute<$end && $active===null) $active=$block;
        if($start>$minute && ($next===null || $start<(int)$next['start_minute'])) $next=$block;
    }
    $focused=0;
    foreach($sessions as $session) {
        if($session['state']==='finished') $focused+=(int)$session['actual_seconds'];
    }
    return compact('due','overdue','completed','estimate','busy','study','next','active','focused');
}

function render_agenda(int $uid): void
{
    $day=agenda_day($_GET);
    $today=date('Y-m-d');
    $date=new DateTimeImmutable($day);
    $minute=$day===$today?(int)date('H')*60+(int)date('i'):($day>$today?-1:1440);
    $tasks=rows("SELECT id,title,due_date,estimate,importance,urgency,status FROM tasks WHERE user_id=? AND (due_date=? OR (due_date<? AND status='open')) ORDER BY due_date,importance DESC,urgency DESC,id",[$uid,$day,$day]);
    $blocks=rows('SELECT id,title,start_minute,end_minute,kind,task_id FROM schedule_blocks WHERE user_id=? AND day=? ORDER BY start_minute,id',[$uid,$day]);
    $sessions=rows('SELECT state,actual_seconds FROM focus_sessions WHERE user_id=? AND started_at>=? AND started_at<?',[$uid,$day,$date->modify('+1 day')->format('Y-m-d')]);
    $summary=agenda_summary($tasks,$blocks,$sessions,$day,$minute);
    ?>
    <p class="lead">Одна страница для расписания, сроков и фактической работы за выбранный день. Статусы задач отображаются на текущий момент, а не на дату исторического снимка.</p>
    <section class="panel">
        <form method="get" class="form compact-form">
            <input type="hidden" name="page" value="agenda">
            <?php field('day','Дата','date',$day); ?>
            <button type="submit">Показать</button>
        </form>
        <div class="toolbar">
            <a class="button" href="<?=h(url('agenda',['day'=>$date->modify('-1 day')->format('Y-m-d')]))?>">Предыдущий день</a>
            <a href="<?=h(url('agenda'))?>">Сегодня</a>
            <a class="button" href="<?=h(url('agenda',['day'=>$date->modify('+1 day')->format('Y-m-d')]))?>">Следующий день</a>
        </div>
    </section>
    <div class="cards metrics">
        <article class="panel"><span>К сроку <?=h($day)?></span><strong><?=count($summary['due'])?></strong><p>Активных задач</p></article>
        <article class="panel"><span>Просрочено на выбранную дату</span><strong><?=count($summary['overdue'])?></strong><p>Активных задач</p></article>
        <article class="panel"><span>Учебный календарь</span><strong><?=$summary['study']?> мин</strong><p>Самостоятельная работа</p></article>
        <article class="panel"><span>Фокус-сессии</span><strong><?=round($summary['focused']/60,1)?> мин</strong><p>Завершенные интервалы</p></article>
    </div>
    <?php if($summary['active']!==null): ?>
        <article class="panel"><h2>Сейчас по плану</h2><p><?=h($summary['active']['title'])?> · до <?=h(clock_label((int)$summary['active']['end_minute']))?></p></article>
    <?php endif; ?>
    <?php if($summary['next']!==null): ?>
        <article class="panel"><h2>Следующий интервал</h2><p><?=h(clock_label((int)$summary['next']['start_minute']))?> · <?=h($summary['next']['title'])?></p></article>
    <?php endif; ?>
    <article class="panel">
        <h2>Расписание</h2>
        <p>Всего занято <?=$summary['busy']?> мин. <a href="<?=h(url('schedule',['week'=>$day]))?>">Изменить календарь</a></p>
        <?php empty_note($blocks,'На эту дату нет интервалов.'); ?>
        <?php foreach($blocks as $block): ?>
            <div class="agenda-line">
                <strong><?=h(clock_label((int)$block['start_minute']))?>–<?=h(clock_label((int)$block['end_minute']))?></strong>
                <span><?=h($block['title'])?> · <?=h(block_types()[$block['kind']]??$block['kind'])?></span>
                <?php if($block['task_id']!==null): ?><a href="<?=h(url('tasks',['edit'=>$block['task_id']]))?>">Задача</a><?php endif; ?>
            </div>
        <?php endforeach; ?>
    </article>
    <article class="panel">
        <h2>Задачи к сроку</h2>
        <p>Суммарная оценка трудоемкости активных задач — <?=$summary['estimate']?> мин. Оценки задач и время в календаре не суммируются: они описывают разные показатели.</p>
        <?php foreach(['overdue'=>'Просроченные','due'=>'На выбранную дату'] as $key=>$title): ?>
            <h3><?=h($title)?></h3>
            <?php empty_note($summary[$key],'Нет активных задач.'); ?>
            <?php foreach($summary[$key] as $task): ?>
                <div class="agenda-line">
                    <strong><?=h($task['title'])?></strong>
                    <span><?=h($task['due_date'])?> · <?=$task['estimate']?> мин</span>
                    <a href="<?=h(url('tasks',['edit'=>$task['id']]))?>">Открыть</a>
                </div>
            <?php endforeach; ?>
        <?php endforeach; ?>
        <p>Завершено задач со сроком на выбранную дату: <?=$summary['completed']?>.</p>
        <a class="button" href="<?=h(url('tasks'))?>">Планировщик задач</a>
        <a href="<?=h(url('focus'))?>">Начать фокус-сессию</a>
    </article>
    <?php
}
