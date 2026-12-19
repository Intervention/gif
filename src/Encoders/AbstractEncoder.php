<?php

declare(strict_types=1);

namespace Intervention\Gif\Encoders;

abstract class AbstractEncoder
{
    /**
     * Encode current entity.
     */
    abstract public function encode(): string;

    /**
     * Create new instance.
     */
    public function __construct(protected mixed $entity)
    {
        //
    }

    /**
     * Encode data as data sub-blocks of at most 255 bytes each.
     */
    protected function encodeDataSubBlocks(string $data): string
    {
        return implode('', array_map(
            fn(string $block): string => pack('C', strlen($block)) . $block,
            str_split($data, 255),
        ));
    }
}
