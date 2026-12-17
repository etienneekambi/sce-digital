<?php
declare(strict_types=1);
namespace App\Absence;
use Doctrine\DBAL\Connection;
use App\Security\Permission\{PermissionTransaction,LockedPermissionResolver,StoredRoles,PermissionAdministrationError as Error};
use Symfony\Component\HttpFoundation\File\UploadedFile;
final class AbsenceDecisionService
{
    public function __construct(private Connection $db,private PermissionTransaction $transaction,private AbsenceAttachmentStore $store) {}
    public function decide(int $actor,int $securityVersion,int $id,int $expectedVersion,string $action,?string $comment=null,?UploadedFile $file=null): array
    {
        if ($id<1||$expectedVersion<1) throw new Error(422,'Identifiant ou version invalide.');
        $written=null;
        try {
            return $this->transaction->run(function($catalog,$users,$grants,$effects)use($actor,$securityVersion,$id,$expectedVersion,$action,$comment,$file,&$written){
            [$r,$person,$department,$roles,$rights,$configuredHead,$headAvailable]=$this->context($actor,$securityVersion,$id,$catalog,$users,$grants,$effects);
            if ((int)$r['version']!==$expectedVersion) throw new Error(409,'Version obsolète. Actualisez la demande.');
            $n=$this->evaluate($r,$actor,$department,$roles,$rights,$configuredHead,$headAvailable,$action,$comment,$file!==null);
            $now=gmdate('Y-m-d H:i:s');
            $meta=['actorName'=>trim($person['first_name'].' '.$person['last_name']),'actorJobTitle'=>$person['job_title'],'actorRoles'=>$roles,'beforeStatus'=>$r['status'],'afterStatus'=>$n['status'],'beforeStep'=>(int)$r['validation_step'],'afterStep'=>$n['step'],'beforeVersion'=>$expectedVersion,'afterVersion'=>$expectedVersion+1];
            $attachment=null;
            if($file!==null){$f=$this->store->prepare($file);$attachment=['name'=>$f['name'],'mime'=>$f['mime'],'size'=>strlen($f['bytes']),'key'=>($written=$this->store->put($f))];}
            $this->db->insert('absence_request_decision',['request_id'=>$id,'actor_id'=>$actor,'step'=>(int)$r['validation_step'],'decision'=>$n['decision'],'comment'=>$n['comment']===''?null:$n['comment'],'created_at'=>$now,'metadata'=>json_encode($meta,JSON_THROW_ON_ERROR),'attachment_key'=>$attachment['key']??null,'attachment_name'=>$attachment['name']??null,'attachment_mime'=>$attachment['mime']??null,'attachment_size'=>$attachment['size']??null]);
            $decisionId=(int)$this->db->lastInsertId();
            $changed=$this->db->update('absence_request',['status'=>$n['status'],'validation_step'=>$n['step'],'version'=>$expectedVersion+1,'processed_at'=>in_array($n['status'],['approved','rejected'],true)?$now:null],['id'=>$id,'version'=>$expectedVersion]);
            if($changed!==1)throw new Error(409,'Version obsolète.');
            $result=['id'=>$id,'decisionId'=>$decisionId,'status'=>$n['status'],'validationStep'=>$n['step'],'version'=>$expectedVersion+1];
            $this->db->insert('permission_audit_log',['actor_id'=>$actor,'target'=>'absence:'.$id,'action'=>'ABSENCE_DECISION','before_state'=>json_encode(['status'=>$r['status'],'version'=>$expectedVersion],JSON_THROW_ON_ERROR),'after_state'=>json_encode($result+$meta+['decision'=>$n['decision']],JSON_THROW_ON_ERROR),'created_at'=>$now]);
            return $result;
        });
        } catch (\Throwable $e) {
            if ($written!==null) $this->store->compensate($written,$this->db,$this->transaction);
            throw $e;
        }
    }
    private function context(int $actor,int $securityVersion,int $id,array $catalog,array $users,array $grants,array $effects): array
    {
            if (!isset($users[$actor])||(int)$users[$actor]['security_version']!==$securityVersion) throw new Error(401,'Session expirée.');
            $rights=LockedPermissionResolver::effective($actor,$catalog,$users,$grants,$effects);
            if (!$rights) throw new Error(403,'Action non autorisée.');
            $people=$this->db->fetchAllAssociative('SELECT id,department_id,first_name,last_name,job_title FROM app_user ORDER BY id FOR UPDATE');
            $people=array_column($people,null,'id'); $person=$people[$actor];
            $department=$person['department_id']===null?null:(int)$person['department_id'];
            [$scope,$params]=AbsenceRead::scope($rights,$actor,$department);
            $r=$this->db->fetchAssociative('SELECT r.* FROM absence_request r WHERE '.$scope.' AND r.id=? FOR UPDATE',array_merge($params,[$id]));
            if (!$r) throw new Error(404,'Demande introuvable.');
            $r['last_decision']=$this->db->fetchOne('SELECT decision FROM absence_request_decision WHERE request_id=? ORDER BY id DESC LIMIT 1',[$id]);
            $configuredHead=$this->db->fetchOne('SELECT head_id FROM department WHERE id=? AND is_active=1 FOR UPDATE',[$r['department_id']]);
            $headAvailable=false;
            foreach($people as $uid=>$p){
                if ((int)$uid!==(int)$configuredHead||(int)$uid===(int)$r['requester_id']||(int)$p['department_id']!==(int)$r['department_id']) continue;
                $roles=StoredRoles::decode($users[$uid]['roles']);
                if(in_array('ROLE_DEPARTMENT_HEAD',$roles,true)&&!array_intersect($roles,['ROLE_DG','ROLE_DO'])&&count(array_intersect(['request.view.department','request.view.all'],LockedPermissionResolver::effective((int)$uid,$catalog,$users,$grants,$effects)))>0&&in_array('request.approve.department',LockedPermissionResolver::effective((int)$uid,$catalog,$users,$grants,$effects),true)){$headAvailable=true;break;}
            }
            if (isset($users[(int)$r['requester_id']]) && in_array('ROLE_DEPARTMENT_HEAD',StoredRoles::decode($users[(int)$r['requester_id']]['roles']),true)) $headAvailable=false;
            $roles=StoredRoles::decode($users[$actor]['roles']);
        return [$r,$person,$department,$roles,$rights,$configuredHead,$headAvailable];
    }
    private function evaluate(array $r,int $actor,?int $department,array $roles,array $rights,mixed $configuredHead,bool $headAvailable,string $action,?string $comment,bool $hasFile): array
    {
            if ((int)$r['validation_step']===1 && in_array($action,['approve','unfavorable','request_complement'],true) && (!$headAvailable || (int)$configuredHead!==$actor)) throw new Error(403,'Responsable départemental non habilité.');
            $n=AbsenceWorkflow::transition($r,['id'=>$actor,'roles'=>$roles,'rights'=>$rights,'department'=>$department],$action,$comment,$hasFile,$headAvailable);
            if ($n['status']==='approved'&&$this->db->fetchOne("SELECT id FROM absence_request WHERE requester_id=? AND id<>? AND starts_at < ? AND ends_at > ? AND status IN ('submitted','in_review','complement_required','approved') LIMIT 1 FOR UPDATE",[$r['requester_id'],$r['id'],$r['ends_at'],$r['starts_at']])!==false) throw new Error(409,'Une autre demande active couvre cette période.');
        return $n;
    }
    public function actions(int $actor,int $securityVersion,int $id): array
    {
        return $this->transaction->run(function($catalog,$users,$grants,$effects)use($actor,$securityVersion,$id){
            [$r,$person,$department,$roles,$rights,$configuredHead,$headAvailable]=$this->context($actor,$securityVersion,$id,$catalog,$users,$grants,$effects);
            $actions=[];
            foreach(AbsenceDecisionInput::ACTIONS as $action){
                try {
                    $required=$action!=='approve';
                    $this->evaluate($r,$actor,$department,$roles,$rights,$configuredHead,$headAvailable,$action,$required?'Motif':null,false);
                    $actions[]=['action'=>$action,'commentRequired'=>$required,'attachmentAllowed'=>$action==='complement'];
                } catch(Error $e){if(!in_array($e->status,[403,409,422],true))throw $e;}
            }
            return ['id'=>$id,'version'=>(int)$r['version'],'actions'=>$actions];
        });
    }
}
