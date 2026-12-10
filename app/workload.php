<?php
declare(strict_types=1);

function workload_number(array $input,string $key,int $min,int $max): int
{
    $raw=$input[$key]??null;
    if (!is_string($raw) && !is_int($raw)) {
        throw new DomainException('Заполните все числовые поля.');
    }
    $n=filter_var($raw,FILTER_VALIDATE_INT);
    if ($n===false || $n<$min || $n>$max) {
        throw new DomainException('Проверьте допустимый диапазон чисел.');
    }
    return $n;
}

function workload_result(array $input): array
{
    $days=workload_number($input,'days',1,7);
    $minutes=workload_number($input,'daily',15,720);
    $fixed=workload_number($input,'fixed',0,5040);
    $tasks=workload_number($input,'required',0,10080);
    $reserve=workload_number($input,'reserve',0,50);
    $session=workload_number($input,'session',15,120);
    $gross=$days*$minutes;
    $remaining=max(0,$gross-$fixed);
    $buffer=(int)ceil($remaining*$reserve/100);
    $capacity=$remaining-$buffer;
    $gap=max(0,$tasks-$capacity);
    return [
        'gross'=>$gross,
        'remaining'=>$remaining,
        'buffer'=>$buffer,
        'capacity'=>$capacity,
        'gap'=>$gap,
        'free'=>max(0,$capacity-$tasks),
        'fixed_gap'=>max(0,$fixed-$gross),
        'sessions'=>(int)ceil($tasks/$session),
        'daily_extra'=>(int)ceil($gap/$days),
    ];
}

function recurring_dates(string $first,int $weeks,array $days): array
{
    $start=DateTimeImmutable::createFromFormat('!Y-m-d',$first);
    if (!$start || $start->format('Y-m-d')!==$first || $weeks<1 || $weeks>12) {
        throw new DomainException('Выберите корректную дату и период от 1 до 12 недель.');
    }
    $mask=week_mask($days);
    $dates=[];
    for ($i=0;$i<$weeks*7;$i++) {
        $day=$start->modify('+'.$i.' days');
        if ($mask & (1 << ((int)$day->format('N')-1))) {
            $dates[]=$day->format('Y-m-d');
        }
    }
    return $dates;
}

function recurring_preview(array $dates,int $start,int $end,array $existing): array
{
    if ($start<0 || $end>1439 || $start >= $end) {
        throw new DomainException('Окончание интервала должно быть позже начала.');
    }
    $busy=[];
    foreach ($existing as $block) {
        if (overlapping($start,$end,(int)$block['start_minute'],(int)$block['end_minute'])) {
            $busy[$block['day']][]=$block['title'];
        }
    }
    $result=['available'=>[],'conflicts'=>[]];
    foreach ($dates as $day) {
        if (isset($busy[$day])) {
            $result['conflicts'][$day]=$busy[$day];
        } else {
            $result['available'][]=$day;
        }
    }
    return $result;
}

function task_filters(array $input): array
{
    $filter=scalar_input($input,'filter','all');
    $sort=scalar_input($input,'sort','due');
    $search=trim(scalar_input($input,'q',''));
    if (!in_array($filter,['all','open','done','overdue','today'],true)) {
        $filter='all';
    }
    if (!in_array($sort,['due','priority','newest'],true)) {
        $sort='due';
    }
    if (preg_match('//u',$search)!==1 || preg_match_all('/./us',$search)>100) {
        throw new DomainException('Поисковый запрос: не более 100 символов.');
    }
    $category=scalar_input($input,'category','');
    if ($category!=='' && (!ctype_digit($category) || (int)$category<1 || (int)$category>2147483647)) {
        throw new DomainException('Некорректная категория.');
    }
    $page=workload_number(['p'=>scalar_input($input,'p','1')],'p',1,100000);
    return ['filter'=>$filter,'sort'=>$sort,'q'=>$search,'category'=>$category,'p'=>$page];
}

function task_query_parts(int $uid,array $filters,string $today): array
{
    $where=['t.user_id=?'];
    $params=[$uid];
    if (in_array($filters['filter'],['open','done'],true)) {
        $where[]='t.status=?';
        $params[]=$filters['filter'];
    } elseif (in_array($filters['filter'],['overdue','today'],true)) {
        $where[]="t.status='open'";
        $where[]=$filters['filter']==='today'?'t.due_date=?':'t.due_date<?';
        $params[]=$today;
    }
    if ($filters['category']!=='') {
        $where[]='t.category_id=?';
        $params[]=(int)$filters['category'];
    }
    if ($filters['q']!=='') {
        $where[]="t.title LIKE ? ESCAPE '!'";
        $params[]='%'.strtr($filters['q'],['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
    }
    $order=match($filters['sort']) {
        'priority'=>'t.importance DESC,t.urgency DESC,t.due_date,t.id',
        'newest'=>'t.created_at DESC,t.id DESC',
        default=>'t.due_date,t.id',
    };
    return [implode(' AND ',$where),$params,$order];
}
