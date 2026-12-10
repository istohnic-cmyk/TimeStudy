<?php
// Test-only PDO-shaped adapter. Never load this in production.
final class LocalTestPDO extends PDO {
    private $socket;
    private bool $transaction=false;
    private string $last='0';
    public function __construct(string $socketPath) {
        $this->socket=stream_socket_client('unix://'.$socketPath,$errno,$error,5);
        if(!is_resource($this->socket)) throw new PDOException('Test bridge unavailable');
    }
    public function __destruct() {if(is_resource($this->socket)) fclose($this->socket);}
    public function call(array $data): mixed {
        $payload=json_encode($data,JSON_THROW_ON_ERROR)."\n";
        while($payload!=='') { $written=fwrite($this->socket,$payload); if(!$written) throw new PDOException('Test socket write failed'); $payload=substr($payload,$written); }
        $line=fgets($this->socket); if($line===false) throw new PDOException('Test bridge terminated');
        $r=json_decode($line,true,512,JSON_THROW_ON_ERROR);
        if(!$r['ok']) throw new PDOException($r['error'].' / '.($data['sql']??$data['op']));
        return $r['result'];
    }
    public function prepare(string $query,array $options=[]): PDOStatement|false {return new LocalTestStatement($this,$query);}
    public function beginTransaction(): bool {$this->call(['op'=>'begin']); return $this->transaction=true;}
    public function commit(): bool {$this->call(['op'=>'commit']); $this->transaction=false; return true;}
    public function rollBack(): bool {$this->call(['op'=>'rollback']); $this->transaction=false; return true;}
    public function inTransaction(): bool {return $this->transaction;}
    public function lastInsertId(?string $name=null): string|false {return $this->last;}
    public function runQuery(string $sql,array $params): array {
        $p=array_map(fn($v)=>is_string($v)?['b64'=>base64_encode($v)]:$v,$params);
        $r=$this->call(['op'=>'query','sql'=>$sql,'params'=>$p]); $this->last=(string)$r['last']; return $r;
    }
}
final class LocalTestStatement extends PDOStatement {
    private array $result=[];
    private int $cursor=0;
    public function __construct(private LocalTestPDO $db,private string $sql) {}
    public function execute(?array $params=null): bool {
        $this->result=$this->db->runQuery($this->sql,$params??[]); $this->cursor=0;
        foreach($this->result['rows'] as &$row) foreach($row as &$value) if(is_array($value)&&isset($value['b64'])) $value=base64_decode($value['b64']);
        return true;
    }
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0): mixed {return $this->result['rows'][$this->cursor++]??false;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args): array {return array_slice($this->result['rows'],$this->cursor);}
    public function columnCount(): int {return $this->result['columns'];}
    public function rowCount(): int {return $this->result['changed'];}
}
