<?php
declare(strict_types=1);
namespace App\Security\Permission;

use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;

final class PermissionVoter extends Voter
{
    public const PREFIX = 'PERMISSION_';

    public function __construct(private readonly PermissionAccess $resolver) {}

    protected function supports(string $attribute, mixed $subject): bool
    {
        return str_starts_with($attribute, self::PREFIX);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        // Global permissions only. Resource authorization requires a separate check.
        if (!$user instanceof User || $subject !== null) {
            return false;
        }
        return $this->resolver->isGranted($user, substr($attribute, strlen(self::PREFIX)));
    }
}
