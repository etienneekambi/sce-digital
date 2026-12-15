<?php
declare(strict_types=1);
namespace App\Security\Permission;
use Doctrine\DBAL\Connection;
final class PermissionRevision {
 public static function read(Connection $db): string {
  $value = $db->fetchOne("SELECT revision FROM permission WHERE code = 'permission.manage'");
  if ($value === false) throw new PermissionUnavailable('Missing revision anchor.');
  return (string)$value;
 }
 /** Caller holds the common catalog lock. */
 public static function advance(Connection $db): string {
  if ($db->executeStatement("UPDATE permission SET revision = revision + 1 WHERE code = 'permission.manage'") !== 1) throw new PermissionUnavailable('Missing revision anchor.');
  return self::read($db);
 }
}
