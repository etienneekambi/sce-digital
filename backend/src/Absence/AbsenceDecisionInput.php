<?php
declare(strict_types=1);
namespace App\Absence;
use App\Security\Permission\PermissionAdministrationError as Error;
final class AbsenceDecisionInput
{
    public const ACTIONS=['approve','unfavorable','reject','request_complement','complement','close_for_resubmit','override_approve','override_reject','take_over'];
    public static function validate(array $data,bool $attachment): array
    {
        if(array_diff(array_keys($data),['version','action','comment']) || !isset($data['version'],$data['action'])) throw new Error(400,'Champs invalides.');
        if(!is_int($data['version']) || $data['version']<1 || $data['version']>=2147483647) throw new Error(422,'Version invalide.');
        if(!is_string($data['action']) || !in_array($data['action'],self::ACTIONS,true)) throw new Error(422,'Action invalide.');
        $comment=$data['comment']??null;
        if($comment!==null && (!is_string($comment)||strlen($comment)>8000||!preg_match('//u',$comment)||preg_match_all('/./us',$comment)>2000||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/',$comment))) throw new Error(422,'Commentaire invalide.');
        if($attachment && $data['action']!=='complement') throw new Error(422,'Justificatif réservé au complément.');
        return [$data['version'],$data['action'],$comment];
    }
}
