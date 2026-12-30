<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Mail;

use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\ConfigurationUrlParser;
use RefactorCircus\Keystone\Exceptions\UndeliverableMailerException;

/**
 * Whether a configured mailer sends what it is given.
 *
 * The `log` and `array` transports keep the message and report it sent, and
 * so does a `failover` or `roundrobin` mailer that hands to one. A mailer with
 * no configuration is left to fail when it is used.
 */
final class MailerDelivery
{
    private const array KEEPING_TRANSPORTS = ['log', 'array'];

    private bool $enforced = false;

    public function __construct(
        private readonly Application $app,
        private readonly Dispatcher $events,
    ) {}

    public function delivers(string $mailer): bool
    {
        return $this->firstNonDelivering($mailer) === null;
    }

    /**
     * The mailer that keeps the message: this one, or the first member it can
     * hand to, depth first. Null when every one delivers.
     */
    public function firstNonDelivering(string $mailer): ?string
    {
        return $this->walk($mailer, []);
    }

    /**
     * Make sending through a mailer that keeps the message throw in the given
     * environments. Off until the host calls this.
     *
     * @param  list<string>  $environments
     */
    public function enforce(array $environments = ['production']): void
    {
        if ($this->enforced) {
            return;
        }

        $this->enforced = true;

        $this->events->listen(MessageSending::class, function (MessageSending $event) use ($environments): void {
            $mailer = $event->data['mailer'] ?? null;

            if (! is_string($mailer) || $this->app->environment($environments) !== true) {
                return;
            }

            $keeping = $this->firstNonDelivering($mailer);

            if ($keeping !== null) {
                throw UndeliverableMailerException::forMailer($mailer, $keeping);
            }
        });
    }

    /**
     * @param  list<string>  $seen  the mailers already walked, so a cycle ends
     */
    private function walk(string $mailer, array $seen): ?string
    {
        // Read when asked, so a long-lived worker sees the current request's config.
        $config = config("mail.mailers.{$mailer}");

        if (! is_array($config) || in_array($mailer, $seen, true)) {
            return null;
        }

        $transport = isset($config['url'])
            ? (new ConfigurationUrlParser)->parseConfiguration($config)['driver'] ?? null
            : $config['transport'] ?? null;

        if (in_array($transport, self::KEEPING_TRANSPORTS, true)) {
            return $mailer;
        }

        foreach ((array) ($config['mailers'] ?? []) as $member) {
            $keeping = is_string($member) ? $this->walk($member, [...$seen, $mailer]) : null;

            if ($keeping !== null) {
                return $keeping;
            }
        }

        return null;
    }
}
