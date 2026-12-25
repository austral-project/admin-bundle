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

use Austral\AdminBundle\Listener\SecurityMailListener;
use Austral\AdminBundle\Tests\Fixtures\Entity\User;
use Austral\SecurityBundle\Event\LoginLinkRequestedEvent;
use Austral\SecurityBundle\Event\PasswordResetRequestedEvent;
use Austral\SecurityBundle\Event\TwoFactorEmailCodeRequestedEvent;
use Austral\SecurityBundle\Event\TwoFactorEvent;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

final class SecurityMailListenerTest extends TestCase
{
  public function testTheLinksAndTheCodeAreSentToTheUser(): void
  {
    $mailer = new class implements MailerInterface {
      /** @var list<RawMessage> */
      public array $messages = [];

      public function send(RawMessage $message, ?Envelope $envelope = null): void
      {
        $this->messages[] = $message;
      }
    };
    $listener = new SecurityMailListener($mailer, $this->twig(), 'admin@austral.dev', 'Austral');
    $user = new User();
    $user->setEmail('jane@austral.dev')->setUsername('jane')->setLanguage('fr');
    $expiresAt = new \DateTimeImmutable('+1 hour');

    $listener->onPasswordResetRequested(new PasswordResetRequestedEvent($user, 'token', 'https://example.com/reset/token', $expiresAt));
    $listener->onLoginLinkRequested(new LoginLinkRequestedEvent($user, 'https://example.com/login/check?hash=x', $expiresAt));
    $listener->onTwoFactorEmailCodeRequested(new TwoFactorEmailCodeRequestedEvent($user, '012345', $expiresAt));

    self::assertCount(3, $mailer->messages);
    [$reset, $link, $code] = $mailer->messages;
    self::assertInstanceOf(Email::class, $reset);
    self::assertInstanceOf(Email::class, $link);
    self::assertSame('jane@austral.dev', $reset->getTo()[0]->getAddress());
    self::assertSame('admin@austral.dev', $reset->getFrom()[0]->getAddress());
    self::assertSame('email.password_reset.subject', $reset->getSubject(), 'No translator: the key.');
    self::assertStringContainsString('https://example.com/reset/token', (string) $reset->getHtmlBody());
    self::assertStringContainsString('https://example.com/login/check?hash=x', (string) $link->getTextBody());
    self::assertInstanceOf(Email::class, $code);
    self::assertSame('jane@austral.dev', $code->getTo()[0]->getAddress());
    self::assertSame('email.two_factor.subject', $code->getSubject(), 'The code is not in the subject.');
    self::assertStringContainsString('012345', (string) $code->getHtmlBody());
    self::assertStringContainsString('012345', (string) $code->getTextBody());
  }

  /**
   * testAChangeOfTheTwoFactorAuthenticationIsToldToTheUser
   *
   * @return void
   */
  public function testAChangeOfTheTwoFactorAuthenticationIsToldToTheUser(): void
  {
    $messages = [];
    $mailer = $this->createStub(MailerInterface::class);
    $mailer->method('send')->willReturnCallback(static function (RawMessage $message) use (&$messages): void {
      $messages[] = $message;
    });
    $listener = new SecurityMailListener($mailer, $this->twig(), 'admin@austral.dev', 'Austral');
    $user = new User();
    $user->setEmail('jane@austral.dev')->setUsername('jane')->setLanguage('fr');

    $listener->onTwoFactorChanged(new TwoFactorEvent($user, 'totp', null));
    $listener->onTwoFactorChanged(new TwoFactorEvent($user, 'email', 'totp'));
    $listener->onTwoFactorChanged(new TwoFactorEvent($user, null, 'email'));

    self::assertCount(3, $messages);
    foreach (['enabled', 'changed', 'disabled'] as $index => $state)
    {
      self::assertInstanceOf(Email::class, $messages[$index]);
      self::assertSame('jane@austral.dev', $messages[$index]->getTo()[0]->getAddress());
      self::assertSame("email.two_factor_changed.subject.{$state}", $messages[$index]->getSubject());
      self::assertStringContainsString("email.two_factor_changed.body.{$state}", (string) $messages[$index]->getTextBody());
    }
  }

