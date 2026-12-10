<?php
declare(strict_types=1);

function inbox_fingerprint(string $kind,int $id,array $version): string
{
    return hash('sha256',json_encode([$kind,$id,$version],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
}

function inbox_event(string $kind,int $id,string $title,string $message,string $date,int $priority,string $page,array $params,array $version): array
{
    return [
        'kind'=>$kind,
        'id'=>$id,
        'title'=>$title,
        'message'=>$message,
        'date'=>$date,
        'priority'=>$priority,
        'page'=>$page,
        'params'=>$params,
        'fingerprint'=>inbox_fingerprint($kind,$id,$version),
    ];
}

function inbox_events(array $tasks,array $goals,array $reviews,array $feedback,string $today): array
{
    $day=new DateTimeImmutable($today);
    $limit=$day->modify('+3 days')->format('Y-m-d');
    $items=[];
    foreach($tasks as $row) {
        $due=$row['due_date'];
        if($row['status']!=='open' || $due>$limit) continue;
        $phase=$due<$today?'overdue':($due===$today?'today':'upcoming');
        $label=match($phase) {
            'overdue'=>'Просроченная задача',
            'today'=>'Срок задачи сегодня',
            default=>'Срок задачи в ближайшие три дня',
        };
        $priority=match($phase) {'overdue'=>1,'today'=>2,default=>4};
        $items[]=inbox_event('task',(int)$row['id'],$label,$row['title'],$due,$priority,'tasks',['edit'=>$row['id']],[$due,$phase,$row['title']]);
    }
    foreach($goals as $row) {
        $due=$row['target_date'];
        if((int)$row['achieved']===1 || $due>$limit) continue;
        $phase=$due<$today?'overdue':($due===$today?'today':'upcoming');
        $label=match($phase) {
            'overdue'=>'Срок цели истек',
            'today'=>'Срок цели сегодня',
            default=>'Приближается срок цели',
        };
        $items[]=inbox_event('goal',(int)$row['id'],$label,$row['title'],$due,4,'goals',[],[$due,$phase,$row['title']]);
    }
    foreach($reviews as $row) {
        if(!in_array($row['state'],['accepted','revision'],true) || $row['reviewed_at']===null) continue;
        $revision=$row['state']==='revision';
        $title=$revision?'Практическая работа возвращена':'Практическая работа принята';
        $message=$row['title'].' · '.$row['score'].'/10';
        $items[]=inbox_event('review',(int)$row['id'],$title,$message,substr($row['reviewed_at'],0,10),$revision?1:3,'practice',[],[$row['state'],$row['score'],$row['reviewed_at'],$row['review']]);
    }
    foreach($feedback as $row) {
        if($row['status']!=='closed' || $row['response']===null || $row['response']==='') continue;
        $items[]=inbox_event('feedback',(int)$row['id'],'Ответ на обращение',$row['response'],substr($row['created_at'],0,10),3,'profile',[],[$row['response']]);
    }
    usort($items,static function(array $a,array $b): int {
        $order=$a['priority']<=>$b['priority'];
        if($order!==0) return $order;
        $order=strcmp($a['kind'],$b['kind']);
        if($order!==0) return $order;
        $order=in_array($a['kind'],['review','feedback'],true)?strcmp($b['date'],$a['date']):strcmp($a['date'],$b['date']);
        return $order!==0?$order:$b['id']<=>$a['id'];
    });
    return $items;
}

function inbox_apply_reads(array $items,array $reads): array
{
    $map=[];
    foreach($reads as $read) {
        $map[$read['source_kind'].':'.$read['source_id']]=$read['fingerprint'];
    }
    foreach($items as &$item) {
        $key=$item['kind'].':'.$item['id'];
        $item['read']=isset($map[$key]) && hash_equals($map[$key],$item['fingerprint']);
    }
    unset($item);
    return $items;
}

function user_inbox(int $uid,string $today): array
{
    $limit=(new DateTimeImmutable($today))->modify('+3 days')->format('Y-m-d');
    // Separate overdue and upcoming windows so old tasks cannot hide upcoming ones.
    $tasks=rows("SELECT id,title,due_date,status FROM tasks WHERE user_id=? AND status='open' AND due_date<? ORDER BY due_date,id LIMIT 100",[$uid,$today]);
    $tasks=array_merge($tasks,rows("SELECT id,title,due_date,status FROM tasks WHERE user_id=? AND status='open' AND due_date>=? AND due_date<=? ORDER BY due_date,id LIMIT 100",[$uid,$today,$limit]));
    $goals=rows('SELECT id,title,target_date,achieved FROM goals WHERE user_id=? AND achieved=0 AND target_date<=? ORDER BY target_date,id LIMIT 50',[$uid,$limit]);
    $reviews=rows("SELECT s.id,s.state,s.score,s.review,s.reviewed_at,l.title FROM submissions s JOIN lessons l ON l.id=s.lesson_id WHERE s.user_id=? AND s.state IN ('accepted','revision') AND s.reviewed_at IS NOT NULL ORDER BY s.reviewed_at DESC,s.id DESC LIMIT 50",[$uid]);
    $feedback=rows("SELECT id,response,created_at,status FROM feedback WHERE user_id=? AND status='closed' AND response IS NOT NULL ORDER BY id DESC LIMIT 50",[$uid]);
    $reads=rows('SELECT source_kind,source_id,fingerprint FROM notification_reads WHERE user_id=?',[$uid]);
    return inbox_apply_reads(inbox_events($tasks,$goals,$reviews,$feedback,$today),$reads);
}

function inbox_mark(int $uid,string $fingerprint): int
{
    if($fingerprint!=='all' && !preg_match('/^[a-f0-9]{64}$/D',$fingerprint)) {
        throw new DomainException('Некорректный идентификатор уведомления.');
    }
    return atomic_user($uid,function() use($uid,$fingerprint) {
        $items=user_inbox($uid,date('Y-m-d'));
        $found=false;
        $count=0;
        foreach($items as $item) {
            if($fingerprint!=='all' && !hash_equals($item['fingerprint'],$fingerprint)) continue;
            $found=true;
            if($item['read']) continue;
            query('INSERT INTO notification_reads(user_id,source_kind,source_id,fingerprint,read_at) VALUES(?,?,?,?,NOW()) ON DUPLICATE KEY UPDATE fingerprint=VALUES(fingerprint),read_at=NOW()',[$uid,$item['kind'],$item['id'],$item['fingerprint']]);
            $count++;
        }
        if(!$found && $fingerprint!=='all') throw new DomainException('Уведомление изменилось или недоступно.');
        return $count;
    });
}

function render_inbox(int $uid): void
{
    $filter=scalar_input($_GET,'filter','all');
    if(!in_array($filter,['all','unread'],true)) throw new DomainException('Неизвестный фильтр.');
    $items=user_inbox($uid,date('Y-m-d'));
    $unread=count(array_filter($items,static fn(array $item):bool=>!$item['read']));
    $visible=$filter==='unread'?array_values(array_filter($items,static fn(array $item):bool=>!$item['read'])):$items;
    ?>
    <p class="lead">Сроки учебных задач, цели, результаты проверки и ответы на обращения. Уведомления формируются при открытии страницы; внешние письма и push-сообщения не отправляются.</p>
    <section class="panel inbox-toolbar">
        <div><h2>Непрочитанные: <?=$unread?></h2><p>Всего в текущей подборке: <?=count($items)?></p></div>
        <div class="toolbar">
            <a class="button" href="<?=h(url('inbox'))?>" <?=$filter==='all'?'aria-current="page"':''?>>Все</a>
            <a class="button" href="<?=h(url('inbox',['filter'=>'unread']))?>" <?=$filter==='unread'?'aria-current="page"':''?>>Непрочитанные</a>
            <?php if($unread>0): ?><?=action_form('inbox_read',['fingerprint'=>'all'],'Прочитать все')?><?php endif; ?>
        </div>
    </section>
    <?php empty_note($visible,'Нет уведомлений для выбранного фильтра.'); ?>
    <?php foreach($visible as $item): ?>
        <article class="panel inbox-item <?=$item['read']?'is-read':'is-unread'?>">
            <div class="inbox-heading">
                <h2><?=h($item['title'])?></h2>
                <span class="inbox-status"><?=$item['read']?'Прочитано':'Новое'?></span>
            </div>
            <p><?=h($item['message'])?></p>
            <p class="muted"><?=h($item['kind']==='feedback'?'Обращение от ':($item['kind']==='review'?'Проверено ':'Срок: '))?><?=h($item['date'])?></p>
            <div class="toolbar">
                <a href="<?=h(url($item['page'],$item['params']))?>">Открыть раздел</a>
                <?php if(!$item['read']): ?><?=action_form('inbox_read',['fingerprint'=>$item['fingerprint']],'Отметить прочитанным')?><?php endif; ?>
            </div>
        </article>
    <?php endforeach; ?>
    <p class="muted">Показано до 100 просроченных и 100 ближайших задач, до 50 целей, результатов проверки и ответов каждого вида. Завершенные задачи и достигнутые цели исключаются. При переходе срока в новое состояние или изменении содержания уведомление снова становится непрочитанным.</p>
    <?php
}
