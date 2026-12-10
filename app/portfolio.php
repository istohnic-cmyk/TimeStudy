<?php
declare(strict_types=1);

// Attempt lists are ordered by primary key, oldest first. Missing scores stay null.
function portfolio_attempt_summary(array $scores,int $maximum): array {
    if($maximum<1) throw new DomainException('Некорректный максимум баллов.');
    $scores=array_map('intval',$scores);
    $first=$scores[0]??null;
    $last=$scores? $scores[count($scores)-1]:null;
    return ['count'=>count($scores),'first'=>$first,'last'=>$last,'best'=>$scores?max($scores):null,
        'maximum'=>$maximum,'delta'=>$first===null?null:$last-$first];
}
function portfolio_score(?int $value,int $max): string {
    return $value===null?'—':$value.' / '.$max;
}
function portfolio_next(array $route,array $simulations,array $assigned): array {
    $next=[];
    foreach($route as $step) {
        if($step['rank']===3) continue;
        $next[]=['title'=>$step['name'],'reason'=>implode(' ',$step['reasons']),
            'exercise'=>$step['exercise'],'page'=>$step['tool'],'params'=>[]];
    }
    foreach($assigned as $item) {
        if($item['count']===0 && empty($item['archived'])) $next[]=['title'=>$item['title'],'reason'=>'Нет сохраненной попытки. Срок: '.$item['due_date'].'.',
            'exercise'=>'Решите назначенную ситуацию.','page'=>'assigned_scenarios','params'=>['scenario_id'=>$item['id']]];
    }
    foreach($simulations as $item) {
        if($item['last']!==null && $item['last']<$item['maximum']) {
            $next[]=['title'=>$item['title'],'reason'=>'Последний результат: '.portfolio_score($item['last'],$item['maximum']).'.',
                'exercise'=>'Пересмотрите очередность и сохраните резерв времени.','page'=>'simulator','params'=>['case_id'=>$item['id']]];
        } elseif($item['count']===0) {
            $next[]=['title'=>$item['title'],'reason'=>'Ситуация еще не решалась.','exercise'=>'Составьте первый план.',
                'page'=>'simulator','params'=>['case_id'=>$item['id']]];
        }
    }
    return $next;
}
function portfolio_data(int $uid): array {
    $course=user_course_progress($uid);
    $trainer=trainer_summary(trainer_attempts($uid));
    $history=assessment_history($uid);
    $test=portfolio_attempt_summary(array_column($history,'score'),count(assessment_bank()));
    $simulations=[];
    // One scoped query for all built-in scenarios; avoid querying per scenario.
    $saved=rows('SELECT case_id,score FROM simulator_attempts WHERE user_id=? AND simulator_version=? ORDER BY id',[$uid,SIMULATOR_VERSION]);
    $byCase=[];
    foreach($saved as $row) $byCase[(int)$row['case_id']][]=$row['score'];
    foreach(simulator_cases() as $id=>$case) {
        $simulations[]=['id'=>$id,'title'=>$case['name']]+portfolio_attempt_summary($byCase[$id]??[],simulator_optimum($case)['score']);
    }
    $assigned=[];
    // Scope the query to current group membership; old attempts remain stored but are not exported.
    $saved=rows('SELECT a.scenario_id,a.score FROM custom_scenario_attempts a JOIN custom_scenarios c ON c.id=a.scenario_id JOIN group_members m ON m.group_id=c.group_id WHERE a.user_id=? AND m.student_id=? ORDER BY a.id',[$uid,$uid]);
    $byCase=[];
    foreach($saved as $row) $byCase[(int)$row['scenario_id']][]=$row['score'];
    foreach(custom_student_records($uid) as $row) {
        $id=(int)$row['id'];
        $assigned[]=['id'=>$id,'title'=>$row['title'],'due_date'=>$row['due_date'],'archived'=>$row['archived_at']!==null]+portfolio_attempt_summary($byCase[$id]??[],(int)$row['optimum_score']);
    }
    $next=portfolio_next(learning_route($trainer,assessment_latest($history)),$simulations,$assigned);
    return compact('course','trainer','test','simulations','assigned','next');
}
function portfolio_export(array $data,string $name,string $date): array {
    $out=[['Раздел','Показатель','Результат','Пояснение'],['Портфолио',$name,$date,'Внутренний учебный отчет, не диплом или сертификат']];
    $totals=progress_totals($data['course']);
    $out[]=['Курс','Изучено уроков',$totals['read'].' / '.$totals['lessons'],'По отметкам пользователя'];
    $out[]=['Курс','Освоено уроков',$totals['complete'].' / '.$totals['lessons'],'Материал, вопросы и принятая практика'];
    $out[]=['Курс','Принято практических работ',$totals['accepted'],'По текущим опубликованным урокам'];
    foreach($data['course'] as $lesson) {
        $out[]=['Урок',$lesson['title'],$lesson['correct'].' / '.$lesson['questions'],$lesson['complete']?'Освоен':'Не завершен'];
        if($lesson['practice']==='accepted') $out[]=['Практикум',$lesson['title'],portfolio_score($lesson['score']===null?null:(int)$lesson['score'],10),'Принято преподавателем'];
    }
    $t=$data['trainer'];
    $out[]=['Тренажер','Охват',$t['covered'].' / '.$t['total'],'Уникальные ситуации'];
    $out[]=['Тренажер','Последние верные ответы',$t['latest'].' / '.$t['covered'],'Только пройденные ситуации'];
    foreach($t['achievements'] as $title=>$earned) if($earned) $out[]=['Достижение',$title,'Получено','По сохраненным попыткам'];
    foreach([['Итоговая проверка',[['title'=>'Итоговый тест']+$data['test']]],['Симулятор',$data['simulations']],['Задания текущей группы',$data['assigned']]] as [$section,$items]) {
        foreach($items as $item) {
            $max=$item['maximum'];
            $out[]=[$section,$item['title'],'Первый: '.portfolio_score($item['first'],$max),'Попыток: '.$item['count']];
            $out[]=[$section,$item['title'],'Последний: '.portfolio_score($item['last'],$max),'Лучший: '.portfolio_score($item['best'],$max)];
            if($item['count']>1) $out[]=[$section,$item['title'],'Изменение: '.sprintf('%+d',$item['delta']),'Последний минус первый'];
        }
    }
    foreach($data['next'] as $item) $out[]=['Рекомендация',$item['title'],$item['reason'],$item['exercise']];
    return $out;
}
function portfolio_table(array $items): void {
    if(!$items) {echo '<p>Нет назначенных сценариев.</p>';return;}
    echo '<div class="table-wrap"><table><thead><tr><th>Ситуация</th><th>Попыток</th><th>Первый</th><th>Последний</th><th>Лучший</th><th>Изменение</th></tr></thead><tbody>';
    foreach($items as $item) {
        echo '<tr><td>'.h($item['title']).'</td><td>'.h($item['count']).'</td>';
        foreach(['first','last','best'] as $key) echo '<td>'.h(portfolio_score($item[$key],$item['maximum'])).'</td>';
        echo '<td>'.h($item['count']>1?sprintf('%+d',$item['delta']):'—').'</td></tr>';
    }
    echo '</tbody></table></div>';
}
function render_portfolio(array $actor): void {
    $data=portfolio_data((int)$actor['id']);
    $totals=progress_totals($data['course']); $t=$data['trainer']; $test=$data['test'];
    echo '<section class="panel"><h2>Портфолио учебных достижений</h2><p>Сводка за все время по текущим версиям учебных заданий. Баллы отражают освоение упражнений, а не подтверждение квалификации. Назначенные сценарии ограничены текущей группой.</p><div class="toolbar">';
    foreach(['xlsx'=>'XLSX','docx'=>'DOCX'] as $format=>$label) echo '<a class="button" href="'.h(url('export',['kind'=>'portfolio','format'=>$format])).'">Скачать '.$label.'</a> ';
    echo '</div></section><div class="cards">';
    score_card('Освоено уроков',$totals['complete'].' / '.$totals['lessons'],'Материал, вопросы и практика');
    score_card('Ситуации тренажера',$t['covered'].' / '.$t['total'],'Уникальные упражнения');
    score_card('Итоговая проверка',portfolio_score($test['last'],$test['maximum']),'Последняя попытка');
    echo '</div><section class="panel"><h2>Учебные достижения</h2><ul>';
    foreach($t['achievements'] as $name=>$earned) echo '<li>'.h($name).' — '.($earned?'получено':'еще не получено').'</li>';
    echo '</ul><p>Практических работ принято: '.h($totals['accepted']).'. <a href="'.h(url('course_progress')).'">Подробный прогресс курса</a></p></section><section class="panel"><h2>Результаты итоговой проверки</h2>';
    portfolio_table([['title'=>'Итоговый тест']+$test]);
    echo '<h2>Стандартные симуляции</h2>'; portfolio_table($data['simulations']);
    echo '<h2>Сценарии текущей группы</h2>'; portfolio_table($data['assigned']);
    echo '</section><section class="panel"><h2>Следующие учебные шаги</h2>';
    if(!$data['next']) echo '<p>Все текущие рекомендации выполнены. Продолжайте практическое закрепление навыков.</p>';
    foreach($data['next'] as $item) echo '<article class="grade-row"><h3>'.h($item['title']).'</h3><p>'.h($item['reason']).'</p><p>'.h($item['exercise']).' <a href="'.h(url($item['page'],$item['params'])).'">Открыть инструмент</a></p></article>';
    echo '</section>';
}
