<?php
declare(strict_types=1);
const TRAINER_VERSION = 1;
function trainer_topics(): array {
    return ['priority'=>'Приоритеты','planning'=>'Планирование','focus'=>'Концентрация','reflection'=>'Анализ времени'];
}
function trainer_cases(): array {
    // IDs and answer order are immutable within the version; revise under a new version.
    return [
        1=>['priority','Два срока','До отправки курсовой осталось два часа. Друг просит помочь оформить презентацию на следующую неделю. Что делать?',
            ['Сначала помочь другу','Завершить курсовую, затем согласовать время помощи','Выполнять оба дела одновременно'],1,
            ['Помощь другу не имеет ближайшего срока.','Срочная важная задача требует защищенного интервала.','Переключение увеличит риск пропустить срок.']],
        2=>['priority','Подготовка к экзамену','Экзамен через три недели. Сегодня нет срочных заданий. Как поступить?',
            ['Запланировать небольшие интервалы повторения на несколько дней','Начать подготовку за день до экзамена','Каждый день менять план без учета тем'],0,
            ['Важная несрочная работа выигрывает от распределенной подготовки.','Появится срочная задача с высокой нагрузкой.','Без структуры трудно оценить охват материала.']],
        3=>['priority','Отвлекающий запрос','Во время решения задачи приходит сообщение о необязательном мероприятии. Ответ ожидают до вечера.',
            ['Ответить немедленно и просмотреть остальные сообщения','Отложить решение задачи до завтра','Отметить время ответа после учебного интервала'],2,
            ['Уведомление не требует немедленного переключения.','Важная учебная работа будет отложена без причины.','Отдельный интервал для сообщений сохраняет концентрацию и срок ответа.']],
        4=>['planning','Бюджет времени','На вечер свободно 120 минут. План: две задачи по 70 минут. Как исправить план?',
            ['Записать обе задачи без изменений','Выбрать приоритетную задачу и выделить время на часть второй с резервом','Запланировать 140 минут и исключить перерывы'],1,
            ['Суммарная трудоемкость превышает доступное время.','Реалистичный план учитывает ограничения и неопределенность.','Перерывы не устраняют дефицит времени.']],
        5=>['planning','Большое задание','Нужно подготовить доклад через неделю, но пока непонятен объем работы.',
            ['Разбить работу на поиск материалов, план, текст и репетицию','Поставить одну задачу на последний день','Начать оформлять слайды до определения содержания'],0,
            ['Декомпозиция помогает оценивать трудоемкость и видеть прогресс.','Не останется резерва на ошибки или уточнения.','Оформление без содержания может привести к переделке.']],
        6=>['planning','Измеримая цель','Как сформулировать цель для подготовки по экономике?',
            ['Лучше знать экономику','Учиться больше каждый день','К пятнице решить 20 задач по спросу и предложению, разобрать ошибки'],2,
            ['Нельзя проверить достижение результата.','Не определены конкретный результат и срок.','Указаны действие, измеримый результат и срок.']],
        7=>['focus','Первый интервал','Трудно приступить к чтению сложной статьи. Как начать?',
            ['Ждать появления мотивации','Выделить короткий интервал и сформулировать конкретный результат чтения','Открыть несколько несвязанных статей одновременно'],1,
            ['Ожидание не помогает начать работу.','Небольшой ясный шаг снижает барьер начала.','Многозадачность затрудняет понимание.']],
        8=>['focus','Перерыв','После 25 минут сосредоточенной работы возникла усталость. Что разумнее?',
            ['Сделать короткий перерыв и затем оценить готовность продолжить','Игнорировать усталость до конца дня','Переключиться на бесконечную ленту без ограничения времени'],0,
            ['Короткий контролируемый перерыв помогает восстановить внимание.','Утомление может ухудшать качество работы.','Неограниченный перерыв может сорвать следующий интервал.']],
        9=>['focus','Прерывание','В течение учебного блока несколько раз проверялась почта. Как улучшить следующий блок?',
            ['Увеличить длительность блока вдвое','Убрать все перерывы','Отключить необязательные уведомления и выделить время для почты'],2,
            ['Длинный блок не устраняет источник прерываний.','Отмена перерывов не решает проблему сообщений.','Управление источником отвлечений уменьшает переключения.']],
        10=>['reflection','Отклонение плана','Три похожих задания планировались на 30 минут, а занимали примерно 45 минут. Что изменить?',
            ['Сохранить прежнюю оценку','Уточнить оценку похожих задач по фактическим затратам и оставить резерв','Считать все задачи неэффективными'],1,
            ['Ошибка оценки будет повторяться.','Фактические данные позволяют улучшить будущий план.','Отклонение не доказывает низкую эффективность.']],
        11=>['reflection','Невыполненный план','К концу недели остались две невыполненные задачи. Как провести разбор?',
            ['Определить причины, пересмотреть сроки и убрать лишние обязательства','Перенести все задачи без изменений','Отказаться от планирования'],0,
            ['Разбор причин помогает скорректировать нагрузку и приоритеты.','Не устраняется причина невыполнения.','Отказ от инструмента не решает проблему нагрузки.']],
        12=>['reflection','Оценка прогресса','Студент стал проводить за учебой больше времени. Что дополнительно проверить?',
            ['Только число минут','Только число созданных задач','Достижение целей, качество работы и устойчивость нагрузки'],2,
            ['Время не равно результату обучения.','Создание задач не означает их выполнение.','Показатели результата и нагрузки дополняют учет времени.']],
    ];
}
function trainer_evaluate(int $caseId,int $choice): array {
    $cases=trainer_cases();
    if (!isset($cases[$caseId]) || !isset($cases[$caseId][3][$choice])) {
        throw new DomainException('Выберите один из предложенных ответов.');
    }
    $case=$cases[$caseId];
    return ['correct'=>$choice===$case[4], 'feedback'=>$case[5][$choice], 'recommended'=>$case[3][$case[4]]];
}
function trainer_summary(array $attempts): array {
    $cases=trainer_cases();
    $topics=[];
    foreach(trainer_topics() as $key=>$name) {
        $topics[$key]=['name'=>$name,'total'=>0,'covered'=>0,'first'=>0,'latest'=>0];
    }
    foreach($cases as $case) $topics[$case[0]]['total']++;
    $first=[];
    $latest=[];
    // Caller supplies attempts ordered by id ascending.
    foreach($attempts as $attempt) {
        $id=(int)$attempt['case_id'];
        if (!isset($cases[$id])) continue;
        $first[$id]??=$attempt;
        $latest[$id]=$attempt;
    }
    foreach($latest as $id=>$attempt) {
        $key=$cases[$id][0];
        $topics[$key]['covered']++;
        $topics[$key]['first']+=(int)$first[$id]['is_correct'];
        $topics[$key]['latest']+=(int)$attempt['is_correct'];
    }
    $covered=count($latest);
    $initial=array_sum(array_column($topics,'first'));
    $current=array_sum(array_column($topics,'latest'));
    return ['topics'=>$topics,'covered'=>$covered,'total'=>count($cases),'first'=>$initial,'latest'=>$current,
        'first_rate'=>$covered?round(100*$initial/$covered,1):null,
        'latest_rate'=>$covered?round(100*$current/$covered,1):null,
        'achievements'=>['Первый шаг'=>$covered>0,'Все ситуации'=>$covered===count($cases),
            'Уверенное решение'=>$covered===count($cases)&&$current===count($cases)],'last_attempts'=>$latest];
}
function trainer_attempts(int $uid): array {
    return rows('SELECT id,case_id,choice,is_correct,created_at FROM trainer_attempts WHERE user_id=? AND case_version=? ORDER BY id',[$uid,TRAINER_VERSION]);
}
function trainer_submit(int $uid): never {
    $caseId=integer('case_id',1,2147483647);
    $choice=integer('choice',0,2);
    if(integer('case_version',1,2147483647)!==TRAINER_VERSION) throw new DomainException('Обновите страницу тренажера.');
    $result=trainer_evaluate($caseId,$choice);
    atomic_user($uid,function() use($uid,$caseId,$choice,$result) {
        $count=one('SELECT COUNT(*) AS n FROM trainer_attempts WHERE user_id=? AND case_version=?',[$uid,TRAINER_VERSION]);
        if ((int)$count['n']>=2000) throw new DomainException('Достигнут предел сохраненных попыток этой редакции.');
        query('INSERT INTO trainer_attempts(user_id,case_version,case_id,choice,is_correct) VALUES(?,?,?,?,?)',[$uid,TRAINER_VERSION,$caseId,$choice,(int)$result['correct']]);
    });
    flash(($result['correct']?'Верно. ':'Ответ можно улучшить. ').$result['feedback']);
    redirect('trainer');
}
function render_trainer(int $uid): void {
    $attempts=trainer_attempts($uid);
    $summary=trainer_summary($attempts);
    $last=$summary['last_attempts'];
    echo '<article class="panel"><h2>Практический тренажер</h2><p>Выберите действие в каждой учебной ситуации. После ответа появится объяснение и рекомендуемый вариант. Повторные ответы сохраняются, но не увеличивают число освоенных ситуаций.</p>';
    echo '<div class="cards"><article class="panel"><h3>Охват</h3><p>'.h($summary['covered']).' из '.h($summary['total']).'</p></article><article class="panel"><h3>Первая попытка</h3><p>'.h($summary['first_rate']===null?'—':$summary['first_rate'].'%').'</p></article><article class="panel"><h3>Последняя попытка</h3><p>'.h($summary['latest_rate']===null?'—':$summary['latest_rate'].'%').'</p></article></div><p class="muted">Доли рассчитаны по одним и тем же уже отвеченным ситуациям. Это учебная обратная связь, не психологическая диагностика.</p>';
    echo '<p><a href="'.h(url('trainer_results')).'">История и достижения</a></p></article>';
    foreach(trainer_cases() as $id=>$case) {
        echo '<article class="panel trainer-case"><h2>'.h($id.'. '.$case[1]).'</h2><p class="muted">'.h(trainer_topics()[$case[0]]).'</p><p>'.h($case[2]).'</p>';
        echo '<form method="post" class="form">'.token().'<input type="hidden" name="action" value="trainer_submit"><input type="hidden" name="case_id" value="'.h($id).'"><input type="hidden" name="case_version" value="'.TRAINER_VERSION.'"><fieldset><legend>Выберите действие</legend>';
        foreach($case[3] as $choice=>$text) {
            echo '<label class="trainer-option"><input type="radio" name="choice" value="'.h($choice).'" required> <span>'.h($text).'</span></label>';
        }
        echo '</fieldset><button type="submit">Проверить ответ</button></form>';
        if(isset($last[$id])) {
            $previous=$last[$id];
            $evaluation=trainer_evaluate($id,(int)$previous['choice']);
            echo '<div class="trainer-feedback"><strong>'.($evaluation['correct']?'Последний ответ верный':'Последний ответ можно улучшить').'</strong><p>'.h($evaluation['feedback']).'</p><p>Рекомендуемое действие: '.h($evaluation['recommended']).'</p></div>';
        }
        echo '</article>';
    }
}
function render_trainer_results(int $uid): void {
    $attempts=trainer_attempts($uid);
    $summary=trainer_summary($attempts);
    echo '<article class="panel"><h2>Учебные достижения</h2><p>Учитываются уникальные ситуации, а не количество повторов.</p><ul>';
    foreach($summary['achievements'] as $name=>$earned) echo '<li>'.h($name).' — '.($earned?'получено':'пока не получено').'</li>';
    echo '</ul><p><a href="'.h(url('trainer')).'">Перейти к тренажеру</a></p></article><article class="panel"><h2>Результаты по навыкам</h2><div class="table-wrap"><table><thead><tr><th>Навык</th><th>Охват</th><th>Верно впервые</th><th>Верно сейчас</th></tr></thead><tbody>';
    foreach($summary['topics'] as $topic) {
        echo '<tr><td>'.h($topic['name']).'</td><td>'.h($topic['covered'].' / '.$topic['total']).'</td><td>'.h($topic['first'].' / '.$topic['covered']).'</td><td>'.h($topic['latest'].' / '.$topic['covered']).'</td></tr>';
    }
    echo '</tbody></table></div></article><article class="panel"><h2>Последние 100 ответов</h2><div class="table-wrap"><table><thead><tr><th>Дата</th><th>Ситуация</th><th>Ответ</th><th>Результат</th></tr></thead><tbody>';
    $cases=trainer_cases();
    foreach(array_slice(array_reverse($attempts),0,100) as $attempt) {
        $case=$cases[(int)$attempt['case_id']]??null;
        if(!$case || !isset($case[3][(int)$attempt['choice']])) continue;
        echo '<tr><td>'.h($attempt['created_at']).'</td><td>'.h($case[1]).'</td><td>'.h($case[3][(int)$attempt['choice']]).'</td><td>'.((int)$attempt['is_correct']?'Верно':'Неверно').'</td></tr>';
    }
    echo '</tbody></table></div></article>';
}
