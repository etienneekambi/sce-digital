<?php
declare(strict_types=1);
namespace App\Security\Permission;
use Doctrine\DBAL\Connection;
final class ReferentialAdministration {
 public function __construct(private Connection $db,private PermissionTransaction $transaction, private AccountAdministration $accounts) {}
 private function run(int $actor,callable $fn): mixed {
  return $this->transaction->run(function($catalog,$users,$grants,$effects)use($actor,$fn){
   if(!in_array('referential.manage',LockedPermissionResolver::effective($actor,$catalog,$users,$grants,$effects),true))throw new PermissionAdministrationError(403,'Permission insuffisante.');
   return $fn($users);
  });
 }
 private function table(string $kind): array { return match($kind){'departments'=>['department','head_id'],'projects'=>['project','manager_id'],default=>throw new PermissionAdministrationError(404,'Référentiel inconnu.')}; }
 public function list(int $actor,string $kind): array {
  [$table,$column]=$this->table($kind);
  return $this->run($actor,fn()=>['items'=>array_map(function($r)use($kind){$r['id']=(int)$r['id'];$r['active']=(bool)$r['active'];$r['responsibleId']=$r['responsibleId']===null?null:(int)$r['responsibleId'];$r['canDelete']=$this->canDelete($kind,$r['id'],$r['responsibleId']);return $r;},$this->db->fetchAllAssociative("SELECT id,code,name,description,is_active AS active,$column AS responsibleId FROM $table ORDER BY name,id")), 'members'=>$kind==='departments'?$this->db->fetchAllAssociative('SELECT id,first_name AS firstName,last_name AS lastName,department_id AS departmentId,is_active AS active FROM app_user WHERE deleted_at IS NULL ORDER BY last_name,first_name'):[], 'people'=>$this->db->fetchAllAssociative('SELECT id,first_name AS firstName,last_name AS lastName,department_id AS departmentId FROM app_user WHERE is_active=1 AND deleted_at IS NULL ORDER BY last_name,first_name')]);
 }
 private function canDelete(string $kind,int $id, ?int $responsible): bool {
  [$targetTable]=$this->table($kind);
  if ($responsible !== null || ($kind==='departments' && $this->db->fetchOne('SELECT id FROM app_user WHERE department_id=? LIMIT 1',[$id]))) return false;
  // Fail closed for future business tables referencing departments, including nullable foreign keys.
  $references=$this->db->fetchAllAssociative("SELECT TABLE_NAME AS table_name,COLUMN_NAME AS column_name FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME=?",[$targetTable]);
  foreach($references as $ref){
   $table=$this->db->quoteIdentifier($ref['table_name']);$column=$this->db->quoteIdentifier($ref['column_name']);
   if($this->db->fetchOne("SELECT 1 FROM $table WHERE $column=? LIMIT 1",[$id])) return false;
  }
  return true;
 }
 public function assign(int $actor,int $id,array $data): array {
  $userId=$data['userId']??null; $expected=$data['expectedDepartmentId']??null; $attach=$data['attach']??null;
  if(!is_int($userId)||$userId<1||!is_bool($attach)||($expected!==null&&(!is_int($expected)||$expected<1)))throw new PermissionAdministrationError(422,'Affectation invalide.');
  return $this->run($actor,function($users)use($actor,$id,$userId,$expected,$attach){
   $department=$this->db->fetchAssociative('SELECT id,is_active FROM department WHERE id=? FOR UPDATE',[$id]);
   if(!$department||!isset($users[$userId]))throw new PermissionAdministrationError(404,'Département ou utilisateur inconnu.');
   if($users[$userId]['deleted_at']!==null)throw new PermissionAdministrationError(409,'Compte supprimé.');
   $current=$this->db->fetchOne('SELECT department_id FROM app_user WHERE id=?',[$userId]);
   $current=$current===null?null:(int)$current;
   if($current!==$expected||(!$attach&&$current!==$id))throw new PermissionAdministrationError(409,'Affectation modifiée. Actualisez la liste.');
   if($attach&&!(bool)$department['is_active'])throw new PermissionAdministrationError(409,'Département inactif.');
   return $this->accounts->updateProfile($actor,$userId,['departmentId'=>$attach?$id:null]);
  });
 }
 public function delete(int $actor,string $kind,int $id): array {
  [$table,$column]=$this->table($kind);
  return $this->run($actor,function()use($actor,$id,$kind,$table,$column){
   $old=$this->db->fetchAssociative("SELECT code,name,description,is_active,$column FROM $table WHERE id=? FOR UPDATE",[$id]);
   if(!$old)throw new PermissionAdministrationError(404,'Référentiel inconnu.');
   if(!$this->canDelete($kind,$id,$old[$column]===null?null:(int)$old[$column]))throw new PermissionAdministrationError(409,'Ce référentiel est utilisé. Vous pouvez uniquement le désactiver.');
   $before=['code'=>$old['code'],'name'=>$old['name'],'description'=>$old['description'],'active'=>(bool)$old['is_active'],'responsibleId'=>null];
   $this->db->delete($table,['id'=>$id]);
   $this->db->insert('permission_audit_log',['actor_id'=>$actor,'target'=>$table.':'.$id,'action'=>strtoupper($table).'_DELETE','before_state'=>json_encode($before,JSON_THROW_ON_ERROR),'after_state'=>'{}','created_at'=>gmdate('Y-m-d H:i:s')]);
   return ['id'=>$id,'changed'=>true];
  });
 }
 public function save(int $actor,string $kind,?int $id,array $data): array {
  [$table,$column]=$this->table($kind);
  return $this->run($actor,function($users)use($actor,$table,$column,$id,$data){
   foreach(['code'=>40,'name'=>180] as $k=>$max)if(!is_string($data[$k]??null)||trim($data[$k])===''||mb_strlen(trim($data[$k]))>$max)throw new PermissionAdministrationError(422,'Champ invalide : '.$k);
   $code=mb_strtoupper(trim($data['code'])); if(mb_strlen($code)>40)throw new PermissionAdministrationError(422,'Code trop long.');
   $description=$data['description']??null; if($description!==null&&(!is_string($description)||mb_strlen($description)>4000))throw new PermissionAdministrationError(422,'Description invalide.');
   $responsible=$data['responsibleId']??null; $active=$data['active']??true;
   if(!is_bool($active))throw new PermissionAdministrationError(422,'État invalide.');
   if($responsible!==null&&(!is_int($responsible)||!isset($users[$responsible])||!(bool)$users[$responsible]['is_active']||$users[$responsible]['deleted_at']!==null))throw new PermissionAdministrationError(422,'Responsable indisponible.');
   $old=$id===null?null:$this->db->fetchAssociative("SELECT code,name,description,is_active,$column FROM $table WHERE id=? FOR UPDATE",[$id]);
   if($id!==null&&!$old)throw new PermissionAdministrationError(404,'Référentiel inconnu.');
   if($table==='department'&&$responsible!==null&&($id===null||(int)$this->db->fetchOne('SELECT COALESCE(department_id,0) FROM app_user WHERE id=?',[$responsible])!==$id||$this->db->fetchOne('SELECT id FROM department WHERE head_id=? AND id<>?',[$responsible,$id])))throw new PermissionAdministrationError(422,'Le responsable doit être rattaché à ce département et ne diriger aucun autre département.');
   if($this->db->fetchOne("SELECT id FROM $table WHERE code=? AND id<>?",[$code,$id??0]))throw new PermissionAdministrationError(409,'Code déjà utilisé.');
   $state=['code'=>$code,'name'=>trim($data['name']),'description'=>$description,'active'=>$active,'responsibleId'=>$responsible];
   $before=$old?['code'=>$old['code'],'name'=>$old['name'],'description'=>$old['description'],'active'=>(bool)$old['is_active'],'responsibleId'=>$old[$column]===null?null:(int)$old[$column]]:[];
   if($before===$state)return ['id'=>$id,'changed'=>false];
   $now=gmdate('Y-m-d H:i:s');$row=['code'=>$code,'name'=>$state['name'],'description'=>$description,'is_active'=>(int)$active,$column=>$responsible,'updated_at'=>$now];
   $action=strtoupper($table).($id===null?'_CREATE':'_UPDATE');
   if($id===null){$this->db->insert($table,$row+['created_at'=>$now]);$id=(int)$this->db->lastInsertId();}else{$this->db->update($table,$row,['id'=>$id]);}
   $this->db->insert('permission_audit_log',['actor_id'=>$actor,'target'=>$table.':'.$id,'action'=>$action,'before_state'=>json_encode($before,JSON_THROW_ON_ERROR),'after_state'=>json_encode($state,JSON_THROW_ON_ERROR),'created_at'=>$now]);
   return ['id'=>$id,'changed'=>true];
  });
 }
}
