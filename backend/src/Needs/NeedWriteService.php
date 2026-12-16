<?php
declare(strict_types=1);
namespace App\Needs;
use Doctrine\DBAL\Connection;
use App\Security\Permission\{PermissionTransaction,LockedPermissionResolver,PermissionAdministrationError};
final class NeedWriteService {
    public function __construct(private Connection $db,private PermissionTransaction $transaction,private NeedReferenceAllocator $allocator) {}
    private function fail(int $status,string $message): never { throw new PermissionAdministrationError($status,$message); }
    private function run(int $actor,callable $fn): mixed {
        return $this->transaction->run(function($catalog,$users,$grants,$effects) use($actor,$fn){
            if(!in_array('request.create',LockedPermissionResolver::effective($actor,$catalog,$users,$grants,$effects),true)) $this->fail(403,'Permission insuffisante.');
            return $fn();
        });
    }
    private function text(mixed $v,int $max): string {
        if(!is_string($v)||trim($v)===''||mb_strlen(trim($v))>$max) $this->fail(422,'Texte obligatoire ou trop long.'); return trim($v);
    }
    private function capital(string $v): string { return mb_strtoupper(mb_substr($v,0,1),'UTF-8').mb_substr($v,1); }
    private function id(mixed $v): int { if(!is_int($v)||$v<1||$v>2147483647) $this->fail(422,'Identifiant ou version invalide.'); return $v; }
    private function person(int $id): array {
        $u=$this->db->fetchAssociative('SELECT id,first_name,last_name,department_id,job_title FROM app_user WHERE id=? AND is_active=1 AND deleted_at IS NULL',[$id]);
        if(!$u) $this->fail(422,'Collaborateur indisponible.'); return $u;
    }
    private function name(array $u): string { return trim($u['first_name'].' '.$u['last_name']); }
    private function fields(int $actor,array $data): array {
        $u=$this->person($actor);
        $d=$this->db->fetchAssociative('SELECT id,code,name FROM department WHERE id=? AND is_active=1 FOR UPDATE',[$u['department_id']]);
        if(!$d) $this->fail(422,'Département actif requis.');
        $p=$this->db->fetchAssociative('SELECT id,code,name,manager_id FROM project WHERE id=? AND is_active=1 FOR UPDATE',[$this->id($data['projectId']??null)]);
        if(!$p) $this->fail(422,'Projet actif requis.');
        $manager=$p['manager_id']===null?null:$this->person((int)$p['manager_id']);
        $bid=$data['beneficiaryUserId']??null; $beneficiary=$bid===null?$this->capital($this->text($data['beneficiary']??null,200)):$this->name($this->person($this->id($bid)));
        $manual=$data['projectManagerName']??null;
        $managerName=$manager?$this->name($manager):($manual===null?null:$this->capital($this->text($manual,200)));
        return ['department_id'=>(int)$d['id'],'project_id'=>(int)$p['id'],'project_manager_id'=>$manager?(int)$manager['id']:null,'project_manager_name'=>$managerName,'beneficiary_user_id'=>$bid,'beneficiary'=>$beneficiary];
    }
    private const UNITS=['Pièce', 'Paire', 'Lot', 'Ensemble', 'Kit', 'Douzaine', 'Carton', 'Sac', 'Boîte', 'Paquet', 'Rouleau', 'Palette', 'Bidon', 'Fût', 'g', 'kg', 't', 'mm', 'cm', 'mL', 'L', 'm³'];
    private function items(mixed $items): array {
        if(!is_array($items)||!array_is_list($items)||count($items)>100) $this->fail(422,'Liste de lignes invalide (maximum 100).');
        $rows=[];
        foreach($items as $i=>$item){
            if(!$item instanceof \stdClass) $this->fail(422,'Ligne invalide.'); $v=get_object_vars($item);
            if(array_diff(array_keys($v),['designation','quantity','unit','unitPrice','id'])||!is_string($v['quantity']??null)||(($v['unitPrice']??null)!==null&&!is_string($v['unitPrice']))) $this->fail(422,'Champs de ligne invalides.');
            $price=$v['unitPrice']??null;
            if(!in_array($v['unit']??null,self::UNITS,true)) $this->fail(422,'Unité non autorisée.');
            try { $rows[]=['designation'=>$this->capital($this->text($v['designation']??null,500)),'quantity'=>NeedAmounts::quantity($v['quantity']),'unit'=>$this->text($v['unit']??null,40),'unit_price'=>$price===null?null:NeedAmounts::price($price),'total_amount'=>NeedAmounts::line($v['quantity'],$price),'position'=>$i+1]; }
            catch(\InvalidArgumentException|\OverflowException $e){$this->fail(422,$e->getMessage());}
        } return $rows;
    }
    private function totals(array $rows): array { try{return NeedAmounts::total(array_column($rows,'total_amount'));}catch(\InvalidArgumentException|\OverflowException $e){$this->fail(422,$e->getMessage());} }
    private function draft(int $actor,int $id,int $version): array {
        $r=$this->db->fetchAssociative('SELECT * FROM need_request WHERE id=? AND requester_id=? FOR UPDATE',[$id,$actor]);
        if(!$r) $this->fail(404,'Demande introuvable.');
        if($r['status']!=='draft'||(int)$r['version']!==$version) $this->fail(409,'Brouillon modifié ou déjà soumis.'); return $r;
    }
    private function audit(int $actor,int $id,string $action,array $before,array $after): void {
        $this->db->insert('permission_audit_log',['actor_id'=>$actor,'target'=>'need:'.$id,'action'=>$action,'before_state'=>json_encode($before,JSON_THROW_ON_ERROR),'after_state'=>json_encode($after,JSON_THROW_ON_ERROR),'created_at'=>gmdate('Y-m-d H:i:s')]);
    }
    private function replaceItems(int $id,array $rows): void {
        $this->db->delete('need_request_item',['request_id'=>$id]); foreach($rows as $row) $this->db->insert('need_request_item',['request_id'=>$id]+$row);
    }
    private function noAttachments(int $id): void { if($this->db->fetchOne('SELECT id FROM need_request_attachment WHERE request_id=? LIMIT 1',[$id])!==false) $this->fail(409,'Pièces jointes présentes : opération réservée au module de gestion des fichiers.'); }
    public function create(int $actor,array $data,array $files=[],?string $directory=null): array {
        $stored=[];
        try { return $this->run($actor,function() use($actor,$data,$files,$directory,&$stored){
            $fields=$this->fields($actor,$data); $rows=$this->items($data['items']??null); $now=gmdate('Y-m-d H:i:s');
            $this->db->insert('need_request',$fields+$this->totals($rows)+['requester_id'=>$actor,'status'=>'draft','created_at'=>$now,'updated_at'=>$now,'version'=>1]);
            $id=(int)$this->db->lastInsertId(); $this->replaceItems($id,$rows); $this->storeFiles($actor,$id,$files,$directory,$stored); $result=['id'=>$id,'version'=>1,'status'=>'draft']; $this->audit($actor,$id,'NEED_CREATE',[],$result); return $result;
        }); } catch(\Throwable $e){foreach($stored as $path){if(is_file($path))unlink($path);}throw $e;}
    }
    private function storeFiles(int $actor,int $id,array $files,?string $directory,array &$stored): void {
        if(!$files)return;
        $lines=$files['line']??[];$general=$files['general']??[];
        if(array_diff(array_keys($files),['line','general'])||!is_array($lines)||!is_array($general)||count($general)>10||count($lines)>100)$this->fail(422,'Liste de fichiers invalide.');
        $ids=$this->db->fetchFirstColumn('SELECT id FROM need_request_item WHERE request_id=? ORDER BY position',[$id]);
        $entries=[];foreach($lines as $index=>$file){if(!isset($ids[$index]))$this->fail(422,'Article invalide.');$entries[]=[$ids[$index],$file];}foreach($general as $file)$entries[]=[null,$file];
        if(!$directory||(!is_dir($directory)&&!mkdir($directory,0700,true)&&!is_dir($directory)))throw new \RuntimeException('Stockage indisponible.');
        $allowed=['pdf'=>['application/pdf'],'jpg'=>['image/jpeg'],'jpeg'=>['image/jpeg'],'png'=>['image/png'],'doc'=>['application/msword','application/x-ole-storage'],'xls'=>['application/vnd.ms-excel','application/x-ole-storage'],'docx'=>['application/vnd.openxmlformats-officedocument.wordprocessingml.document'],'xlsx'=>['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']];
         $existing=$this->db->fetchAssociative('SELECT COUNT(*) AS n, COALESCE(SUM(size_bytes),0) AS bytes, SUM(CASE WHEN item_id IS NULL THEN 1 ELSE 0 END) AS general_count FROM need_request_attachment WHERE request_id=?',[$id]);
        if((int)$existing['n']+count($entries)>20||(int)$existing['general_count']+count($general)>10)$this->fail(422,'Limite de fichiers dépassée.');
        $totalBytes=(int)$existing['bytes'];
        foreach($entries as [$item,$file]){
            if(!$file instanceof \Symfony\Component\HttpFoundation\File\UploadedFile||!$file->isValid()||$file->getSize()<1||$file->getSize()>10485760)$this->fail(422,'Fichier invalide ou supérieur à 10 Mo.');
            $name=$file->getClientOriginalName();$mime=$file->getMimeType();$ext=strtolower(pathinfo($name,PATHINFO_EXTENSION));
            if(mb_strlen($name)>255||!in_array($mime,$allowed[$ext]??[],true))$this->fail(422,'Format de fichier non autorisé.');
            $size=$file->getSize();$totalBytes+=$size;if($totalBytes>52428800)$this->fail(422,'Maximum 50 Mo par demande.');$key=bin2hex(random_bytes(32));$file->move($directory,$key);$stored[]=$directory.DIRECTORY_SEPARATOR.$key;
            $this->db->insert('need_request_attachment',['request_id'=>$id,'item_id'=>$item,'original_name'=>$name,'storage_key'=>$key,'mime_type'=>$mime,'size_bytes'=>$size,'uploaded_by_id'=>$actor,'created_at'=>gmdate('Y-m-d H:i:s')]);
        }
    }
    public function update(int $actor,int $id,array $data,array $files=[],?string $directory=null): array {
        $stored=[]; try { return $this->run($actor,function() use($actor,$id,$data,$files,$directory,&$stored){
            $v=$this->id($data['version']??null); $this->draft($actor,$id,$v);
            $fields=$this->fields($actor,$data); $rows=$this->items($data['items']??null);
            $this->db->update('need_request',$fields+$this->totals($rows)+['updated_at'=>gmdate('Y-m-d H:i:s'),'version'=>$v+1],['id'=>$id]); $existing=$this->db->fetchFirstColumn('SELECT id FROM need_request_item WHERE request_id=? FOR UPDATE',[$id]);
            $remaining=array_map('intval',$existing); $seen=[];
            foreach($rows as $index=>$row){
                $itemId=$data['items'][$index]->id??null;
                if($itemId===null){$this->db->insert('need_request_item',['request_id'=>$id]+$row);continue;}
                if(!is_int($itemId)||!in_array($itemId,$remaining,true)||isset($seen[$itemId]))$this->fail(422,'Identifiant de ligne invalide.');
                $seen[$itemId]=true; $this->db->update('need_request_item',$row,['id'=>$itemId,'request_id'=>$id]);
            }
            foreach($remaining as $itemId){if(isset($seen[$itemId]))continue;
                if($this->db->fetchOne('SELECT id FROM need_request_attachment WHERE request_id=? AND item_id=? LIMIT 1',[$id,$itemId])!==false)$this->fail(409,'Impossible de supprimer une ligne avec justificatif.');
                $this->db->delete('need_request_item',['id'=>$itemId,'request_id'=>$id]);
            }
            $this->storeFiles($actor,$id,$files,$directory,$stored);
            $result=['id'=>$id,'version'=>$v+1,'status'=>'draft']; $this->audit($actor,$id,'NEED_UPDATE',['version'=>$v],$result); return $result;
        }); } catch(\Throwable $e){foreach($stored as $path){if(is_file($path))unlink($path);}throw $e;}
    }
    public function delete(int $actor,int $id,int $version): void {
        $this->run($actor,function() use($actor,$id,$version){$this->draft($actor,$id,$this->id($version));$this->noAttachments($id);$this->replaceItems($id,[]);$this->db->delete('need_request',['id'=>$id]);$this->audit($actor,$id,'NEED_DELETE',['version'=>$version,'status'=>'draft'],[]);});
    }
    public function submit(int $actor,int $id,int $version): array {
        return $this->run($actor,function() use($actor,$id,$version){
            $r=$this->draft($actor,$id,$this->id($version));
            $fields=$this->fields($actor,['projectId'=>(int)$r['project_id'],'beneficiary'=>$r['beneficiary'],'beneficiaryUserId'=>$r['beneficiary_user_id']===null?null:(int)$r['beneficiary_user_id'],'projectManagerName'=>$r['project_manager_name']]);
            if($fields['project_manager_name']===null) $this->fail(422,'Responsable du projet requis.');
            $rows=$this->db->fetchAllAssociative('SELECT id,designation,quantity,unit,unit_price,total_amount,position FROM need_request_item WHERE request_id=? ORDER BY position,id FOR UPDATE',[$id]);
            if(!$rows) $this->fail(422,'Au moins une ligne est requise.');
            foreach($rows as &$row){$p=$row['unit_price']; if($p!==null&&!preg_match('/^[0-9]+\.00$/D',$p)) $this->fail(422,'Prix unitaire invalide.'); try{$row['total_amount']=NeedAmounts::line($row['quantity'],$p===null?null:substr($p,0,-3));}catch(\InvalidArgumentException|\OverflowException $e){$this->fail(422,$e->getMessage());} $this->db->update('need_request_item',['total_amount'=>$row['total_amount']],['id'=>$row['id']]);} unset($row);
            $totals=$this->totals($rows); $now=new \DateTimeImmutable('now',new \DateTimeZone('UTC'));
            try{$ref=$this->allocator->allocate($now);}catch(\OverflowException $e){$this->fail(409,'Séquence annuelle épuisée.');}
            $snapshot=['reference'=>$ref,'requester'=>$this->person($actor),'department'=>$this->db->fetchAssociative('SELECT id,code,name FROM department WHERE id=?',[$fields['department_id']]),'project'=>$this->db->fetchAssociative('SELECT id,code,name FROM project WHERE id=?',[$fields['project_id']]),'beneficiary'=>$fields['beneficiary'],'beneficiaryUserId'=>$fields['beneficiary_user_id'],'projectManagerName'=>$fields['project_manager_name'],'projectManagerId'=>$fields['project_manager_id'],'items'=>$rows,'currency'=>'XAF','totals'=>$totals,'submittedAt'=>$now->format(DATE_ATOM)];
            $this->db->update('need_request',$fields+$totals+['reference'=>$ref,'status'=>'submitted','snapshot'=>json_encode($snapshot,JSON_THROW_ON_ERROR),'submitted_at'=>$now->format('Y-m-d H:i:s'),'updated_at'=>$now->format('Y-m-d H:i:s'),'version'=>$version+1],['id'=>$id]);
            $result=['id'=>$id,'reference'=>$ref,'version'=>$version+1,'status'=>'submitted'];$this->audit($actor,$id,'NEED_SUBMIT',['version'=>$version,'status'=>'draft'],$result);return $result;
        });
    }
}
