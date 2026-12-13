<?php
declare(strict_types=1);
namespace App\Security\Permission;

interface PermissionSource
{
    /** @return list<array{code:string, inherited:int|string, effect:?string}> */
    public function grants(int $userId, array $roles): array;
}
