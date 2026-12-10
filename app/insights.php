<?php
declare(strict_types=1);

// A diary day is a paired observation; absent days are not zero observations.
function diary_insights(array $entries): array
{
    $days=[];
    $planned=0; $actual=0; $absolute=0; $over=0; $under=0; $equal=0;
    foreach($entries as $entry) {
        $p=(int)$entry['planned_minutes'];
        $a=(int)$entry['actual_minutes'];
        $delta=$a-$p;
        $days[]=['day'=>$entry['day'],'planned'=>$p,'actual'=>$a,'delta'=>$delta];
        $planned+=$p; $actual+=$a; $absolute+=abs($delta);
        if($delta>0) $over++;
        elseif($delta<0) $under++;
        else $equal++;
    }
    $n=count($days);
    return ['days'=>$days,'n'=>$n,'planned'=>$planned,'actual'=>$actual,'delta'=>$actual-$planned,
        'mae'=>$n?round($absolute/$n,1):null,'ratio'=>$planned>0?round(100*$actual/$planned,1):null,
        'over'=>$over,'under'=>$under,'equal'=>$equal];
}

function assessment_trend(array $history): array
{
    $n=count($history);
    $total=count(assessment_bank());
    $first=$n?(int)$history[0]['score']:null;
    $last=$n?(int)$history[$n-1]['score']:null;
    return ['n'=>$n,'total'=>$total,'first'=>$first,'last'=>$last,
        'difference'=>$n>=2?$last-$first:null,'history'=>$history];
}

function personal_insights(int $uid,DateTimeImmutable $from,DateTimeImmutable $to): array
{
    $entries=rows('SELECT day,planned_minutes,actual_minutes FROM reflections WHERE user_id=? AND day BETWEEN ? AND ? ORDER BY day',[$uid,$from->format('Y-m-d'),$to->format('Y-m-d')]);
    $history=rows('SELECT id,score,created_at FROM assessment_attempts WHERE user_id=? AND assessment_version=? AND created_at>=? AND created_at<? ORDER BY id',[$uid,ASSESSMENT_VERSION,$from->format('Y-m-d'),$to->modify('+1 day')->format('Y-m-d')]);
    return ['from'=>$from->format('Y-m-d'),'to'=>$to->format('Y-m-d'),'calendar_days'=>$from->diff($to)->days+1,
        'diary'=>diary_insights($entries),'assessment'=>assessment_trend($history)];
}

function insight_value(int|float|null $v,string $suffix=''): string
{
    return $v===null?'—':str_replace('.',',',(string)$v).$suffix;
}

function personal_insights_export(array $data): array
{
    $d=$data['diary']; $a=$data['assessment'];
    $out=[['Раздел','Показатель','Значение','Единица'],
        ['Период','Начало',$data['from'],''],['Период','Конец',$data['to'],''],
        ['Дневник','Дни с записями',$d['n'],'из '.$data['calendar_days']],
        ['Дневник','План',$d['n']?$d['planned']:'—','мин'],
        ['Дневник','Факт',$d['n']?$d['actual']:'—','мин'],
        ['Дневник','Средняя абсолютная ошибка',insight_value($d['mae']),'мин'],
        ['Дневник','Факт к плану',insight_value($d['ratio']),'%'],
        ['Проверка','Попытки',$a['n'],''],['Проверка','Первый балл',insight_value($a['first']),'из '.$a['total']],
        ['Проверка','Последний балл',insight_value($a['last']),'из '.$a['total']],
        ['Проверка','Изменение',insight_value($a['difference']),'балл']];
    foreach($d['days'] as $day) {
        $out[]=['День '.$day['day'],'План',$day['planned'],'мин'];
        $out[]=['День '.$day['day'],'Факт',$day['actual'],'мин'];
        $out[]=['День '.$day['day'],'Отклонение',$day['delta'],'мин'];
    }
    foreach($a['history'] as $i=>$attempt) $out[]=['Попытка '.($i+1),$attempt['created_at'],(int)$attempt['score'],'из '.$a['total']];
    $out[]=['Методика','Дневник — самоотчет. Отсутствующие дни не включены в суммы. Повторение банка не доказывает рост навыков.','',''];
    return $out;
}

