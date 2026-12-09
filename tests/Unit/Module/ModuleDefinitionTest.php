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

namespace Austral\AdminBundle\Tests\Unit\Module;

use Austral\AdminBundle\Module\ModuleDefinition;
use Austral\AdminBundle\Tests\Unit\ModuleDefinitions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Austral Module Definition Test.
 *
 * The extra actions of an entity module: name => method, and the options of their buttons.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[CoversClass(ModuleDefinition::class)]
final class ModuleDefinitionTest extends TestCase
{
  /**
   * testNoExtraActionByDefault
   *
   * @return void
   */
  public function testNoExtraActionByDefault(): void
  {
    $definition = ModuleDefinitions::entity();

    self::assertSame([], $definition->getExtendActions());
    self::assertSame([], $definition->getExtendActionOptions());
  }

  /**
   * testTheExtraActionsAndTheirOptions
   *
   * @return void
   */
  public function testTheExtraActionsAndTheirOptions(): void
  {
    $options = [
      'preview' => ['picto' => 'austral-picto/eye', 'target' => '_blank', 'is_internal' => false, 'post' => false, 'confirm' => null],
      'publish' => ['picto' => null, 'target' => null, 'is_internal' => true, 'post' => false, 'confirm' => null],
      'resend' => ['picto' => 'austral-picto/send', 'target' => null, 'is_internal' => true, 'post' => true, 'confirm' => 'confirm.resend'],
    ];
    $definition = ModuleDefinitions::entity('pages', [
      'extend_actions' => ['preview' => 'preview', 'publish' => 'publish', 'resend' => 'resend'],
      'extend_action_options' => $options,
    ]);

    self::assertSame(['preview' => 'preview', 'publish' => 'publish', 'resend' => 'resend'], $definition->getExtendActions(), 'Name => method, for the routes and the roles.');
    self::assertSame($options, $definition->getExtendActionOptions());
  }
}
