<?php

namespace App\Enums;

/**
 * The standing committees formed for each committee term besides the executive committee and advisory body.
 * The value is the URL slug used by the admin and public pages.
 */
enum SubCommittee: string
{
    case Organising = 'organising';
    case EducationTechnologyResearch = 'education-technology-research';
    case Sports = 'sports';
    case HealthTreatment = 'health-treatment';
    case CareerEmployment = 'career-employment';
    case MemberRegistration = 'member-registration';
    case TaxVatBankEconomic = 'tax-vat-bank-economic';
    case International = 'international';
    case Women = 'women';
    case SocialWelfare = 'social-welfare';

    /**
     * Full committee name shown in the admin, on the public site and in exports.
     */
    public function label(): string
    {
        return match ($this) {
            self::Organising => 'Organising Committee',
            self::EducationTechnologyResearch => 'Education, Technology & Research Affairs Sub-Committee',
            self::Sports => 'Sports Affairs Sub-Committee',
            self::HealthTreatment => 'Health & Treatment Affairs Sub-Committee',
            self::CareerEmployment => 'Career & Employment Affairs Sub-Committee',
            self::MemberRegistration => 'Member Registration Affairs Sub-Committee',
            self::TaxVatBankEconomic => 'Tax, VAT, Bank & Economic Affairs Sub-Committee',
            self::International => 'International Affairs Sub-Committee',
            self::Women => 'Women Affairs Sub-Committee',
            self::SocialWelfare => 'Social Welfare Affairs Sub-Committee',
        };
    }
}
