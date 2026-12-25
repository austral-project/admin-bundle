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

namespace Austral\AdminBundle\Tests\Fixtures;

use Austral\AdminBundle\AustralAdminBundle;
use Austral\AdminBundle\Tests\Fixtures\Admin\FormStatusAdmin;
use Austral\AdminBundle\Tests\Fixtures\Admin\PageAdmin;
use Austral\AdminBundle\Tests\Fixtures\Admin\PostAdmin;
use Austral\AdminBundle\Tests\Fixtures\Admin\ReportAdmin;
use Austral\AdminBundle\Tests\Fixtures\Admin\SectionsFilterAdmin;
use Austral\AdminBundle\Tests\Fixtures\Admin\TreeAdmin;
use Austral\AdminBundle\Tests\Fixtures\Admin\TreeHandlesAdmin;
use Austral\AdminBundle\Tests\Fixtures\Admin\TreeTableAdmin;
use Austral\AdminBundle\Tests\Fixtures\Entity\Group;
use Austral\AdminBundle\Tests\Fixtures\Entity\Page;
use Austral\AdminBundle\Tests\Fixtures\Entity\Post;
use Austral\AdminBundle\Tests\Fixtures\Entity\Role;
use Austral\AdminBundle\Tests\Fixtures\Entity\User;
use Austral\AdminBundle\Tests\Fixtures\EntityManager\PostEntityManager;
use Austral\AdminBundle\Tests\Fixtures\Security\PageObjectRight;
use Austral\AdminBundle\Tests\Fixtures\Variant\AgendaVariantProvider;
use Austral\AdminBundle\Tests\Fixtures\Variant\CategoryVariantProvider;
use Austral\DesignBundle\AustralDesignBundle;
use Austral\EntityBundle\AustralEntityBundle;
use Austral\EntityBundle\EntityManager\EntityManager;
use Austral\EntityFileBundle\AustralEntityFileBundle;
use Austral\EntityTranslateBundle\AustralEntityTranslateBundle;
use Austral\FilterBundle\AustralFilterBundle;
use Austral\FormBundle\AustralFormBundle;
use Austral\FormBundle\Mapper\FormMapperFactory;
use Austral\HttpBundle\AustralHttpBundle;
use Austral\ListBundle\AustralListBundle;
use Austral\SecurityBundle\AustralSecurityBundle;
use Austral\SecurityBundle\Entity\Interfaces\GroupInterface;
use Austral\SecurityBundle\Entity\Interfaces\RoleInterface;
use Austral\SecurityBundle\Entity\Interfaces\UserInterface;
use Austral\ToolsBundle\AustralToolsBundle;
use Composer\InstalledVersions;
use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Psr\Log\LogLevel;
use Scheb\TwoFactorBundle\SchebTwoFactorBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\HttpKernel\Log\Logger;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\UX\TwigComponent\TwigComponentBundle;

/**
 * Application of the functional tests: the admin on SQLite, the modules "pages" (with restriction, toggle,
 * sort, export, extra action), "articles" (variants by category), "agenda" (variants in the menu), the container
 * "library" and "report" (attribute); the module "posts" of the translated entity Post (entity-translate-bundle) is added by the tests
 * that need it (TranslationTest), as the page module "statuses" (PageStatusTest) and the trees "tree", "branches"
 * and "treetable" (ListTreeTest), "sections" (ListFiltersTest), their entity managers and their Admins are always
 * registered, as the rule of the rights by object (PageObjectRight), used by the modules with "objectRights" only. With
 * "security.two_factor" in the configuration of austral_admin, SchebTwoFactorBundle and the firewall
 * of the two-factor authentication (as the security.yaml of security-bundle).
 */
final class AdminKernel extends Kernel
{
  use MicroKernelTrait;

