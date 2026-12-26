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

namespace Austral\AdminBundle\DependencyInjection;

use Austral\AdminBundle\Admin\Admin;
use Austral\AdminBundle\Controller\SecurityController;
use Austral\AdminBundle\DependencyInjection\Compiler\LoginLinkPass;
use Austral\AdminBundle\DependencyInjection\Compiler\ModuleRegistryPass;
use Austral\AdminBundle\DependencyInjection\Compiler\TwoFactorPass;
use Austral\AdminBundle\EventSubscriber\HttpAdminEventSubscriber;
use Austral\AdminBundle\Export\Exporter;
use Austral\AdminBundle\Handler\AdminHandler;
use Austral\AdminBundle\Listener\ConfigurationCheckListener;
use Austral\AdminBundle\Listener\SecurityMailListener;
use Austral\AdminBundle\Page\AccountPage;
use Austral\AdminBundle\Page\FormPage;
use Austral\AdminBundle\Page\ListConfigurator;
use Austral\AdminBundle\Page\TwoFactorLoginPage;
use Austral\AdminBundle\Page\TwoFactorPage;
use Austral\AdminBundle\QuickEdit\QuickEditObjectProviderInterface;
use Austral\AdminBundle\QuickEdit\QuickEditUrlGenerator;
use Austral\AdminBundle\Routing\AdminRouteLoader;
use Austral\AdminBundle\Security\ObjectRightRuleInterface;
use Austral\AdminBundle\Twig\AdminExtension;
use Austral\AdminBundle\Twig\BuildExtension;
use Austral\AdminBundle\Variant\ModuleVariantProviderInterface;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Mailer\MailerInterface;

