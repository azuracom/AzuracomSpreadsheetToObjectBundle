<?php

namespace Azuracom\SpreadsheetToObjectBundle\Tests\Fixtures;

enum Level: string
{
    case Low = 'low';
    case High = 'high';

    public function label(): string
    {
        return match ($this) {
            self::Low => 'Bas',
            self::High => 'Haut',
        };
    }
}
