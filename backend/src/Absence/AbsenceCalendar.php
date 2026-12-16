<?php
declare(strict_types=1);
namespace App\Absence;
use Doctrine\DBAL\Connection;
use Symfony\Component\HttpKernel\KernelInterface;
use App\Security\Permission\PermissionAdministrationError;

/** Explicit, operator-verified annual manifest. Never infer missing holidays. */
final class AbsenceCalendar
{
    public function __construct(private Connection $db, private KernelInterface $kernel) {}
    public function manifest(): array
    {
        $path=$this->kernel->getProjectDir().'/config/absence_holidays.json';
        try {
            if (!is_readable($path)) throw new \RuntimeException();
            $raw=file_get_contents($path);
            if ($raw===false) throw new \RuntimeException();
            $data=json_decode($raw,true,16,JSON_THROW_ON_ERROR);
            if (!is_array($data)||!isset($data['years'])||!is_array($data['years'])) throw new \RuntimeException();
            $years=[];
            foreach ($data['years'] as $year=>$entry) {
                if (!preg_match('/^20[0-9]{2}$/D',(string)$year)||!is_array($entry)||($entry['verified']??false)!==true||!is_string($entry['source']??null)||trim($entry['source'])===''||!is_array($entry['days']??null)||!$entry['days']) throw new \RuntimeException();
                foreach ($entry['days'] as $date=>$label) {
                    if (!is_string($date)||!str_starts_with($date,(string)$year.'-')||!is_string($label)||trim($label)===''||preg_match('//u',$label)!==1||preg_match_all('/./us',$label)>180) throw new \RuntimeException();
                    AbsenceInput::date($date);
                }
                $years[(int)$year]=$entry['days'];
            }
            return $years;
        } catch (\Exception $e) { throw new PermissionAdministrationError(503,'Calendrier des jours fériés indisponible ou invalide.'); }
    }
    public function holidays(\DateTimeImmutable $start, \DateTimeImmutable $last): array
    {
        $manifest=$this->manifest(); $dates=[];
        for ($year=(int)$start->format('Y');$year<=(int)$last->format('Y');++$year) {
            if (!isset($manifest[$year])) throw new PermissionAdministrationError(503,'Calendrier des jours fériés non validé pour cette période.');
            $expected=array_keys($manifest[$year]); sort($expected);
            $actual=$this->db->fetchFirstColumn('SELECT day FROM absence_holiday WHERE day >= ? AND day <= ? ORDER BY day FOR UPDATE',[sprintf('%04d-01-01',$year),sprintf('%04d-12-31',$year)]);
            if ($expected!==$actual) throw new PermissionAdministrationError(503,'Calendrier des jours fériés non synchronisé.');
            array_push($dates,...$actual);
        }
        return $dates;
    }
}
