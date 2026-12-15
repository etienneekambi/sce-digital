<?php
namespace App\Security;
use App\Entity\User;
use Symfony\Component\Security\Core\User\{UserCheckerInterface, UserInterface};
use Symfony\Component\Security\Core\Exception\DisabledException;
final class UserChecker implements UserCheckerInterface {
    public function checkPreAuth(UserInterface $user): void {}
    public function checkPostAuth(UserInterface $user): void {
        if ($user instanceof User && (!$user->isActive() || $user->isDeleted())) { throw new DisabledException('Account disabled'); }
    }
}
