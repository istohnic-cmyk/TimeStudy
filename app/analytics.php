<?php
declare(strict_types=1);

function period_dates(string $start, string $end): array
{
    $a = DateTimeImmutable::createFromFormat('!Y-m-d', $start);
    $b = DateTimeImmutable::createFromFormat('!Y-m-d', $end);
    if (!$a || !$b || $a->format('Y-m-d') !== $start || $b->format('Y-m-d') !== $end || $a > $b || $a->diff($b)->days > 90) {
        throw new DomainException('Укажите период продолжительностью не более 91 дня.');
    }
    return [$a,$b];
}

function daily_series(array $tasks,array $focus,array $blocks,DateTimeImmutable $start,DateTimeImmutable $end): array
{
    $series = [];
    for ($d = $start; $d <= $end; $d = $d->modify('+1 day')) {
        $series[$d->format('Y-m-d')] = ['tasks'=>0,'done'=>0,'planned'=>0,'focus'=>0,'scheduled'=>0];
    }
    foreach ($tasks as $r) {
        if (isset($series[$r['due_date']])) {
            $series[$r['due_date']]['tasks']++;
            $series[$r['due_date']]['planned'] += (int)$r['estimate'];
            if ($r['status'] === 'done') {
                $series[$r['due_date']]['done']++;
            }
        }
    }
    foreach ($focus as $r) {
        if (isset($series[$r['day']])) {
            $series[$r['day']]['focus'] += (int)$r['seconds'];
        }
    }
    foreach ($blocks as $r) {
        if (isset($series[$r['day']])) {
            $series[$r['day']]['scheduled'] += (int)$r['minutes'];
        }
    }
    return $series;
}

function report_period(): array
{
    return period_dates(scalar_input($_GET,'from',date('Y-m-d',strtotime('-6 days'))),scalar_input($_GET,'to',date('Y-m-d')));
}

function report_series(int $uid,DateTimeImmutable $from,DateTimeImmutable $to): array
{
    $start=$from->format('Y-m-d');
    $end=$to->format('Y-m-d');
    $tasks=rows('SELECT due_date,estimate,status FROM tasks WHERE user_id=? AND due_date BETWEEN ? AND ?',[$uid,$start,$end]);
    $focus=rows("SELECT DATE(started_at) AS day,SUM(actual_seconds) AS seconds FROM focus_sessions WHERE user_id=? AND state='finished' AND started_at>=? AND started_at<? GROUP BY DATE(started_at)",[$uid,$start,$to->modify('+1 day')->format('Y-m-d')]);
    $blocks=rows("SELECT day,SUM(end_minute-start_minute) AS minutes FROM schedule_blocks WHERE user_id=? AND day BETWEEN ? AND ? AND kind='study' GROUP BY day",[$uid,$start,$end]);
    return daily_series($tasks,$focus,$blocks,$from,$to);
}

function period_export_data(array $series): array
{
    $data=[['Дата','Задач со сроком','Выполнено','Оценка задач, мин','Календарь, мин','Фокус, мин']];
    foreach($series as $day=>$r) {
        $data[]=[$day,$r['tasks'],$r['done'],$r['planned'],$r['scheduled'],round($r['focus']/60,1)];
    }
    return $data;
}

function render_period_report(int $uid): void
{
    [$from,$to]=report_period();
    $series=report_series($uid,$from,$to);
    $total=array_sum(array_column($series,'tasks'));
    $done=array_sum(array_column($series,'done'));
    $focus=array_sum(array_column($series,'focus'));
    $scheduled=array_sum(array_column($series,'scheduled'));
    ?>
    <p class="lead">Сравните запланированную учебную нагрузку и зафиксированное время концентрации за выбранный период.</p>
    <form method="get" class="form">
        <?=hidden_field('page','period_report')?>
        <div class="form-pair">
            <?php field('from','Начало периода','date',$from->format('Y-m-d')); ?>
            <?php field('to','Конец периода','date',$to->format('Y-m-d')); ?>
        </div>
        <button>Показать отчет</button>
    </form>
    <section class="cards metrics">
        <article class="panel"><span>Задач выполнено</span><strong><?=completion_rate($done,$total)?>%</strong><p><?=$done?> из <?=$total?></p></article>
        <article class="panel"><span>Учебный календарь, мин</span><strong><?=$scheduled?></strong></article>
        <article class="panel"><span>Фокус-сессии, мин</span><strong><?=round($focus/60,1)?></strong></article>
    </section>
    <article class="panel">
        <h2>Нагрузка по дням</h2>
        <p class="muted">Календарь учитывает только интервалы самостоятельной работы. Фокус отражает завершенные интервалы таймера. Эти показатели не включают автоматически все время обучения.</p>
        <table>
            <thead>
                <tr><th>Дата</th><th>Задач со сроком</th><th>Выполнено</th><th>Оценка задач, мин</th><th>Календарь, мин</th><th>Фокус, мин</th></tr>
            </thead>
            <tbody>
                <?php foreach($series as $day=>$r): ?>
                    <tr>
                        <td><?=h($day)?></td>
                        <td><?=$r['tasks']?></td>
                        <td><?=$r['done']?></td>
                        <td><?=$r['planned']?></td>
                        <td><?=$r['scheduled']?></td>
                        <td><?=round($r['focus']/60,1)?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <p class="export-links">
            <?php $params=['kind'=>'period','from'=>$from->format('Y-m-d'),'to'=>$to->format('Y-m-d')]; ?>
            <a class="button" href="<?=h(url('export',$params+['format'=>'xlsx']))?>">Скачать XLSX</a>
            <a class="button" href="<?=h(url('export',$params+['format'=>'docx']))?>">Скачать DOCX</a>
        </p>
    </article>
    <?php
}
