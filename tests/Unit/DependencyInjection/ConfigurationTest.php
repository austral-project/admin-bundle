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

namespace Austral\AdminBundle\Tests\Unit\DependencyInjection;

use Austral\AdminBundle\DependencyInjection\Configuration;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;

final class ConfigurationTest extends TestCase
{
  /**
   * @param list<array<string, mixed>> $configs
   *
   * @return array<string, mixed>
   */
  private static function process(array $configs): array
  {
    return new Processor()->processConfiguration(new Configuration(), $configs);
  }

  public function testDefaults(): void
  {
    $config = self::process([]);

    self::assertSame('/austral-admin', $config['path']);
    self::assertSame('%kernel.project_dir%/public/build/entrypoints.json', $config['build']);
    self::assertSame(['en', 'fr'], $config['languages']['interface']);
    self::assertSame([], $config['languages']['content']);
    self::assertSame(30, $config['list']['per_page']);
    self::assertNull($config['mail']['from']);
    self::assertFalse($config['security']['password_reset']);
    self::assertFalse($config['security']['login_link']);
    self::assertFalse($config['security']['two_factor']);
    self::assertSame('/bundles/australdesign/images/austral.jpg', $config['security']['background']);
    self::assertSame('/', $config['security']['website_url']);
    self::assertSame(['label' => 'Powered by', 'link_entitled' => 'Austral', 'link_url' => 'https://austral.dev'], $config['security']['credits']);
    self::assertFalse($config['batch_actions']);
    self::assertFalse($config['object_rights']);
    self::assertSame([], $config['modules']);
  }

  public function testTheApplicationChangesTheModulesOfABundle(): void
  {
    $bundle = ['modules' => ['security' => ['name' => 'Security', 'children' => [
      'users' => ['class' => 'UserAdmin', 'entity_manager' => 'em', 'downloadFormats' => ['csv', 'json'], 'disabledActions' => ['duplicate']],
      'groups' => ['class' => 'GroupAdmin', 'entity_manager' => 'em'],
    ]]]];
    $application = ['modules' => ['security' => ['children' => [
      'users' => ['downloadFormats' => ['csv']],
      'groups' => ['enabled' => false],
    ]]]];

    $users = self::process([$bundle, $application])['modules']['security']['children']['users'];
    $groups = self::process([$bundle, $application])['modules']['security']['children']['groups'];

    self::assertSame('UserAdmin', $users['class'], 'Deep merge: the keys of the bundle stay.');
    self::assertSame(['csv'], $users['downloadFormats'], 'A list is replaced, not merged.');
    self::assertSame(['duplicate'], $users['disabledActions']);
    self::assertFalse($groups['enabled']);
  }

  public function testAProjectGivesItsOwnBuild(): void
  {
    self::assertSame('/var/www/project/public/admin/entrypoints.json', self::process([['build' => '/var/www/project/public/admin/entrypoints.json']])['build']);
  }

  public function testAnEmptyBuildIsRefused(): void
  {
    $this->expectException(InvalidConfigurationException::class);
    $this->expectExceptionMessage('The build must be the path of an entrypoints.json file');
    self::process([['build' => ' ']]);
  }

  public function testTheLoginPagesHideTheImageAndTheLinks(): void
  {
    $security = self::process([['security' => ['background' => null, 'website_url' => null, 'credits' => ['label' => null]]]])['security'];

    self::assertNull($security['background']);
    self::assertNull($security['website_url']);
    self::assertNull($security['credits']['label'], 'The credits line is hidden when its label is null.');
  }

  public function testTheLoginPagesHaveTheirCredits(): void
  {
    $security = self::process([['security' => ['background' => 'https://cdn.example.com/login.jpg', 'credits' => ['label' => 'Made with Austral', 'link_entitled' => 'https://austral.dev', 'link_url' => 'https://austral.dev']]]])['security'];

    self::assertSame('https://cdn.example.com/login.jpg', $security['background']);
    self::assertSame(['label' => 'Made with Austral', 'link_entitled' => 'https://austral.dev', 'link_url' => 'https://austral.dev'], $security['credits']);
  }

  public function testAnEmptyBackgroundIsRefused(): void
  {
    $this->expectException(InvalidConfigurationException::class);
    $this->expectExceptionMessage('The background must be a path or a URL');
    self::process([['security' => ['background' => ' ']]]);
  }

  public function testAnEmptyWebsiteUrlIsRefused(): void
  {
    $this->expectException(InvalidConfigurationException::class);
    $this->expectExceptionMessage('The website URL must be a URL');
    self::process([['security' => ['website_url' => '']]]);
  }

  public function testTheKeysOfThe31AreRefused(): void
  {
    $this->expectException(InvalidConfigurationException::class);
    self::process([['modules' => ['pages' => ['data_hydrate_class' => 'X']]]]);
  }

