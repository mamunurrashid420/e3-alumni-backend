<?php

namespace App\Enums;

enum PaymentPurpose: string
{
    case AssociateMembershipFees = 'ASSOCIATE_MEMBERSHIP_FEES';
    case GeneralMembershipFees = 'GENERAL_MEMBERSHIP_FEES';
    case LifetimeMembershipFees = 'LIFETIME_MEMBERSHIP_FEES';
    case SpecialYearlyContributionExecutive = 'SPECIAL_YEARLY_CONTRIBUTION_EXECUTIVE';
    case YearlySubscriptionAssociateMember = 'YEARLY_SUBSCRIPTION_ASSOCIATE_MEMBER';
    case YearlySubscriptionGeneralMember = 'YEARLY_SUBSCRIPTION_GENERAL_MEMBER';

    /**
     * Retired: no longer accepted on new payments, kept so any old rows still load.
     */
    case YearlySubscriptionLifetimeMember = 'YEARLY_SUBSCRIPTION_LIFETIME_MEMBER';

    case ReunionRegistrationFee = 'REUNION_REGISTRATION_FEE';
    case PicnicRegistrationFee = 'PICNIC_REGISTRATION_FEE';
    case GetTogetherRegistrationFee = 'GET_TOGETHER_REGISTRATION_FEE';
    case OtherEventFee = 'OTHER_EVENT_FEE';
    case DebateCompetitionFee = 'DEBATE_COMPETITION_FEE';
    case SportsCompetitionFee = 'SPORTS_COMPETITION_FEE';
    case FairCompetitionFee = 'FAIR_COMPETITION_FEE';
    case ApplicationProcessingFee = 'APPLICATION_PROCESSING_FEE';
    case Donations = 'DONATIONS';
    case Patron = 'PATRON';
    case Others = 'OTHERS';

    /**
     * Purposes a payer can no longer choose.
     *
     * @return list<self>
     */
    public static function retired(): array
    {
        return [self::YearlySubscriptionLifetimeMember];
    }

    /**
     * Purposes that need the payer to describe what the payment is for.
     *
     * @return list<self>
     */
    public static function requiringDetails(): array
    {
        return [self::OtherEventFee, self::Others];
    }

    public function requiresDetails(): bool
    {
        return in_array($this, self::requiringDetails(), true);
    }

    public function label(): string
    {
        return match ($this) {
            self::AssociateMembershipFees => 'Associate Membership Fees',
            self::GeneralMembershipFees => 'General Membership Fees',
            self::LifetimeMembershipFees => 'Lifetime Membership Fees',
            self::SpecialYearlyContributionExecutive => 'Special Yearly Contribution (Executive)',
            self::YearlySubscriptionAssociateMember => 'Yearly Subscription (Associate Member)',
            self::YearlySubscriptionGeneralMember => 'Yearly Subscription (General Member)',
            self::YearlySubscriptionLifetimeMember => 'Yearly Subscription (Lifetime Member)',
            self::ReunionRegistrationFee => 'Reunion Registration Fee',
            self::PicnicRegistrationFee => 'Picnic Registration Fee',
            self::GetTogetherRegistrationFee => 'Get-together Registration Fee',
            self::OtherEventFee => 'Other Event Fee',
            self::DebateCompetitionFee => 'Debate Competition Fee',
            self::SportsCompetitionFee => 'Sports Competition Fee',
            self::FairCompetitionFee => 'Fair Competition Fee',
            self::ApplicationProcessingFee => 'Application Processing Fee',
            self::Donations => 'Donations',
            self::Patron => 'Patron',
            self::Others => 'Others',
        };
    }
}
