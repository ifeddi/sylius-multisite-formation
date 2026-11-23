<?php

declare(strict_types=1);

namespace App\Tests\Formation\Module17Salesforce\Support;

use Psr\Log\AbstractLogger;

/** Journal de test : enregistre chaque entrée (niveau, message, contexte) pour les assertions. */
final class RecordingLogger extends AbstractLogger
{
    /** @var list<array{level: string, message: string, context: array<mixed>}> */
    public array $records = [];

    /**
     * @param mixed $level
     * @param array<mixed> $context
     */
    public function log($level, string|\Stringable $message, array $context = []): void
    {
        $this->records[] = [
            'level' => is_string($level) ? $level : '',
            'message' => (string) $message,
            'context' => $context,
        ];
    }

    /** @return list<array{level: string, message: string, context: array<mixed>}> */
    public function atLevel(string $level): array
    {
        return array_values(array_filter($this->records, static fn (array $record): bool => $record['level'] === $level));
    }

    /** Tout ce qui a été journalisé, sérialisé en une chaîne (pour chercher une fuite de donnée). */
    public function dump(): string
    {
        return json_encode($this->records, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE);
    }
}
