<?php

declare(strict_types=1);

namespace AskMerra\Connector\Console\Command;

use AskMerra\Connector\Model\Orders\PassSecret;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * bin/magento askmerra:orders:new-secret - ends every pass to customers' orders at once, for example
 * after a copy of the database and of app/etc/env.php got out. A signed-in customer gets a new pass on the
 * next page they open; a chat that is already open says it can't see their orders until the page is reloaded.
 * Nothing else changes.
 */
class NewOrderSecretCommand extends Command
{
    public function __construct(private readonly PassSecret $passSecret)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('askmerra:orders:new-secret')
            ->setDescription('Ends every pass to customers\' orders: the chat gets new ones, made with a new secret');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->passSecret->renew();
        $output->writeln('Done: the passes made until now open nothing. Signed-in customers get a new one on the next page they open;');
        $output->writeln('a chat that is already open says it cannot see their orders until the page is reloaded.');

        return self::SUCCESS;
    }
}
