<?php
namespace App\Command;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;
#[AsCommand(name:'app:create-admin')]
final class CreateAdminCommand extends Command {
    public function __construct(private EntityManagerInterface $em,private UserPasswordHasherInterface $hasher,private ValidatorInterface $validator){parent::__construct();}
    protected function execute(InputInterface $input,OutputInterface $output): int {
        $io=new SymfonyStyle($input,$output); if (!$input->isInteractive()) return Command::FAILURE;
        $u=(new User())->setEmail((string)$io->ask('Email'))->setFirstName((string)$io->ask('Prénom'))->setLastName((string)$io->ask('Nom'))->setJobTitle('Administrateur')->setPhonePrimary((string)$io->ask('Téléphone'))->setRoles(['ROLE_ADMIN']);
        $q=new Question('Mot de passe temporaire (12 à 72 octets) : '); $q->setHidden(true); $q->setHiddenFallback(false);
        $p=$this->getHelper('question')->ask($input,$output,$q);
        if (!is_string($p)||strlen($p)<12||strlen($p)>72) {$io->error('Mot de passe invalide.');return Command::FAILURE;}
        $u->setPassword($this->hasher->hashPassword($u,$p))->setMustChangePassword(true);
        $errors=$this->validator->validate($u); if(count($errors)>0){$io->error((string)$errors);return Command::FAILURE;}
        $this->em->persist($u);$this->em->flush();$io->success('Administrateur créé.');return Command::SUCCESS;
    }
}
