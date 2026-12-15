<?php
declare(strict_types=1);
namespace App\Security\Permission;

final class PermissionAdministrationError extends \RuntimeException
{
    public function __construct(public readonly int $status, string $message) { parent::__construct($message); }
}
