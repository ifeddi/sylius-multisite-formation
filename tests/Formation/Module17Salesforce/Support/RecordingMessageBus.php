<?php

declare(strict_types=1);

namespace App\Tests\Formation\Module17Salesforce\Support;

use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Bus de test : enregistre les messages publiés, ou lève l'exception fournie (panne du courtier).
 * `$onDispatch` permet de simuler un effet de bord pendant la publication (par exemple un flush imbriqué).
 */
final class RecordingMessageBus implements MessageBusInterface
{
    /** @var list<object> */
    public array $messages = [];

    public ?\Closure $onDispatch = null;

    public function __construct(private readonly ?\Throwable $failure = null)
    {
    }

    public function dispatch(object $message, array $stamps = []): Envelope
    {
        if (null !== $this->failure) {
            throw $this->failure;
        }

        $this->messages[] = $message;

        if (null !== $this->onDispatch) {
            ($this->onDispatch)($message);
        }

        return Envelope::wrap($message, $stamps);
    }
}