  /**
   * testTheShortAndTheLongFormOfTheExtraActions
   *
   * @return void
   */
  public function testTheShortAndTheLongFormOfTheExtraActions(): void
  {
    $actions = self::process([['modules' => ['pages' => ['extendActions' => [
      'publish' => 'publish',
      'preview' => ['method' => 'preview', 'picto' => 'austral-picto/eye', 'target' => '_blank', 'is_internal' => false],
      'send-email' => ['method' => 'sendEmail', 'picto' => 'austral-picto/send'],
      'resend' => ['method' => 'resend', 'post' => true, 'confirm' => 'confirm.resend'],
      'touch' => ['method' => 'touch', 'post' => true],
    ]]]]])['modules']['pages']['extendActions'];

    self::assertSame(['method' => 'publish', 'picto' => null, 'target' => null, 'is_internal' => true, 'post' => false, 'confirm' => null], $actions['publish'], 'The short form "name: method".');
    self::assertSame(['method' => 'preview', 'picto' => 'austral-picto/eye', 'target' => '_blank', 'is_internal' => false, 'post' => false, 'confirm' => null], $actions['preview']);
    self::assertSame(['method' => 'sendEmail', 'picto' => 'austral-picto/send', 'target' => null, 'is_internal' => true, 'post' => false, 'confirm' => null], $actions['send-email'], 'The defaults of the long form.');
    // The keys given first, then the defaults: the order is not compared
    self::assertEquals(['method' => 'resend', 'picto' => null, 'target' => null, 'is_internal' => true, 'post' => true, 'confirm' => 'confirm.resend'], $actions['resend'], 'A POST action with its confirmation.');
    self::assertEquals(['method' => 'touch', 'picto' => null, 'target' => null, 'is_internal' => true, 'post' => true, 'confirm' => null], $actions['touch'], 'A POST action without confirmation.');
  }

  /**
   * testTheTargetsOfAnExtraAction
   *
   * @return void
   */
  public function testTheTargetsOfAnExtraAction(): void
  {
    foreach ([null, '_self', '_blank', '_parent', '_top'] as $target)
    {
      $actions = self::process([['modules' => ['pages' => ['extendActions' => ['preview' => ['method' => 'preview', 'target' => $target]]]]]])['modules']['pages']['extendActions'];
      self::assertSame($target, $actions['preview']['target']);
    }
  }

  /**
   * testAPostActionHasNoTarget
   *
   * @return void
   */
  public function testAPostActionHasNoTarget(): void
  {
    $this->expectException(InvalidConfigurationException::class);
    $this->expectExceptionMessage('An action sent in POST is the button of a form, not a link');
    self::process([['modules' => ['pages' => ['extendActions' => ['resend' => ['method' => 'resend', 'post' => true, 'target' => '_blank']]]]]]);
  }

  /**
   * testAConfirmationNeedsPost
   *
   * @return void
   */
  public function testAConfirmationNeedsPost(): void
  {
    $this->expectException(InvalidConfigurationException::class);
    $this->expectExceptionMessage('needs "post: true"');
    self::process([['modules' => ['pages' => ['extendActions' => ['resend' => ['method' => 'resend', 'confirm' => 'confirm.resend']]]]]]);
  }

  /**
   * testTheActionsOfAPageModuleAreMethodNames
   *
   * @return void
   */
  public function testTheActionsOfAPageModuleAreMethodNames(): void
  {
    $this->expectException(InvalidConfigurationException::class);
    self::process([['modules' => ['tools' => ['actions' => ['index' => ['method' => 'index', 'picto' => 'austral-picto/eye']]]]]]);
  }

  /**
   * testTheRolesOfAModule
   *
   * @return void
   */
  public function testTheRolesOfAModule(): void
  {
    $bundle = ['modules' => ['shop' => ['roles' => ['ROLE_SHOP_PRICES' => 'prices', 'ROLE_SHOP_STOCK' => 'stock']]]];
    $application = ['modules' => ['shop' => ['roles' => ['ROLE_SHOP_STOCK' => false, 'ROLE_SHOP_VIP' => 'vip-access']]]];

    self::assertSame(['ROLE_SHOP_PRICES' => 'prices', 'ROLE_SHOP_STOCK' => false, 'ROLE_SHOP_VIP' => 'vip-access'], self::process([$bundle, $application])['modules']['shop']['roles'], 'The application adds a role and removes the one of a bundle.');
    self::assertSame([], self::process([['modules' => ['shop' => []]]])['modules']['shop']['roles']);
  }

  /**
   * invalidRoles
   *
   * @return iterable<string, array{array<string, mixed>, string}>
   */
  public static function invalidRoles(): iterable
  {
    yield 'without ROLE_' => [['SHOP_PRICES' => 'prices'], 'must be "ROLE_"'];
    yield 'lowercase' => [['ROLE_shop' => 'prices'], 'must be "ROLE_"'];
    yield 'an attribute of Symfony' => [['IS_AUTHENTICATED_FULLY' => 'prices'], 'must be "ROLE_"'];
    foreach (['ROLE_ROOT', 'ROLE_ADMIN_ACCESS', 'ROLE_USER_ACCESS'] as $role)
    {
      yield "role of a type of user {$role}" => [[$role => 'prices'], 'not the role of a type of user'];
    }
    yield 'an empty name' => [['ROLE_SHOP' => ''], 'The name of a role'];
    yield 'a sentence' => [['ROLE_SHOP' => 'Change the prices'], 'The name of a role'];
    yield 'true' => [['ROLE_SHOP' => true], 'The name of a role'];
  }