  /**
   * mailErrors
   *
   * @return iterable<string, array{string, bool}>
   */
  public static function mailErrors(): iterable
  {
    yield 'the server does not answer' => ['jane@austral.dev', true];
    yield 'the address is refused by symfony/mime' => ['a..b@austral.dev', false];
  }

  /**
   * testAChangeOfTheTwoFactorAuthenticationDoesNotNeedTheMail
   * The recovery codes are shown once: the page must not fail because of the mail.
   *
   * @param string $address
   * @param bool   $serverError
   *
   * @return void
   */
  #[DataProvider('mailErrors')]
  public function testAChangeOfTheTwoFactorAuthenticationDoesNotNeedTheMail(string $address, bool $serverError): void
  {
    $mailer = $this->createStub(MailerInterface::class);
    if ($serverError)
    {
      $mailer->method('send')->willThrowException(new TransportException('Connection refused'));
    }
    $logger = new class extends AbstractLogger {
      /** @var list<mixed> */
      public array $levels = [];

      /**
       * {@inheritDoc}
       *
       * @param mixed              $level
       * @param string|\Stringable $message
       * @param array<mixed>       $context
       */
      public function log($level, $message, array $context = []): void
      {
        $this->levels[] = $level;
      }
    };
    $user = new User();
    $user->setEmail($address)->setUsername('jane')->setLanguage('en');

    new SecurityMailListener($mailer, $this->twig(), 'admin@austral.dev', logger: $logger)->onTwoFactorChanged(new TwoFactorEvent($user, 'totp', null));

    self::assertSame(['error'], $logger->levels);
  }

  /**
   * linkErrors
   *
   * @return iterable<string, array{\Exception}>
   */
  public static function linkErrors(): iterable
  {
    yield 'the server does not answer' => [new TransportException('Connection refused')];
    yield 'the queue of the mails does not answer' => [new \RuntimeException('Redis is down')];
  }

  /**
   * testALinkThatCannotBeSentIsLogged
   * The page of the request answers the same way for an unknown account: an exception would reveal the account.
   *
   * @param \Exception $exception
   *
   * @return void
   */
  #[DataProvider('linkErrors')]
  public function testALinkThatCannotBeSentIsLogged(\Exception $exception): void
  {
    $mailer = $this->createStub(MailerInterface::class);
    $mailer->method('send')->willThrowException($exception);
    $logger = new class extends AbstractLogger {
      /** @var list<mixed> */
      public array $exceptions = [];

      /**
       * {@inheritDoc}
       *
       * @param mixed              $level
       * @param string|\Stringable $message
       * @param array<mixed>       $context
       */
      public function log($level, $message, array $context = []): void
      {
        $this->exceptions[] = $context['exception'] ?? null;
      }
    };
    $user = new User();
    $user->setEmail('jane@austral.dev')->setUsername('jane')->setLanguage('en');
    $expiresAt = new \DateTimeImmutable('+1 hour');
    $listener = new SecurityMailListener($mailer, $this->twig(), 'admin@austral.dev', logger: $logger);

    $listener->onPasswordResetRequested(new PasswordResetRequestedEvent($user, 'token', 'https://example.com/reset/token', $expiresAt));
    $listener->onLoginLinkRequested(new LoginLinkRequestedEvent($user, 'https://example.com/login/check?hash=x', $expiresAt));

    self::assertSame([$exception, $exception], $logger->exceptions);
  }

  /**
   * twig
   *
   * @return Environment
   */
  private function twig(): Environment
  {
    $loader = new FilesystemLoader();
    $loader->addPath(\dirname(__DIR__, 3).'/templates', 'AustralAdmin');
    $twig = new Environment($loader, ['strict_variables' => true]);
    $twig->addExtension(new TranslationExtension());

    return $twig;
  }
}
