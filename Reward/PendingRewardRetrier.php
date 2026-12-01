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

namespace Referral\Reward;

use Referral\Model\ReferralQuery;

/**
 * Catches up the sponsor rewards that a status change could not issue: a referral still registered whose
 * referee has a validating order (the engine's own definition, orders placed after the referral only) is
 * reviewed again. The review is idempotent under its locks: a referral already settled by another process
 * is left as it is.
 */
final readonly class PendingRewardRetrier
{
    /** Referrals reviewed by one pass: the next pass takes the rest. */
    public const MAX_PER_PASS = 200;

    public function __construct(
        private SponsorRewardEngine $engine,
        private SponsorRewardMail $mail,
    ) {
    }

    /**
     * @return int the number of sponsor rewards issued by this pass
     */
    public function retry(int $limit = self::MAX_PER_PASS): int
    {
        $statusIds = $this->engine->validatingStatusIds();
        if ([] === $statusIds) {
            return 0;
        }

        /** @var list<array{Id: int|string, SponsorCustomerId: int|string|null}> $pending */
        $pending = ReferralQuery::create()
            ->filterByStatus(SponsorRewardEngine::STATUS_REGISTERED)
            // Ids are integers read from the database: nothing user-typed reaches this clause.
            ->where('EXISTS (SELECT 1 FROM `order` o WHERE o.customer_id = referral.referee_customer_id AND o.created_at >= referral.created_at AND o.status_id IN ('.implode(',', array_map('intval', $statusIds)).'))')
            ->orderById()
            ->limit(max(1, $limit))
            ->select(['Id', 'SponsorCustomerId'])
            ->find()
            ->getData();

        $issued = 0;
        foreach ($pending as $referral) {
            $reward = $this->engine->review(
                (int) $referral['Id'],
                null === $referral['SponsorCustomerId'] ? null : (int) $referral['SponsorCustomerId'],
            );

            if (null !== $reward) {
                $this->mail->send($reward);
                ++$issued;
            }
        }

        return $issued;
    }
}
