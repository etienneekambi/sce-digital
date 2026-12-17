<?php
declare(strict_types=1);
namespace App\Absence;
use Doctrine\DBAL\Connection;
use App\Security\Permission\{PermissionTransaction,LockedPermissionResolver,PermissionAdministrationError};

final class AbsenceSubmission
{
    public function __construct(private Connection $db, private PermissionTransaction $transaction, private AbsenceInput $input, private AbsenceCalendar $calendar, private WorkingDayCalculator $calculator, private AbsenceAttachmentStore $attachments) {}
    private function run(int $actor, int $securityVersion, callable $fn): mixed
    {
        return $this->transaction->run(function($catalog,$users,$grants,$effects) use($actor,$securityVersion,$fn) {
            if (!isset($users[$actor]) || (int)$users[$actor]['security_version']!==$securityVersion) throw new PermissionAdministrationError(401,'Session expirée.');
            if (!in_array('request.create',LockedPermissionResolver::effective($actor,$catalog,$users,$grants,$effects),true)) throw new PermissionAdministrationError(403,'Permission insuffisante.');
            // PermissionTransaction already locks every user; keep explicit current reads.
            $user=$this->db->fetchAssociative('SELECT id,first_name,last_name,job_title,department_id FROM app_user WHERE id=? FOR UPDATE',[$actor]);
            $department=$this->db->fetchAssociative('SELECT id,code,name FROM department WHERE id=? AND is_active=1 FOR UPDATE',[$user['department_id']]);
            if (!$department) throw new PermissionAdministrationError(422,'Département actif requis.');
            return $fn($user,$department,$catalog,$users,$grants,$effects);
        });
    }
    public function referentials(int $actor,int $securityVersion): array
    {
        return $this->run($actor,$securityVersion,fn($u,$d)=>['requester'=>['id'=>$actor,'name'=>trim($u['first_name'].' '.$u['last_name']),'jobTitle'=>$u['job_title']],'department'=>$d,'timezone'=>'Africa/Douala','verifiedHolidayYears'=>array_keys($this->calendar->manifest())]);
    }
    private function allocate(\DateTimeImmutable $now): string
    {
        $year=(int)$now->setTimezone(new \DateTimeZone('Africa/Douala'))->format('Y');
        $this->db->executeStatement('INSERT INTO absence_request_sequence (year,last_number) VALUES (?,0) ON DUPLICATE KEY UPDATE year=year',[$year]);
        $last=(int)$this->db->fetchOne('SELECT last_number FROM absence_request_sequence WHERE year=? FOR UPDATE',[$year]);
        if ($last>=999999) throw new PermissionAdministrationError(503,'Numérotation annuelle indisponible.');
        $this->db->executeStatement('UPDATE absence_request_sequence SET last_number=? WHERE year=?',[$last+1,$year]);
        return sprintf('DP-%04d-%06d',$year,$last+1);
    }
    public function submit(int $actor,int $securityVersion,array $data,?array $attachment=null): array
    {
        $written=null;
        try {
            return $this->run($actor,$securityVersion,function($u,$d,$catalog,$users,$grants,$effects) use($actor,$data,$attachment,&$written) {
            $p=$this->input->parse($data); $days=null;
            if ($p['type']==='days') {
                $holidays=$this->calendar->holidays($p['start'],$p['last']);
                $days=$this->calculator->count($p['start']->format('Y-m-d'),$p['last']->format('Y-m-d'),$holidays);
                if ($days===0) throw new PermissionAdministrationError(422,'Aucun jour ouvrable dans la période.');
            }
            $utc=new \DateTimeZone('UTC'); $sql=static fn(\DateTimeImmutable $t)=>$t->setTimezone($utc)->format('Y-m-d H:i:s');
            $start=$sql($p['start']); $end=$sql($p['end']);
            // Locking read avoids stale snapshots under MariaDB REPEATABLE READ.
            if ($this->db->fetchOne("SELECT id FROM absence_request WHERE requester_id=? AND starts_at < ? AND ends_at > ? AND status IN ('submitted','in_review','complement_required','approved') LIMIT 1 FOR UPDATE",[$actor,$end,$start])!==false) throw new PermissionAdministrationError(409,'Une demande active couvre déjà cette période.');
            $roles=\App\Security\Permission\StoredRoles::decode($users[$actor]['roles']);
            $step=in_array('ROLE_DEPARTMENT_HEAD',$roles,true)?2:1;
            $now=new \DateTimeImmutable('now',$utc); $ref=$this->allocate($now);
            $this->db->insert('absence_request',['reference'=>$ref,'requester_id'=>$actor,'department_id'=>(int)$d['id'],'type'=>$p['type'],'reason'=>$p['reason'],'comment'=>$p['comment'],'starts_at'=>$start,'ends_at'=>$end,'resume_at'=>$sql($p['resume']),'working_days'=>$days,'duration_minutes'=>$p['minutes'],'status'=>'submitted','validation_step'=>$step,'snapshot'=>json_encode(['requester'=>trim($u['first_name'].' '.$u['last_name']),'department'=>$d['name']],JSON_THROW_ON_ERROR),'submitted_at'=>$sql($now),'version'=>1]);
            $id=(int)$this->db->lastInsertId();
            $result=['id'=>$id,'reference'=>$ref,'status'=>'submitted','validationStep'=>$step,'version'=>1,'workingDays'=>$days,'durationMinutes'=>$p['minutes']];
            if ($attachment!==null) {
                $key=$written=$this->attachments->put($attachment);
                $this->db->insert('absence_request_attachment',['request_id'=>$id,'original_name'=>$attachment['name'],'storage_key'=>$key,'mime_type'=>$attachment['mime'],'size_bytes'=>strlen($attachment['bytes'])]);
                $result['attachment']=['name'=>$attachment['name'],'mimeType'=>$attachment['mime'],'sizeBytes'=>strlen($attachment['bytes'])];
            }
            if ($step===2) $result['routingReason']='department_head_self_request';
            $this->db->insert('permission_audit_log',['actor_id'=>$actor,'target'=>'absence:'.$id,'action'=>'ABSENCE_SUBMIT','before_state'=>'[]','after_state'=>json_encode($result,JSON_THROW_ON_ERROR),'created_at'=>$sql($now)]);
            return $result;
        });
        } catch (\Throwable $e) {
            if ($written!==null) $this->attachments->compensate($written,$this->db,$this->transaction);
            throw $e;
        }
    }
}
