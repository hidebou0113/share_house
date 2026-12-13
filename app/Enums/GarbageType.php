<?php

namespace App\Enums;

use Carbon\CarbonInterface;

/**
 * The kind of garbage collected on a collection day.
 *
 * Burnable garbage is collected on Tuesdays and Fridays, plastic garbage on Wednesdays. On Wednesdays PET bottles,
 * cans, bottles and cardboard go out too, so its label lists them (#107).
 * The duty of a collection day belongs to the assignee of the Monday-based week that contains it.
 */
enum GarbageType: string
{
    case Burnable = 'burnable';
    case Plastic = 'plastic';

    /**
     * Get the garbage collected on a Japanese calendar date, or null when nothing is collected.
     */
    public static function collectedOn(CarbonInterface $date): ?self
    {
        return match ($date->dayOfWeek) {
            CarbonInterface::TUESDAY, CarbonInterface::FRIDAY => self::Burnable,
            CarbonInterface::WEDNESDAY => self::Plastic,
            default => null,
        };
    }

    /**
     * Get the Japanese name shown to residents.
     */
    public function label(): string
    {
        return match ($this) {
            self::Burnable => '燃えるゴミ',
            self::Plastic => 'プラ・ペット・缶・瓶・ダンボール',
        };
    }
}
