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

namespace Austral\AdminBundle\Tests\Unit\Event;

use Austral\AdminBundle\Configuration\ConfigurationCheck;
use Austral\AdminBundle\Event\ConfigurationCheckEvent;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * The checks of the configuration page: by category, then by group (a card), in the order of their first check.
 */
final class ConfigurationCheckEventTest extends TestCase
{
  public function testTheGroupsByCategory(): void
  {
    $event = new ConfigurationCheckEvent(new Request())
      ->add(new ConfigurationCheck('services', 'status.command', null, 'command', value: 'austral:tools:status-checker', group: 'services.status'))
      ->add(new ConfigurationCheck('security', 'https', ConfigurationCheck::STATUS_ERROR, 'https'))
      ->add(new ConfigurationCheck('services', 'messenger.command', null, 'command', value: 'messenger:consume', group: 'Messenger', translateGroup: false))
      ->add(new ConfigurationCheck('services', 'status.status', ConfigurationCheck::STATUS_SUCCESS, 'status', group: 'services.status'));

    $categories = $event->getGroupsByCategory();

    self::assertSame(['services', 'security'], array_keys($categories));
    self::assertSame(['services.status', 'Messenger'], array_column($categories['services'], 'group'));
    self::assertSame([true, false], array_column($categories['services'], 'translate'));
    self::assertSame(['status.command', 'status.status'], array_map(static fn (ConfigurationCheck $check): string => $check->key, $categories['services'][0]['checks']));
    self::assertNull($categories['security'][0]['group'], 'The checks without group: a card without title.');
  }

  public function testALineWithAValueOnly(): void
  {
    $check = new ConfigurationCheck('uploads', 'mime_types', null, 'mime_types', value: ['image/png', 'image/jpeg']);

    self::assertNull($check->status);
    self::assertSame(['image/png', 'image/jpeg'], $check->value);

    $this->expectException(\InvalidArgumentException::class);
    new ConfigurationCheck('uploads', 'rule', 'ok', 'rule');
  }
}
