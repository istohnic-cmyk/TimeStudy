<?php
declare(strict_types=1);

// Published scenarios are immutable: their scoring rules cannot drift between attempts.
function custom_number(mixed $raw,int $min,int $max): int {
    if(!is_int($raw)&&(!is_string($raw)||!preg_match('/^(0|[1-9][0-9]{0,9})$/D',$raw))) throw new DomainException('Введите целое число.');
    $n=(int)$raw;
    if($n<$min||$n>$max) throw new DomainException('Число выходит за допустимый диапазон.');
    return $n;
}
function custom_case(string $title,string $context,int $budget,int $reserve,array $raw): array {
    if($budget<30||$budget>480||$reserve<0||$reserve>=$budget) throw new DomainException('Проверьте бюджет времени и резерв.');
    if(count($raw)<2||count($raw)>6) throw new DomainException('Нужно от двух до шести задач.');
    $tasks=[]; $names=[];
    foreach($raw as $item) {
        if(!is_array($item)||!is_string($item['name']??null)) throw new DomainException('Некорректная задача.');
        $name=trim($item['name']);
        if($name===''&&($item['duration']??'')===''&&($item['deadline']??'')===''&&($item['points']??'')==='') continue;
        if($name===''||preg_match('//u',$name)!==1||preg_match_all('/./us',$name)>120||isset($names[$name])) throw new DomainException('Названия задач должны быть непустыми, уникальными и не длиннее 120 символов.');
        $names[$name]=true;
        $tasks[count($tasks)+1]=[$name,custom_number($item['duration']??null,1,$budget),custom_number($item['deadline']??null,1,$budget),custom_number($item['points']??null,1,10)];
    }
    if(count($tasks)<2) throw new DomainException('Заполните не менее двух задач.');
    $case=['name'=>$title,'context'=>$context,'budget'=>$budget,'reserve'=>$reserve,'tasks'=>$tasks];
    if(simulator_optimum($case)['score']<1) throw new DomainException('Ни одну задачу нельзя выполнить в срок. Измените условия.');
    return $case;
}
function custom_student_records(int $uid): array {
    return rows('SELECT c.*,g.name AS group_name FROM custom_scenarios c JOIN group_members m ON m.group_id=c.group_id JOIN study_groups g ON g.id=c.group_id WHERE m.student_id=? ORDER BY CASE WHEN c.archived_at IS NULL THEN 0 ELSE 1 END,c.due_date,c.id',[$uid]);
}
function custom_get_student(int $uid,int $id,bool $lock=false): array {
    $sql='SELECT c.*,g.name AS group_name FROM custom_scenarios c JOIN group_members m ON m.group_id=c.group_id JOIN study_groups g ON g.id=c.group_id WHERE m.student_id=? AND c.id=?';
    $row=one($sql.($lock?' FOR UPDATE':''),[$uid,$id]);
    if(!$row) throw new DomainException('Сценарий недоступен.');
    return $row;
}
function custom_from_record(array $row): array {
    return ['name'=>$row['title'],'context'=>$row['context'],'budget'=>(int)$row['budget'],'reserve'=>(int)$row['reserve'],'tasks'=>json_decode($row['tasks_json'],true,512,JSON_THROW_ON_ERROR)];
}
function custom_create(array $actor): never {
    require_user(['teacher','admin']);
    $group=integer('group_id',1,2147483647); $title=value('title',120); $context=value('context',2000); $due=date_value('due_date');
    if($due<date('Y-m-d')) throw new DomainException('Срок не может быть в прошлом.');
    $raw=$_POST['tasks']??null;
    if(!is_array($raw)) throw new DomainException('Заполните задачи.');
    $case=custom_case($title,$context,integer('budget',30,480),integer('reserve',0,479),$raw);
    $best=simulator_optimum($case)['score'];
    db()->beginTransaction();
    try {
        $record=one('SELECT id,teacher_id FROM study_groups WHERE id=? FOR UPDATE',[$group]);
        if(!$record||($actor['role']!=='admin'&&(int)$record['teacher_id']!==(int)$actor['id'])) throw new DomainException('Учебная группа недоступна.');
        $count=one('SELECT COUNT(*) AS n FROM custom_scenarios WHERE group_id=?',[$group]);
        if((int)$count['n']>=100) throw new DomainException('Достигнут лимит сценариев группы.');
        query('INSERT INTO custom_scenarios(group_id,author_id,title,context,budget,reserve,tasks_json,optimum_score,due_date) VALUES(?,?,?,?,?,?,?,?,?)',[$group,$actor['id'],$title,$context,$case['budget'],$case['reserve'],json_encode($case['tasks'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$best,$due]);
        audit((int)$actor['id'],'custom_scenario_create',(string)$group);
        db()->commit();
    } catch(Throwable $e) {if(db()->inTransaction()) db()->rollBack(); throw $e;}
    flash('Сценарий опубликован для группы.'); redirect('teacher_scenarios');
}
function custom_lifecycle(array $actor): never {
    require_user(['teacher','admin']);
    $id=integer('scenario_id',1,2147483647);
    $mode=value('mode',10);
    if(!in_array($mode,['archive','reopen'],true)) throw new DomainException('Некорректное действие.');
    db()->beginTransaction();
    try {
        $row=one('SELECT c.id,c.archived_at,g.teacher_id FROM custom_scenarios c JOIN study_groups g ON g.id=c.group_id WHERE c.id=? FOR UPDATE',[$id]);
        if(!$row||($actor['role']!=='admin'&&(int)$row['teacher_id']!==(int)$actor['id'])) throw new DomainException('Сценарий недоступен.');
        $archived=$row['archived_at']!==null;
        if($archived!==($mode==='archive')) {
            if($mode==='archive') query('UPDATE custom_scenarios SET archived_at=NOW() WHERE id=?',[$id]);
            else query('UPDATE custom_scenarios SET archived_at=NULL WHERE id=?',[$id]);
            audit((int)$actor['id'],'custom_scenario_'.$mode,(string)$id);
        }
        db()->commit();
    } catch(Throwable $e) {if(db()->inTransaction()) db()->rollBack(); throw $e;}
    flash($mode==='archive'?'Сценарий архивирован.':'Сценарий снова открыт.');
    redirect('teacher_scenarios');
}
function custom_submit(int $uid): never {
    require_user(['student']);
    $id=integer('scenario_id',1,2147483647); $ranks=$_POST['ranks']??null;
    if(!is_array($ranks)) throw new DomainException('Укажите очередность.');
    atomic_user($uid,function() use($uid,$id,$ranks) {
        $record=custom_get_student($uid,$id,true);
        if($record['archived_at']!==null) throw new DomainException('Сценарий архивирован. Новые попытки недоступны.');
        $case=custom_from_record($record);
        $order=simulator_order($case,$ranks); $result=simulator_evaluate($case,$order);
        $count=one('SELECT COUNT(*) AS n FROM custom_scenario_attempts WHERE scenario_id=? AND user_id=?',[$id,$uid]);
        if((int)$count['n']>=100) throw new DomainException('Достигнут предел попыток по заданию.');
        query('INSERT INTO custom_scenario_attempts(scenario_id,user_id,order_json,score,used_minutes) VALUES(?,?,?,?,?)',[$id,$uid,json_encode($order,JSON_THROW_ON_ERROR),$result['score'],$result['used']]);
    });
    flash('Решение сохранено.'); header('Location: '.url('assigned_scenarios',['scenario_id'=>$id]),true,303); exit;
}
function custom_selected(): ?int {
    if(!isset($_GET['scenario_id'])) return null;
    return custom_number($_GET['scenario_id'],1,2147483647);
}
function custom_history(int $uid,int $id): array {
    return rows('SELECT id,order_json,score,used_minutes,created_at FROM custom_scenario_attempts WHERE user_id=? AND scenario_id=? ORDER BY id DESC',[$uid,$id]);
}
function custom_status(array $history,string $due,string $today): string {
    if(!$history) return $due<$today?'Просрочено':'Не начато';
    $first=$history[count($history)-1];
    return substr($first['created_at'],0,10)<=$due?'Сдано в срок':'Сдано после срока';
}
function render_assigned_scenarios(array $actor): void {
    require_user(['student']); $uid=(int)$actor['id'];
    $items=custom_student_records($uid); $selected=custom_selected();
    if($selected!==null) $record=custom_get_student($uid,$selected);
    else $record=$items[0]??null;
    echo '<article class="panel"><h2>Сценарии от преподавателя</h2><p>Решите ситуации своей текущей группы. Повторные попытки разрешены после срока; своевременность определяется первой сдачей. После перевода доступ к заданиям прежней группы закрывается.</p>';
    if(!$items) {echo '<p>Нет назначенных сценариев.</p></article>';return;}
    echo '<ul>';
    foreach($items as $item) {
        $history=custom_history($uid,(int)$item['id']);
        echo '<li><a href="'.h(url('assigned_scenarios',['scenario_id'=>$item['id']])).'">'.h($item['title']).'</a> — до '.h($item['due_date']).' · '.h(custom_status($history,$item['due_date'],date('Y-m-d'))).($item['archived_at']!==null?' · Архив':'').'</li>';
    }
    echo '</ul></article>';
    $case=custom_from_record($record); $id=(int)$record['id']; $history=custom_history($uid,$id); $latest=$history[0]??null;
    $archived=$record['archived_at']!==null;
    echo '<article class="panel"><h2>'.h($case['name']).'</h2><p>'.h($case['context']).'</p><p>Группа: '.h($record['group_name']).'; бюджет '.h($case['budget']).' мин; резерв '.h($case['reserve']).' мин. 0 означает перенос.</p>';
    if($archived) echo '<p>Сценарий архивирован. Новые попытки недоступны. Сохраненные результаты доступны ниже.</p>';
    else {
    echo '<form method="post" class="form">'.token().'<input type="hidden" name="action" value="custom_submit"><input type="hidden" name="scenario_id" value="'.$id.'"><div class="table-wrap"><table><thead><tr><th>Задача</th><th>Минуты</th><th>Срок от начала</th><th>Баллы</th><th>Очередь</th></tr></thead><tbody>';
    $old=$latest?array_flip(json_decode($latest['order_json'],true,512,JSON_THROW_ON_ERROR)):[];
    foreach($case['tasks'] as $key=>$task) {
        echo '<tr><td>'.h($task[0]).'</td><td>'.h($task[1]).'</td><td>'.h($task[2]).'</td><td>'.h($task[3]).'</td><td><select aria-label="Очередь: '.h($task[0]).'" name="ranks['.$key.']">';
        for($i=0;$i<=count($case['tasks']);$i++) echo '<option value="'.$i.'"'.($i===(isset($old[$key])?$old[$key]+1:0)?' selected':'').'>'.$i.'</option>';
        echo '</select></td></tr>';
    }
    echo '</tbody></table></div><button type="submit">Проверить решение</button></form>';
    }
    echo '</article>';
    if(!$latest) return;
    $result=simulator_evaluate($case,json_decode($latest['order_json'],true,512,JSON_THROW_ON_ERROR)); $best=simulator_optimum($case);
    $labels=['on_time'=>'В срок','late'=>'После срока','no_time'=>'Не поместилась','deferred'=>'Перенесена'];
    echo '<article class="panel"><h2>Разбор решения</h2><p>Последний балл: '.h($result['score']).' из '.h($best['score']).'. Лучший: '.h(max(array_column($history,'score'))).'. Попыток: '.count($history).'.</p><p>Использовано '.h($result['used']).' мин. Свободно сверх резерва: '.h($result['free']).' мин.</p><ul>';
    foreach($result['results'] as $r) echo '<li>'.h($r['name']).' — '.h($labels[$r['state']]).' ('.h($r['points']).' балл.)</li>';
    $names=[]; foreach($best['order'] as $key) $names[]=$case['tasks'][$key][0];
    echo '</ul><p>Эталонная очередь: '.h(implode(' → ',$names)).'.</p><div class="table-wrap"><table><thead><tr><th>Дата</th><th>Баллы</th><th>Минуты</th></tr></thead><tbody>';
    foreach(array_slice($history,0,20) as $r) echo '<tr><td>'.h($r['created_at']).'</td><td>'.h($r['score']).'</td><td>'.h($r['used_minutes']).'</td></tr>';
    echo '</tbody></table></div></article>';
}
// Aggregate in SQL once per group; no per-student history queries or JSON payloads.
function custom_group_summaries(int $group): array {
    $data=rows('SELECT summary.scenario_id,summary.user_id,summary.n,summary.best,f.score AS first_score,l.score AS last_score,f.created_at AS first_at FROM (SELECT a.scenario_id,a.user_id,COUNT(*) AS n,MAX(a.score) AS best,MIN(a.id) AS first_id,MAX(a.id) AS last_id FROM custom_scenario_attempts a JOIN custom_scenarios c ON c.id=a.scenario_id JOIN group_members m ON m.student_id=a.user_id AND m.group_id=c.group_id WHERE c.group_id=? GROUP BY a.scenario_id,a.user_id) summary JOIN custom_scenario_attempts f ON f.id=summary.first_id JOIN custom_scenario_attempts l ON l.id=summary.last_id',[$group]);
    $map=[];
    foreach($data as $row) $map[(int)$row['scenario_id']][(int)$row['user_id']]=$row;
    return $map;
}
function render_teacher_scenarios(array $actor): void {
    require_user(['teacher','admin']); $groups=accessible_groups($actor);
    echo '<article class="panel"><h2>Конструктор сценариев</h2><p>Создайте ситуацию с 2–6 неделимыми задачами. Время отсчитывается от начала рабочего блока; баллы начисляются за завершение в срок. После публикации условия неизменны, чтобы результаты были сопоставимы. Для новых условий создайте новый сценарий.</p>';
    if(!$groups) {echo '<p>Нет доступных учебных групп.</p></article>';return;}
    echo '<form method="post" class="form">'.token().'<input type="hidden" name="action" value="custom_create"><label>Группа<select name="group_id">';
    foreach($groups as $g) echo '<option value="'.h($g['id']).'">'.h($g['name']).'</option>';
    echo '</select></label><label>Название<input name="title" maxlength="120" required></label><label>Описание ситуации<textarea name="context" maxlength="2000" required></textarea></label><label>Бюджет, мин<input type="number" name="budget" min="30" max="480" value="120" required></label><label>Резерв, мин<input type="number" name="reserve" min="0" max="479" value="15" required></label><label>Срок сдачи<input type="date" name="due_date" min="'.h(date('Y-m-d')).'" required></label>';
    for($i=1;$i<=6;$i++) {
        $req=$i<=2?' required':'';
        echo '<fieldset class="panel"><legend>Задача '.$i.($i>2?' (необязательно)':'').'</legend><label>Название<input name="tasks['.$i.'][name]" maxlength="120"'.$req.'></label><label>Длительность, мин<input type="number" name="tasks['.$i.'][duration]" min="1" max="480"'.$req.'></label><label>Срок от начала, мин<input type="number" name="tasks['.$i.'][deadline]" min="1" max="480"'.$req.'></label><label>Баллы<input type="number" name="tasks['.$i.'][points]" min="1" max="10"'.$req.'></label></fieldset>';
    }
    echo '<button type="submit">Опубликовать для группы</button></form></article>';
    foreach($groups as $g) {
        echo '<article class="panel"><h2>'.h($g['name']).'</h2>';
        $items=rows('SELECT * FROM custom_scenarios WHERE group_id=? ORDER BY CASE WHEN archived_at IS NULL THEN 0 ELSE 1 END,due_date,id',[$g['id']]);
        $summaries=custom_group_summaries((int)$g['id']);
        $members=rows('SELECT u.id,u.name FROM group_members m JOIN users u ON u.id=m.student_id WHERE m.group_id=? ORDER BY u.name,u.id',[$g['id']]);
        if(!$items) echo '<p>Сценарии не назначены.</p>';
        foreach($items as $item) {
            echo '<h3>'.h($item['title']).'</h3><p>Срок: '.h($item['due_date']).'; максимум: '.h($item['optimum_score']).' балл. · '.($item['archived_at']===null?'Открыт':'Архивирован').'</p>'.action_form('custom_lifecycle',['scenario_id'=>$item['id'],'mode'=>$item['archived_at']===null?'archive':'reopen'],$item['archived_at']===null?'Архивировать':'Открыть снова').'<div class="table-wrap"><table><thead><tr><th>Студент</th><th>Состояние</th><th>Попыток</th><th>Первый / последний / лучший</th></tr></thead><tbody>';
            foreach($members as $member) {
                $summary=$summaries[(int)$item['id']][(int)$member['id']]??null;
                $scores=$summary?($summary['first_score'].' / '.$summary['last_score'].' / '.$summary['best']):'—';
                $history=$summary?[['created_at'=>$summary['first_at']]]:[];
                echo '<tr><td>'.h($member['name']).'</td><td>'.h(custom_status($history,$item['due_date'],date('Y-m-d'))).'</td><td>'.h($summary['n']??0).'</td><td>'.h($scores).'</td></tr>';
            }
            echo '</tbody></table></div>';
        }
        echo '</article>';
    }
}
