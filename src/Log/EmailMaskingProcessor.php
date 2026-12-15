<?php

declare(strict_types=1);

namespace App\Log;

use Monolog\Attribute\AsMonologProcessor;
use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;

/**
 * Masque les adresses email des journaux (message, contexte, extra, exceptions) : « jean.dupont@exemple.be » devient
 * « j***@e***.be ». Les exceptions du contexte sont remplacées par un tableau (classe, code, message masqué, fichier,
 * ligne) : la trace complète est volontairement perdue, elle peut contenir des arguments personnels.
 */
#[AsMonologProcessor]
final class EmailMaskingProcessor implements ProcessorInterface
{
    private const string EMAIL_PATTERN = '/([\p{L}\p{N}._%+\-]+)@([\p{L}\p{N}\-]+(?:\.[\p{L}\p{N}\-]+)*)\.(\p{L}{2,})/u';

    /** Au-delà, on tronque : protège contre un contexte démesuré ou circulaire. */
    private const int MAX_DEPTH = 8;

    public function __invoke(LogRecord $record): LogRecord
    {
        return $record->with(
            message: $this->maskString($record->message),
            context: $this->maskArray($record->context, 0),
            extra: $this->maskArray($record->extra, 0),
        );
    }

    public function maskString(string $value): string
    {
        if (!str_contains($value, '@')) {
            return $value;
        }

        return preg_replace_callback(
            self::EMAIL_PATTERN,
            static fn (array $m): string => mb_substr($m[1], 0, 1).'***@'.mb_substr($m[2], 0, 1).'***.'.$m[3],
            $value,
        ) ?? $value;
    }

    /**
     * @param array<array-key, mixed> $data
     *
     * @return array<array-key, mixed>
     */
    private function maskArray(array $data, int $depth): array
    {
        $masked = [];
        foreach ($data as $key => $value) {
            $masked[$key] = $this->maskValue($value, $depth + 1);
        }

        return $masked;
    }

    private function maskValue(mixed $value, int $depth): mixed
    {
        if (\is_string($value)) {
            return $this->maskString($value);
        }
        if ($depth > self::MAX_DEPTH) {
            return \is_array($value) || \is_object($value) ? '[profondeur maximale]' : $value;
        }
        if (\is_array($value)) {
            return $this->maskArray($value, $depth);
        }
        if ($value instanceof \Throwable) {
            return $this->maskThrowable($value, $depth);
        }
        if ($value instanceof \Stringable) {
            return $this->maskString((string) $value);
        }

        return $value;
    }

    /** @return array<string, mixed> */
    private function maskThrowable(\Throwable $e, int $depth): array
    {
        $data = [
            'class' => $e::class,
            'code' => $e->getCode(),
            'message' => $this->maskString($e->getMessage()),
            'file' => $e->getFile(),
            'line' => $e->getLine(),
        ];
        if (null !== $e->getPrevious()) {
            $data['previous'] = $this->maskThrowable($e->getPrevious(), $depth + 1);
        }

        return $data;
    }
}