  /**
   * @param array<string, mixed> $adminConfig     Merged into the configuration of austral_admin
   * @param array<string, mixed> $httpConfig      Configuration of austral_http
   * @param array<string, mixed> $twoFactorConfig Merged into austral_security.two_factor
   * @param bool                 $website         Another firewall with the same users (/website), without two-factor
   *                                              authentication, that remembers them
   */
  public function __construct(string $environment = 'test', bool $debug = false, private readonly array $adminConfig = [], private readonly array $httpConfig = [], private readonly array $twoFactorConfig = [], private readonly bool $website = false)
  {
    parent::__construct($environment, $debug);
  }

  public function registerBundles(): iterable
  {
    yield new FrameworkBundle();
    yield new SecurityBundle();
    if ($this->isTwoFactorEnabled())
    {
      yield new SchebTwoFactorBundle();
    }
    yield new TwigBundle();
    yield new TwigComponentBundle();
    yield new DoctrineBundle();
    yield new AustralToolsBundle();
    yield new AustralEntityBundle();
    yield new AustralHttpBundle();
    yield new AustralEntityFileBundle();
    yield new AustralEntityTranslateBundle();
    yield new AustralFormBundle();
    yield new AustralListBundle();
    yield new AustralFilterBundle();
    yield new AustralSecurityBundle();
    yield new AustralDesignBundle();
    yield new AustralAdminBundle();
  }

  public function getProjectDir(): string
  {
    return \dirname(__DIR__, 2);
  }

  public function getCacheDir(): string
  {
    return sys_get_temp_dir().'/austral-admin-tests/'.md5(serialize([$this->adminConfig, $this->httpConfig, $this->twoFactorConfig, $this->website])).'/cache';
  }

  public function getLogDir(): string
  {
    return sys_get_temp_dir().'/austral-admin-tests/logs';
  }

  public function getDatabasePath(): string
  {
    return \dirname($this->getCacheDir()).'/test.sqlite';
  }

  /**
   * isTwoFactorEnabled
   *
   * @return bool
   */
  private function isTwoFactorEnabled(): bool
  {
    return true === ($this->adminConfig['security']['two_factor'] ?? false);
  }

