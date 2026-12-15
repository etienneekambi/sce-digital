<?php
declare(strict_types=1);
namespace App\Needs;
use Doctrine\DBAL\Connection;
use App\Security\Permission\{PermissionTransaction,LockedPermissionResolver,PermissionAdministrationError};
final class NeedReadService
{
    public function __construct(private Connection $db,private PermissionTransaction $transaction) {}
    private function run(int $actor,callable $operation): mixed
    {
        return $this->transaction->run(function(array $catalog,array $users,array $grants,array $effects) use($actor,$operation){
            $permissions=LockedPermissionResolver::effective($actor,$catalog,$users,$grants,$effects);
            $user=$this->db->fetchAssociative('SELECT department_id FROM app_user WHERE id=?',[$actor]);
            if (!$user || !$permissions) throw new PermissionAdministrationError(403,'Permission insuffisante.');
            return $operation($permissions,$user['department_id']===null?null:(int)$user['department_id']);
        });
    }
    private function requireView(array $permissions): void
    {
        if (!array_intersect($permissions,['request.view.own','request.view.department','request.view.all'])) throw new PermissionAdministrationError(403,'Permission insuffisante.');
    }
    private function requireCreate(array $permissions): void
    {
        if (!in_array('request.create',$permissions,true)) throw new PermissionAdministrationError(403,'Permission insuffisante.');
    }
    public function list(int $actor,int $page): array
    {
        if ($page<1 || $page>10000) throw new PermissionAdministrationError(400,'Page invalide.');
        return $this->run($actor,function($permissions,$department) use($actor,$page){
            $this->requireView($permissions);
            [$where,$args]=NeedScope::predicate($actor,$department,$permissions);
            $offset=($page-1)*50;
            $rows=$this->db->fetchAllAssociative('SELECT n.id,n.reference,n.status,n.requester_id,n.department_id,n.project_id,n.beneficiary,n.known_total,n.amount_complete,n.created_at,n.submitted_at,n.version FROM need_request n WHERE '.$where.' ORDER BY n.id DESC LIMIT 51 OFFSET '.$offset,$args);
            $more=count($rows)>50; return ['items'=>array_slice($rows,0,50),'page'=>$page,'hasMore'=>$more];
        });
    }
    public function detail(int $actor,int $id): array
    {
        return $this->run($actor,function($permissions,$department) use($actor,$id){
            $this->requireView($permissions);
            [$where,$args]=NeedScope::predicate($actor,$department,$permissions);
            $row=$this->db->fetchAssociative('SELECT n.* FROM need_request n WHERE n.id=? AND '.$where,[$id,...$args]);
            if (!$row) throw new PermissionAdministrationError(404,'Demande introuvable.');
            $row['snapshot']=$row['snapshot']===null?null:json_decode($row['snapshot'],true,32,JSON_THROW_ON_ERROR);
            return ['request'=>$row,'items'=>$this->db->fetchAllAssociative('SELECT id,designation,quantity,unit,unit_price,total_amount,position FROM need_request_item WHERE request_id=? ORDER BY position,id',[$id]),'attachments'=>$this->db->fetchAllAssociative('SELECT id,item_id,original_name,mime_type,size_bytes,created_at FROM need_request_attachment WHERE request_id=? ORDER BY id',[$id])];
        });
    }
    public function beneficiaries(int $actor,string $query): array
    {
        $query=trim($query);
        if (mb_strlen($query)>100) throw new PermissionAdministrationError(400,'Recherche trop longue.');
        return $this->run($actor,function($permissions) use($query){
            $this->requireCreate($permissions);
            if (mb_strlen($query)<2) return ['items'=>[]];
            $pattern='%'.strtr($query,['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
            return ['items'=>$this->db->fetchAllAssociative("SELECT id, CONCAT(first_name,' ',last_name) AS name FROM app_user WHERE is_active=1 AND deleted_at IS NULL AND (CONCAT(first_name,' ',last_name) LIKE ? ESCAPE '!' OR CONCAT(last_name,' ',first_name) LIKE ? ESCAPE '!') ORDER BY first_name,last_name,id LIMIT 15",[$pattern,$pattern])];
        });
    }
    public function referentials(int $actor): array
    {
        return $this->run($actor,function($permissions,$department) use($actor){
            $this->requireCreate($permissions);
            return ['requester'=>$this->db->fetchAssociative("SELECT id,CONCAT(first_name,' ',last_name) AS name FROM app_user WHERE id=?",[$actor]),'department'=>$department===null?null:($this->db->fetchAssociative('SELECT id,code,name FROM department WHERE id=? AND is_active=1',[$department])?:null),'projects'=>$this->db->fetchAllAssociative("SELECT p.id,p.code,p.name,u.id AS manager_id,CONCAT(u.first_name,' ',u.last_name) AS manager_name FROM project p LEFT JOIN app_user u ON u.id=p.manager_id AND u.is_active=1 AND u.deleted_at IS NULL WHERE p.is_active=1 ORDER BY p.name,p.id")];
        });
    }
}
