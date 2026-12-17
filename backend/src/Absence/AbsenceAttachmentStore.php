<?php
declare(strict_types=1);
namespace App\Absence;
use App\Security\Permission\PermissionAdministrationError as Error;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class AbsenceAttachmentStore
{
    public const MAX = 10485760;
    private string $root;
    public function __construct(KernelInterface $kernel) { $this->root=$kernel->getProjectDir().'/var/private/absence/'.$kernel->getEnvironment(); }
    public static function validate(string $name,string $bytes): string
    {
        if (!preg_match('//u',$name) || strlen($name)>255 || trim($name)==='' || preg_match('~[\\x00-\\x1f\\x7f/\\\\\\\\]~',$name)) throw new Error(422,'Nom de fichier invalide.');
        if (strlen($bytes)<1 || strlen($bytes)>self::MAX) throw new Error(422,'Taille du justificatif invalide.');
        $mime=(new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        $ext=strtolower(pathinfo($name,PATHINFO_EXTENSION));
        $allowed=['pdf'=>'application/pdf','jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png'];
        if (($allowed[$ext]??null)!==$mime || !isset($allowed[$ext])) throw new Error(422,'Format du justificatif invalide.');
        if ($mime==='application/pdf') {
            if (!preg_match('/^%PDF-[12]\\.[0-9]/D',$bytes) || !preg_match('/%%EOF[\\x09\\x0a\\x0d\\x20]*$/D',$bytes)) throw new Error(422,'Structure PDF invalide.');
        } else {
            $info=@getimagesizefromstring($bytes);
            if (!$info || $info['mime']!==$mime || $info[0]<1 || $info[1]<1 || $info[0]*$info[1]>40000000) throw new Error(422,'Image invalide.');
            if ($mime==='image/png' && !str_ends_with($bytes,"\x00\x00\x00\x00IEND\xae\x42\x60\x82")) throw new Error(422,'PNG incomplet.');
            if ($mime==='image/jpeg' && !str_ends_with($bytes,"\xff\xd9")) throw new Error(422,'JPEG incomplet.');
        }
        return $mime;
    }
    public function prepare(UploadedFile $file): array
    {
        if (!$file->isValid() || $file->getSize()>self::MAX) throw new Error(422,'Téléversement invalide ou trop volumineux.');
        $bytes=@file_get_contents($file->getPathname(),false,null,0,self::MAX+1);
        if ($bytes===false) throw new Error(503,'Lecture du justificatif impossible.');
        $name=$file->getClientOriginalName(); $mime=self::validate($name,$bytes);
        return ['name'=>$name,'mime'=>$mime,'bytes'=>$bytes];
    }
    private function directory(): string
    {
        if (!is_dir($this->root) && !@mkdir($this->root,0700,true) && !is_dir($this->root)) throw new Error(503,'Stockage indisponible.');
        for ($p=$this->root; $p!==dirname($p); $p=dirname($p)) { if (is_link($p)) throw new Error(503,'Stockage indisponible.'); }
        $real=realpath($this->root);
        if ($real===false || is_link($this->root)) throw new Error(503,'Stockage indisponible.');
        return $real;
    }
    public function put(array $file): string
    {
        // Salt prevents deduplication and makes the key an integrity commitment to the complete blob.
        $blob=random_bytes(32).$file['bytes']; $key=hash('sha256',$blob);
        $path=$this->directory().'/'.$key; $handle=@fopen($path,'xb');
        if (!$handle) throw new Error(503,'Stockage indisponible.');
        try { if (fwrite($handle,$blob)!==strlen($blob) || !fflush($handle)) throw new Error(503,'Écriture incomplète.'); if (function_exists('fsync') && !fsync($handle)) throw new Error(503,'Synchronisation impossible.'); }
        catch (\Throwable $e) { fclose($handle); @unlink($path); throw $e; }
        fclose($handle); @chmod($path,0600); return $key;
    }
    public function read(string $key,int $size): string
    {
        if (!preg_match('/^[a-f0-9]{64}$/D',$key) || $size<1 || $size>self::MAX) throw new Error(503,'Justificatif indisponible.');
        $path=$this->directory().'/'.$key;
        if (is_link($path) || !is_file($path)) throw new Error(503,'Justificatif indisponible.');
        $blob=@file_get_contents($path,false,null,0,self::MAX+33);
        if ($blob===false || strlen($blob)!==$size+32 || !hash_equals($key,hash('sha256',$blob))) throw new Error(503,'Intégrité du justificatif compromise.');
        return substr($blob,32);
    }
    /** Compensate only after rollback, under the same database lock protocol as writers. */
    public function compensate(string $key, \Doctrine\DBAL\Connection $db, \App\Security\Permission\PermissionTransaction $tx): void
    {
        if ($db->isTransactionActive() || !preg_match('/^[a-f0-9]{64}$/D',$key)) return;
        try {
            $tx->run(function() use($key,$db) {
                if ($db->fetchOne('SELECT id FROM absence_request_attachment WHERE storage_key=? LIMIT 1 FOR UPDATE',[$key])!==false || $db->fetchOne('SELECT id FROM absence_request_decision WHERE attachment_key=? LIMIT 1 FOR UPDATE',[$key])!==false) return;
                $path=$this->directory().'/'.$key;
                if (!is_link($path) && is_file($path) && !@unlink($path)) throw new Error(503,'Nettoyage différé requis.');
            });
        } catch (\Throwable $e) {
            // An uncertain commit or unavailable database must never cause blind deletion.
            error_log('Absence attachment compensation deferred; run orphan reconciliation.');
        }
    }
    /** All production writers and reconciliation share the permission-catalog lock. */
    public function reconcile(\Doctrine\DBAL\Connection $db, \App\Security\Permission\PermissionTransaction $tx, bool $apply=false): array
    {
        if ($db->isTransactionActive()) throw new Error(503,'Réconciliation interdite dans une transaction externe.');
        return $tx->run(fn()=> $this->orphans(array_merge(
            $db->fetchFirstColumn('SELECT storage_key FROM absence_request_attachment FOR UPDATE'),
            $db->fetchFirstColumn('SELECT attachment_key FROM absence_request_decision WHERE attachment_key IS NOT NULL FOR UPDATE')
        ),$apply));
    }
    public function orphans(array $referenced,bool $apply): array
    {
        $found=[]; $dir=$this->directory(); $known=array_fill_keys($referenced,true);
        foreach (new \FilesystemIterator($dir,\FilesystemIterator::SKIP_DOTS) as $f) {
            $key=$f->getFilename();
            if (!preg_match('/^[a-f0-9]{64}$/D',$key) || $f->isLink() || !$f->isFile() || isset($known[$key]) || $f->getMTime()>time()-86400) continue;
            if ($apply && !@unlink($f->getPathname())) throw new Error(503,'Nettoyage incomplet.');
            $found[]=$key;
        }
        return $found;
    }
}