  /**
   * testAnInvalidRoleIsRefused
   *
   * @param array<string, mixed> $roles
   * @param string               $message
   *
   * @return void
   */
  #[DataProvider('invalidRoles')]
  public function testAnInvalidRoleIsRefused(array $roles, string $message): void
  {
    $this->expectException(InvalidConfigurationException::class);
    $this->expectExceptionMessage($message);
    self::process([['modules' => ['shop' => ['roles' => $roles]]]]);
  }

  /**
   * invalidExtendActions
   *
   * @return iterable<string, array{mixed}>
   */
  public static function invalidExtendActions(): iterable
  {
    yield 'a number' => [12];
    yield 'is_internal not a boolean' => [['method' => 'preview', 'is_internal' => 'no']];
    yield 'a list as picto' => [['method' => 'preview', 'picto' => ['eye']]];
    yield 'an unknown key' => [['method' => 'preview', 'color' => 'primary']];
    yield 'an unknown target' => [['method' => 'preview', 'target' => 'austral']];
    yield 'post not a boolean' => [['method' => 'preview', 'post' => 'yes']];
    yield 'an empty confirmation' => [['method' => 'preview', 'post' => true, 'confirm' => ' ']];
    yield 'a list as confirmation' => [['method' => 'preview', 'post' => true, 'confirm' => ['confirm.preview']]];
    yield 'post with a target' => [['method' => 'preview', 'post' => true, 'target' => '_self']];
    yield 'a confirmation without post' => [['method' => 'preview', 'confirm' => 'confirm.preview']];
  }

  /**
   * testAnInvalidExtraActionIsRefused
   *
   * @param mixed $action
   *
   * @return void
   */
  #[DataProvider('invalidExtendActions')]
  public function testAnInvalidExtraActionIsRefused(mixed $action): void
  {
    $this->expectException(InvalidConfigurationException::class);
    self::process([['modules' => ['pages' => ['extendActions' => ['preview' => $action]]]]]);
  }

  /**
   * testTheOptionsOfTheObjectsOfAModule
   *
   * @return void
   */
  public function testTheOptionsOfTheObjectsOfAModule(): void
  {
    $modules = self::process([
      ['modules' => ['pages' => ['batchActions' => true, 'objectRights' => true], 'news' => []]],
      ['modules' => ['pages' => ['objectRights' => null]]],
    ])['modules'];

    self::assertTrue($modules['pages']['batchActions']);
    self::assertNull($modules['pages']['objectRights'], 'The application gives the default value back.');
    self::assertNull($modules['news']['batchActions']);
    self::assertNull($modules['news']['objectRights']);
    self::assertFalse($modules['news']['objectRightsSharing']);
  }

  /**
   * testTheConfirmationsOfTheBatchActions
   *
   * @return void
   */
  public function testTheConfirmationsOfTheBatchActions(): void
  {
    $modules = self::process([
      ['modules' => ['pages' => ['batchConfirm' => ['change.is-published' => true, 'change.status' => ['draft', 'online']]], 'news' => []]],
      ['modules' => ['pages' => ['batchConfirm' => ['change.status' => ['draft']]]]],
    ])['modules'];

    self::assertSame(['change.is-published' => true, 'change.status' => ['draft']], $modules['pages']['batchConfirm'], 'The values of the application replace the others, action by action.');
    self::assertSame([], $modules['news']['batchConfirm']);
  }

  /**
   * @return iterable<string, array{array<string, mixed>}>
   */
  public static function invalidOptionsOfTheObjects(): iterable
  {
    yield 'default of the batch actions' => [['batch_actions' => 'yes']];
    yield 'default of the rights by object' => [['object_rights' => 1]];
    yield 'batch actions of a module' => [['modules' => ['pages' => ['batchActions' => 'yes']]]];
    yield 'confirmation of the deletion' => [['modules' => ['pages' => ['batchConfirm' => ['delete' => false]]]]];
    yield 'confirmation that is a text' => [['modules' => ['pages' => ['batchConfirm' => ['change.status' => 'archived']]]]];
    yield 'confirmation that is null' => [['modules' => ['pages' => ['batchConfirm' => ['change.status' => null]]]]];
    yield 'confirmation with keys' => [['modules' => ['pages' => ['batchConfirm' => ['change.status' => ['archived' => true]]]]]];
    yield 'confirmation of a value that is a list' => [['modules' => ['pages' => ['batchConfirm' => ['change.status' => [['archived']]]]]]];
    yield 'rights by object of a module' => [['modules' => ['pages' => ['objectRights' => 1]]]];
  }

  /**
   * testTheOptionsOfTheObjectsAreBooleans
   *
   * @param array<string, mixed> $config
   *
   * @return void
   */
  #[DataProvider('invalidOptionsOfTheObjects')]
  public function testTheOptionsOfTheObjectsAreBooleans(array $config): void
  {
    $this->expectException(InvalidConfigurationException::class);
    self::process([$config]);
  }
}
