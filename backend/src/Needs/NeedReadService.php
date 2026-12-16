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
    public function list(int $actor,int $page, string $query = '', string $status = '', string $fromDate = '', string $toDate = '', string $sort = 'recent'): array
    {
        if ($page<1 || $page>10000) throw new PermissionAdministrationError(400,'Page invalide.');
        return $this->run($actor,function($permissions,$department) use($actor,$page,$query,$status,$fromDate,$toDate,$sort){
            $this->requireView($permissions);
            [$where,$args]=NeedScope::predicate($actor,$department,$permissions);
            if (mb_strlen($query)>100 || ($status!=='' && !in_array($status,['draft','submitted','approved','rejected'],true))) throw new PermissionAdministrationError(400,'Filtre invalide.');
            $from=" FROM need_request n LEFT JOIN app_user u ON u.id=n.requester_id LEFT JOIN project p ON p.id=n.project_id LEFT JOIN department d ON d.id=n.department_id";
            $names="CASE WHEN n.status='draft' THEN CONCAT(u.first_name,' ',u.last_name) ELSE CONCAT(JSON_UNQUOTE(JSON_EXTRACT(n.snapshot,'$.requester.first_name')),' ',JSON_UNQUOTE(JSON_EXTRACT(n.snapshot,'$.requester.last_name'))) END";
            $project="CASE WHEN n.status='draft' THEN p.name ELSE JSON_UNQUOTE(JSON_EXTRACT(n.snapshot,'$.project.name')) END";
            $dept="CASE WHEN n.status='draft' THEN d.name ELSE JSON_UNQUOTE(JSON_EXTRACT(n.snapshot,'$.department.name')) END";
            if ($status!=='') { $where.=' AND n.status=?'; $args[]=$status; }
            if (trim($query)!=='') {
                $pattern='%'.strtr(trim($query),['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
                $where.=" AND (n.reference LIKE ? ESCAPE '!' OR n.beneficiary LIKE ? ESCAPE '!' OR ($names) LIKE ? ESCAPE '!' OR ($project) LIKE ? ESCAPE '!' OR ($dept) LIKE ? ESCAPE '!' OR EXISTS (SELECT 1 FROM need_request_item i WHERE i.request_id=n.id AND i.designation LIKE ? ESCAPE '!'))";
                array_push($args,...array_fill(0,6,$pattern));
            }
            if (!in_array($sort,['recent','oldest'],true)) throw new PermissionAdministrationError(400,'Tri invalide.');
            $zone=new \DateTimeZone('Africa/Douala');
            $utc=new \DateTimeZone('UTC');
            foreach ([$fromDate,$toDate] as $date) {
                if ($date==='') continue;
                $parsed=\DateTimeImmutable::createFromFormat('!Y-m-d',$date,$zone);
                if (!$parsed || $parsed->format('Y-m-d')!==$date || !preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D',$date)) throw new PermissionAdministrationError(400,'Date invalide.');
            }
            if ($fromDate!=='' && $toDate!=='' && $fromDate>$toDate) throw new PermissionAdministrationError(400,'Période invalide.');
            if ($fromDate!=='') { $where.=' AND COALESCE(n.submitted_at,n.created_at)>=?'; $args[]=(new \DateTimeImmutable($fromDate,$zone))->setTimezone($utc)->format('Y-m-d H:i:s'); }
            if ($toDate!=='') { $where.=' AND COALESCE(n.submitted_at,n.created_at)<?'; $args[]=(new \DateTimeImmutable($toDate,$zone))->modify('+1 day')->setTimezone($utc)->format('Y-m-d H:i:s'); }
            $direction=$sort==='oldest'?'ASC':'DESC';
            $total=(int)$this->db->fetchOne('SELECT COUNT(*)'.$from.' WHERE '.$where,$args);
            $offset=($page-1)*50;
            $rows=$this->db->fetchAllAssociative("SELECT n.id,n.reference,n.status,n.requester_id,n.department_id,n.project_id,n.beneficiary,n.known_total,n.amount_complete,n.created_at,n.submitted_at,n.version, ($names) AS requester_name, ($project) AS project_name, ($dept) AS department_name, (SELECT i.designation FROM need_request_item i WHERE i.request_id=n.id ORDER BY i.position,i.id LIMIT 1) AS first_item".$from.' WHERE '.$where.' ORDER BY COALESCE(n.submitted_at,n.created_at) '.$direction.', n.id '.$direction.' LIMIT 51 OFFSET '.$offset,$args);
            $more=count($rows)>50; return ['items'=>array_slice($rows,0,50),'page'=>$page,'hasMore'=>$more,'total'=>$total];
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
    public function articles(int $actor,string $query): array
    {
        $query=trim($query);
        if(mb_strlen($query)>100) throw new PermissionAdministrationError(400,'Recherche trop longue.');
        return $this->run($actor,function($permissions) use($query){
            $this->requireCreate($permissions);
            if(mb_strlen($query)<2)return ['items'=>[]];
            $pattern='%'.strtr($query,['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
            $sql="SELECT designation,unit,price,price_date FROM (SELECT i.designation,i.unit,CASE WHEN n.status='approved' AND i.unit_price>0 THEN i.unit_price ELSE NULL END AS price,CASE WHEN n.status='approved' AND i.unit_price>0 THEN n.submitted_at ELSE NULL END AS price_date,ROW_NUMBER() OVER(PARTITION BY CONVERT(i.designation USING utf8mb4) COLLATE utf8mb4_unicode_ci,i.unit ORDER BY CASE WHEN n.status='approved' AND i.unit_price>0 THEN 0 ELSE 1 END,i.unit_price ASC,n.submitted_at DESC,i.id DESC) AS rn FROM need_request_item i JOIN need_request n ON n.id=i.request_id WHERE n.status NOT IN ('draft','rejected') AND CONVERT(i.designation USING utf8mb4) COLLATE utf8mb4_unicode_ci LIKE ? ESCAPE '!') ranked WHERE rn=1 ORDER BY designation,unit LIMIT 15";
            return ['items'=>$this->db->fetchAllAssociative($sql,[$pattern])];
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
