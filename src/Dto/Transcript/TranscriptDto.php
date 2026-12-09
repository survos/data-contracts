<?php

declare(strict_types=1);

namespace Survos\DataContracts\Dto\Transcript;

/**
 * A timed transcript of an audio or video file: the one shape every transcription engine writes
 * and every consumer reads (search passages, Ask citations, caption tracks, page dialogue).
 *
 * Optional everywhere it is used. Rules:
 * - Times are seconds as floats, measured from the start of the ORIGINAL media file, never from a
 *   chunk or a derived copy. An engine that works in chunks adds the chunk's offset; one that
 *   reports milliseconds divides by 1000.
 * - Segments are in time order and do not overlap.
 * - `speaker` is the engine's label ("A", "SPEAKER_01"); `speakers` maps labels to people when
 *   known. A transcript without diarization has no speaker on any segment.
 * - `words` are optional per segment.
 */
final readonly class TranscriptDto
{
    public const string SOURCE_ASR = 'asr';
    public const string SOURCE_HUMAN = 'human';
    public const string SOURCE_CAPTIONS = 'captions';

    /**
     * @param list<TranscriptSegmentDto>   $segments
     * @param array<string, string>|null   $speakers label => name
     */
    public function __construct(
        public array $segments,
        public ?string $language = null,
        public ?float $duration = null,
        public string $source = self::SOURCE_ASR,
        public ?string $engine = null,
        public ?string $model = null,
        public ?array $speakers = null,
    ) {
    }

    public function text(): string
    {
        return trim(implode(' ', array_map(static fn (TranscriptSegmentDto $s): string => $s->text, $this->segments)));
    }

    public function hasWords(): bool
    {
        foreach ($this->segments as $segment) {
            if ([] !== $segment->words) {
                return true;
            }
        }

        return false;
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            array_map(TranscriptSegmentDto::fromArray(...), array_values($data['segments'] ?? [])),
            isset($data['language']) ? (string) $data['language'] : null,
            isset($data['duration']) ? (float) $data['duration'] : null,
            (string) ($data['source'] ?? self::SOURCE_ASR),
            isset($data['engine']) ? (string) $data['engine'] : null,
            isset($data['model']) ? (string) $data['model'] : null,
            isset($data['speakers']) && is_array($data['speakers']) ? $data['speakers'] : null,
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return array_filter([
            'language' => $this->language,
            'duration' => $this->duration,
            'source' => $this->source,
            'engine' => $this->engine,
            'model' => $this->model,
            'speakers' => $this->speakers,
            'segments' => array_map(static fn (TranscriptSegmentDto $s): array => $s->toArray(), $this->segments),
        ], static fn (mixed $v): bool => null !== $v);
    }

    /**
     * From an OpenAI/Whisper `verbose_json` response (VoiceStudio, faster-whisper, whisperx).
     * Words at the top level (timestamp_granularities[]=word) are placed into the segment they
     * start in. $offset shifts every time, for a response about a chunk that starts later.
     *
     * @param array<string, mixed> $json
     */
    public static function fromWhisperVerbose(array $json, float $offset = 0.0, ?string $engine = null, ?string $model = null): self
    {
        $words = array_values($json['words'] ?? []);
        $w = 0;
        $segments = [];
        foreach (array_values($json['segments'] ?? []) as $s) {
            $start = $offset + (float) $s['start'];
            $end = $offset + (float) $s['end'];
            $segmentWords = [];
            foreach ($s['words'] ?? [] as $word) {
                $segmentWords[] = self::shiftWord($word, $offset);
            }
            for (; [] === ($s['words'] ?? []) && $w < count($words) && $offset + (float) $words[$w]['start'] < $end; ++$w) {
                $segmentWords[] = self::shiftWord($words[$w], $offset);
            }
            $segments[] = new TranscriptSegmentDto(
                round($start, 3),
                round($end, 3),
                trim((string) ($s['text'] ?? '')),
                isset($s['speaker']) ? (string) $s['speaker'] : null,
                isset($s['avg_logprob']) ? round(exp((float) $s['avg_logprob']), 3) : null,
                $segmentWords,
            );
        }

        return new self(
            $segments,
            isset($json['language']) ? (string) $json['language'] : null,
            isset($json['duration']) ? round($offset + (float) $json['duration'], 3) : null,
            self::SOURCE_ASR,
            $engine,
            $model,
        );
    }

    /**
     * From an AssemblyAI transcript: one segment per utterance (speaker turn), times in ms.
     * Falls back to a single segment when there are no utterances (speaker_labels off).
     *
     * @param array<string, mixed> $json
     */
    public static function fromAssemblyAi(array $json, ?string $model = null): self
    {
        $word = static fn (array $w): TranscriptWordDto => new TranscriptWordDto(
            round($w['start'] / 1000, 3),
            round($w['end'] / 1000, 3),
            (string) $w['text'],
            isset($w['confidence']) ? (float) $w['confidence'] : null,
            isset($w['speaker']) ? (string) $w['speaker'] : null,
        );
        $utterances = $json['utterances'] ?? null;
        if (is_array($utterances) && [] !== $utterances) {
            $segments = array_map(static fn (array $u): TranscriptSegmentDto => new TranscriptSegmentDto(
                round($u['start'] / 1000, 3),
                round($u['end'] / 1000, 3),
                trim((string) $u['text']),
                isset($u['speaker']) ? (string) $u['speaker'] : null,
                isset($u['confidence']) ? (float) $u['confidence'] : null,
                array_map($word, $u['words'] ?? []),
            ), array_values($utterances));
        } else {
            $words = array_map($word, array_values($json['words'] ?? []));
            $segments = [] === $words && '' === trim((string) ($json['text'] ?? '')) ? [] : [new TranscriptSegmentDto(
                $words[0]->start ?? 0.0,
                $words[array_key_last($words) ?? 0]->end ?? (float) ($json['audio_duration'] ?? 0),
                trim((string) ($json['text'] ?? '')),
                null,
                isset($json['confidence']) ? (float) $json['confidence'] : null,
                $words,
            )];
        }

        return new self(
            $segments,
            isset($json['language_code']) ? (string) $json['language_code'] : null,
            isset($json['audio_duration']) ? (float) $json['audio_duration'] : null,
            self::SOURCE_ASR,
            'assemblyai',
            $model ?? (isset($json['speech_model']) ? (string) $json['speech_model'] : null),
        );
    }

    /** WebVTT captions, one cue per segment, with <v Speaker> when there is one. */
    public function toWebVtt(): string
    {
        $time = static function (float $t): string {
            $ms = (int) round($t * 1000);

            return sprintf('%02d:%02d:%02d.%03d', intdiv($ms, 3_600_000), intdiv($ms, 60_000) % 60, intdiv($ms, 1000) % 60, $ms % 1000);
        };
        $out = "WEBVTT\n";
        foreach ($this->segments as $i => $s) {
            $name = null !== $s->speaker ? ($this->speakers[$s->speaker] ?? $s->speaker) : null;
            $text = str_replace(['&', '<', '>'], ['&amp;', '&lt;', '&gt;'], $s->text);
            $out .= sprintf("\n%d\n%s --> %s\n%s\n", $i + 1, $time($s->start), $time($s->end), null !== $name ? "<v {$name}>{$text}" : $text);
        }

        return $out;
    }

    /** @param array<string, mixed> $word */
    private static function shiftWord(array $word, float $offset): TranscriptWordDto
    {
        $dto = TranscriptWordDto::fromArray($word);

        return new TranscriptWordDto(round($offset + $dto->start, 3), round($offset + $dto->end, 3), trim($dto->text), $dto->confidence, $dto->speaker);
    }
}
