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

namespace Austral\AdminBundle;

use Austral\AdminBundle\DependencyInjection\Compiler\LoginLinkPass;
use Austral\AdminBundle\DependencyInjection\Compiler\ModuleRegistryPass;
use Austral\AdminBundle\DependencyInjection\Compiler\TwoFactorPass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Bundle\Bundle;

/**
 * Austral Admin Bundle.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class AustralAdminBundle extends Bundle
{
  /**
   * Name of the firewall of the admin in security.yaml (session key "_security_austral_admin", login link).
   */
  public const string FIREWALL = 'austral_admin';

  /**
   * @param ContainerBuilder $container
   *
   * @return void
   */
  public function build(ContainerBuilder $container): void
  {
    parent::build($container);
    $container->addCompilerPass(new ModuleRegistryPass());
    $container->addCompilerPass(new LoginLinkPass());
    $container->addCompilerPass(new TwoFactorPass());
  }

  /**
   * {@inheritDoc}
   */
  public function getPath(): string
  {
    // Modern structure: config/, templates/, translations/, assets/ and public/ are at the root of the bundle
    return \dirname(__DIR__);
  }
}
