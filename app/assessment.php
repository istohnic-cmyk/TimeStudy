<?php
declare(strict_types=1);
const ASSESSMENT_VERSION=1;
// Fixed educational question bank; new content requires a new version.
function assessment_bank(): array {
    return [
        1=>['priority','На завтра назначена защита проекта. На сегодня также запланировано необязательное оформление заметок. Как распределить время?', ['Закончить подготовку к защите, затем вернуться к заметкам','Сначала оформить заметки','Начать оба дела одновременно'],0,'Защита имеет существенный результат и ближайший срок.'],
        2=>['priority','До сдачи отчета десять дней. Как не превратить важную работу в срочную?', ['Ждать напоминания преподавателя','Зарезервировать время для этапов отчета уже на этой неделе','Выполнять только текущие мелкие дела'],1,'Раннее планирование снижает риск дефицита времени.'],
        3=>['planning','Свободно 90 минут. Две работы требуют 45 и 35 минут. Желателен резерв 15 минут. Как поступить?', ['Запланировать 95 минут','Отказаться от резерва без пересмотра задач','Выделить 45 минут первой, 30 второй и 15 резерву'],2,'План должен укладываться в доступные 90 минут; оставшуюся часть второй работы нужно перенести.'],
        4=>['planning','Как проверить, что цель по чтению выполнена?', ['До среды прочитать главы 1–2 и составить пять вопросов','Посвятить чтению больше времени','Читать по возможности'],0,'Конкретный объем, результат и срок позволяют проверить достижение.'],
        5=>['focus','В середине учебного блока возникает желание проверить чат, но срочных сообщений не ожидается. Как поступить?', ['Сразу открыть чат','Записать напоминание и проверить чат после блока','Прекратить учебу на день'],1,'Отложенная проверка сохраняет внимание на выбранном действии.'],
        6=>['focus','Два длинных интервала подряд привели к снижению качества решений. Как скорректировать следующий?', ['Продолжать без отдыха','Увеличить длительность вдвое','Попробовать более короткий блок с запланированным перерывом'],2,'Длительность концентрации можно адаптировать к задаче и утомлению.'],
        7=>['reflection','По плану задача занимала 50 минут, фактически — 65. Каково отклонение?', ['На 15 минут больше плана','На 15 минут меньше плана','На 115 минут больше плана'],0,'Отклонение равно фактическому времени минус плановое: 65 − 50 = 15.'],
        8=>['reflection','За неделю выполнено четыре из пяти задач, одна задержалась из-за недоступности материала. Как использовать результат?', ['Считать неделю провальной','Уточнить зависимость и добавить резерв для похожих задач','Увеличить число задач без изменения плана'],1,'Причина задержки помогает улучшить последующее планирование.'],
    ];
}
function assessment_score(array $answers): array {
    $bank=assessment_bank();
    if(count($answers)!==count($bank)) throw new DomainException('Ответьте на все восемь вопросов.');
    $topics=[]; $canonical=[]; $score=0;
    foreach(trainer_topics() as $key=>$name) $topics[$key]=['name'=>$name,'correct'=>0,'total'=>0];
    foreach($bank as $id=>$question) {
        $choice=$answers[$id]??null;
        if(!is_int($choice) && (!is_string($choice)||!preg_match('/^[0-2]$/D',$choice))) throw new DomainException('Некорректный ответ на вопрос '.$id.'.');
        $choice=(int)$choice;
        if(!isset($question[2][$choice])) throw new DomainException('Некорректный вариант ответа.');
        $canonical[$id]=$choice;
        $correct=(int)($choice===$question[3]);
        $score+=$correct;
        $topics[$question[0]]['correct']+=$correct;
        $topics[$question[0]]['total']++;
    }
    return ['answers'=>$canonical,'score'=>$score,'total'=>count($bank),'topics'=>$topics];
}
function assessment_history(int $uid): array {
    return rows('SELECT id,answers_json,score,created_at FROM assessment_attempts WHERE user_id=? AND assessment_version=? ORDER BY id',[$uid,ASSESSMENT_VERSION]);
}
function assessment_latest(array $history): ?array {
    if(!$history) return null;
    return assessment_score(json_decode($history[count($history)-1]['answers_json'],true,512,JSON_THROW_ON_ERROR));
}
function assessment_submit(int $uid): never {
    if(integer('assessment_version',1,2147483647)!==ASSESSMENT_VERSION) throw new DomainException('Обновите страницу проверки.');
    $answers=$_POST['answers']??null;
    if(!is_array($answers)) throw new DomainException('Ответьте на все вопросы.');
    $result=assessment_score($answers);
    atomic_user($uid,function() use($uid,$result) {
        $count=one('SELECT COUNT(*) AS n FROM assessment_attempts WHERE user_id=? AND assessment_version=?',[$uid,ASSESSMENT_VERSION]);
        if((int)$count['n']>=100) throw new DomainException('Достигнут предел сохраненных итоговых проверок.');
        query('INSERT INTO assessment_attempts(user_id,assessment_version,answers_json,score) VALUES(?,?,?,?)',[$uid,ASSESSMENT_VERSION,json_encode($result['answers'],JSON_THROW_ON_ERROR),$result['score']]);
    });
    flash('Проверка сохранена. Результат: '.$result['score'].' из '.$result['total'].'.');
    redirect('assessment');
}
function learning_route(array $trainer,?array $assessment): array {
    $links=[
        'priority'=>['matrix','priorities','Распределите пять задач по матрице и назначьте время важной несрочной задаче.'],
        'planning'=>['planning','smart_plan','Составьте недельный план с резервом времени и разбейте крупное задание на этапы.'],
        'focus'=>['pomodoro','focus','Проведите один блок без уведомлений, затем запишите результат и оцените длительность.'],
        'reflection'=>['review','weekly_review','Сравните план и факт по двум задачам, затем уточните оценку следующей недели.'],
    ];
    $route=[];
    foreach($trainer['topics'] as $key=>$topic) {
        $test=$assessment['topics'][$key]??null;
        $missing=$topic['total']-$topic['covered'];
        $incorrect=$topic['covered']-$topic['latest'];
        $testErrors=$test===null?0:$test['total']-$test['correct'];
        $reasons=[];
        if($incorrect) $reasons[]='Ошибки в последних ответах тренажера: '.$incorrect.'.';
        if($testErrors) $reasons[]='Ошибки итоговой проверки: '.$testErrors.'.';
        if($missing) $reasons[]='Еще не разобрано ситуаций: '.$missing.'.';
        if($test===null) $reasons[]='Итоговая проверка еще не пройдена.';
        $rank=$incorrect||$testErrors?0:($missing?1:($test===null?2:3));
        if(!$reasons) $reasons[]='Все ответы в данном разделе верны; примените навык на практике.';
        $route[]=['key'=>$key,'name'=>$topic['name'],'rank'=>$rank,'errors'=>$incorrect+$testErrors,'reasons'=>$reasons,'lesson'=>$links[$key][0],'tool'=>$links[$key][1],'exercise'=>$links[$key][2]];
    }
    usort($route,fn($a,$b)=>[$a['rank'],-$a['errors'],$a['key']]<=>[$b['rank'],-$b['errors'],$b['key']]);
    return $route;
}
function render_learning_route(int $uid): void {
    $trainer=trainer_summary(trainer_attempts($uid));
    $history=assessment_history($uid);
    $assessment=assessment_latest($history);
    echo '<article class="panel"><h2>Индивидуальный учебный маршрут</h2><p>Порядок разделов рассчитывается по последним ответам тренажера и итоговой проверки. Сначала идут темы с ошибками, затем непройденные ситуации. Это учебная рекомендация, а не оценка личности или психологическая диагностика.</p><p><a href="'.h(url('assessment')).'">Пройти итоговую проверку</a> · <a href="'.h(url('trainer')).'">Открыть тренажер</a> · <a href="'.h(url('simulator')).'">Симулятор дня</a></p></article>';
    foreach(learning_route($trainer,$assessment) as $i=>$step) {
        echo '<article class="panel"><h2>'.h(($i+1).'. '.$step['name']).'</h2><p><strong>'.h(['Повторить тему','Завершить упражнения','Проверить знания','Закрепить на практике'][$step['rank']]).'</strong></p><ul>';
        foreach($step['reasons'] as $reason) echo '<li>'.h($reason).'</li>';
        echo '</ul><p>'.h($step['exercise']).'</p><p><a href="'.h(url($step['lesson'])).'">Изучить материал</a> · <a href="'.h(url($step['tool'])).'">Выполнить практический шаг</a></p></article>';
    }
}
function render_assessment(int $uid): void {
    $history=assessment_history($uid);
    $latest=assessment_latest($history);
    echo '<article class="panel"><h2>Итоговая проверка знаний</h2><p>Восемь новых вопросов: по два на каждый раздел. Ответы проверяются одновременно после отправки. Результат показывает освоение этих заданий, а повторное прохождение не является независимым измерением эффективности обучения.</p><p><a href="'.h(url('learning_route')).'">Мой учебный маршрут</a></p>';
    if($latest!==null) {
        echo '<p><strong>Последний результат: '.h($latest['score']).' из '.h($latest['total']).'</strong></p><p>Первый результат: '.h($history[0]['score']).' из '.h($latest['total']).'. Попыток: '.h(count($history)).'.</p><div class="table-wrap"><table><thead><tr><th>Тема</th><th>Верно</th></tr></thead><tbody>';
        foreach($latest['topics'] as $topic) echo '<tr><td>'.h($topic['name']).'</td><td>'.h($topic['correct']).' / '.h($topic['total']).'</td></tr>';
        echo '</tbody></table></div>';
    } else echo '<p>Вы еще не проходили итоговую проверку.</p>';
    echo '</article><article class="panel"><form class="form" method="post">'.token().'<input type="hidden" name="action" value="assessment_submit"><input type="hidden" name="assessment_version" value="'.ASSESSMENT_VERSION.'">';
    foreach(assessment_bank() as $id=>$q) {
        echo '<fieldset><legend>'.h($id.'. '.$q[1]).'</legend>';
        foreach($q[2] as $choice=>$text) echo '<label class="trainer-option"><input type="radio" required name="answers['.h($id).']" value="'.h($choice).'"><span>'.h($text).'</span></label>';
        echo '</fieldset>';
    }
    echo '<button type="submit">Завершить проверку</button></form></article>';
    if($latest!==null) {
        echo '<article class="panel"><h2>Разбор последней попытки</h2>';
        foreach(assessment_bank() as $id=>$q) echo '<div class="trainer-feedback"><strong>'.h($id.'. '.($latest['answers'][$id]===$q[3]?'Верно':'Нужно повторить')).'</strong><p>'.h($q[4]).'</p><p>Правильный вариант: '.h($q[2][$q[3]]).'</p></div>';
        echo '</article><article class="panel"><h2>История проверок</h2><div class="table-wrap"><table><thead><tr><th>Дата</th><th>Балл</th></tr></thead><tbody>';
        foreach(array_reverse($history) as $attempt) echo '<tr><td>'.h($attempt['created_at']).'</td><td>'.h($attempt['score']).' / 8</td></tr>';
        echo '</tbody></table></div></article>';
    }
}
