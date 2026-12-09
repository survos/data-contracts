<?php

declare(strict_types=1);

namespace Survos\DataContracts\Dto\Item;

use Survos\DataContracts\Attribute\ClassMeta;
use Survos\DataContracts\Metadata\ContentType;
use Survos\SchemaOrgBundle\Attribute\SchemaOrg;

#[ClassMeta(
    label: 'Audio',
    description: 'Sound recordings: oral histories, music, radio broadcasts, and field recordings.',
)]
#[SchemaOrg('AudioObject')]
class AudioDto extends AbstractWorkDto
{
    /** Physical carrier e.g. "Cylinder", "LP", "Cassette", "Digital" */
    public ?string $medium = null;
    public ?string $duration = null;
    /** Length in seconds, measured from the decoded file; $duration stays as the source's display string. */
    public ?float $durationSeconds = null;
    public bool $hasTranscription = false;

    public static function contentType(): string
    {
        return ContentType::AUDIO;
    }
}