function render_personal_insights(int $uid): void
{
    [$from,$to]=report_period();
    $data=personal_insights($uid,$from,$to);
    $d=$data['diary']; $a=$data['assessment'];
    ?>
    <p class="lead">Сопоставьте оценки времени из дневника с фактическими затратами и проследите изменение баллов итоговой проверки. Учитываются только записи выбранного периода.</p>
    <form method="get" class="form panel">
        <?=hidden_field('page','insights')?>
        <div class="form-pair">
            <?php field('from','Начало периода','date',$data['from']); ?>
            <?php field('to','Конец периода','date',$data['to']); ?>
        </div>
        <button>Рассчитать показатели</button>
    </form>
    <section class="cards metrics">
        <?php score_card('Дни с записями',$d['n'].' / '.$data['calendar_days'],''); ?>
        <?php score_card('План, мин',$d['n']?$d['planned']:'—',''); ?>
        <?php score_card('Факт, мин',$d['n']?$d['actual']:'—',''); ?>
        <?php score_card('Средняя абсолютная ошибка',insight_value($d['mae'],' мин'),''); ?>
    </section>
    <article class="panel">
        <h2>Сравнение планового и фактического времени</h2>
        <p>Факт к плану: <strong><?=h(insight_value($d['ratio'],'%'))?></strong>. Дней выше плана: <?=$d['over']?>; ниже: <?=$d['under']?>; совпадений: <?=$d['equal']?>.</p>
        <p class="muted">Средняя абсолютная ошибка — среднее значение |факт − план|. Нулевой план не позволяет вычислить отношение; дни без записи не приравниваются к нулю. Дневник не суммируется с таймером и календарем.</p>
        <?php if(!$d['n']): ?><p>Нет записей дневника за период. <a href="<?=h(url('journal'))?>">Заполнить дневник</a>.</p><?php else:
            $max=max(1,...array_column($d['days'],'planned'),...array_column($d['days'],'actual')); ?>
            <div class="insight-legend"><span>План</span><span>Факт</span></div>
            <?php foreach($d['days'] as $day): ?>
                <div class="insight-day">
                    <strong><?=h($day['day'])?></strong>
                    <div class="insight-bar"><span>План</span><progress class="plan-bar" max="<?=$max?>" value="<?=$day['planned']?>" aria-label="План <?=h($day['day'])?>"></progress><span><?=$day['planned']?> мин</span></div>
                    <div class="insight-bar"><span>Факт</span><progress max="<?=$max?>" value="<?=$day['actual']?>" aria-label="Факт <?=h($day['day'])?>"></progress><span><?=$day['actual']?> мин</span></div>
                    <p class="muted">Отклонение: <?=h(sprintf('%+d',$day['delta']))?> мин</p>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </article>
    <article class="panel">
        <h2>Динамика итоговой проверки</h2>
        <p>Попыток: <strong><?=$a['n']?></strong>. Первый балл: <?=h(insight_value($a['first']))?>; последний: <?=h(insight_value($a['last']))?>; изменение: <?=h(insight_value($a['difference']))?>.</p>
        <p class="muted">Сравнение относится к одной версии банка вопросов. Повторные ответы не подтверждают изменение навыков в реальной жизни.</p>
        <?php foreach($a['history'] as $i=>$attempt): ?>
            <div class="insight-day"><strong>Попытка <?=$i+1?> · <?=h($attempt['created_at'])?></strong>
                <div class="insight-bar"><span>Балл</span><progress max="<?=$a['total']?>" value="<?=(int)$attempt['score']?>" aria-label="Балл попытки <?=$i+1?>"></progress><span><?=(int)$attempt['score']?> / <?=$a['total']?></span></div>
            </div>
        <?php endforeach; ?>
        <?php if(!$a['n']): ?><p>Нет попыток за период. <a href="<?=h(url('assessment'))?>">Пройти проверку</a>.</p><?php endif; ?>
    </article>
    <article class="panel"><h2>Выгрузка индивидуального отчета</h2><p>Сводка и исходные числовые наблюдения за выбранный период.</p>
        <div class="export-links">
            <?php $params=['kind'=>'insights','from'=>$data['from'],'to'=>$data['to']]; ?>
            <a class="button" href="<?=h(url('export',$params+['format'=>'xlsx']))?>">Скачать XLSX</a>
            <a class="button" href="<?=h(url('export',$params+['format'=>'docx']))?>">Скачать DOCX</a>
        </div>
    </article>
    <?php
}

// Cohort means compare the SAME repeat participants, not changing populations.
function cohort_insights(int $students,array $records): array
{
    $tested=count($records); $repeat=0; $first=0; $last=0; $latest=0; $up=0; $same=0; $down=0;
    foreach($records as $record) {
        $f=(int)$record['first_score']; $l=(int)$record['last_score'];
        $latest+=$l;
        if((int)$record['attempts']<2) continue;
        $repeat++; $first+=$f; $last+=$l;
        if($l>$f) $up++;
        elseif($l<$f) $down++;
        else $same++;
    }
    return ['students'=>$students,'tested'=>$tested,'repeat'=>$repeat,'coverage'=>$students?round(100*$tested/$students,1):null,
        'latest_mean'=>$tested?round($latest/$tested,2):null,'first_repeat_mean'=>$repeat?round($first/$repeat,2):null,
        'last_repeat_mean'=>$repeat?round($last/$repeat,2):null,'delta_mean'=>$repeat?round(($last-$first)/$repeat,2):null,
        'up'=>$up,'same'=>$same,'down'=>$down];
}

