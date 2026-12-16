<?php
declare(strict_types=1);
namespace App\Absence;
final class WorkingDayCalculator {
    /** @param list<string> $holidays Local dates YYYY-MM-DD from the verified calendar. */
    public function count(string $start, string $end, array $holidays): int {
        $tz=new \DateTimeZone('Africa/Douala');
        $parse=static function(string $value) use ($tz): \DateTimeImmutable { $d=\DateTimeImmutable::createFromFormat('!Y-m-d',$value,$tz); if (!$d || $d->format('Y-m-d')!==$value) throw new \InvalidArgumentException('Invalid date'); return $d; };
        $a=$parse($start); $b=$parse($end); if ($b<$a) throw new \InvalidArgumentException('Invalid period');
        $excluded=[]; foreach($holidays as $holiday) { $excluded[$parse($holiday)->format('Y-m-d')]=true; }
        $count=0; for($d=$a;$d<=$b;$d=$d->modify('+1 day')) { if ($d->format('N')!=='7' && !isset($excluded[$d->format('Y-m-d')])) ++$count; }
        return $count;
    }
}
