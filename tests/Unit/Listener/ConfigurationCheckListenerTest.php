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

namespace Austral\AdminBundle\Tests\Unit\Listener;

use Austral\AdminBundle\Configuration\ConfigurationCheck;
use Austral\AdminBundle\Event\ConfigurationCheckEvent;
use Austral\AdminBundle\Listener\ConfigurationCheckListener;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class ConfigurationCheckListenerTest extends TestCase
{
  /**
   * @return iterable<string, array{bool, bool, string}>
   */
  public static function loginLink(): iterable
  {
    yield 'disabled' => [false, true, ConfigurationCheck::STATUS_INFO];
    yield 'enabled with a mail sender' => [true, true, ConfigurationCheck::STATUS_SUCCESS];
    yield 'enabled without mail: no link can be sent' => [true, false, ConfigurationCheck::STATUS_WARNING];
  }

  #[DataProvider('loginLink')]
  public function testTheStatusOfTheLoginLink(bool $loginLinkEnabled, bool $mailEnabled, string $status): void
  {
    $event = new ConfigurationCheckEvent(Request::create('https://austral.dev/austral-admin/status-configuration'));
    (new ConfigurationCheckListener('prod', false, $mailEnabled, $loginLinkEnabled))($event);

    $checks = array_values(array_filter($event->getChecks(), static fn (ConfigurationCheck $check): bool => 'login_link' === $check->key));
    self::assertCount(1, $checks);
    self::assertSame('security', $checks[0]->category);
    self::assertSame($status, $checks[0]->status);
  }
}
