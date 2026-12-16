<?php
declare(strict_types=1);
require __DIR__.'/../../src/Absence/WorkingDayCalculator.php';
$c=new \App\Absence\WorkingDayCalculator();
foreach ([['2026-12-18','2026-12-20',[],2],['2026-12-18','2026-12-20',['2026-12-19'],1],['2026-12-20','2026-12-20',[],0],['2026-12-19','2026-12-19',[],1]] as [$a,$b,$h,$expected]) { if ($c->count($a,$b,$h)!==$expected) throw new \RuntimeException('Unexpected count'); }
foreach ([['2026-02-30','2026-03-01'],['2026-12-20','2026-12-19']] as [$a,$b]) { try { $c->count($a,$b,[]); } catch (\InvalidArgumentException) { continue; } throw new \RuntimeException('Invalid period accepted'); }
echo "6 checks passed\n";
