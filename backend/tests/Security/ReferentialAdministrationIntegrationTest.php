<?php
declare(strict_types=1);
namespace App\Tests\Security;

use App\Entity\User;
use App\Kernel;
use App\Security\Permission\AccountAdministration;
use App\Security\Permission\AccountMutationService;
use App\Security\Permission\PermissionAdministrationError;
use App\Security\Permission\PermissionTransaction;
use App\Security\Permission\ReferentialAdministration;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Dotenv\Dotenv;

final class ReferentialAdministrationIntegrationTest extends TestCase
{
    private ?Kernel $kernel = null;
    private ?Connection $db = null;
    private bool $transaction = false;
    private ReferentialAdministration $service;
    private AccountMutationService $accounts;
    private int $admin;
    private int $employee;

    protected function setUp(): void
    {
        self::assertSame('sce_digital_recette_c7_test', RecipeDatabaseGuard::expectedDatabase());
        (new Dotenv())->bootEnv(dirname(__DIR__, 2).'/.env');
        $this->kernel = new Kernel('test', true);
        $this->kernel->boot();
        $container = $this->kernel->getContainer()->get('test.service_container');
        $em = $container->get('doctrine')->getManager();
        $this->db = $em->getConnection();
        self::assertSame('sce_digital_recette_c7_test', $this->db->fetchOne('SELECT DATABASE()'));
        foreach (RecipeBaseline::COUNTS + ['department'=>0,'project'=>0] as $table=>$count) {
            self::assertSame($count, (int)$this->db->fetchOne('SELECT COUNT(*) FROM '.$table), $table);
        }
        $this->db->beginTransaction();
        $this->transaction = true;
        $this->service = $container->get(ReferentialAdministration::class);
        $this->accounts = $container->get(AccountMutationService::class);
        foreach (['admin'=>'ROLE_ADMIN','employee'=>'ROLE_EMPLOYEE'] as $property=>$role) {
            $u = (new User())->setEmail(bin2hex(random_bytes(8)).'@example.invalid')
                ->setPassword(password_hash(bin2hex(random_bytes(16)), PASSWORD_BCRYPT, ['cost'=>4]))
                ->setFirstName('Test')->setLastName('Referential')->setJobTitle('Test')
                ->setPhonePrimary('000000000')->setRoles([$role])->setActive(true)->setMustChangePassword(false);
            $em->persist($u); $em->flush(); $this->$property = $u->getId();
        }
    }
    protected function tearDown(): void
    {
        try {
            if ($this->transaction && $this->db?->isTransactionActive()) $this->db->rollBack();
        } finally { $this->kernel?->shutdown(); }
    }
    private function data(string $code, ?int $responsible = null, bool $active = true): array
    { return ['code'=>$code,'name'=>$code,'responsibleId'=>$responsible,'active'=>$active]; }
    private function create(string $kind, string $code, ?int $responsible = null, bool $active = true): int
    { return $this->service->save($this->admin,$kind,null,$this->data($code,$responsible,$active))['id']; }
    private function reject(int $status, callable $operation): void
    {
        $before = $this->db->fetchAllAssociative('SELECT * FROM permission_audit_log ORDER BY id');
        try { $operation(); self::fail('Expected rejection'); }
        catch (PermissionAdministrationError $e) { self::assertSame($status,$e->status); }
        self::assertSame($before,$this->db->fetchAllAssociative('SELECT * FROM permission_audit_log ORDER BY id'));
    }
    private function assign(int $department, ?int $expected, bool $attach = true): void
    { $this->service->assign($this->admin,$department,['userId'=>$this->employee,'expectedDepartmentId'=>$expected,'attach'=>$attach]); }
    public function testUnauthorized(): void
    { $this->reject(403,fn()=> $this->service->list($this->employee,'departments')); }
    public function testDuplicateCodesAndDelete(): void
    {
        foreach (['departments','projects'] as $kind) {
            $id=$this->create($kind,'REF');
            $this->reject(409,fn()=> $this->create($kind,'ref'));
            self::assertTrue($this->service->list($this->admin,$kind)['items'][0]['canDelete']);
            self::assertTrue($this->service->delete($this->admin,$kind,$id)['changed']);
            self::assertSame([], $this->service->list($this->admin,$kind)['items']);
        }
    }
    public function testAssignmentTransferRemovalAndStaleState(): void
    {
        $a=$this->create('departments','A'); $b=$this->create('departments','B');
        $this->assign($a,null);
        $this->reject(409,fn()=> $this->service->delete($this->admin,'departments',$a));
        $this->reject(409,fn()=> $this->assign($b,null));
        $this->assign($b,$a);
        self::assertSame($b,(int)$this->db->fetchOne('SELECT department_id FROM app_user WHERE id=?',[$this->employee]));
        $this->assign($b,$b,false);
        self::assertNull($this->db->fetchOne('SELECT department_id FROM app_user WHERE id=?',[$this->employee]));
    }
    public function testInactiveDepartment(): void
    { $id=$this->create('departments','INACTIVE',null,false); $this->reject(409,fn()=> $this->assign($id,null)); }
    public function testHeadMembershipAndProtection(): void
    {
        $id=$this->create('departments','HEAD');
        $this->reject(422,fn()=> $this->service->save($this->admin,'departments',$id,$this->data('HEAD',$this->employee)));
        $this->assign($id,null);
        $this->service->save($this->admin,'departments',$id,$this->data('HEAD',$this->employee));
        $this->reject(409,fn()=> $this->assign($id,$id,false));
        $this->reject(409,fn()=> $this->accounts->setActive($this->admin,$this->employee,false));
        $this->reject(409,fn()=> $this->accounts->deleteAccount($this->admin,$this->employee));
    }
    public function testProjectManagerProtectionAndAudit(): void
    {
        $id=$this->create('projects','MANAGER',$this->employee);
        $this->reject(409,fn()=> $this->service->delete($this->admin,'projects',$id));
        $this->reject(409,fn()=> $this->accounts->setActive($this->admin,$this->employee,false));
        $this->reject(409,fn()=> $this->accounts->deleteAccount($this->admin,$this->employee));
        $this->service->save($this->admin,'projects',$id,$this->data('MANAGER'));
        self::assertTrue($this->accounts->setActive($this->admin,$this->employee,false)['changed']);
        $this->service->delete($this->admin,'projects',$id);
        self::assertSame(['PROJECT_CREATE','PROJECT_UPDATE','ACCOUNT_DEACTIVATE','PROJECT_DELETE'],$this->db->fetchFirstColumn('SELECT action FROM permission_audit_log ORDER BY id'));
    }
}