  protected function configureContainer(ContainerBuilder $container, LoaderInterface $loader): void
  {
    $loader->load(function (ContainerBuilder $container): void {
      $container->loadFromExtension('framework', [
        'secret' => 'test',
        'test' => true,
        'http_method_override' => false,
        'handle_all_throwables' => true,
        'php_errors' => ['log' => true],
        'session' => ['storage_factory_id' => 'session.storage.factory.mock_file'],
        'csrf_protection' => true,
        'form' => true,
        'validation' => ['email_validation_mode' => 'html5'],
        'translator' => ['default_path' => '%kernel.project_dir%/translations', 'fallbacks' => ['en']],
        'default_locale' => 'en',
        'property_access' => true,
        'router' => ['utf8' => true],
      ]);
      $container->loadFromExtension('twig', ['strict_variables' => true]);
      $container->loadFromExtension('twig_component', ['anonymous_template_directory' => 'components/']);
      $container->loadFromExtension('austral_http', $this->httpConfig);
      $container->loadFromExtension('doctrine', [
        'dbal' => ['driver' => 'pdo_sqlite', 'path' => $this->getDatabasePath()],
        'orm' => self::nativeLazyObjects() + [
          'mappings' => ['Test' => ['type' => 'attribute', 'dir' => __DIR__.'/Entity', 'prefix' => 'Austral\AdminBundle\Tests\Fixtures\Entity', 'is_bundle' => false]],
          'resolve_target_entities' => [UserInterface::class => User::class, RoleInterface::class => Role::class, GroupInterface::class => Group::class],
        ],
      ]);
      $container->loadFromExtension('austral_security', [
        'entities' => ['user' => User::class, 'role' => Role::class, 'group' => Group::class],
        'two_factor' => $this->twoFactorConfig + ['encryption_key' => base64_encode(str_repeat('k', 32))],
      ]);
      $container->loadFromExtension('security', [
        'role_hierarchy' => ['ROLE_ROOT' => ['ROLE_ADMIN_ACCESS', 'ROLE_USER_ACCESS']],
        'password_hashers' => [UserInterface::class => 'plaintext'],
        'providers' => ['austral_security_user' => ['id' => 'austral.security.user_provider']],
        'firewalls' => [
          'austral_admin' => [
            'pattern' => '^%austral_admin.path%',
            // "" (every host) without austral_admin.host
            'host' => '%austral_admin.host%',
            'lazy' => true,
            'provider' => 'austral_security_user',
            'user_checker' => 'austral.security.user_checker',
            'form_login' => [
              'login_path' => 'austral_admin_security_login',
              'check_path' => 'austral_admin_security_login',
              'default_target_path' => 'austral_admin_index',
              'enable_csrf' => true,
            ],
            'login_link' => [
              'check_route' => 'austral_admin_security_login_link_check',
              'signature_properties' => ['id', 'email'],
              'lifetime' => 600,
              'check_post_only' => true,
              'login_path' => 'austral_admin_security_login',
              'default_target_path' => 'austral_admin_index',
            ],
            'logout' => ['path' => 'austral_admin_security_logout', 'target' => 'austral_admin_security_login'],
          ] + ($this->isTwoFactorEnabled() ? [
            'two_factor' => [
              'auth_form_path' => 'austral_admin_security_two_factor',
              'check_path' => 'austral_admin_security_two_factor_check',
              'default_target_path' => 'austral_admin_index',
              'enable_csrf' => true,
            ],
            'remember_me' => ['secret' => 'test', 'signature_properties' => ['password', 'isActive', 'trustedTokenVersion']],
          ] : []),
        ] + ($this->website ? ['website' => [
          'pattern' => '^/website',
          'provider' => 'austral_security_user',
          'form_login' => ['login_path' => '/website/login', 'check_path' => '/website/login'],
          'remember_me' => ['secret' => 'test', 'signature_properties' => ['password', 'isActive', 'trustedTokenVersion'], 'always_remember_me' => true],
        ]] : []),
        'access_control' => [
          ...$this->isTwoFactorEnabled() ? [['path' => '^%austral_admin.path%/login/2fa', 'host' => '%austral_admin.host%', 'roles' => 'IS_AUTHENTICATED_2FA_IN_PROGRESS']] : [],
          ['path' => '^%austral_admin.path%/(login|logout|password)', 'host' => '%austral_admin.host%', 'roles' => 'PUBLIC_ACCESS'],
          ['path' => '^%austral_admin.path%', 'host' => '%austral_admin.host%', 'roles' => 'ROLE_ADMIN_ACCESS'],
        ],
      ]);
      $container->loadFromExtension('austral_admin', array_replace_recursive([
        'build' => __DIR__.'/build/entrypoints.json',
        'security' => ['password_reset' => true, 'login_link' => true],
        'languages' => ['content' => []],
        'modules' => [
          'pages' => [
            'name' => 'Pages',
            'class' => PageAdmin::class,
            'entity_manager' => 'test.entity_manager.page',
            'sortable' => true,
            'truncate' => true,
            'downloadFormats' => ['csv', 'json', 'xlsx'],
            'extendActions' => ['publish' => 'publish'],
            'navigation' => ['position' => 10],
          ],
          'library' => [
            'name' => 'Library',
            'navigation' => ['position' => 25],
            'children' => [
              'books' => ['class' => PageAdmin::class, 'entity_manager' => 'test.entity_manager.page', 'navigation' => ['position' => 2]],
              'authors' => ['class' => PageAdmin::class, 'entity_manager' => 'test.entity_manager.page', 'navigation' => ['position' => 1]],
            ],
          ],
          'articles' => [
            'name' => 'Articles',
            'class' => PageAdmin::class,
            'entity_manager' => 'test.entity_manager.page',
            'disabledActions' => ['duplicate', 'change'],
            'navigation' => ['position' => 20],
            'tile' => ['position' => -1],
          ],
          'agenda' => [
            'name' => 'Agenda',
            'class' => PageAdmin::class,
            'entity_manager' => 'test.entity_manager.page',
            'navigation' => ['position' => 22],
            'tile' => ['enabled' => false],
          ],
        ],
      ], $this->adminConfig));

      // The critical errors only (a 500, not the expected 403 / 404) on the output of the tests: the exception
      // behind a 500 is shown with the failure
      $container->register('logger', Logger::class)->setArguments([LogLevel::CRITICAL, 'php://stderr']);
      $container->register('test.entity_manager.page', EntityManager::class)
        ->setArguments([new Reference('doctrine.orm.entity_manager'), new Reference('event_dispatcher'), Page::class])
        ->setPublic(true);
      $container->register(PageAdmin::class, PageAdmin::class)->addTag('austral.admin')->setPublic(true);
      $container->register(TreeAdmin::class, TreeAdmin::class)->addTag('austral.admin')->setPublic(true);
      $container->register(SectionsFilterAdmin::class, SectionsFilterAdmin::class)->addTag('austral.admin')->setPublic(true);
      $container->register(TreeHandlesAdmin::class, TreeHandlesAdmin::class)->addTag('austral.admin')->setPublic(true);
      $container->register(TreeTableAdmin::class, TreeTableAdmin::class)->addTag('austral.admin')->setPublic(true);
      $container->register('test.entity_manager.post', EntityManager::class)
        ->setArguments([new Reference('doctrine.orm.entity_manager'), new Reference('event_dispatcher'), Post::class])
        ->setPublic(true);
      $container->register('test.entity_manager.post_translated', PostEntityManager::class)
        ->setArguments([new Reference('doctrine.orm.entity_manager'), new Reference('event_dispatcher'), new Reference('request_stack')])
        ->setPublic(true);
      $container->register(PostAdmin::class, PostAdmin::class)->addTag('austral.admin')->setPublic(true);
      $container->register(ReportAdmin::class, ReportAdmin::class)->setAutoconfigured(true);
      $container->register(FormStatusAdmin::class, FormStatusAdmin::class)->addTag('austral.admin')->setPublic(true)
        ->setArguments([new Reference(FormMapperFactory::class), new Reference('form.factory')]);
      $container->register(MailCollector::class, MailCollector::class)->setPublic(true)
        ->addTag('kernel.event_listener', ['event' => 'austral.security.password_reset.requested', 'method' => 'onPasswordReset'])
        ->addTag('kernel.event_listener', ['event' => 'austral.security.login_link.requested', 'method' => 'onLoginLink'])
        ->addTag('kernel.event_listener', ['event' => 'austral.security.two_factor.email_code_requested', 'method' => 'onTwoFactorEmailCode']);
      $container->register(DashboardListener::class, DashboardListener::class)
        ->addTag('kernel.event_listener', ['event' => 'austral.admin.dashboard', 'method' => 'dashboard']);
      $container->register(CategoryVariantProvider::class, CategoryVariantProvider::class)->addTag('austral.admin.module_variants');
      $container->register(AgendaVariantProvider::class, AgendaVariantProvider::class)->addTag('austral.admin.module_variants');
      $container->register(PageObjectRight::class, PageObjectRight::class)->addTag('austral.admin.object_right');
    });
  }

  /**
   * Native lazy objects: an option of DoctrineBundle 2.x, always on (option deprecated) from 3.1.
   *
   * @return array<string, bool>
   */
  private static function nativeLazyObjects(): array
  {
    $version = InstalledVersions::getVersion('doctrine/doctrine-bundle') ?? '0';

    return version_compare($version, '3.1', '>=') ? [] : ['enable_native_lazy_objects' => true];
  }

  protected function configureRoutes(RoutingConfigurator $routes): void
  {
    $routes->import('.', 'austral_admin');
    if ($this->website)
    {
      $routes->add('website_login', '/website/login')->methods(['POST']);
    }
  }
}
