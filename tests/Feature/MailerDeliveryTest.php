<?php

declare(strict_types=1);

use Illuminate\Mail\Message;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Mail;
use RefactorCircus\Keystone\Exceptions\UndeliverableMailerException;
use RefactorCircus\Keystone\Mail\MailerDelivery;

beforeEach(function (): void {
    config([
        'mail.from' => ['address' => 'from@example.com', 'name' => 'From'],
        'mail.mailers' => [
            'log' => ['transport' => 'log'],
            'array' => ['transport' => 'array'],
            'relay' => ['transport' => 'smtp', 'host' => '127.0.0.1', 'port' => 2525],
            'failover' => ['transport' => 'failover', 'mailers' => ['relay', 'log']],
            'spread' => ['transport' => 'roundrobin', 'mailers' => ['relay', 'array']],
            'nested' => ['transport' => 'failover', 'mailers' => ['relay', 'failover']],
            'loop-a' => ['transport' => 'failover', 'mailers' => ['loop-b']],
            'loop-b' => ['transport' => 'failover', 'mailers' => ['loop-a']],
            'log-url' => ['transport' => 'smtp', 'url' => 'log://default'],
            'smtp-url' => ['transport' => 'log', 'url' => 'smtp://mail.example.com'],
        ],
    ]);
});

// The test case rolls its migrations back after this, which production asks about.
afterEach(fn () => app()->detectEnvironment(fn (): string => 'testing'));

function sendThrough(string $mailer): void
{
    Mail::mailer($mailer)->raw('Hello', fn (Message $message) => $message->to('to@example.com')->subject('Hi'));
}

it('names the mailer that keeps the message, or nothing when it delivers', function (string $mailer, ?string $keeping): void {
    $delivery = app(MailerDelivery::class);

    expect($delivery->firstNonDelivering($mailer))->toBe($keeping)
        ->and($delivery->delivers($mailer))->toBe($keeping === null);
})->with([
    'a log mailer' => ['log', 'log'],
    'an array mailer' => ['array', 'array'],
    'a delivering transport' => ['relay', null],
    'a failover that ends in log' => ['failover', 'log'],
    'a roundrobin with an array member' => ['spread', 'array'],
    'a failover nested in a failover' => ['nested', 'log'],
    'a url that names the log transport' => ['log-url', 'log-url'],
    'a url over a log transport' => ['smtp-url', null],
    'mailers that hand to each other' => ['loop-a', null],
    'a mailer with no configuration' => ['misspelled', null],
]);

it('refuses to send through a mailer that keeps the message in production', function (string $mailer, string $message): void {
    app()->detectEnvironment(fn (): string => 'production');
    app(MailerDelivery::class)->enforce();

    expect(fn () => sendThrough($mailer))->toThrow(UndeliverableMailerException::class, $message);
})->with([
    ['array', 'The mailer [array] does not deliver mail'],
    ['failover', 'The mailer [failover] can hand a message to [log]'],
]);

it('sends elsewhere, and in production until it is enforced', function (string $environment, bool $enforced): void {
    app()->detectEnvironment(fn (): string => $environment);

    if ($enforced) {
        app(MailerDelivery::class)->enforce();
    }

    sendThrough('array');

    expect(Mail::mailer('array')->getSymfonyTransport()->messages())->toHaveCount(1);
})->with([['local', true], ['testing', true], ['staging', true], ['production', false]]);

it('covers the environments it is given', function (): void {
    app()->detectEnvironment(fn (): string => 'staging');
    app(MailerDelivery::class)->enforce(['production', 'staging']);

    expect(fn () => sendThrough('log'))->toThrow(UndeliverableMailerException::class);
});

it('lets a delivering mailer send in production', function (): void {
    app()->detectEnvironment(fn (): string => 'production');
    app(MailerDelivery::class)->enforce();
    $transport = new ArrayTransport;
    Mail::extend('provider', fn (): ArrayTransport => $transport);
    config(['mail.mailers.relay' => ['transport' => 'provider']]);

    sendThrough('relay');

    expect($transport->messages())->toHaveCount(1);
});
