<?php
declare(strict_types=1);
const SIMULATOR_VERSION=1;
// All times are elapsed minutes from the start of a fictional study day.
function simulator_cases(): array {
    return [
        1=>['name'=>'Подготовка к защите','context'=>'До окончания свободного блока нужно подготовить защиту и закрыть текущие обязательства.','budget'=>150,'reserve'=>20,'tasks'=>[
            1=>['Отправить обязательную форму',15,30,4],
            2=>['Подготовить доклад',50,90,8],
            3=>['Проверить презентацию',30,120,6],
            4=>['Прочитать дополнительную статью',35,150,3],
            5=>['Оформить папки с файлами',20,150,1],
        ]],
        2=>['name'=>'Неожиданное сокращение времени','context'=>'Встреча сократила доступный учебный блок. Нужно пересмотреть план, а не отменять весь отдых.','budget'=>110,'reserve'=>15,'tasks'=>[
            1=>['Ответить по командному проекту',10,25,4],
            2=>['Решить обязательные задачи',40,70,8],
            3=>['Подготовить вопросы к семинару',25,95,5],
            4=>['Улучшить оформление конспекта',35,110,2],
            5=>['Разобрать необязательные материалы',20,110,1],
        ]],
        3=>['name'=>'Срочное и важное','context'=>'Важные долгосрочные дела конкурируют с мелкими срочными запросами. Выберите очередность с учетом сроков.','budget'=>180,'reserve'=>25,'tasks'=>[
            1=>['Подтвердить участие в семинаре',10,20,3],
            2=>['Сдать расчет по дисциплине',45,80,8],
            3=>['Продвинуть проект ВКР',55,155,9],
            4=>['Повторить тему к экзамену',30,155,5],
            5=>['Разобрать неважные сообщения',20,55,1],
            6=>['Переоформить титульный лист черновика',25,180,1],
        ]],
    ];
}
function simulator_order(array $case,array $ranks): array {
    $tasks=$case['tasks'];
    if(count($ranks)!==count($tasks)) throw new DomainException('Укажите очередность для каждой задачи.');
    $selected=[];
    foreach($tasks as $id=>$task) {
        $rank=$ranks[$id]??null;
        if(!is_int($rank)&&(!is_string($rank)||!preg_match('/^[0-6]$/D',$rank))) throw new DomainException('Некорректный номер очереди.');
        $rank=(int)$rank;
        if($rank<0||$rank>count($tasks)) throw new DomainException('Номер очереди вне диапазона.');
        if($rank===0) continue;
        if(isset($selected[$rank])) throw new DomainException('Две задачи занимают одну позицию.');
        $selected[$rank]=$id;
    }
    ksort($selected,SORT_NUMERIC);
    return array_values($selected);
}
function simulator_evaluate(array $case,array $order): array {
    $tasks=$case['tasks']; $capacity=$case['budget']-$case['reserve'];
    $elapsed=0; $score=0; $results=[]; $seen=[];
    foreach($order as $id) {
        if(!is_int($id)||!isset($tasks[$id])||isset($seen[$id])) throw new DomainException('Недопустимая последовательность задач.');
        $seen[$id]=true;
        [$name,$duration,$deadline,$points]=$tasks[$id];
        if($elapsed+$duration>$capacity) {
            $results[]=['id'=>$id,'name'=>$name,'state'=>'no_time','start'=>null,'end'=>null,'points'=>0];
            continue;
        }
        $start=$elapsed; $elapsed+=$duration;
        $onTime=$elapsed<=$deadline;
        $earned=$onTime?$points:0; $score+=$earned;
        $results[]=['id'=>$id,'name'=>$name,'state'=>$onTime?'on_time':'late','start'=>$start,'end'=>$elapsed,'points'=>$earned];
    }
    foreach($tasks as $id=>$task) if(!isset($seen[$id])) $results[]=['id'=>$id,'name'=>$task[0],'state'=>'deferred','start'=>null,'end'=>null,'points'=>0];
    return ['score'=>$score,'used'=>$elapsed,'free'=>$capacity-$elapsed,'reserve'=>$case['reserve'],'results'=>$results];
}
// Search all ordered subsets (at most six tasks) for a transparent reference score.
function simulator_optimum(array $case): array {
    $best=['score'=>-1,'used'=>PHP_INT_MAX,'order'=>[]];
    $walk=function(array $prefix,array $remaining) use (&$walk,&$best,$case): void {
        $result=simulator_evaluate($case,$prefix);
        if($result['score']>$best['score']||($result['score']===$best['score']&&[$result['used'],count($prefix)]<[$best['used'],count($best['order'])])) {
            $best=['score'=>$result['score'],'used'=>$result['used'],'order'=>$prefix];
        }
        foreach($remaining as $i=>$id) {
            $next=$remaining; unset($next[$i]);
            $walk([...$prefix,$id],$next);
        }
    };
    $walk([],array_keys($case['tasks']));
    return $best;
}
function simulator_submit(int $uid): never {
    if(integer('simulator_version',1,2147483647)!==SIMULATOR_VERSION) throw new DomainException('Обновите страницу симулятора.');
    $id=integer('case_id',1,2147483647); $case=simulator_cases()[$id]??null;
    if(!$case) throw new DomainException('Ситуация не найдена.');
    $ranks=$_POST['ranks']??null;
    if(!is_array($ranks)) throw new DomainException('Укажите очередность задач.');
    $order=simulator_order($case,$ranks); $result=simulator_evaluate($case,$order);
    atomic_user($uid,function() use($uid,$id,$order,$result) {
        $n=one('SELECT COUNT(*) AS n FROM simulator_attempts WHERE user_id=? AND simulator_version=?',[$uid,SIMULATOR_VERSION]);
        if((int)$n['n']>=150) throw new DomainException('Достигнут предел сохраненных попыток симулятора.');
        query('INSERT INTO simulator_attempts(user_id,simulator_version,case_id,order_json,score,used_minutes) VALUES(?,?,?,?,?,?)',[$uid,SIMULATOR_VERSION,$id,json_encode($order,JSON_THROW_ON_ERROR),$result['score'],$result['used']]);
    });
    flash('План сохранен. Баллы за задачи в срок: '.$result['score'].'.');
    header('Location: '.url('simulator',['case_id'=>$id]),true,303); exit;
}
function simulator_selected(): int {
    $id=$_GET['case_id']??'1';
    if(!is_string($id)||!preg_match('/^[1-3]$/D',$id)) throw new DomainException('Ситуация не найдена.');
    return (int)$id;
}
function simulator_history(int $uid, int $id): array {
    return rows('SELECT id,order_json,score,used_minutes,created_at FROM simulator_attempts WHERE user_id=? AND simulator_version=? AND case_id=? ORDER BY id DESC',[$uid,SIMULATOR_VERSION,$id]);
}
function render_simulator(int $uid): void {
    $cases=simulator_cases(); $id=simulator_selected(); $case=$cases[$id];
    $history=simulator_history($uid,$id); $latest=$history[0]??null;
    echo '<article class="panel"><h2>Симулятор учебного дня</h2><p>Три вымышленных ситуации. Распределите задачи по очереди; номер 0 означает перенос. Задачи неделимы, выполняются последовательно и получают баллы только при завершении до срока включительно. Если задача не помещается в остаток рабочего времени, она пропускается. Резерв не расходуется. Баллы — условная учебная модель, не оценка личности.</p><nav class="sim-links" aria-label="Ситуации">';
    foreach($cases as $key=>$scenario) echo '<a href="'.h(url('simulator',['case_id'=>$key])).'"'.($key===$id?' aria-current="page"':'').'>'.h($scenario['name']).'</a> ';
    echo '</nav></article><article class="panel"><h2>'.h($case['name']).'</h2><p>'.h($case['context']).'</p><p>Доступно: <strong>'.h($case['budget']).' мин</strong>; резерв: '.h($case['reserve']).' мин; рабочее время: '.h($case['budget']-$case['reserve']).' мин.</p><form class="form" method="post">'.token().'<input type="hidden" name="action" value="simulator_submit"><input type="hidden" name="simulator_version" value="'.SIMULATOR_VERSION.'"><input type="hidden" name="case_id" value="'.$id.'"><div class="table-wrap"><table><thead><tr><th>Задача</th><th>Минуты</th><th>Срок от начала, мин</th><th>Баллы</th><th>Очередь</th></tr></thead><tbody>';
    $old=$latest?array_flip(json_decode($latest['order_json'],true,512,JSON_THROW_ON_ERROR)):[];
    foreach($case['tasks'] as $key=>$task) {
        echo '<tr><td>'.h($task[0]).'</td><td>'.h($task[1]).'</td><td>'.h($task[2]).'</td><td>'.h($task[3]).'</td><td><select aria-label="Очередь: '.h($task[0]).'" name="ranks['.$key.']">';
        $rank=isset($old[$key])?$old[$key]+1:0;
        for($i=0;$i<=count($case['tasks']);$i++) echo '<option value="'.$i.'"'.($i===$rank?' selected':'').'>'.($i===0?'Перенести':$i).'</option>';
        echo '</select></td></tr>';
    }
    echo '</tbody></table></div><button type="submit">Проверить мой план</button></form></article>';
    if(!$latest) {echo '<article class="panel"><p>Пока нет попыток по этой ситуации. Составьте план, чтобы увидеть последствия решений.</p></article>'; return;}
    $result=simulator_evaluate($case,json_decode($latest['order_json'],true,512,JSON_THROW_ON_ERROR)); $best=simulator_optimum($case);
    echo '<article class="panel"><h2>Разбор последней попытки</h2><p><strong>Ваш результат: '.h($result['score']).' из '.h($best['score']).' достижимых баллов.</strong></p><p>Использовано '.h($result['used']).' мин; свободно '.h($result['free']).' мин сверх резерва '.h($result['reserve']).' мин.</p><div class="table-wrap"><table><thead><tr><th>Задача</th><th>Результат</th><th>Интервал, мин</th><th>Баллы</th></tr></thead><tbody>';
    $labels=['on_time'=>'В срок','late'=>'После срока','no_time'=>'Не поместилась','deferred'=>'Перенесена'];
    foreach($result['results'] as $r) echo '<tr><td>'.h($r['name']).'</td><td>'.h($labels[$r['state']]).'</td><td>'.h($r['start']===null?'—':$r['start'].'–'.$r['end']).'</td><td>'.h($r['points']).'</td></tr>';
    echo '</tbody></table></div><p>Пример плана с наибольшим числом баллов: '; $names=[];
    foreach($best['order'] as $key) $names[]=$case['tasks'][$key][0];
    echo h(implode(' → ',$names)).'.</p><p>Сравните сроки и ценность задач. Попробуйте изменить очередность или перенести менее важное дело. <a href="'.h(url('priorities')).'">Матрица приоритетов</a> · <a href="'.h(url('smart_plan')).'">Недельный план</a></p></article>';
    echo '<article class="panel"><h2>История решений</h2><p>Попыток: '.count($history).'. Первый результат: '.h($history[count($history)-1]['score']).'. Лучший: '.h(max(array_column($history,'score'))).'.</p><div class="table-wrap"><table><thead><tr><th>Дата</th><th>Баллы</th><th>Занято, мин</th></tr></thead><tbody>';
    foreach(array_slice($history,0,20) as $r) echo '<tr><td>'.h($r['created_at']).'</td><td>'.h($r['score']).'</td><td>'.h($r['used_minutes']).'</td></tr>';
    echo '</tbody></table></div><p>Показаны последние 20 попыток. Повторные решения отражают тренировку на знакомой ситуации.</p></article>';
}
