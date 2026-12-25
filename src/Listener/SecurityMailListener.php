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

namespace Austral\AdminBundle\Listener;

use Austral\SecurityBundle\Entity\Interfaces\UserInterface;
use Austral\SecurityBundle\Event\LoginLinkRequestedEvent;
use Austral\SecurityBundle\Event\PasswordResetRequestedEvent;
use Austral\SecurityBundle\Event\TwoFactorEmailCodeRequestedEvent;
use Austral\SecurityBundle\Event\TwoFactorEvent;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Exception\ExceptionInterface as MimeExceptionInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/**
 * Austral Security Mail Listener.
 *
 * Sends the password reset link, the login link, the two-factor code and its changes (events of security-bundle). Registered when
 * symfony/mailer is installed and "austral_admin.mail.from" is set.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class SecurityMailListener
{
  /**
   * @param MailerInterface          $mailer
   * @param Environment              $twig
   * @param string                   $from
   * @param string|null              $fromName
   * @param TranslatorInterface|null $translator
   * @param LoggerInterface|null     $logger
   */
  public function __construct(
    private readonly MailerInterface $mailer,
    private readonly Environment $twig,
    private readonly string $from,
    private readonly ?string $fromName = null,
    private readonly ?TranslatorInterface $translator = null,
    private readonly ?LoggerInterface $logger = null,
  ) {
  }

  /**
   * @param PasswordResetRequestedEvent $event
   *
   * @return void
   */
  public function onPasswordResetRequested(PasswordResetRequestedEvent $event): void
  {
    $this->sendLink($event->getUser(), 'email.password_reset.subject', '@AustralAdmin/email/password-reset.html.twig', [
      'url' => $event->getUrl(),
      'expires_at' => $event->getExpiresAt(),
    ]);
  }

  /**
   * @param LoginLinkRequestedEvent $event
   *
   * @return void
   */
  public function onLoginLinkRequested(LoginLinkRequestedEvent $event): void
  {
    $this->sendLink($event->getUser(), 'email.login_link.subject', '@AustralAdmin/email/login-link.html.twig', [
      'url' => $event->getUrl(),
      'expires_at' => $event->getExpiresAt(),
    ]);
  }

  /**
   * onTwoFactorEmailCodeRequested
   *
   * @param TwoFactorEmailCodeRequestedEvent $event
   *
   * @return void
   */
  public function onTwoFactorEmailCodeRequested(TwoFactorEmailCodeRequestedEvent $event): void
  {
    $this->send($event->getUser(), 'email.two_factor.subject', '@AustralAdmin/email/two-factor-code.html.twig', [
      'code' => $event->getCode(),
      'expires_at' => $event->getExpiresAt(),
    ]);
  }

  /**
   * onTwoFactorChanged
   * Tells the user that his two-factor authentication was enabled, changed or removed, in case he did not do it. The
   * change is already saved: a mail that cannot be sent is logged, the user must still see his recovery codes.
   *
   * @param TwoFactorEvent $event
   *
   * @return void
   */
  public function onTwoFactorChanged(TwoFactorEvent $event): void
  {
    $state = match (true)
    {
      null === $event->getMethod() => 'disabled',
      null === $event->getPreviousMethod() => 'enabled',
      default => 'changed',
    };
    try
    {
      $this->send($event->getUser(), "email.two_factor_changed.subject.{$state}", '@AustralAdmin/email/two-factor-changed.html.twig', [
        'state' => $state,
        'method' => $event->getMethod(),
      ]);
    }
    catch (TransportExceptionInterface|MimeExceptionInterface $exception)
    {
      $this->logger?->error('The mail of the change of the two-factor authentication was not sent.', ['exception' => $exception]);
    }
  }

  /**
   * sendLink
   * Sends a link asked on a page of the firewall. The page answers the same way whether the account exists or not:
   * whatever prevents the mail from leaving (server, address, transport of Messenger) is logged, never thrown.
   *
   * @param UserInterface        $user
   * @param string               $subject  Translation key
   * @param string               $template
   * @param array<string, mixed> $vars
   *
   * @return void
   */
  private function sendLink(UserInterface $user, string $subject, string $template, array $vars): void
  {
    try
    {
      $this->send($user, $subject, $template, $vars);
    }
    catch (\Exception $exception)
    {
      $this->logger?->error('The mail "{subject}" of the pages of the firewall was not sent.', ['subject' => $subject, 'exception' => $exception]);
    }
  }

  /**
   * @param UserInterface        $user
   * @param string               $subject  Translation key
   * @param string               $template
   * @param array<string, mixed> $vars
   *
   * @return void
   */
  private function send(UserInterface $user, string $subject, string $template, array $vars): void
  {
    $locale = $user->getLanguage();
    $html = $this->twig->render($template, $vars + ['user' => $user, 'locale' => $locale]);
    $email = new Email()
      ->from(new Address($this->from, $this->fromName ?? ''))
      ->to(new Address($user->getEmail()))
      ->subject($this->translator?->trans($subject, [], 'austral', $locale) ?? $subject)
      ->html($html)
      ->text(trim(html_entity_decode(strip_tags($html))));
    $this->mailer->send($email);
  }
}
