<?php
declare(strict_types=1);
namespace App\Security\Permission;

#[\Symfony\Component\DependencyInjection\Attribute\Exclude]
final class PermissionUnavailable extends \RuntimeException {}
