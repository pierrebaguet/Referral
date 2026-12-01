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

namespace Referral\Command;

use Referral\Reward\PendingRewardRetrier;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Scheduler\Attribute\AsCronTask;

#[AsCommand(
    name: 'referral:retry-pending-rewards',
    description: 'Issue the sponsor rewards that a failed review left pending',
)]
#[AsCronTask('*/15 * * * *', schedule: 'thelia')]
final class RetryPendingRewardsCommand extends Command
{
    public function __construct(private readonly PendingRewardRetrier $retrier)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $io->writeln(\sprintf('Sponsor rewards issued: %d', $this->retrier->retry()));

        return Command::SUCCESS;
    }
}
