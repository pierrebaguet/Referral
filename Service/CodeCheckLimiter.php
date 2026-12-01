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

namespace Referral\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * The budget of refused codes of one client address. Only a refusal costs a try: a client who types a usable
 * code is never slowed down, and one who spent its budget is not told so on the form, its account is simply
 * created without a referral.
 */
final readonly class CodeCheckLimiter
{
    public function __construct(
        #[Autowire(service: 'limiter.referral_code_check')]
        private RateLimiterFactoryInterface $limiter,
    ) {
    }

    public function isExhausted(?string $clientIp): bool
    {
        // Zero tokens: reads what is left, spends nothing.
        return $this->limiter->create($clientIp ?? 'unknown')->consume(0)->getRemainingTokens() <= 0;
    }

    public function recordRefusal(?string $clientIp): void
    {
        $this->limiter->create($clientIp ?? 'unknown')->consume();
    }
}
