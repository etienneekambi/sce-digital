<?php
declare(strict_types=1);
namespace App\Absence;

use App\Security\Permission\PermissionAdministrationError;

final class AbsenceInput
{
    public const REQUIRED = ['type','reason','startDate','resumeDate','resumeTime'];
    public const FIELDS = [...self::REQUIRED,'comment','endDate','startTime','endTime'];

    public static function date(mixed $value): \DateTimeImmutable
    {
        if (!is_string($value) || !preg_match('/^(?:20[0-9]{2})-[0-9]{2}-[0-9]{2}$/D', $value)) self::fail('Date invalide.');
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, new \DateTimeZone('Africa/Douala'));
        if (!$d || $d->format('Y-m-d') !== $value) self::fail('Date invalide.');
        return $d;
    }
    private static function time(\DateTimeImmutable $date, mixed $value): \DateTimeImmutable
    {
        if (!is_string($value) || !preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D', $value)) self::fail('Heure invalide.');
        return $date->setTime((int)substr($value,0,2),(int)substr($value,3,2));
    }
    private static function text(mixed $value, bool $required): ?string
    {
        if ($value === null && !$required) return null;
        if (!is_string($value) || preg_match('//u',$value)!==1 || preg_match_all('/./us',$value)>2000 || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value)) self::fail('Texte invalide ou trop long.');
        $value=trim($value);
        if ($required && $value==='') self::fail('Motif obligatoire.');
        if ($value==='') return null;
        if (preg_match('/^[\x00-\x7F]/',$value)) return ucfirst($value);
        return mb_strtoupper(mb_substr($value,0,1),'UTF-8').mb_substr($value,1);
    }
    private static function fail(string $message): never { throw new PermissionAdministrationError(422,$message); }
    public function parse(array $data): array
    {
        if (array_diff(array_keys($data),self::FIELDS) || array_diff(self::REQUIRED,array_keys($data))) self::fail('Champs invalides.');
        $type=$data['type']; $start=self::date($data['startDate']); $last=$start; $minutes=null;
        if ($type==='days') {
            if (array_key_exists('startTime',$data)||array_key_exists('endTime',$data)) self::fail('Heures interdites pour une permission par jours.');
            $last=self::date($data['endDate']??null);
            if ($last<$start || $start->diff($last)->days>=366) self::fail('Période invalide (maximum 366 jours calendaires).');
            $end=$last->modify('+1 day');
        } elseif ($type==='hours') {
            if (array_key_exists('endDate',$data)) self::fail('Date de fin interdite pour une permission par heures.');
            $end=self::time($start,$data['endTime']??null); $start=self::time($start,$data['startTime']??null);
            if ($end<=$start) self::fail('Heure de fin postérieure au début requise.');
            $minutes=intdiv($end->getTimestamp()-$start->getTimestamp(),60);
        } else self::fail('Type de permission invalide.');
        $resume=self::time(self::date($data['resumeDate']),$data['resumeTime']);
        if ($resume<$end) self::fail('La reprise doit suivre la période d’absence.');
        return ['type'=>$type,'reason'=>self::text($data['reason'],true),'comment'=>self::text($data['comment']??null,false),'start'=>$start,'end'=>$end,'last'=>$last,'resume'=>$resume,'minutes'=>$minutes];
    }
}
