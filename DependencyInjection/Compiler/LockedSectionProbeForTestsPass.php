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

namespace Referral\DependencyInjection\Compiler;

use Referral\Reward\LockedSectionProbe;
use Referral\Reward\SponsorRewardEngine;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * In the test environment only, hangs a barrier on the locked section of the sponsor reviews. It
 * does nothing unless REFERRAL_TEST_BARRIER_DIR names a directory, which only the concurrency test
 * gives to the processes it starts. Dev and prod have no probe at all. It also tells the engine how many
 * transaction levels a test opens before it, so that the guard against a caller's transaction lets them be.
 */
final readonly class LockedSectionProbeForTestsPass implements CompilerPassInterface
{
    /**
     * The levels an integration test opens before its code runs (`IntegrationTestCase::TEST_TRANSACTION_LEVELS`,
     * protected there: a test proves the two agree).
     */
    public const TEST_TRANSACTION_LEVELS = 100;

    /**
     * Named as a string: the probe lives in Tests/, which the package of the module leaves out
     * (.gitattributes), so shipped code must not refer to the class itself.
     */
    private const FILE_BARRIER_PROBE = 'Referral\\Tests\\Integration\\Concurrency\\FileBarrierProbe';

    public function process(ContainerBuilder $container): void
    {
        if ('test' !== $container->getParameter('kernel.environment')) {
            return;
        }

        // A module installed from its package has no Tests/: no probe then, the engine keeps its default one.
        if (class_exists(self::FILE_BARRIER_PROBE)) {
            $container->register(self::FILE_BARRIER_PROBE, self::FILE_BARRIER_PROBE)
                ->setArguments(['%env(default::REFERRAL_TEST_BARRIER_DIR)%']);
            $container->setAlias(LockedSectionProbe::class, self::FILE_BARRIER_PROBE);
        }

        // An integration test runs inside the levels of its own transaction: they are not a caller's.
        if ($container->hasDefinition(SponsorRewardEngine::class)) {
            $container->getDefinition(SponsorRewardEngine::class)->setArgument('$baseTransactionDepth', self::TEST_TRANSACTION_LEVELS);
        }
    }
}
