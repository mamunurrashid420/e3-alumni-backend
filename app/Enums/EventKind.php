<?php

namespace App\Enums;

enum EventKind: string
{
    case Reunion = 'reunion';
    case GetTogether = 'get_together';
    case Picnic = 'picnic';
    case StudyTour = 'study_tour';
    case OtherGathering = 'other_gathering';
    case Sports = 'sports';
    case Debate = 'debate';
    case Fair = 'fair';
    case OtherCompetition = 'other_competition';

    /**
     * Whether registrants see the competition form (team fields, no SSC/JSC batch).
     */
    public function isCompetition(): bool
    {
        return in_array($this, [self::Sports, self::Debate, self::Fair, self::OtherCompetition], true);
    }

    /**
     * Human-readable name shown in the admin and on the public site.
     */
    public function label(): string
    {
        return match ($this) {
            self::Reunion => 'Reunion',
            self::GetTogether => 'Get-together',
            self::Picnic => 'Picnic',
            self::StudyTour => 'Study tour',
            self::OtherGathering => 'Other gathering',
            self::Sports => 'Sports competition',
            self::Debate => 'Debate competition',
            self::Fair => 'Fair',
            self::OtherCompetition => 'Other competition',
        };
    }
}
