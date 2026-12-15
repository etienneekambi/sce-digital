<?php
declare(strict_types=1);
namespace App\Controller\Api;
use App\Security\Permission\PermissionAdministrationError;
use Symfony\Component\HttpFoundation\Request;
final class AdminJson
{
    public static function body(Request $r,array $allowed,array $required=[]): array
    {
        if (strlen($r->getContent())>16384) throw new PermissionAdministrationError(400,'Requête trop volumineuse.');
        try { $v=json_decode($r->getContent(),false,32,JSON_THROW_ON_ERROR); }
        catch (\JsonException) { throw new PermissionAdministrationError(400,'JSON invalide.'); }
        if (!$v instanceof \stdClass) throw new PermissionAdministrationError(400,'Objet JSON requis.');
        $d=get_object_vars($v);
        if (array_diff(array_keys($d),$allowed)||array_diff($required,array_keys($d))) throw new PermissionAdministrationError(400,'Champs invalides.');
        return $d;
    }
}
