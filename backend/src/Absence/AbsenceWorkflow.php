<?php
declare(strict_types=1);
namespace App\Absence;
use App\Security\Permission\PermissionAdministrationError as Error;

/** Pure transition policy. Context must be derived from locked database records. */
final class AbsenceWorkflow
{
    public static function transition(array $r, array $actor, string $action, ?string $comment, bool $hasAttachment, bool $headAvailable): array
    {
        $status=$r['status']; $step=(int)$r['validation_step'];
        $owner=(int)$r['requester_id']===$actor['id'];
        $roles=$actor['roles']; $rights=$actor['rights'];
        $has=static fn(string $role,string $right)=>in_array($role,$roles,true)&&in_array($right,$rights,true);
        $dg=$has('ROLE_DG','request.approve.direction');
        $override=$dg&&in_array('request.override',$rights,true);
        $do=$has('ROLE_DO','request.approve.direction')&&!in_array('ROLE_DG',$roles,true);
        $head=$has('ROLE_DEPARTMENT_HEAD','request.approve.department')&&$actor['department']===(int)$r['department_id']&&!$dg&&!$do;
        if ($comment!==null && (!preg_match('//u',$comment)||strlen($comment)>8000||preg_match_all('/./us',$comment)>2000||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/',$comment))) throw new Error(422,'Commentaire invalide.');
        $comment=trim($comment??'');
        if ($status==='approved') throw new Error(409,'Décision finale irréversible.');
        if (!in_array($status,['submitted','in_review','complement_required','rejected'],true)||$step<1||$step>3) throw new Error(409,'État incompatible.');
        if ($hasAttachment && $action!=='complement') throw new Error(422,'Justificatif réservé au complément.');
        $required=static function()use($comment){if($comment==='')throw new Error(422,'Motif obligatoire.');};
        $next=static fn(string $s,int $n,string $d)=>['status'=>$s,'step'=>$n,'decision'=>$d,'comment'=>$comment];
        if ($action==='complement'||$action==='close_for_resubmit') {
            if (!$owner||!in_array('request.create',$rights,true)) throw new Error(403,'Action non autorisée.');
            if ($status!=='complement_required') throw new Error(409,'Aucun complément attendu.');
            $required();
            return $action==='complement'?$next('in_review',$step,'complement_submitted'):$next('rejected',$step,'closed_for_resubmit');
        }
        if ($owner) throw new Error(403,'Auto-validation interdite.');
        if (in_array($action,['override_approve','override_reject'],true)) {
            if (!$override) throw new Error(403,'Arbitrage non autorisé.');
            $required();
            if ($status==='rejected' && ($step!==2||$action!=='override_approve'||($r['last_decision']??null)!=='rejected')) throw new Error(409,'Rejet non arbitrable.');
            return $next($action==='override_approve'?'approved':'rejected',3,$action);
        }
        if (!in_array($status,['submitted','in_review'],true)) throw new Error(409,'Traitement suspendu ou terminé.');
        if ($step===1 && $do && !$headAvailable && $action==='take_over') { $required(); return $next('in_review',2,'department_bypassed'); }
        if (!(($step===1&&$head)||($step===2&&$do)||($step===3&&$dg))) throw new Error(403,'Étape non autorisée.');
        if ($action==='request_complement') { $required(); return $next('complement_required',$step,'complement_required'); }
        if ($step===1 && in_array($action,['approve','unfavorable'],true)) { if($action==='unfavorable')$required(); return $next('in_review',2,$action==='approve'?'approved':'unfavorable'); }
        if ($step>1 && $action==='reject') { $required(); return $next('rejected',$step,'rejected'); }
        if ($step>1 && $action==='approve') return $next($step===3?'approved':'in_review',min(3,$step+1),'approved');
        throw new Error(422,'Action incompatible avec cette étape.');
    }
}
