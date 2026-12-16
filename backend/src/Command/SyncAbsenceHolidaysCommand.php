<?php
declare(strict_types=1);
namespace App\Command;
use App\Absence\AbsenceCalendar;
use App\Security\Permission\PermissionTransaction;
use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\{InputInterface,InputOption};
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name:'app:absence:holidays:sync',description:'Synchronise les calendriers annuels vérifiés.')]
final class SyncAbsenceHolidaysCommand extends Command
{
    public function __construct(private AbsenceCalendar $calendar,private Connection $db,private PermissionTransaction $transaction) { parent::__construct(); }
    protected function configure(): void { $this->addOption('apply',null,InputOption::VALUE_NONE,'Appliquer les modifications.'); }
    protected function execute(InputInterface $input,OutputInterface $output): int
    {
        $years=$this->calendar->manifest();
        if (!$years) { $output->writeln('Aucun calendrier annuel vérifié.'); return Command::FAILURE; }
        foreach ($years as $year=>$days) $output->writeln(sprintf('%d : %d jours fériés',$year,count($days)));
        if (!$input->getOption('apply')) { $output->writeln('Simulation : utiliser --apply pour synchroniser.'); return Command::SUCCESS; }
        $this->transaction->run(function() use($years) {
            foreach ($years as $year=>$days) {
                $this->db->executeStatement('DELETE FROM absence_holiday WHERE day >= ? AND day <= ?',[sprintf('%04d-01-01',$year),sprintf('%04d-12-31',$year)]);
                foreach ($days as $date=>$label) $this->db->insert('absence_holiday',['day'=>$date,'label'=>$label]);
            }
        });
        $output->writeln('Calendriers synchronisés. Les demandes existantes ne sont pas recalculées.'); return Command::SUCCESS;
    }
}
