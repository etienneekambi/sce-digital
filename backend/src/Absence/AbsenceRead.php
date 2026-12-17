<?php
declare(strict_types=1);
namespace App\Absence;
use Doctrine\DBAL\Connection;
use App\Security\Permission\{PermissionTransaction,LockedPermissionResolver,PermissionAdministrationError as Error};
final class AbsenceRead
{
    public function __construct(private Connection $db,private PermissionTransaction $transaction) {}
    public static function scope(array $rights,int $actor,?int $department): array
    {
        if(in_array('request.view.all',$rights,true)) return ['1=1',[]];
        $parts=[];$params=[];
        if(in_array('request.view.own',$rights,true)){ $parts[]='r.requester_id=?';$params[]=$actor; }
        if($department!==null && in_array('request.view.department',$rights,true)){ $parts[]='r.department_id=?';$params[]=$department; }
        return [$parts?'('.implode(' OR ',$parts).')':'1=0',$params];
    }
    private function run(int $actor,int $version,callable $fn): mixed
    {
        return $this->transaction->run(function($catalog,$users,$grants,$effects) use($actor,$version,$fn){
            if(!isset($users[$actor]) || (int)$users[$actor]['security_version']!==$version) throw new Error(401,'Session expirée.');
            $rights=LockedPermissionResolver::effective($actor,$catalog,$users,$grants,$effects);
            $d=$this->db->fetchOne('SELECT department_id FROM app_user WHERE id=? FOR UPDATE',[$actor]);
            return $fn(...self::scope($rights,$actor,$d===null||$d===false?null:(int)$d));
        });
    }
    public static function filters(array $q): array
    {
        $allowed=['q','status','type','from','to','page','sort'];
        foreach($q as $k=>$v) if(!in_array($k,$allowed,true)||!is_string($v)) throw new Error(400,'Filtres invalides.');
        $page=$q['page']??'1'; if(!preg_match('/^[1-9][0-9]{0,3}$/D',$page)) throw new Error(400,'Page invalide.');
        $sort=$q['sort']??'recent'; if(!in_array($sort,['recent','oldest'],true)) throw new Error(400,'Tri invalide.');
        $parts=[];$params=[];
        foreach(['status'=>['submitted','in_review','complement_required','approved','rejected'],'type'=>['days','hours']] as $key=>$values){
            $v=$q[$key]??'';if($v==='')continue;if(!in_array($v,$values,true))throw new Error(400,'Filtre invalide.');$parts[]='r.'.$key.'=?';$params[]=$v;
        }
        $s=trim($q['q']??'');if(strlen($s)>400||!preg_match('//u',$s))throw new Error(400,'Recherche invalide.');
        if($s!==''){ $pattern='%'.strtr($s,['!'=>'!!','%'=>'!%','_'=>'!_']).'%';$parts[]="(r.reference LIKE ? ESCAPE '!' OR r.reason LIKE ? ESCAPE '!')";array_push($params,$pattern,$pattern); }
        $dates=[];foreach(['from','to'] as $key){$v=$q[$key]??'';if($v==='')continue;$d=\DateTimeImmutable::createFromFormat('!Y-m-d',$v,new \DateTimeZone('Africa/Douala'));if(!$d||$d->format('Y-m-d')!==$v||$v<'2000-01-01'||$v>'2099-12-31')throw new Error(400,'Date invalide.');$dates[$key]=$d;}
        if(isset($dates['from'],$dates['to'])&&$dates['from']>$dates['to'])throw new Error(400,'Période invalide.');
        foreach($dates as $key=>$d){$parts[]=$key==='from'?'r.ends_at > ?':'r.starts_at < ?';$params[]=($key==='to'?$d->modify('+1 day'):$d)->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');}
        return [$parts,$params,(int)$page,$sort==='recent'?'DESC':'ASC'];
    }
    private const COLUMNS='r.id,r.reference,r.type,r.reason,r.starts_at,r.ends_at,r.resume_at,r.working_days,r.duration_minutes,r.status,r.validation_step,r.version,r.snapshot,r.submitted_at';
    public static function local(string $value,bool $exclusiveDay=false): string
    {
        $d=(new \DateTimeImmutable($value,new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone('Africa/Douala'));
        return ($exclusiveDay?$d->modify('-1 day'):$d)->format('Y-m-d H:i');
    }
    private static function row(array $r): array
    {
        $s=json_decode($r['snapshot'],true,512,JSON_THROW_ON_ERROR);
        return ['id'=>(int)$r['id'],'reference'=>$r['reference'],'type'=>$r['type'],'reason'=>$r['reason'],'requester'=>$s['requester']??'','department'=>$s['department']??'','start'=>self::local($r['starts_at']),'end'=>self::local($r['ends_at'],$r['type']==='days'),'resume'=>self::local($r['resume_at']),'submittedAt'=>self::local($r['submitted_at']),'workingDays'=>$r['working_days']===null?null:(int)$r['working_days'],'durationMinutes'=>$r['duration_minutes']===null?null:(int)$r['duration_minutes'],'status'=>$r['status'],'validationStep'=>(int)$r['validation_step'],'version'=>(int)$r['version']];
    }
    public function listing(int $actor,int $version,array $query): array
    {
        [$parts,$params,$page,$dir]=self::filters($query);
        return $this->run($actor,$version,function($scope,$args)use($parts,$params,$page,$dir){
            $where=implode(' AND ',array_merge([$scope],$parts));$args=array_merge($args,$params);
            $total=(int)$this->db->fetchOne('SELECT COUNT(*) FROM absence_request r WHERE '.$where,$args);
            $offset=($page-1)*20;
            $rows=$this->db->fetchAllAssociative('SELECT '.self::COLUMNS.' FROM absence_request r WHERE '.$where.' ORDER BY r.submitted_at '.$dir.',r.id '.$dir.' LIMIT 20 OFFSET '.$offset,$args);
            return ['items'=>array_map(self::row(...),$rows),'total'=>$total,'page'=>$page,'pageSize'=>20];
        });
    }
    public function detail(int $actor,int $version,int $id): array
    {
        return $this->run($actor,$version,function($scope,$args)use($id){
            $r=$this->db->fetchAssociative('SELECT '.self::COLUMNS.',r.comment FROM absence_request r WHERE '.$scope.' AND r.id=?',array_merge($args,[$id]));
            if(!$r)throw new Error(404,'Demande introuvable.');
            $a=$this->db->fetchAssociative('SELECT original_name,mime_type,size_bytes FROM absence_request_attachment WHERE request_id=?',[$id]);
            $decisions=$this->db->fetchAllAssociative('SELECT id,step,decision,comment,created_at,attachment_name,attachment_mime,attachment_size FROM absence_request_decision WHERE request_id=? ORDER BY created_at,id',[$id]);
            return self::row($r)+['comment'=>$r['comment'],'attachment'=>$a?['name'=>$a['original_name'],'mimeType'=>$a['mime_type'],'sizeBytes'=>(int)$a['size_bytes']]:null,'decisions'=>array_map(static fn($d)=>['id'=>(int)$d['id'],'attachment'=>$d['attachment_name']===null?null:['name'=>$d['attachment_name'],'mimeType'=>$d['attachment_mime'],'sizeBytes'=>(int)$d['attachment_size']],'step'=>(int)$d['step'],'decision'=>$d['decision'],'comment'=>$d['comment'],'createdAt'=>self::local($d['created_at'])],$decisions)];
        });
    }
}
