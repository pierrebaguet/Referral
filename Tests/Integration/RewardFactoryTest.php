<?php

declare(strict_types=1);

/*
 * This file is part of the Thelia package.
 * http://www.thelia.net
 *
 * (c) OpenStudio <info@thelia.net>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Referral\Tests\Integration;

use Referral\Model\Referral as ReferralModel;
use Referral\Referral;
use Referral\Reward\RewardFactory;
use Thelia\Model\ConfigQuery;
use Thelia\Test\IntegrationTestCase;

/**
 * The reward of each side of a referral is built from the settings of that side, as they stand
 * when it is built. The settings live in the module configuration, read from the database: the
 * factory is tested against it rather than against a stand-in.
 */
final class RewardFactoryTest extends IntegrationTestCase
{
    public function testTheRefereeRewardReadsTheSettingsOfTheReferee(): void
    {
        $this->settings(['amount', '10', '30'], ['percent', '15', '50']);

        $reward = $this->getService(RewardFactory::class)->referee($this->referral());

        self::assertSame(42, $reward->getReferralId());
        self::assertSame(RewardFactory::BENEFICIARY_REFEREE, $reward->getBeneficiary());
        self::assertSame(7, $reward->getCustomerId());
        self::assertSame('coupon', $reward->getRewardType());
        self::assertSame('amount', $reward->getValueType());
        self::assertEqualsWithDelta(10.0, (float) $reward->getValue(), 0.0001);
        self::assertEqualsWithDelta(30.0, (float) $reward->getMinimumAmount(), 0.0001);
        self::assertSame('issued', $reward->getStatus());
        self::assertTrue($reward->isNew(), 'the factory builds the row, the caller saves it');
    }

    public function testTheSponsorRewardReadsTheSettingsOfTheSponsor(): void
    {
        $this->settings(['amount', '10', '30'], ['percent', '15', '50']);

        $reward = $this->getService(RewardFactory::class)->sponsor($this->referral());

        self::assertSame(RewardFactory::BENEFICIARY_SPONSOR, $reward->getBeneficiary());
        self::assertSame(3, $reward->getCustomerId());
        self::assertSame('percent', $reward->getValueType());
        self::assertEqualsWithDelta(15.0, (float) $reward->getValue(), 0.0001);
        self::assertEqualsWithDelta(50.0, (float) $reward->getMinimumAmount(), 0.0001);
    }

    public function testASettingChangedAfterASignUpAppliesToTheRewardsBuiltAfterIt(): void
    {
        $factory = $this->getService(RewardFactory::class);
        $this->settings(['amount', '10', '30'], ['amount', '5', '0']);
        $before = $factory->sponsor($this->referral());

        $this->settings(['amount', '10', '30'], ['amount', '20', '0']);
        $after = $factory->sponsor($this->referral());

        self::assertEqualsWithDelta(5.0, (float) $before->getValue(), 0.0001);
        self::assertEqualsWithDelta(20.0, (float) $after->getValue(), 0.0001);
    }

    private function referral(): ReferralModel
    {
        return (new ReferralModel())->setId(42)->setSponsorCustomerId(3)->setRefereeCustomerId(7);
    }

    /**
     * @param array{0: string, 1: string, 2: string} $referee value type, value and minimum amount of the referee reward
     * @param array{0: string, 1: string, 2: string} $sponsor the same for the sponsor reward
     */
    private function settings(array $referee, array $sponsor): void
    {
        foreach ([
            Referral::CONFIG_REFEREE_VALUE_TYPE => $referee[0],
            Referral::CONFIG_REFEREE_VALUE => $referee[1],
            Referral::CONFIG_REFEREE_MINIMUM_AMOUNT => $referee[2],
            Referral::CONFIG_SPONSOR_VALUE_TYPE => $sponsor[0],
            Referral::CONFIG_SPONSOR_VALUE => $sponsor[1],
            Referral::CONFIG_SPONSOR_MINIMUM_AMOUNT => $sponsor[2],
        ] as $name => $value) {
            Referral::setConfigValue($name, $value);
        }
        ConfigQuery::resetCache();
    }
}
