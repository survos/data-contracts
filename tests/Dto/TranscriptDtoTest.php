<?php

declare(strict_types=1);

namespace Survos\DataContracts\Tests\Dto;

use PHPUnit\Framework\TestCase;
use Survos\DataContracts\Dto\Periodical\SegmentAnchorDto;
use Survos\DataContracts\Dto\Transcript\TranscriptDto;

final class TranscriptDtoTest extends TestCase
{
    public function testWhisperVerboseWithTopLevelWordsAndChunkOffset(): void
    {
        $json = [
            'language' => 'english',
            'duration' => 9.5,
            'segments' => [
                ['start' => 0.0, 'end' => 4.0, 'text' => ' My name is Carmen.', 'avg_logprob' => -0.2],
                ['start' => 4.5, 'end' => 9.0, 'text' => ' I came in 1921.'],
            ],
            'words' => [
                ['start' => 0.1, 'end' => 0.3, 'word' => ' My', 'probability' => 0.9],
                ['start' => 0.3, 'end' => 0.6, 'word' => ' name'],
                ['start' => 4.6, 'end' => 4.8, 'word' => ' I'],
            ],
        ];

        $t = TranscriptDto::fromWhisperVerbose($json, 147.0, 'voicestudio', 'whisper-1');

        self::assertCount(2, $t->segments);
        self::assertSame(147.0, $t->segments[0]->start, 'chunk offset is added: times are from the original');
        self::assertSame(156.0, $t->segments[1]->end);
        self::assertSame(156.5, $t->duration);
        self::assertSame('My name is Carmen.', $t->segments[0]->text);
        self::assertCount(2, $t->segments[0]->words);
        self::assertSame('My', $t->segments[0]->words[0]->text);
        self::assertSame(0.9, $t->segments[0]->words[0]->confidence);
        self::assertSame(151.6, $t->segments[1]->words[0]->start);
        self::assertEqualsWithDelta(0.819, $t->segments[0]->confidence, 0.001);
        self::assertSame('My name is Carmen. I came in 1921.', $t->text());
        self::assertTrue($t->hasWords());
    }

    public function testAssemblyAiUtterancesBecomeSpeakerSegmentsInSeconds(): void
    {
        $json = [
            'language_code' => 'en_us',
            'audio_duration' => 12,
            'utterances' => [
                ['speaker' => 'A', 'start' => 250, 'end' => 4100, 'text' => 'Where were you born?', 'confidence' => 0.95,
                    'words' => [['start' => 250, 'end' => 600, 'text' => 'Where', 'confidence' => 0.99, 'speaker' => 'A']]],
                ['speaker' => 'B', 'start' => 4500, 'end' => 11800, 'text' => 'In Canton.'],
            ],
        ];

        $t = TranscriptDto::fromAssemblyAi($json);

        self::assertSame('assemblyai', $t->engine);
        self::assertSame(0.25, $t->segments[0]->start);
        self::assertSame(11.8, $t->segments[1]->end);
        self::assertSame('B', $t->segments[1]->speaker);
        self::assertSame(0.6, $t->segments[0]->words[0]->end);
        self::assertSame(12.0, $t->duration);
    }

    public function testRoundTripAndWebVtt(): void
    {
        $t = TranscriptDto::fromAssemblyAi(['utterances' => [
            ['speaker' => 'A', 'start' => 3_723_456, 'end' => 3_725_000, 'text' => 'Fish & <chips>'],
        ]]);
        $t = new TranscriptDto($t->segments, speakers: ['A' => 'Interviewer']);

        $again = TranscriptDto::fromArray(json_decode(json_encode($t->toArray(), JSON_THROW_ON_ERROR), true));
        self::assertEquals($t, $again);

        $vtt = $t->toWebVtt();
        self::assertStringStartsWith("WEBVTT\n", $vtt);
        self::assertStringContainsString("01:02:03.456 --> 01:02:05.000\n<v Interviewer>Fish &amp; &lt;chips&gt;", $vtt);
    }

    public function testSegmentAnchorCarriesATimeRange(): void
    {
        $anchor = SegmentAnchorDto::fromArray(['start' => 151.6, 'end' => 156.0]);

        self::assertSame(151.6, $anchor->start);
        self::assertSame(['start' => 151.6, 'end' => 156.0], $anchor->toArray());
    }
}
