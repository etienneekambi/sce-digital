<?php
declare(strict_types=1);
namespace App\Absence;
use Doctrine\DBAL\Connection;
use App\Security\Permission\{PermissionTransaction,LockedPermissionResolver,PermissionAdministrationError as Error};
final class AbsenceAttachmentRead
{
    public function __construct(private Connection $db,private PermissionTransaction $transaction,private AbsenceAttachmentStore $store) {}
    public function get(int $actor,int $version,int $id): array
    {
        return $this->transaction->run(function($catalog,$users,$grants,$effects) use($actor,$version,$id) {
            if (!isset($users[$actor]) || (int)$users[$actor]['security_version']!==$version) throw new Error(401,'Session expirée.');
            $rights=LockedPermissionResolver::effective($actor,$catalog,$users,$grants,$effects);
            $row=$this->db->fetchAssociative('SELECT r.requester_id,r.department_id,a.original_name,a.storage_key,a.mime_type,a.size_bytes FROM absence_request r JOIN absence_request_attachment a ON a.request_id=r.id WHERE r.id=? FOR UPDATE',[$id]);
            $department=$this->db->fetchOne('SELECT department_id FROM app_user WHERE id=? FOR UPDATE',[$actor]);
            if (!$row || !(in_array('request.view.all',$rights,true) || (in_array('request.view.own',$rights,true) && (int)$row['requester_id']===$actor) || (in_array('request.view.department',$rights,true) && $department!==false && $department!==null && (int)$department===(int)$row['department_id']))) throw new Error(404,'Justificatif introuvable.');
            $bytes=$this->store->read($row['storage_key'],(int)$row['size_bytes']);
            $this->db->insert('permission_audit_log',['actor_id'=>$actor,'target'=>'absence:'.$id,'action'=>'ABSENCE_ATTACHMENT_DOWNLOAD','before_state'=>'[]','after_state'=>'[]','created_at'=>gmdate('Y-m-d H:i:s')]);
            return ['bytes'=>$bytes,'name'=>$row['original_name'],'mime'=>$row['mime_type']];
        });
    }
    public function getComplement(int $actor,int $version,int $id,int $decisionId): array
    {
        return $this->transaction->run(function($catalog,$users,$grants,$effects) use($actor,$version,$id,$decisionId) {
            if (!isset($users[$actor]) || (int)$users[$actor]['security_version']!==$version) throw new Error(401,'Session expirée.');
            $rights=LockedPermissionResolver::effective($actor,$catalog,$users,$grants,$effects);
            $department=$this->db->fetchOne('SELECT department_id FROM app_user WHERE id=? FOR UPDATE',[$actor]);
            [$scope,$args]=AbsenceRead::scope($rights,$actor,$department===null||$department===false?null:(int)$department);
            $row=$this->db->fetchAssociative('SELECT d.attachment_key,d.attachment_name,d.attachment_mime,d.attachment_size FROM absence_request r JOIN absence_request_decision d ON d.request_id=r.id WHERE '.$scope.' AND r.id=? AND d.id=? AND d.attachment_key IS NOT NULL FOR UPDATE',array_merge($args,[$id,$decisionId]));
            if (!$row) throw new Error(404,'Justificatif introuvable.');
            $bytes=$this->store->read($row['attachment_key'],(int)$row['attachment_size']);
            $this->db->insert('permission_audit_log',['actor_id'=>$actor,'target'=>'absence:'.$id,'action'=>'ABSENCE_COMPLEMENT_DOWNLOAD','before_state'=>'[]','after_state'=>json_encode(['decisionId'=>$decisionId],JSON_THROW_ON_ERROR),'created_at'=>gmdate('Y-m-d H:i:s')]);
            return ['bytes'=>$bytes,'name'=>$row['attachment_name'],'mime'=>$row['attachment_mime']];
        });
    }
}
