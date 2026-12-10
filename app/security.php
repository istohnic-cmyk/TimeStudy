<?php
declare(strict_types=1);

function scalar_input(array $source,string $key,string $default=''): string
{
    $value=$source[$key]??$default;
    if (!is_string($value)) {
        throw new DomainException('Некорректный формат поля «'.$key.'».');
    }
    return $value;
}

function password_input(string $key): string
{
    $password=scalar_input($_POST,$key);
    // A password is not a display label: preserve leading/trailing spaces.
    if ($password==='' || strlen($password)>72 || str_contains($password,"\0")) {
        throw new DomainException('Пароль должен содержать от 1 до 72 байт без нулевого символа.');
    }
    return $password;
}

function session_stamp(string $hash): string
{
    return hash('sha256', 'TimeStudy:session:v1:'.$hash);
}

function valid_session_stamp(mixed $stamp,string $hash): bool
{
    return is_string($stamp) && hash_equals(session_stamp($hash),$stamp);
}

function valid_upload_size(int $size): bool
{
    return $size>=1 && $size<=1000000;
}

function within_upload_quota(int $used,int $incoming): bool
{
    return $used>=0 && valid_upload_size($incoming) && $used<=10000000-$incoming;
}

function allowed_upload_mime(mixed $mime): bool
{
    return in_array($mime,['application/pdf','text/plain','image/png','image/jpeg'],true);
}

function upload_name(string $raw): string
{
    $name=basename(str_replace('\\','/',$raw));
    if ($name==='' || $name==='.' || $name==='..' || strlen($name)>180 || preg_match('//u',$name)!==1 || preg_match('/[\x00-\x1F\x7F]/',$name)) {
        throw new DomainException('Недопустимое имя файла.');
    }
    return $name;
}

function allowed_upload_extension(string $name,string $mime): bool
{
    $ext=strtolower(pathinfo($name,PATHINFO_EXTENSION));
    $map=['application/pdf'=>['pdf'],'text/plain'=>['txt'],'image/png'=>['png'],'image/jpeg'=>['jpg','jpeg']];
    return in_array($ext,$map[$mime]??[],true);
}

function get_positive_id(array $input,string $key): int
{
    $raw=scalar_input($input,$key);
    if(!ctype_digit($raw) || strlen($raw)>10 || (int)$raw<1 || (int)$raw>2147483647) {
        throw new DomainException('Некорректный идентификатор.');
    }
    return (int)$raw;
}

const AUTH_IDLE_SECONDS = 1800;
const AUTH_MAX_SECONDS = 43200;

function auth_session_valid(array $session, int $now): bool
{
    $start = $session['auth_started'] ?? null;
    $last = $session['auth_last'] ?? null;
    return is_int($start) && is_int($last) && $start > 0 && $start <= $last
        && $last <= $now && $now - $last < AUTH_IDLE_SECONDS
        && $now - $start < AUTH_MAX_SECONDS;
}

function refresh_auth_session(int $now): void
{
    if (empty($_SESSION['uid'])) return;
    if (auth_session_valid($_SESSION, $now)) {
        $_SESSION['auth_last'] = $now;
        return;
    }
    $_SESSION = [];
    session_regenerate_id(true);
    flash('Срок сеанса истек. Войдите повторно.');
}

function validate_query_shape(array $input, string $page): void
{
    foreach ($input as $key => $value) {
        if (is_string($value)) continue;
        if ($page === 'recurring' && $key === 'days' && is_array($value)
            && array_is_list($value) && count($value) <= 7
            && count(array_filter($value, 'is_string')) === count($value)) continue;
        throw new DomainException('Некорректный формат параметров страницы.');
    }
}

function verify_login_password(string $password, ?array $user): bool
{
    // Dummy bcrypt hash avoids skipping expensive verification for unknown accounts.
    $dummy = '$2y$12$NKOUgEc2SCQ79AcdwLVcau4JzhDVy.J8OsPbUtm5x2F3G1vtj0jlq';
    $valid = password_verify($password, $user['password_hash'] ?? $dummy);
    return $user !== null && $valid;
}
