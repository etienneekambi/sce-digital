<?php
declare(strict_types=1);
namespace App\Security\Permission;
use App\Entity\User;
use Doctrine\DBAL\Connection;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class AccountAdministration
{
    public function __construct(private Connection $db, private PermissionTransaction $transaction, private UserPasswordHasherInterface $hasher) {}
    private function run(int $actor, callable $callback): mixed
    {
        return $this->transaction->run(function ($catalog,$users,$grants,$effects) use ($actor,$callback) {
            $rights=LockedPermissionResolver::effective($actor,$catalog,$users,$grants,$effects);
            AccountMutationPolicy::authorize('read',$rights);
            return $callback($rights);
        });
    }
    public function users(int $actor): array
    {
        return $this->run($actor,fn()=> array_map(static function(array $row): array { $row['roles']=StoredRoles::decode($row['roles']); foreach (['active','mustChangePassword'] as $k) $row[$k]=(bool)$row[$k]; return $row; }, $this->db->fetchAllAssociative('SELECT id,email,first_name AS firstName,last_name AS lastName,job_title AS jobTitle,phone_primary AS phonePrimary,phone_secondary AS phoneSecondary,department_id AS departmentId,roles,is_active AS active,must_change_password AS mustChangePassword,deleted_at AS deletedAt,session_timeout AS sessionTimeout FROM app_user ORDER BY last_name,first_name,id')));
    }
    public function create(int $actor,array $data): array
    {
        if ($this->db->isTransactionActive()) throw new PermissionUnavailable('Top-level transaction required.');
        return $this->run($actor,function ($rights) use ($actor,$data) {
            $required=['email'=>180,'firstName'=>100,'lastName'=>100,'jobTitle'=>180,'phonePrimary'=>32];
            foreach ($required as $key=>$max) {
                if (!is_string($data[$key]??null) || trim($data[$key])==='' || mb_strlen($data[$key])>$max) throw new PermissionAdministrationError(422,'Champ invalide : '.$key);
                $data[$key]=trim($data[$key]);
            }
            $email=mb_strtolower($data['email']);
            if (!filter_var($email,FILTER_VALIDATE_EMAIL)) throw new PermissionAdministrationError(422,'Email invalide.');
            $roles=$data['roles']??['ROLE_EMPLOYEE'];
            if (!is_array($roles)||!array_is_list($roles)||count($roles)>7||$roles===[]) throw new PermissionAdministrationError(422,'Rôles invalides.');
            AccountMutationPolicy::authorize('create',$rights,[],$roles);
            $roles=array_values(array_unique(array_diff($roles,['ROLE_USER']))); sort($roles);
            if ($roles===[]) throw new PermissionAdministrationError(422,'Rôle métier requis.');
            $department=$data['departmentId']??null;
            if ($department!==null && (!is_int($department)||$department<1||!$this->db->fetchOne('SELECT id FROM department WHERE id=? AND is_active=1',[$department]))) throw new PermissionAdministrationError(422,'Service invalide.');
            $phone=$data['phoneSecondary']??null;
            if ($phone!==null && (!is_string($phone)||mb_strlen($phone)>32)) throw new PermissionAdministrationError(422,'Téléphone invalide.');
            $timeout=$data['sessionTimeout']??30;
            if (!is_int($timeout)||$timeout<5||$timeout>120) throw new PermissionAdministrationError(422,'Durée de session invalide.');
            if ($this->db->fetchOne('SELECT id FROM app_user WHERE email=?',[$email])) throw new PermissionAdministrationError(409,'Email déjà utilisé.');
            $secret=rtrim(strtr(base64_encode(random_bytes(18)),'+/','-_'),'=');
            $now=gmdate('Y-m-d H:i:s');
            $this->db->insert('app_user',['email'=>$email,'password'=>$this->hasher->hashPassword(new User(),$secret),'roles'=>json_encode($roles,JSON_THROW_ON_ERROR),'first_name'=>$data['firstName'],'last_name'=>$data['lastName'],'job_title'=>$data['jobTitle'],'phone_primary'=>$data['phonePrimary'],'phone_secondary'=>$phone,'department_id'=>$department,'session_timeout'=>$timeout,'must_change_password'=>1,'is_active'=>1,'security_version'=>1,'created_at'=>$now,'updated_at'=>$now]);
            $id=(int)$this->db->lastInsertId();
            $state=['userId'=>$id,'roles'=>$roles,'active'=>true,'mustChangePassword'=>true];
            $this->db->insert('permission_audit_log',['actor_id'=>$actor,'target'=>'user:'.$id,'action'=>'ACCOUNT_CREATE','before_state'=>'[]','after_state'=>json_encode($state,JSON_THROW_ON_ERROR),'created_at'=>$now]);
            return $state+['temporaryPassword'=>$secret];
        });
    }
    public function updateProfile(int $actor, int $id, array $data): array
    {
        return $this->transaction->run(function ($catalog,$users,$grants,$effects) use ($actor,$id,$data) {
            $rights = LockedPermissionResolver::effective($actor,$catalog,$users,$grants,$effects);
            AccountMutationPolicy::authorize('edit_profile',$rights);
            if (!isset($users[$id])) throw new PermissionAdministrationError(404,'Utilisateur inconnu.');
            if ($users[$id]['deleted_at'] !== null) throw new PermissionAdministrationError(409,'Compte supprimé.');
            // Identity and department changes are sensitive; require both administration rights.
            if (!in_array('permission.manage',$rights,true)) throw new PermissionAdministrationError(403,'Permission insuffisante.');
            $fields=['email'=>['email',180],'firstName'=>['first_name',100],'lastName'=>['last_name',100],'jobTitle'=>['job_title',180],'phonePrimary'=>['phone_primary',32],'phoneSecondary'=>['phone_secondary',32],'departmentId'=>['department_id',0],'sessionTimeout'=>['session_timeout',0]];
            if (!$data || array_diff_key($data,$fields)) throw new PermissionAdministrationError(400,'Champs invalides.');
            $row=$this->db->fetchAssociative('SELECT email,first_name,last_name,job_title,phone_primary,phone_secondary,department_id,session_timeout FROM app_user WHERE id=?',[$id]);
            $changes=[]; $before=[]; $after=[];
            foreach ($data as $key=>$value) {
                [$column,$max]=$fields[$key];
                if ($key==='departmentId') {
                    if ($value!==null && (!is_int($value)||$value<1||((int)$row['department_id']!==$value&&!$this->db->fetchOne('SELECT id FROM department WHERE id=? AND is_active=1 FOR UPDATE',[$value])))) throw new PermissionAdministrationError(422,'Service invalide.');
                } elseif ($key==='sessionTimeout') {
                    if (!is_int($value)||$value<5||$value>120) throw new PermissionAdministrationError(422,'Durée invalide.');
                } elseif (!($key==='phoneSecondary' && $value===null)) {
                    if (!is_string($value)||trim($value)===''||mb_strlen($value)>$max) throw new PermissionAdministrationError(422,'Champ invalide : '.$key);
                    $value=trim($value);
                }
                if ($key==='email') {
                    $value=mb_strtolower($value);
                    if (!filter_var($value,FILTER_VALIDATE_EMAIL)) throw new PermissionAdministrationError(422,'Email invalide.');
                    if ($this->db->fetchOne('SELECT id FROM app_user WHERE email=? AND id<>?',[$value,$id])) throw new PermissionAdministrationError(409,'Email déjà utilisé.');
                }
                $old=$row[$column];
                if ($old!==null && in_array($key,['departmentId','sessionTimeout'],true)) $old=(int)$old;
                if ($old!==$value) { $changes[$column]=$value; $before[$key]=$old; $after[$key]=$value; }
            }
            if (array_key_exists('department_id',$changes) && $this->db->fetchOne('SELECT id FROM department WHERE head_id=?',[$id])) throw new PermissionAdministrationError(409,'Retirez d’abord la responsabilité du département avant de modifier cette affectation.');
            if (!$changes) return ['userId'=>$id,'changed'=>false];
            if (isset($changes['email']) || array_key_exists('department_id',$changes)) {
                $version=(int)$users[$id]['security_version'];
                if ($version<1||$version>=2147483647) throw new PermissionUnavailable('Invalid security version.');
                $changes['security_version']=$version+1;
            }
            $changes['updated_at']=gmdate('Y-m-d H:i:s');
            $this->db->update('app_user',$changes,['id'=>$id]);
            $this->db->insert('permission_audit_log',['actor_id'=>$actor,'target'=>'user:'.$id,'action'=>'ACCOUNT_PROFILE_UPDATE','before_state'=>json_encode($before,JSON_THROW_ON_ERROR),'after_state'=>json_encode($after,JSON_THROW_ON_ERROR),'created_at'=>gmdate('Y-m-d H:i:s')]);
            return ['userId'=>$id,'changed'=>true];
        });
    }
    public function audit(int $actor): array
    {
        return $this->run($actor,function($rights){
            if (!in_array('permission.manage',$rights,true)) throw new PermissionAdministrationError(403,'Permission insuffisante.');
            return $this->db->fetchAllAssociative('SELECT id,actor_id AS actorId,target,action,before_state AS beforeState,after_state AS afterState,created_at AS createdAt FROM permission_audit_log ORDER BY id DESC LIMIT 100');
        });
    }
}