/**
 * Austral Admin Extension.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class AustralAdminExtension extends Extension implements PrependExtensionInterface
{
  public const string TAG_ADMIN = 'austral.admin';
  public const string TAG_VARIANT_PROVIDER = 'austral.admin.module_variants';
  public const string TAG_OBJECT_RIGHT = 'austral.admin.object_right';
  public const string TAG_QUICK_EDIT_OBJECT = 'austral.admin.quick_edit_object';

  /**
   * The "modules" of each configuration (bundles, application), merged by ModuleRegistryPass with the attributes
   * AsAdminModule, then removed.
   */
  public const string PARAMETER_MODULES = '.austral_admin.modules';

  /**
   * Directives of the Content Security Policy of the admin (http-bundle, context "admin"), before the configuration of
   * the application, which replaces a directive that it gives: SunEditor (the wysiwyg of design-bundle) sets style
   * attributes (setAttribute('style'), innerHTML), which a nonce cannot allow. The <style> and <script> elements keep
   * their nonce (style-src, script-src).
   *
   * @var array<string, list<string>>
   */
  public const array CONTENT_SECURITY_POLICY_DIRECTIVES = [
    'style-src-attr' => ["'unsafe-inline'"],
  ];

  /**
   * prepend
   * The modules of the admin (security, configuration) and the directives of the Content Security Policy of the admin
   * (CONTENT_SECURITY_POLICY_DIRECTIVES, with http-bundle), before the configuration of the application. The
   * parameters "austral_admin.path" and "austral_admin.host" are set here, before the other extensions are loaded:
   * security.yaml uses them (pattern: ^%austral_admin.path%, host: %austral_admin.host%). load() sets them again
   * from the validated configuration.
   *
   * @param ContainerBuilder $container
   *
   * @return void
   */
  public function prepend(ContainerBuilder $container): void
  {
    AdminModulesPrepender::prepend($container, \dirname(__DIR__, 2).'/config/austral_admin.yaml');
    if ($container->hasExtension('austral_http'))
    {
      $container->prependExtensionConfig('austral_http', [
        'content_security_policy' => ['admin' => ['directives' => self::CONTENT_SECURITY_POLICY_DIRECTIVES]],
      ]);
    }

    $path = '/austral-admin';
    $host = null;
    foreach ($container->getExtensionConfig('austral_admin') as $config)
    {
      if (\is_string($config['path'] ?? null) && '' !== $config['path'])
      {
        $path = $config['path'];
      }
      if (\array_key_exists('host', $config) && (null === $config['host'] || \is_string($config['host'])))
      {
        $host = $config['host'];
      }
    }
    $bag = $container->getParameterBag();
    $container->setParameter('austral_admin.path', Configuration::normalizePath((string) $bag->resolveValue($path)));
    $container->setParameter('austral_admin.host', $this->hostParameter(null === $host ? null : (string) $bag->resolveValue($host)));
  }

  /**
   * load
   *
   * @param array<array-key, mixed> $configs
   * @param ContainerBuilder        $container
   *
   * @return void
   */
  public function load(array $configs, ContainerBuilder $container): void
  {
    $config = $this->processConfiguration(new Configuration(), $configs);
    $path = Configuration::normalizePath($config['path']);
    $host = $config['host'];
    $interfaceLanguages = array_values(array_unique($config['languages']['interface']));
    $contentLanguages = array_values(array_unique($config['languages']['content']));

    $container->setParameter('austral_admin.path', $path);
    $container->setParameter('austral_admin.host', $this->hostParameter($host));
    $container->setParameter('austral_admin.languages.interface', $interfaceLanguages);
    $container->setParameter('austral_admin.languages.content', $contentLanguages);
    // The configurations are merged again with the attributes AsAdminModule by ModuleRegistryPass (the YAML wins).
    $container->setParameter(self::PARAMETER_MODULES, array_values(array_filter(array_map(static fn (mixed $config): mixed => \is_array($config) ? ($config['modules'] ?? null) : null, $configs), 'is_array')));
    $container->setParameter(ModuleRegistryPass::PARAMETER_BATCH_ACTIONS, $config['batch_actions']);
    $container->setParameter(ModuleRegistryPass::PARAMETER_OBJECT_RIGHTS, $config['object_rights']);
    $container->setParameter(ModuleRegistryPass::PARAMETER_ROUTES_HASH, '');
    $container->setParameter(LoginLinkPass::PARAMETER, $config['security']['login_link']);
    $container->setParameter(TwoFactorPass::PARAMETER, $config['security']['two_factor']);

    $loader = new YamlFileLoader($container, new FileLocator(\dirname(__DIR__, 2).'/config'));
    $loader->load('services.yaml');

    $container->getDefinition(AdminRouteLoader::class)
      ->setArgument('$path', $path)
      ->setArgument('$languages', $contentLanguages)
      ->setArgument('$host', $host);
    $container->getDefinition(ListConfigurator::class)->setArgument('$perPage', $config['list']['per_page']);
    $container->getDefinition(Exporter::class)->setArgument('$csvDelimiter', $config['export']['csv_delimiter']);
    $container->getDefinition(SecurityController::class)
      ->setArgument('$passwordResetEnabled', $config['security']['password_reset'])
      ->setArgument('$loginLinkEnabled', $config['security']['login_link']);
    if ($config['security']['two_factor'])
    {
      $loader->load('two_factor.yaml');
      $container->getDefinition(SecurityController::class)
        ->setArgument('$twoFactorLoginPage', new Reference(TwoFactorLoginPage::class))
        ->setArgument('$twoFactor', new Reference('austral.security.two_factor'));
      $container->getDefinition(AdminHandler::class)->setArgument('$twoFactorPage', new Reference(TwoFactorPage::class));
      $container->getDefinition(AccountPage::class)->setArgument('$twoFactorPage', new Reference(TwoFactorPage::class));
    }
    $container->getDefinition(HttpAdminEventSubscriber::class)
      ->setArgument('$interfaceLanguages', $interfaceLanguages)
      ->setArgument('$contentLanguages', $contentLanguages);
    $container->getDefinition(FormPage::class)->setArgument('$contentLanguages', $contentLanguages);
    $container->getDefinition(QuickEditUrlGenerator::class)->setArgument('$contentLanguages', $contentLanguages);
    $container->getDefinition(AdminExtension::class)->setArgument('$config', [
      'name' => $config['name'],
      'path' => $path,
      'languages' => ['interface' => $interfaceLanguages, 'content' => $contentLanguages],
      'password_reset' => $config['security']['password_reset'],
      // Left and right columns of the login pages (templates/security/layout.html.twig)
      'security' => [
        'background' => $config['security']['background'],
        'website_url' => $config['security']['website_url'],
        'credits' => $config['security']['credits'],
      ],
    ]);
    $container->getDefinition(AdminHandler::class)
      ->setArgument('$reloadTrigger', $config['reload_trigger']);
    $container->getDefinition(BuildExtension::class)->setArgument('$entrypointsPath', $config['build']);

    $mailEnabled = null !== $config['mail']['from'] && interface_exists(MailerInterface::class);
    if ($mailEnabled)
    {
      $container->getDefinition(SecurityMailListener::class)
        ->setArgument('$from', $config['mail']['from'])
        ->setArgument('$fromName', $config['mail']['from_name']);
    }
    else
    {
      $container->removeDefinition(SecurityMailListener::class);
    }
    $container->getDefinition(ConfigurationCheckListener::class)
      ->setArgument('$mailEnabled', $mailEnabled)
      ->setArgument('$loginLinkEnabled', $config['security']['login_link']);

    $container->registerForAutoconfiguration(Admin::class)->addTag(self::TAG_ADMIN);
    $container->registerForAutoconfiguration(ModuleVariantProviderInterface::class)->addTag(self::TAG_VARIANT_PROVIDER);
    $container->registerForAutoconfiguration(ObjectRightRuleInterface::class)->addTag(self::TAG_OBJECT_RIGHT);
    $container->registerForAutoconfiguration(QuickEditObjectProviderInterface::class)->addTag(self::TAG_QUICK_EDIT_OBJECT);
  }

  /**
   * hostParameter
   * Value of the parameter "austral_admin.host": the host of the admin, or "" when the admin answers on every host,
   * so that the parameter can be used in a string of a route or of security.yaml (host: '%austral_admin.host%'),
   * where "" means every host.
   *
   * @param string|null $host
   *
   * @return string
   */
  private function hostParameter(?string $host): string
  {
    return null === $host ? '' : strtolower(trim($host));
  }

  /**
   * getNamespace
   *
   * @return string
   */
  public function getNamespace(): string
  {
    return 'https://austral.dev/schema/dic/austral_admin';
  }
}
