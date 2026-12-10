<?php
declare(strict_types=1);

function render_workload(): void
{
    $defaults=['days'=>5,'daily'=>180,'fixed'=>300,'required'=>480,'reserve'=>15,'session'=>25];
    $values=$defaults;
    $result=null;
    $error=null;
    if (isset($_GET['calculate'])) {
        try {
            foreach ($defaults as $key=>$default) {
                $values[$key]=scalar_input($_GET,$key,(string)$default);
            }
            $result=workload_result($values);
        } catch (DomainException $e) {
            $error=$e->getMessage();
        }
    } else {
        $result=workload_result($defaults);
    }
    ?>
    <p class="lead">Проверьте, поместятся ли учебные задачи в неделю с учетом обязательных занятий и резерва. Регистрация не нужна.</p>
    <div class="workload-layout">
        <section class="panel">
            <h2>Исходные данные</h2>
            <form method="get" class="form compact-form">
                <input type="hidden" name="page" value="workload">
                <input type="hidden" name="calculate" value="1">
                <?php field('days','Учебных дней в неделю','number',$values['days'],'min="1" max="7"'); ?>
                <?php field('daily','Доступное время в день, мин','number',$values['daily'],'min="15" max="720"'); ?>
                <?php field('fixed','Обязательные занятия за неделю, мин','number',$values['fixed'],'min="0" max="5040"'); ?>
                <?php field('required','Самостоятельные задачи, мин','number',$values['required'],'min="0" max="10080"'); ?>
                <?php field('reserve','Резерв свободного времени, %','number',$values['reserve'],'min="0" max="50"'); ?>
                <?php field('session','Длина одного учебного интервала, мин','number',$values['session'],'min="15" max="120"'); ?>
                <button type="submit">Рассчитать нагрузку</button>
            </form>
        </section>
        <section class="panel workload-result" aria-live="polite">
            <h2>Баланс недели</h2>
            <?php if($error): ?>
                <p role="alert"><?=h($error)?></p>
            <?php elseif($result!==null): ?>
                <div class="result-highlight">
                    <span>Доступно для самостоятельных задач</span>
                    <strong><?=h($result['capacity'])?> мин</strong>
                </div>
                <dl class="balance-list">
                    <?php foreach(['gross'=>'Общий бюджет','remaining'=>'После обязательных занятий','buffer'=>'Резерв','sessions'=>'Учебных интервалов'] as $key=>$label): ?>
                    <div><dt><?=h($label)?></dt><dd><?=h($result[$key])?><?=$key==='sessions'?'':' мин'?></dd></div>
                    <?php endforeach; ?>
                </dl>
                <?php if ($result['fixed_gap']>0): ?>
                    <p class="load-warning">Даже обязательные занятия превышают бюджет на <?=h($result['fixed_gap'])?> мин.</p>
                <?php endif; ?>
                <?php if ($result['gap']>0): ?>
                    <p class="load-warning">Дефицит: <?=h($result['gap'])?> мин. Перенесите часть задач или увеличьте чистое время самостоятельной работы примерно на <?=h($result['daily_extra'])?> мин в день (без учета дополнительного резерва).</p>
                <?php else: ?>
                    <p class="load-ok">После выполнения задач останется <?=h($result['free'])?> мин сверх заложенного резерва.</p>
                <?php endif; ?>
                <p class="muted">Расчет ориентировочный: интервалы могут потребовать перерывов и распределения по конкретным дням. В личном кабинете доступно планирование с учетом календаря.</p>
            <?php endif; ?>
            <a class="button" href="<?=h(url('smart_plan'))?>">Перейти к умному плану</a>
        </section>
    </div>
    <?php
}

function recurring_input(array $source): array
{
    $days=$source['days']??[];
    if (!is_array($days)) {
        throw new DomainException('Выберите дни недели.');
    }
    $first=scalar_input($source,'first',date('Y-m-d'));
    $weeks=workload_number($source,'weeks',1,12);
    $start=minute_of_day(scalar_input($source,'start'));
    $end=minute_of_day(scalar_input($source,'end'));
    $kind=scalar_input($source,'kind','class');
    if (!isset(block_types()[$kind])) {
        throw new DomainException('Неизвестный тип интервала.');
    }
    $title=trim(scalar_input($source,'title'));
    if ($title==='' || preg_match('//u',$title)!==1 || preg_match_all('/./us',$title)>180) {
        throw new DomainException('Название: от 1 до 180 символов.');
    }
    $dates=recurring_dates($first,$weeks,$days);
    if ($first<date('Y-m-d') || $first>date('Y-m-d',strtotime('+365 days'))) {
        throw new DomainException('Начальная дата должна быть в пределах ближайшего года.');
    }
    recurring_preview($dates,$start,$end,[]);
    return compact('first','weeks','days','start','end','kind','title','dates');
}

