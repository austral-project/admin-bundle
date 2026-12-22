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

namespace Austral\AdminBundle\DependencyInjection\Compiler;

use Austral\AdminBundle\AustralAdminBundle;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Austral Two Factor Pass.
 *
 * "austral_admin.security.two_factor: true" needs SchebTwoFactorBundle and "two_factor" in the firewall of the admin
 * (security.yaml): the container does not compile without them, instead of users who believe they are protected and
 * are never asked for a code.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class TwoFactorPass implements CompilerPassInterface
{
  public const string PARAMETER = 'austral_admin.security.two_factor';

  /**
   * Argument "context" of FirewallConfig, as SecurityBundle replaces it; not set for a firewall with "security: false".
   */
  private const string CONTEXT_ARGUMENT = 'index_6';

  /**
   * Property of the user that changes with his two-factor method (User::getTrustedTokenVersion()).
   */
  private const string VERSION_PROPERTY = 'trustedTokenVersion';

  /**
   * Added to the secret of the "remember me" cookies of the admin.
   */
  private const string SECRET_SUFFIX = '.austral_admin.two_factor';

  /**
   * {@inheritDoc}
   *
   * @throws InvalidConfigurationException when the two-factor authentication is enabled and the firewall does not ask
   *                                       for the code
   */
  public function process(ContainerBuilder $container): void
  {
    if (!$container->hasParameter(self::PARAMETER) || true !== $container->getParameter(self::PARAMETER))
    {
      return;
    }
    if (!$container->has('austral.security.two_factor'))
    {
      throw new InvalidConfigurationException('"austral_admin.security.two_factor" is true: enable Scheb\TwoFactorBundle\SchebTwoFactorBundle in config/bundles.php.');
    }
    $firewall = AustralAdminBundle::FIREWALL;
    if (!$container->hasDefinition("security.authenticator.two_factor.{$firewall}"))
    {
      throw new InvalidConfigurationException(\sprintf('"austral_admin.security.two_factor" is true: add "two_factor" (auth_form_path: austral_admin_security_two_factor, check_path: austral_admin_security_two_factor_check) to the firewall "%s" in security.yaml.', $firewall));
    }
    $this->checkSharedContext($container, $firewall);
    $this->checkRememberMe($container, $firewall);
  }

  /**
   * checkSharedContext
   * The firewalls of a same "context" share the logged in user: one that logs in without two_factor opens the admin
   * without the code. "remember_me" alone is not a login: its cookie comes from a firewall with a login, see
   * checkRememberMe().
   *
   * @param ContainerBuilder $container
   * @param string           $firewall
   *
   * @return void
   *
   * @throws InvalidConfigurationException
   */
  private function checkSharedContext(ContainerBuilder $container, string $firewall): void
  {
    $context = $this->context($container, $firewall);
    $firewalls = $container->hasParameter('security.firewalls') ? $container->getParameter('security.firewalls') : [];
    foreach (\is_array($firewalls) ? $firewalls : [] as $name)
    {
      if (!\is_string($name) || $name === $firewall || null === $context || $context !== $this->context($container, $name))
      {
        continue;
      }
      $manager = "security.authenticator.manager.{$name}";
      $authenticators = $container->hasDefinition($manager) ? array_map('strval', (array) $container->getDefinition($manager)->getArgument(0)) : [];
      if (array_diff($authenticators, ["security.authenticator.remember_me.{$name}"]) && !\in_array("security.authenticator.two_factor.{$name}", $authenticators, true))
      {
        throw new InvalidConfigurationException(\sprintf('"austral_admin.security.two_factor" is true, but the firewall "%s" shares the context "%s" of the firewall "%s" and logs in without two-factor code: add "two_factor" to it in security.yaml, or give it another context.', $name, $context, $firewall));
      }
    }
  }

  /**
   * checkRememberMe
   * Symfony signs the "remember me" cookies with the secret, not with the firewall: the cookie of another firewall that
   * logs in without two_factor would open the admin without the code. The admin gets a secret of its own. The cookies
   * checked in a database (token_provider) or by a service are not signed: they cannot be shared with such a firewall.
   * The cookies stop working when the two-factor method changes: trustedTokenVersion is in the signature.
   *
   * @param ContainerBuilder $container
   * @param string           $firewall
   *
   * @return void
   *
   * @throws InvalidConfigurationException
   */
  private function checkRememberMe(ContainerBuilder $container, string $firewall): void
  {
    $handlers = 'security.authenticator.remember_me_handler.';
    $hashers = 'security.authenticator.remember_me_signature_hasher.';
    if (!$container->hasDefinition($handlers.$firewall))
    {
      return;
    }
    $signed = $container->hasDefinition($hashers.$firewall);
    $arguments = $container->getDefinition($signed ? $hashers.$firewall : $handlers.$firewall)->getArguments();
    $properties = $signed ? $arguments['index_1'] ?? [] : $arguments['index_6'] ?? [];
    // A service of the application has no signature_properties
    if (($signed || isset($arguments['index_0'])) && !\in_array(self::VERSION_PROPERTY, (array) $properties, true))
    {
      throw new InvalidConfigurationException(\sprintf('"austral_admin.security.two_factor" is true: add "%s" to "remember_me.signature_properties" of the firewall "%s" in security.yaml, so that a cookie stops working when the two-factor method changes.', self::VERSION_PROPERTY, $firewall));
    }
    if ($signed)
    {
      $container->getDefinition($hashers.$firewall)->replaceArgument(2, $arguments['index_2'].self::SECRET_SUFFIX);

      return;
    }
    foreach (array_keys($container->findTaggedServiceIds('security.remember_me_handler')) as $id)
    {
      $name = substr($id, \strlen($handlers));
      if ($name !== $firewall && !$container->hasDefinition($hashers.$name) && !$container->hasDefinition("security.authenticator.two_factor.{$name}"))
      {
        throw new InvalidConfigurationException(\sprintf('"austral_admin.security.two_factor" is true, but the "remember_me" cookies of the firewalls "%s" and "%s" are not signed (token_provider or service): the cookie of the second one could open the first one without two-factor code. Remove "token_provider" (or "service") from one of them, or add "two_factor" to "%2$s".', $firewall, $name));
      }
    }
  }

  /**
   * context
   *
   * @param ContainerBuilder $container
   * @param string           $firewall
   *
   * @return string|null Null for a firewall without session
   */
  private function context(ContainerBuilder $container, string $firewall): ?string
  {
    $config = "security.firewall.map.config.{$firewall}";
    $context = $container->hasDefinition($config) ? ($container->getDefinition($config)->getArguments()[self::CONTEXT_ARGUMENT] ?? null) : null;

    return \is_string($context) ? $context : null;
  }
}
