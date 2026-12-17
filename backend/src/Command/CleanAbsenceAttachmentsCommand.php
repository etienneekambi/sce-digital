<?php
declare(strict_types=1);
namespace App\Command;
use App\Absence\AbsenceAttachmentStore;
use App\Security\Permission\PermissionTransaction;
use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\{InputInterface,InputOption};
use Symfony\Component\Console\Output\OutputInterface;
#[AsCommand(name:'app:absence:attachments:clean')]
final class CleanAbsenceAttachmentsCommand extends Command
{
    public function __construct(private Connection $db,private PermissionTransaction $transaction,private AbsenceAttachmentStore $store) { parent::__construct(); }
    protected function configure(): void { $this->addOption('apply',null,InputOption::VALUE_NONE,'Supprimer les orphelins de plus de 24 heures'); }
    protected function execute(InputInterface $input,OutputInterface $output): int
    {
        $apply=(bool)$input->getOption('apply');
        $keys=$this->store->reconcile($this->db,$this->transaction,$apply);
        $output->writeln(sprintf('%s : %d fichier(s).',$apply?'Suppression':'Simulation',count($keys))); return self::SUCCESS;
    }
}
