<?php

/*
 * This file is part of the Austral Admin Bundle package.
 *
 * (c) Austral <support@austral.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Austral\AdminBundle\Tests\Unit\Command;

use Austral\AdminBundle\Command\AdminRolesCommand;
use Austral\AdminBundle\Module\ModuleRegistry;
use Austral\AdminBundle\Security\RoleTree;
use Austral\AdminBundle\Tests\Fixtures\Entity\Role;
use Austral\AdminBundle\Tests\Unit\ModuleDefinitions;
use Austral\SecurityBundle\Entity\Interfaces\RoleInterface;
use Austral\SecurityBundle\EntityManager\RoleEntityManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Austral Admin Roles Command Test.
 *
 * The roles of the modules missing in the database are created, unless two roles have the same name (unique column):
 * then nothing is written, with or without --dry-run.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[CoversClass(AdminRolesCommand::class)]
final class AdminRolesCommandTest extends TestCase
{
  /**
   * testNothingToCreateWhenAllTheRolesExist
   *
   * @return void
   */
  public function testNothingToCreateWhenAllTheRolesExist(): void
  {
    $roles = $this->roles([
      'ROLE_EMAIL' => 'Email - list',
      'ROLE_EMAIL_TEMPLATES' => 'Email / Templates - list',
      'ROLE_NEWSLETTER' => 'Newsletter - list',
      'ROLE_NEWSLETTER_TEMPLATES' => 'Newsletter / Templates - list',
    ]);
    $roles->expects(self::never())->method('create');
    $roles->expects(self::never())->method('update');
    $roles->expects(self::never())->method('flush');
    $tester = self::tester(self::registry(), $roles);

    self::assertSame(Command::SUCCESS, $tester->execute([]));
    self::assertStringContainsString('All the roles of the modules exist.', self::display($tester));
  }

  /**
   * testTheMissingRolesAreCreated
   *
   * @return void
   */
  public function testTheMissingRolesAreCreated(): void
  {
    $roles = $this->roles(['ROLE_EMAIL' => 'Email - list']);
    $created = [];
    $roles->expects(self::exactly(3))->method('create')->willReturnCallback(static fn (): Role => new Role());
    $roles->expects(self::exactly(3))->method('update')->willReturnCallback(static function (RoleInterface $role, bool $andFlush) use (&$created, $roles): RoleEntityManager {
      self::assertFalse($andFlush, 'One flush for all the roles.');
      $created[$role->getRole()] = $role->getName();

      return $roles;
    });
    $roles->expects(self::once())->method('flush');
    $tester = self::tester(self::registry(), $roles);

    self::assertSame(Command::SUCCESS, $tester->execute([]));
    self::assertSame([
      'ROLE_EMAIL_TEMPLATES' => 'Email / Templates - list',
      'ROLE_NEWSLETTER' => 'Newsletter - list',
      'ROLE_NEWSLETTER_TEMPLATES' => 'Newsletter / Templates - list',
    ], $created, 'Two modules "Templates" under two parents: two names. The role of the database with its own name is not a duplicate.');
    self::assertStringContainsString('3 roles created.', self::display($tester));
  }

  /**
   * duplicates
   *
   * @return iterable<string, array{array<string, mixed>, array<string, string>, string}>
   */
  public static function duplicates(): iterable
  {
    yield 'between two roles to create' => [[], [], '"Email - list": ROLE_EMAIL, ROLE_MAIL'];
    yield 'with a role of the database' => [[], ['ROLE_EMAIL_OLD' => 'Email - list'], '"Email - list": ROLE_EMAIL, ROLE_MAIL, ROLE_EMAIL_OLD (existing)'];
    yield 'between two roles to create (dry run)' => [['--dry-run' => true], [], '"Email - list": ROLE_EMAIL, ROLE_MAIL'];
  }

  /**
   * testNothingIsWrittenWhenTwoRolesHaveTheSameName
   *
   * @param array<string, mixed>  $input
   * @param array<string, string> $existing
   * @param string                $duplicate
   *
   * @return void
   */
  #[DataProvider('duplicates')]
  public function testNothingIsWrittenWhenTwoRolesHaveTheSameName(array $input, array $existing, string $duplicate): void
  {
    $roles = $this->roles($existing);
    $roles->expects(self::never())->method('create');
    $roles->expects(self::never())->method('update');
    $roles->expects(self::never())->method('flush');
    // Two roots named "Email"
    $tester = self::tester(new ModuleRegistry([
      'email' => ModuleDefinitions::raw('email', ['name' => 'Email', 'navigation' => ['enabled' => true, 'position' => 1]]),
      'mail' => ModuleDefinitions::raw('mail', ['name' => 'Email', 'navigation' => ['enabled' => true, 'position' => 2]]),
    ]), $roles);

    self::assertSame(Command::FAILURE, $tester->execute($input));
    $display = self::display($tester);
    self::assertStringContainsString('Several roles have the same name, no role was created:', $display);
    self::assertStringContainsString($duplicate, $display);
    self::assertStringContainsString('Rename one of the modules', $display);
  }

  /**
   * testADuplicateWithARoleOfTheDatabaseOnly
   *
   * @return void
   */
  public function testADuplicateWithARoleOfTheDatabaseOnly(): void
  {
    $roles = $this->roles(['ROLE_TEMPLATES' => 'Email / Templates - list']);
    $roles->expects(self::never())->method('create');
    $roles->expects(self::never())->method('update');
    $roles->expects(self::never())->method('flush');
    $tester = self::tester(self::registry(), $roles);

    self::assertSame(Command::FAILURE, $tester->execute([]));
    self::assertStringContainsString('"Email / Templates - list": ROLE_EMAIL_TEMPLATES, ROLE_TEMPLATES (existing)', self::display($tester));
  }

  /**
   * testTheDryRunWritesNothing
   *
   * @return void
   */
  public function testTheDryRunWritesNothing(): void
  {
    $roles = $this->roles(['ROLE_EMAIL' => 'Email - list']);
    $roles->expects(self::never())->method('create');
    $roles->expects(self::never())->method('update');
    $roles->expects(self::never())->method('flush');
    $tester = self::tester(self::registry(), $roles);

    self::assertSame(Command::SUCCESS, $tester->execute(['--dry-run' => true]));
    $display = self::display($tester);
    self::assertStringContainsString('3 roles to create (dry run).', $display);
    self::assertStringContainsString('ROLE_NEWSLETTER_TEMPLATES', $display);
    self::assertStringContainsString('Newsletter / Templates - list', $display);
    self::assertStringNotContainsString('Several roles have the same name', $display);
  }

  /**
   * testTheDeclaredRolesAreCreatedAndListed
   *
   * @return void
   */
  public function testTheDeclaredRolesAreCreatedAndListed(): void
  {
    $registry = new ModuleRegistry(['shop' => ModuleDefinitions::raw('shop', ['name' => 'Shop', 'roles' => ['ROLE_SHOP_VIP' => 'vip-access'], 'navigation' => ['enabled' => true, 'position' => 1]])]);
    $dryRun = self::tester($registry, $this->roles([]));

    self::assertSame(Command::SUCCESS, $dryRun->execute(['--dry-run' => true]));
    self::assertStringContainsString('ROLE_SHOP_VIP Shop - vip-access', self::display($dryRun));

    $roles = $this->roles(['ROLE_SHOP' => 'Shop - list']);
    $roles->expects(self::once())->method('create')->willReturn($role = new Role());
    $tester = self::tester($registry, $roles);

    self::assertSame(Command::SUCCESS, $tester->execute([]));
    self::assertSame(['ROLE_SHOP_VIP', 'Shop - vip-access'], [$role->getRole(), $role->getName()]);
  }

  /**
   * roles
   *
   * The entity manager of the roles, with the roles of the database.
   *
   * @param array<string, string> $existing Role => name
   *
   * @return RoleEntityManager&MockObject
   */
  private function roles(array $existing): RoleEntityManager&MockObject
  {
    $entities = [];
    foreach ($existing as $role => $name)
    {
      $entities[$role] = new Role()->setRole($role)->setName($name);
    }
    $roles = $this->createMock(RoleEntityManager::class);
    $roles->method('selectRoles')->willReturn($entities);

    return $roles;
  }

  /**
   * tester
   *
   * @param ModuleRegistry    $registry
   * @param RoleEntityManager $roles
   *
   * @return CommandTester
   */
  private static function tester(ModuleRegistry $registry, RoleEntityManager $roles): CommandTester
  {
    $command = new AdminRolesCommand(new RoleTree($registry), $roles);
    // The name is given by the tag console.command (services.yaml)
    $command->setName('austral:admin:roles');

    return new CommandTester($command);
  }

  /**
   * display
   *
   * The output on one line: the blocks of SymfonyStyle wrap the long lines.
   *
   * @param CommandTester $tester
   *
   * @return string
   */
  private static function display(CommandTester $tester): string
  {
    return (string) preg_replace('/\s+/', ' ', $tester->getDisplay());
  }

  /**
   * registry
   *
   * Email > Templates and Newsletter > Templates: two modules with the same name under two parents.
   *
   * @return ModuleRegistry
   */
  private static function registry(): ModuleRegistry
  {
    return new ModuleRegistry([
      'email' => ModuleDefinitions::raw('email', ['name' => 'Email', 'children' => ['email/templates'], 'navigation' => ['enabled' => true, 'position' => 1]]),
      'email/templates' => ModuleDefinitions::raw('email/templates', ['name' => 'Templates']),
      'newsletter' => ModuleDefinitions::raw('newsletter', ['name' => 'Newsletter', 'children' => ['newsletter/templates'], 'navigation' => ['enabled' => true, 'position' => 2]]),
      'newsletter/templates' => ModuleDefinitions::raw('newsletter/templates', ['name' => 'Templates']),
    ]);
  }
}
