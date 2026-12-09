<?php

declare(strict_types=1);

namespace Survos\DataContracts\Dto\Transcript;

/**
 * A timed stretch of speech: a Whisper segment or a speaker turn (AssemblyAI utterance).
 * Times are seconds, as floats, from the start of the original media file.
 */
final readonly class TranscriptSegmentDto
{
    /** @param list<TranscriptWordDto> $words empty when the engine gave segment times only */
    public function __construct(
        public float $start,
        public float $end,
        public string $text,
        public ?string $speaker = null,
        public ?float $confidence = null,
        public array $words = [],
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            (float) $data['start'],
            (float) $data['end'],
            trim((string) ($data['text'] ?? '')),
            isset($data['speaker']) ? (string) $data['speaker'] : null,
            isset($data['confidence']) ? (float) $data['confidence'] : null,
            array_map(TranscriptWordDto::fromArray(...), array_values($data['words'] ?? [])),
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $out = ['start' => $this->start, 'end' => $this->end, 'text' => $this->text];
        if (null !== $this->speaker) {
            $out['speaker'] = $this->speaker;
        }
        if (null !== $this->confidence) {
            $out['confidence'] = $this->confidence;
        }
        if ([] !== $this->words) {
            $out['words'] = array_map(static fn (TranscriptWordDto $w): array => $w->toArray(), $this->words);
        }

        return $out;
    }
}
