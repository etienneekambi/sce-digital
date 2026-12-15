<?php
declare(strict_types=1);
namespace App\Needs;
final class NeedScope
{
    public static function predicate(int $actor, ?int $department, array $permissions): array
    {
        $parts=[]; $args=[];
        if (in_array('request.view.own',$permissions,true)) { $parts[]='n.requester_id = ?'; $args[]=$actor; }
        if (in_array('request.view.all',$permissions,true)) $parts[]="n.status <> 'draft'";
        elseif ($department !== null && in_array('request.view.department',$permissions,true)) { $parts[]="(n.status <> 'draft' AND n.department_id = ?)"; $args[]=$department; }
        return [$parts ? '('.implode(' OR ',$parts).')' : '1=0',$args];
    }
    public static function canRead(array $row,int $actor,?int $department,array $permissions): bool
    {
        return ((int)$row['requester_id']===$actor && in_array('request.view.own',$permissions,true)) || ($row['status']!=='draft' && (in_array('request.view.all',$permissions,true) || ($department!==null && (int)$row['department_id']===$department && in_array('request.view.department',$permissions,true))));
    }
}