function cohort_data(array $actor,?int $groupId): array
{
    if($groupId!==null) permitted_group($actor,$groupId);
    [$scope,$params]=group_scope($actor,'u.id',$groupId);
    $where="r.code='student' AND $scope";
    $students=(int)one("SELECT COUNT(*) AS n FROM users u JOIN roles r ON r.id=u.role_id WHERE $where",$params)['n'];
    $records=rows("SELECT a.attempts,f.score AS first_score,l.score AS last_score FROM (SELECT user_id,COUNT(*) AS attempts,MIN(id) AS first_id,MAX(id) AS last_id FROM assessment_attempts WHERE assessment_version=? GROUP BY user_id) a JOIN assessment_attempts f ON f.id=a.first_id JOIN assessment_attempts l ON l.id=a.last_id JOIN users u ON u.id=a.user_id JOIN roles r ON r.id=u.role_id WHERE $where",[ASSESSMENT_VERSION,...$params]);
    return cohort_insights($students,$records);
}

function cohort_export(array $data): array
{
    return [['Показатель','Значение'],['Студенты',$data['students']],['Прошли проверку',$data['tested']],
        ['Охват',insight_value($data['coverage'],'%')],['Средний последний балл',insight_value($data['latest_mean'])],
        ['Повторные участники',$data['repeat']],['Средний первый балл повторных участников',insight_value($data['first_repeat_mean'])],
        ['Средний последний балл повторных участников',insight_value($data['last_repeat_mean'])],
        ['Среднее парное изменение',insight_value($data['delta_mean'])],['Рост',$data['up']],['Без изменений',$data['same']],['Снижение',$data['down']],
        ['Методика','Текущий состав группы, одна версия банка, повторное прохождение не доказывает рост реальных навыков.']];
}

function render_cohort(array $actor): void
{
    $groupId=selected_group($actor);
    $data=cohort_data($actor,$groupId);
    ?>
    <p class="lead">Сводная динамика итоговой проверки по текущему составу доступных учебных групп. Личные дневники и тексты ответов не раскрываются.</p>
    <form method="get" class="form panel">
        <?=hidden_field('page','cohort_insights')?>
        <?php select_field('group_id','Учебная группа',[''=>'Все доступные группы']+group_choices(accessible_groups($actor)),$groupId??''); ?>
        <button>Показать результаты</button>
    </form>
    <section class="cards metrics">
        <?php score_card('Студенты',$data['students'],''); ?>
        <?php score_card('Прошли проверку',$data['tested'],''); ?>
        <?php score_card('Охват',insight_value($data['coverage'],'%'),''); ?>
        <?php score_card('Повторные участники',$data['repeat'],''); ?>
    </section>
    <article class="panel"><h2>Сравнение результатов</h2>
        <p>Средний последний балл всех прошедших: <strong><?=h(insight_value($data['latest_mean']))?></strong> из <?=count(assessment_bank())?>.</p>
        <p>Первый и последний баллы сравниваются только у студентов с двумя и более попытками. Это позволяет исключить изменение состава сравниваемых участников.</p>
        <dl class="insight-summary">
            <dt>Средний первый балл повторных участников</dt><dd><?=h(insight_value($data['first_repeat_mean']))?></dd>
            <dt>Средний последний балл повторных участников</dt><dd><?=h(insight_value($data['last_repeat_mean']))?></dd>
            <dt>Среднее парное изменение, балл</dt><dd><?=h(insight_value($data['delta_mean']))?></dd>
        </dl>
        <?php foreach(['up'=>'Рост балла','same'=>'Без изменений','down'=>'Снижение балла'] as $key=>$name): ?>
            <div class="insight-bar"><span><?=h($name)?></span><progress max="<?=max(1,$data['repeat'])?>" value="<?=$data[$key]?>" aria-label="<?=h($name)?>"></progress><span><?=$data[$key]?></span></div>
        <?php endforeach; ?>
        <p class="muted">Статистика использует только текущий состав групп и одну версию банка. При отсутствии повторных попыток средние парные показатели не рассчитываются.</p>
        <a class="button" href="<?=h(url('cohort_export',$groupId===null?[]:['group_id'=>$groupId]))?>">Скачать XLSX</a>
    </article>
    <?php
}