function recurring_for_user(int $uid,array $settings): array
{
    $dates=$settings['dates'];
    $existing=rows('SELECT day,start_minute,end_minute,title FROM schedule_blocks WHERE user_id=? AND day BETWEEN ? AND ?',[$uid,$dates[0],$dates[count($dates)-1]]);
    return recurring_preview($dates,$settings['start'],$settings['end'],$existing);
}

function apply_recurring(int $uid): never
{
    $settings=recurring_input($_POST);
    $total=atomic_user($uid,function() use($uid,$settings) {
        $plan=recurring_for_user($uid,$settings);
        if ($plan['conflicts']) {
            throw new DomainException('Серия не сохранена: обнаружено пересечение. Обновите предварительный просмотр.');
        }
        foreach ($plan['available'] as $day) {
            query('INSERT INTO schedule_blocks(user_id,title,day,start_minute,end_minute,kind) VALUES(?,?,?,?,?,?)',[$uid,$settings['title'],$day,$settings['start'],$settings['end'],$settings['kind']]);
        }
        return count($plan['available']);
    });
    flash('Создано повторяющихся интервалов: '.$total.'.');
    go_to('schedule',['week'=>$settings['first']]);
}

function render_recurring(int $uid): void
{
    $settings=null;
    $preview=null;
    if(isset($_GET['preview'])) {
        $settings=recurring_input($_GET);
        $preview=recurring_for_user($uid,$settings);
    }
    $days=$settings['days']??['1','3','5'];
    ?>
    <p class="lead">Создайте повторяющиеся учебные занятия одним действием. Сначала проверьте даты; если хотя бы одна занята, серия не будет сохранена.</p>
    <form method="get" class="form panel">
        <input type="hidden" name="page" value="recurring">
        <input type="hidden" name="preview" value="1">
        <?php field('title','Название','text',$settings['title']??'','maxlength="180"'); ?>
        <?php field('first','Начало периода','date',$settings['first']??date('Y-m-d'),'min="'.date('Y-m-d').'"'); ?>
        <?php field('weeks','Число недель','number',$settings['weeks']??4,'min="1" max="12"'); ?>
        <fieldset><legend>Дни недели</legend><div class="weekday-select">
        <?php foreach(['Пн','Вт','Ср','Чт','Пт','Сб','Вс'] as $i=>$label): ?>
            <label class="radio"><input type="checkbox" name="days[]" value="<?=$i+1?>" <?=in_array((string)($i+1),array_map('strval',$days),true)?'checked':''?>> <?=h($label)?></label>
        <?php endforeach; ?>
        </div></fieldset>
        <div class="form-pair">
            <?php field('start','Начало','time',clock_label($settings['start']??540)); ?>
            <?php field('end','Окончание','time',clock_label($settings['end']??600)); ?>
        </div>
        <?php select_field('kind','Тип интервала',block_types(),$settings['kind']??'class'); ?>
        <button type="submit">Предварительный просмотр</button>
    </form>
    <?php if($preview!==null): ?>
        <section class="panel"><h2>Предлагаемые интервалы</h2>
            <p>Свободно: <?=count($preview['available'])?>. Пересечений: <?=count($preview['conflicts'])?>.</p>
            <div class="date-chips">
                <?php foreach($settings['dates'] as $day): ?>
                    <span class="date-chip <?=isset($preview['conflicts'][$day])?'conflict':''?>"><?=h($day)?><?=isset($preview['conflicts'][$day])?' · занято':''?></span>
                <?php endforeach; ?>
            </div>
            <?php foreach($preview['conflicts'] as $day=>$names): ?>
                <p><?=h($day)?>: <?=h(implode(', ',$names))?></p>
            <?php endforeach; ?>
            <?php if(!$preview['conflicts']): ?>
                <?php start_form('recurring_apply'); ?>
                <?php foreach(['title','first','weeks','kind'] as $key) hidden_field($key,$settings[$key]); ?>
                <?php hidden_field('start',clock_label($settings['start'])); hidden_field('end',clock_label($settings['end'])); ?>
                <?php foreach($settings['days'] as $day) hidden_field('days[]',$day); ?>
                <?php end_form('Сохранить всю серию'); ?>
            <?php else: ?><p>Измените дни или время и повторите расчет.</p><?php endif; ?>
        </section>
    <?php endif; ?>
    <?php
}
