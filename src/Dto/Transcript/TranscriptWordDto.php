<?php

declare(strict_types=1);

namespace Survos\DataContracts\Dto\Transcript;

/** One word with its time span in seconds from the start of the original media. */
final readonly class TranscriptWordDto
{
    public function __construct(
        public float $start,
        public float $end,
        public string $text,
        public ?float $confidence = null,
        public ?string $speaker = null,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            (float) $data['start'],
            (float) $data['end'],
            (string) ($data['text'] ?? $data['word'] ?? ''),
            isset($data['confidence']) ? (float) $data['confidence'] : (isset($data['probability']) ? (float) $data['probability'] : null),
            isset($data['speaker']) ? (string) $data['speaker'] : null,
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return array_filter(get_object_vars($this), static fn (mixed $v): bool => null !== $v);
    }
}
